<?php
namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsMediaAsset;
use App\Modules\PublicPortal\Services\Cms\{DraftContentService, BannerDraftService, LocalPublicationService, EditorialMediaLibrary};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

final class CmsMediaReferencesTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $c = DB::connection();
        if (! app()->environment('testing') || $c->getDriverName() !== 'pgsql'
            || ! in_array($c->getConfig('host'), ['127.0.0.1','localhost','::1'], true)
            || $c->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('Must use disposable local PostgreSQL gef_platform_test; no reset was performed.');
        }
    }

    private function admin(): User
    {
        config(['gef_demo_auth.cms_admin_emails' => ['media-ref-admin@example.test'], 'cache.default' => 'array', 'session.driver' => 'array']);
        return User::factory()->withTwoFactor()->create(['name' => 'Media reference admin', 'email' => 'media-ref-admin@example.test', 'password' => Hash::make('Local-test-password!')]);
    }
    private function media(User $actor): CmsMediaAsset
    {
        Storage::fake(EditorialMediaLibrary::DISK);
        $asset = new CmsMediaAsset;
        $asset->forceFill([
            'title' => 'Field photograph', 'alt_text' => 'Landscape restoration field photograph',
            'storage_path' => str_repeat('a',32).'.png', 'mime_type' => 'image/png',
            'size_bytes' => 8, 'width' => 2, 'height' => 2,
            'sha256' => str_repeat('a',64), 'uploaded_by' => $actor->getKey(), 'created_at' => now(),
        ])->saveOrFail();
        Storage::disk(EditorialMediaLibrary::DISK)->put($asset->storage_path, 'testbytes');
        return $asset;
    }
    private function release(User $actor, string $kind, $record): void
    {
        $record = $record->fresh();
        app(LocalPublicationService::class)->release($actor,$kind,$record->getKey(),$record->latestRevision->getKey(),(int) $record->published_revision_id);
    }
    public function test_unpublished_and_unreferenced_media_is_private(): void
    {
        $admin=$this->admin(); $asset=$this->media($admin);
        $url=route('gef.portal.media.show',['asset'=>$asset->getKey()]);
        $this->get($url)->assertNotFound();
        $page=app(DraftContentService::class)->createPage($admin,'home',[
            'title'=>'Homepage', 'body'=>'Testing home',
            'content_blocks'=>[['type'=>'hero','data'=>['heading'=>'Cover', 'body'=>'Intro', 'image_key'=>'forest', 'media_asset_id'=>$asset->id,'image_alt'=>'Forest cover','cta_label'=>'Projects','cta_target'=>'projects','visible'=>true]]],
        ]);
        $this->get($url)->assertNotFound();
        $this->release($admin,'page',$page);
        $this->get($url)->assertOk()->assertHeader('Content-Type','image/png');
    }
    public function test_private_revision_cannot_leak_after_new_draft(): void
    {
        $admin=$this->admin(); $asset=$this->media($admin);
        $page=app(DraftContentService::class)->createPage($admin,'about',['title'=>'About','body'=>'Published base']);
        $this->release($admin,'page',$page);
        app(DraftContentService::class)->revisePage($admin,$page,1,[
            'title'=>'New private draft', 'body'=>'Private data',
            'content_blocks'=>[['type'=>'image_text','data'=>['heading'=>'Private photograph','body'=>'Body','image_key'=>'forest','media_asset_id'=>$asset->id,'image_alt'=>'Forest','visible'=>true]]],
        ]);
        $this->get(route('gef.portal.media.show',['asset'=>$asset->id]))->assertNotFound();
    }
    public function test_banner_photo_requires_publication_and_active_banner(): void
    {
        $admin=$this->admin(); $asset=$this->media($admin);
        $banner=app(BannerDraftService::class)->create($admin,'sample-photo',[
            'title'=>'Landscape', 'summary'=>'Sample', 'image_key'=>'forest', 'image_alt'=>'Landscape restoration',
            'media_asset_id'=>$asset->id,'sort_order'=>10,'enabled'=>true,
        ]);
        $url=route('gef.portal.media.show',['asset'=>$asset->id]);
        $this->get($url)->assertNotFound();
        $this->release($admin,'banner',$banner);
        $this->get($url)->assertOk()->assertHeader('Content-Type','image/png');
        $banner=$banner->fresh();
        app(LocalPublicationService::class)->release($admin,'banner',$banner->id,$banner->published_revision_id,$banner->published_revision_id,true);
        $this->get($url)->assertNotFound();
    }
    public function test_article_photo_does_not_leak_before_publish(): void
    {
        $admin=$this->admin(); $asset=$this->media($admin);
        $article=app(DraftContentService::class)->createArticle($admin,'article-with-photo',[
            'title'=>'Article title', 'body'=>'Article body','media_asset_id'=>$asset->id,
        ]);
        $url=route('gef.portal.media.show',['asset'=>$asset->id]);
        $this->get($url)->assertNotFound();
        $this->release($admin,'article',$article);
        $this->get($url)->assertOk()->assertHeader('Content-Type','image/png');
        $this->get('/portal/news/article-with-photo')->assertSee(route('gef.portal.media.show',['asset'=>$asset->id]));
    }
}
