<?php
namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Services\Cms\{DraftContentService,BannerDraftService,SiteConfigurationDraftService,LocalPublicationService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

final class CmsPublicIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $c=DB::connection();
        if (!app()->environment('testing') || $c->getDriverName()!=='pgsql' || !in_array($c->getConfig('host'),['127.0.0.1','localhost','::1'],true) || $c->selectOne('SELECT current_database() AS name')->name!=='gef_platform_test') {
            throw new RuntimeException('Tests require local PostgreSQL gef_platform_test. No database reset performed.');
        }
    }
    private function account(bool $admin=true): User
    {
        config(['gef_demo_auth.cms_admin_emails'=>['release-admin@example.test'],'cache.default'=>'array','session.driver'=>'array']);
        return User::factory()->withTwoFactor()->create(['name'=>'CMS tester','email'=>$admin?'release-admin@example.test':'release-member@example.test','password'=>Hash::make('Local-test-password!')]);
    }
    private function content(string $title,string $body='Demonstration body'): array
    {
        return ['title'=>$title,'body'=>$body,'body_format'=>'plain'];
    }
    private function publish(User $actor,string $kind,$record): void
    {
        $record=$record->fresh();
        app(LocalPublicationService::class)->release($actor,$kind,$record->getKey(),$record->latestRevision->getKey(),(int)$record->published_revision_id);
    }
    private function requestData($record): array
    {
        return ['operation'=>'publish','confirmed'=>1,'revision_id'=>$record->latestRevision->getKey(),'expected_pointer'=>(int)$record->published_revision_id];
    }
    public function test_page_drafts_never_replace_published_revision(): void
    {
        $actor=$this->account(); $draft=app(DraftContentService::class);
        $page=$draft->createPage($actor,'about',$this->content('Published editorial alpha'));
        $this->get('/portal/about')->assertOk()->assertDontSee('Published editorial alpha');
        $this->publish($actor,'page',$page);
        $draft->revisePage($actor,$page,1,$this->content('Private editorial beta'));
        $this->get('/portal/about')->assertOk()->assertSee('Published editorial alpha')->assertDontSee('Private editorial beta');
        $this->get('/portal/search?q=Private%20editorial%20beta')->assertOk()->assertSee('No matching records');
        $this->publish($actor,'page',$page);
        $this->get('/portal/about')->assertOk()->assertSee('Private editorial beta')->assertDontSee('Published editorial alpha');
        $this->assertDatabaseHas('cms_activity_logs',['page_revision_id'=>$page->fresh()->latestRevision->getKey(),'action'=>'page.demo.published']);
    }
    public function test_custom_pages_require_publication_and_withdrawal_returns_404(): void
    {
        $actor=$this->account(); $page=app(DraftContentService::class)->createPage($actor,'conservation-guide',$this->content('Conservation reference alpha'));
        $this->get('/portal/pages/conservation-guide')->assertNotFound();
        $this->publish($actor,'page',$page);
        $this->get('/portal/pages/conservation-guide')->assertOk()->assertSee('Conservation reference alpha');
        $this->get('/portal/sitemap')->assertSee('Conservation reference alpha');
        $page=$page->fresh();
        app(LocalPublicationService::class)->release($actor,'page',$page->getKey(),$page->published_revision_id,$page->published_revision_id,true);
        $this->get('/portal/pages/conservation-guide')->assertNotFound();
        $this->assertSame(1,$page->revisions()->count());
    }
    public function test_articles_use_published_content_and_hide_drafts_from_news(): void
    {
        $actor=$this->account(); $draft=app(DraftContentService::class);
        $article=$draft->createArticle($actor,'local-news-alpha',$this->content('Local headline alpha'));
        $this->get('/portal/news/local-news-alpha')->assertNotFound();
        $this->publish($actor,'article',$article);
        $draft->reviseArticle($actor,$article,1,$this->content('Private headline beta'));
        $this->get('/portal/news')->assertSee('Local headline alpha')->assertDontSee('Private headline beta');
        $this->get('/portal/news/local-news-alpha')->assertSee('Local headline alpha')->assertDontSee('Private headline beta');
        $this->get('/portal/news/portfolio-briefing-preview')->assertNotFound();
    }
    public function test_banners_and_blocks_respect_published_visibility(): void
    {
        $actor=$this->account(); $draft=app(DraftContentService::class);
        $page=$draft->createPage($actor,'home',$this->content('Home revision alpha')+['content_blocks'=>[
            ['type'=>'featured_projects','data'=>['heading'=>'Visible project selection','visible'=>true,'limit'=>1]],
            ['type'=>'cta','data'=>['heading'=>'Private hidden section','visible'=>false,'body'=>'Hidden body','cta_label'=>'Contact','cta_target'=>'contact']],
        ]]);
        $banner=app(BannerDraftService::class)->create($actor,'hero-alpha',['title'=>'Banner alpha','summary'=>'Banner body','image_key'=>'forest','image_alt'=>'Illustration of forest','sort_order'=>1,'enabled'=>true]);
        $this->get('/portal')->assertDontSee('Banner alpha')->assertDontSee('Visible project selection');
        $this->publish($actor,'page',$page); $this->publish($actor,'banner',$banner);
        $this->get('/portal')->assertOk()->assertSee('Banner alpha')->assertSee('Visible project selection')->assertDontSee('Private hidden section');
    }
    public function test_menus_settings_and_hidden_links_use_published_revision_only(): void
    {
        $actor=$this->account(); $draft=app(SiteConfigurationDraftService::class);
        $menu=$draft->createMenu($actor,'header',['items'=>[
            ['label'=>'Public link alpha','target'=>'about','enabled'=>true,'new_tab'=>false],
            ['label'=>'Hidden link beta','target'=>'contact','enabled'=>false,'new_tab'=>false],
        ]]);
        $setting=$draft->createSettings($actor,['site_name'=>'Published site alpha','seo_description'=>'Published metadata alpha','contact_email'=>'published@example.test']);
        $this->get('/portal')->assertDontSee('Public link alpha')->assertDontSee('Published site alpha');
        $this->publish($actor,'menu',$menu); $this->publish($actor,'setting',$setting);
        $draft->revise($actor,$setting,1,['site_name'=>'Draft settings beta']);
        $this->get('/portal')->assertSee('Public link alpha')->assertDontSee('Hidden link beta')->assertSee('Published site alpha')->assertSee('Published metadata alpha')->assertDontSee('Draft settings beta');
        $this->get('/portal/contact')->assertSee('published@example.test');
    }
    public function test_admin_can_publish_via_post_and_history_controls_are_present(): void
    {
        $actor=$this->account(); $page=app(DraftContentService::class)->createPage($actor,'about',$this->content('Release via form alpha'));
        $this->actingAs($actor,'web')->get(route('gef.cms.pages.history',['page'=>$page->getKey()]))->assertOk()->assertSee('Publish latest revision');
        $this->post(route('gef.cms.release',['kind'=>'page','record'=>$page->getKey()]),$this->requestData($page))->assertRedirect(route('gef.cms.pages.history',['page'=>$page->getKey()]));
        $this->assertEquals($page->latestRevision->getKey(),$page->fresh()->published_revision_id);
    }
    public function test_guests_and_regular_members_cannot_publish(): void
    {
        $actor=$this->account(); $page=app(DraftContentService::class)->createPage($actor,'about',$this->content('Restricted revision alpha'));
        $url=route('gef.cms.release',['kind'=>'page','record'=>$page->getKey()]);
        $this->post($url,$this->requestData($page))->assertRedirect(route('login'));
        $this->actingAs($this->account(false),'web')->post($url,$this->requestData($page))->assertForbidden();
        $this->assertNull($page->fresh()->published_revision_id);
    }
    public function test_old_revision_and_stale_publication_pointer_are_rejected(): void
    {
        $actor=$this->account(); $draft=app(DraftContentService::class); $page=$draft->createPage($actor,'about',$this->content('Old revision alpha'));
        $url=route('gef.cms.release',['kind'=>'page','record'=>$page->getKey()]); $old=$this->requestData($page);
        $draft->revisePage($actor,$page,1,$this->content('Latest revision beta'));
        $this->actingAs($actor,'web')->postJson($url,$old)->assertUnprocessable()->assertJsonValidationErrors('release');
        $this->publish($actor,'page',$page);
        $this->postJson($url,$this->requestData($page->fresh()))->assertRedirect();
        $this->postJson($url,array_replace($this->requestData($page->fresh()),['expected_pointer'=>0]))->assertUnprocessable()->assertJsonValidationErrors('release');
    }
    public function test_cross_record_and_unconfirmed_release_are_rejected(): void
    {
        $actor=$this->account(); $draft=app(DraftContentService::class);
        $one=$draft->createPage($actor,'about',$this->content('Page alpha')); $two=$draft->createPage($actor,'help',$this->content('Page beta'));
        $url=route('gef.cms.release',['kind'=>'page','record'=>$one->getKey()]);
        $this->actingAs($actor,'web')->postJson($url,array_replace($this->requestData($one),['confirmed'=>0]))->assertUnprocessable();
        $this->postJson($url,array_replace($this->requestData($one),['revision_id'=>$two->latestRevision->getKey()]))->assertNotFound();
        $this->assertNull($one->fresh()->published_revision_id);
    }
    public function test_future_publications_and_production_release_are_blocked(): void
    {
        $actor=$this->account(); $page=app(DraftContentService::class)->createPage($actor,'about',$this->content('Future release alpha'));
        $page->forceFill(['published_revision_id'=>$page->latestRevision->getKey(),'published_at'=>now()->addDay()])->save();
        $this->get('/portal/about')->assertOk()->assertDontSee('Future release alpha');
        $url=route('gef.cms.release',['kind'=>'page','record'=>$page->getKey()]);
        $this->actingAs($actor,'web'); $env=app()->environment(); app()->instance('env','production');
        try { $this->post($url,$this->requestData($page))->assertNotFound(); $this->get('/portal')->assertNotFound(); }
        finally { app()->instance('env',$env); }
    }
}
