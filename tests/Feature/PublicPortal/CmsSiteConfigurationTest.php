<?php
namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Filament\Resources\CmsMenus\Pages\CreateCmsMenu;
use App\Modules\PublicPortal\Filament\Resources\CmsSettings\Pages\EditCmsSetting;
use App\Modules\PublicPortal\Models\Cms\CmsMenu;
use App\Modules\PublicPortal\Models\Cms\CmsSetting;
use App\Modules\PublicPortal\Services\Cms\SiteConfigurationDraftService;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

final class CmsSiteConfigurationTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $connection=DB::connection();
        if (!app()->environment('testing') || $connection->getDriverName()!=='pgsql'
            || !in_array($connection->getConfig('host'),['127.0.0.1','localhost','::1'],true)
            || $connection->selectOne('SELECT current_database() AS name')->name!=='gef_platform_test') {
            throw new RuntimeException('CMS tests require local PostgreSQL gef_platform_test; no migration was run.');
        }
    }
    private function account(bool $admin=true): User
    {
        config(['gef_demo_auth.cms_admin_emails'=>['config-admin@example.test']]);
        return User::factory()->withTwoFactor()->create(['name'=>'Configuration tester','email'=>$admin?'config-admin@example.test':'config-member@example.test','password'=>Hash::make('Local-test-password!')]);
    }
    private function menu(): array
    {
        return ['items'=>[
            ['label'=>'About GEF','target'=>'about','external_url'=>null,'enabled'=>true,'new_tab'=>false],
            ['label'=>'Projects','target'=>'projects','external_url'=>null,'enabled'=>false,'new_tab'=>false],
            ['label'=>'External resource','target'=>'external','external_url'=>'https://example.test/resource','enabled'=>true,'new_tab'=>true],
        ]];
    }
    private function settings(): array
    {
        return ['site_name'=>'GEF Kenya Test','contact_email'=>'contact@example.test','footer_text'=>'Private test footer','seo_title'=>'GEF Kenya','seo_description'=>'Sample description','social_linkedin'=>'https://example.test/linkedin'];
    }
    public function test_menu_order_and_draft_isolation(): void
    {
        $actor=$this->account(); $service=app(SiteConfigurationDraftService::class);
        $menu=$service->createMenu($actor,'header',$this->menu()); $first=$menu->latestRevision;
        $this->assertNull($menu->published_revision_id);
        $this->assertSame(['About GEF','Projects','External resource'],array_column($first->content['items'],'label'));
        $menu->forceFill(['published_revision_id'=>$first->getKey(),'published_at'=>now()->subMinute()])->save();
        $service->revise($actor,$menu,1,['items'=>array_reverse($this->menu()['items'])]);
        $this->assertSame(['External resource','Projects','About GEF'],array_column($menu->fresh()->latestRevision->content['items'],'label'));
        $this->assertSame(['About GEF','Projects','External resource'],array_column($first->fresh()->content['items'],'label'));
        $this->assertSame($first->getKey(),$menu->fresh()->publishedRevision->getKey());
        $this->assertDatabaseHas('cms_activity_logs',['menu_revision_id'=>$first->getKey(),'action'=>'menu.draft.created']);
    }
    public function test_duplicate_menu_location_is_rejected(): void
    {
        $actor=$this->account(); $service=app(SiteConfigurationDraftService::class);
        $service->createMenu($actor,'header',$this->menu());
        $this->expectException(ValidationException::class); $service->createMenu($actor,'header',$this->menu());
    }
    public function test_settings_are_revisioned_and_audited(): void
    {
        $actor=$this->account(); $service=app(SiteConfigurationDraftService::class);
        $setting=$service->createSettings($actor,$this->settings()); $first=$setting->latestRevision;
        $next=$service->revise($actor,$setting,1,array_replace($this->settings(),['site_name'=>'Updated GEF Kenya']));
        $this->assertSame('GEF Kenya Test',$first->fresh()->content['site_name']);
        $this->assertSame('Updated GEF Kenya',$next->content['site_name']);
        $this->assertNull($setting->fresh()->published_revision_id);
        $this->assertDatabaseHas('cms_activity_logs',['setting_revision_id'=>$next->getKey(),'action'=>'setting.draft.revised']);
    }
    public function test_only_one_site_settings_identity_is_allowed(): void
    {
        $actor=$this->account(); $service=app(SiteConfigurationDraftService::class);
        $service->createSettings($actor,$this->settings());
        $this->expectException(ValidationException::class); $service->createSettings($actor,$this->settings());
    }
    public function test_stale_edits_are_rejected(): void
    {
        $actor=$this->account(); $service=app(SiteConfigurationDraftService::class);
        $menu=$service->createMenu($actor,'footer',$this->menu());
        $service->revise($actor,$menu,1,['items'=>[]]);
        $this->expectException(ValidationException::class); $service->revise($actor,$menu,1,$this->menu());
    }
    public function test_unsafe_external_and_social_urls_are_rejected(): void
    {
        $actor=$this->account(); $service=app(SiteConfigurationDraftService::class);
        foreach (['javascript:alert(1)','http://example.test','//example.test','https://user:pass@example.test'] as $bad) {
            $menu=$this->menu(); $menu['items'][2]['external_url']=$bad;
            try { $service->createMenu($actor,'header',$menu); $this->fail('Unsafe menu URL accepted'); }
            catch (ValidationException $e) { $this->assertArrayHasKey('items',$e->errors()); }
        }
        try { $service->createSettings($actor,array_replace($this->settings(),['social_x'=>'data:text/html,test'])); $this->fail('Unsafe social URL accepted'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('social_x',$e->errors()); }
        $this->assertDatabaseCount('cms_menus',0); $this->assertDatabaseCount('cms_settings',0);
    }
    public function test_member_cannot_create_settings(): void
    {
        $this->expectException(AuthorizationException::class); app(SiteConfigurationDraftService::class)->createSettings($this->account(false),$this->settings());
    }
    public function test_history_is_private_and_escaped(): void
    {
        $actor=$this->account(); $service=app(SiteConfigurationDraftService::class);
        $menu=$service->createMenu($actor,'header',$this->menu());
        $setting=$service->createSettings($actor,array_replace($this->settings(),['footer_text'=>'<script>private</script>']));
        $menuUrl=route('gef.cms.menus.history',['menu'=>$menu->getKey()]);
        $settingUrl=route('gef.cms.settings.history',['setting'=>$setting->getKey()]);
        $this->get($menuUrl)->assertRedirect(route('login'));
        $this->actingAs($this->account(false),'web')->get($settingUrl)->assertForbidden();
        $this->actingAs($actor,'web')->get($menuUrl)->assertOk()->assertSee('About GEF')->assertHeader('X-Robots-Tag','noindex, nofollow');
        $this->get($settingUrl)->assertOk()->assertSee('&lt;script&gt;private&lt;/script&gt;',false)->assertDontSee('<script>private</script>',false);
        $this->get(route('gef.cms.menus.history',['menu'=>$menu->getKey(),'revision'=>99]))->assertNotFound();
    }
    public function test_menu_revision_is_immutable(): void
    {
        $menu=app(SiteConfigurationDraftService::class)->createMenu($this->account(),'header',$this->menu());
        $this->expectException(QueryException::class); DB::table('cms_menu_revisions')->where('id',$menu->latestRevision->getKey())->update(['content'=>'{"items":[]}']);
    }
    public function test_publication_cannot_point_to_another_menu(): void
    {
        $actor=$this->account(); $service=app(SiteConfigurationDraftService::class);
        $header=$service->createMenu($actor,'header',$this->menu()); $footer=$service->createMenu($actor,'footer',$this->menu());
        $this->expectException(QueryException::class); $header->forceFill(['published_revision_id'=>$footer->latestRevision->getKey(),'published_at'=>now()])->save();
    }
    public function test_filament_creates_menu_and_edits_settings(): void
    {
        $actor=$this->account(); $setting=app(SiteConfigurationDraftService::class)->createSettings($actor,$this->settings());
        $this->actingAs($actor,'web'); Filament::setCurrentPanel('admin');
        Livewire::test(CreateCmsMenu::class)->fillForm(array_merge(['location'=>'header'],$this->menu()))->call('create')->assertHasNoFormErrors();
        $this->assertSame('About GEF',CmsMenu::query()->where('location','header')->firstOrFail()->latestRevision->content['items'][0]['label']);
        Livewire::test(EditCmsSetting::class,['record'=>$setting->getRouteKey()])->fillForm(['site_name'=>'Revised GEF Kenya'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Revised GEF Kenya',CmsSetting::query()->firstOrFail()->latestRevision->content['site_name']);
    }
}
