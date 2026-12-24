<?php
namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsBanners\Pages\CreateCmsBanner;
use App\Modules\PublicPortal\Filament\Resources\CmsBanners\Pages\EditCmsBanner;
use App\Modules\PublicPortal\Filament\Resources\CmsPages\Pages\EditCmsPage;
use App\Modules\PublicPortal\Models\Cms\CmsBanner;
use App\Modules\PublicPortal\Services\Cms\BannerDraftService;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

final class CmsVisualContentTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $connection = DB::connection();
        if (! app()->environment('testing')
            || $connection->getDriverName() !== 'pgsql'
            || ! in_array($connection->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
            || $connection->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('CMS tests require local PostgreSQL gef_platform_test; no migration was run.');
        }
    }


    private function account(bool $admin = true): User
    {
        config(['gef_demo_auth.cms_admin_emails'=>['visual-admin@example.test']]);
        return User::factory()->withTwoFactor()->create(['name'=>'Visual editor','email'=>$admin?'visual-admin@example.test':'visual-member@example.test','password'=>Hash::make('Local-test-password!')]);
    }
    private function banner(): array
    {
        return ['title'=>'Restoring landscapes','summary'=>'A sample banner','image_key'=>'forest','image_alt'=>'Illustrated trees','cta_label'=>'Browse projects','cta_target'=>'projects','sort_order'=>10,'enabled'=>true];
    }
    private function blocks(): array
    {
        return [
            ['type'=>'hero','data'=>['heading'=>'Introduction','body'=>'Sample introduction','visible'=>true,'image_key'=>'forest','image_alt'=>'Trees','cta_label'=>'Explore','cta_target'=>'projects']],
            ['type'=>'text','data'=>['heading'=>'Editorial text','body'=>'<p><strong>Safe text</strong><script>bad()</script></p>','visible'=>true]],
            ['type'=>'cta','data'=>['heading'=>'Read more','body'=>'Find out more','cta_label'=>'News','cta_target'=>'news','visible'=>false]],
        ];
    }
    private function page(array $blocks): array { return ['title'=>'Page with sections','body'=>'Main body','content_blocks'=>$blocks]; }
    public function test_banner_creation_through_filament_and_private_audit(): void
    {
        $actor=$this->account();
        $this->actingAs($actor,'web'); Filament::setCurrentPanel('admin');
        Livewire::test(CreateCmsBanner::class)->fillForm(['slug'=>'landscape']+$this->banner())->call('create')->assertHasNoFormErrors();
        $banner=CmsBanner::query()->where('slug','landscape')->firstOrFail();
        $this->assertNull($banner->published_revision_id);
        $this->assertSame(10,$banner->latestRevision->sort_order);
        $this->assertDatabaseHas('cms_activity_logs',['action'=>'banner.draft.created','banner_revision_id'=>$banner->latestRevision->getKey()]);
        Livewire::test(EditCmsBanner::class,['record'=>$banner->getRouteKey()])->fillForm(['title'=>'New banner title','enabled'=>false])->call('save')->assertHasNoFormErrors();
        $this->assertSame(2,$banner->revisions()->count());
        $this->assertFalse($banner->fresh()->latestRevision->enabled);
    }
    public function test_banner_revisions_preserve_published_pointer_and_reject_stale_edit(): void
    {
        $actor=$this->account(); $service=app(BannerDraftService::class);
        $banner=$service->create($actor,'first',$this->banner()); $first=$banner->latestRevision;
        $banner->forceFill(['published_revision_id'=>$first->getKey(),'published_at'=>now()->subMinute()])->save();
        $service->revise($actor,$banner,1,array_replace($this->banner(),['enabled'=>false,'sort_order'=>20]));
        $this->assertSame($first->getKey(),$banner->fresh()->published_revision_id);
        $this->assertTrue($first->fresh()->enabled);
        $this->expectException(ValidationException::class);
        $service->revise($actor,$banner,1,$this->banner());
    }
    public function test_private_banner_preview_and_member_denial(): void
    {
        $actor=$this->account(); $banner=app(BannerDraftService::class)->create($actor,'first',$this->banner());
        $url=route('gef.cms.banners.history',['banner'=>$banner->getKey()]);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs($this->account(false),'web')->get($url)->assertForbidden();
        $this->actingAs($actor,'web')->get($url)->assertOk()->assertSee('Restoring landscapes')->assertHeader('X-Robots-Tag','noindex, nofollow');
        $this->get(route('gef.cms.banners.history',['banner'=>$banner->getKey(),'revision'=>99]))->assertNotFound();
    }
    public function test_member_cannot_create_banner_via_service(): void
    {
        $this->expectException(AuthorizationException::class);
        app(BannerDraftService::class)->create($this->account(false),'forbidden',$this->banner());
    }
    public function test_invalid_banner_destination_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        app(BannerDraftService::class)->create($this->account(),'bad',array_replace($this->banner(),['cta_target'=>'javascript:bad()']));
    }
    public function test_page_blocks_are_ordered_sanitized_and_revisioned(): void
    {
        $actor=$this->account(); $service=app(DraftContentService::class);
        $page=$service->createPage($actor,'sections',$this->page($this->blocks())); $first=$page->latestRevision;
        $this->assertSame(['hero','text','cta'],array_column($first->content_blocks,'type'));
        $this->assertStringContainsString('<strong>Safe text</strong>',$first->content_blocks[1]['data']['body']);
        $this->assertStringNotContainsString('<script',$first->content_blocks[1]['data']['body']);
        $page->forceFill(['published_revision_id'=>$first->getKey(),'published_at'=>now()->subMinute()])->save();
        $service->revisePage($actor,$page,1,$this->page(array_reverse($this->blocks())));
        $this->assertSame(['cta','text','hero'],array_column($page->fresh()->latestRevision->content_blocks,'type'));
        $this->assertSame(['hero','text','cta'],array_column($first->fresh()->content_blocks,'type'));
        $this->assertSame($first->getKey(),$page->fresh()->published_revision_id);
        $this->actingAs($actor,'web');
        $this->get(route('gef.cms.pages.history',['page'=>$page->getKey(),'revision'=>1]))->assertOk()->assertSee('Visual content sections')->assertSee('Hidden in this draft')->assertDontSee('<script',false);
    }
    public function test_page_editor_accepts_builder_sections_and_preserves_legacy_revisions(): void
    {
        $actor=$this->account(); $service=app(DraftContentService::class);
        $page=$service->createPage($actor,'editor',['title'=>'Legacy','body'=>'Original']); $first=$page->latestRevision;
        $this->actingAs($actor,'web'); Filament::setCurrentPanel('admin');
        Livewire::test(EditCmsPage::class,['record'=>$page->getRouteKey()])->fillForm(['content_blocks'=>[$this->blocks()[0]]])->call('save')->assertHasNoFormErrors();
        $this->assertSame([],$first->fresh()->content_blocks);
        $this->assertSame('hero',$page->fresh()->latestRevision->content_blocks[0]['type']);
        $service->revisePage($actor,$page,2,['title'=>'Service edit','body'=>'Body']);
        $this->assertSame('hero',$page->fresh()->latestRevision->content_blocks[0]['type']);
    }
    public function test_invalid_block_type_and_external_image_are_rejected(): void
    {
        $actor=$this->account(); $service=app(DraftContentService::class);
        $blocks=$this->blocks(); $blocks[0]['data']['image_key']='https://example.test/image.png';
        foreach ([$blocks,[['type'=>'arbitrary-template','data'=>[]]]] as $invalid) {
            try { $service->createPage($actor,'bad',$this->page($invalid)); $this->fail('Invalid blocks accepted.'); }
            catch (ValidationException $e) { $this->assertArrayHasKey('content_blocks',$e->errors()); }
        }
        $this->assertDatabaseMissing('cms_pages',['slug'=>'bad']);
    }
    public function test_banner_revision_is_immutable_in_postgresql(): void
    {
        $banner=app(BannerDraftService::class)->create($this->account(),'first',$this->banner());
        $this->expectException(QueryException::class);
        DB::table('cms_banner_revisions')->where('id',$banner->latestRevision->getKey())->update(['title'=>'Tampered']);
    }
}
