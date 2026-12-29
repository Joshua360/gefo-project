<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\CmsActivityLog;
use App\Modules\PublicPortal\Services\Cms\{CmsAuditEntry,DraftContentService,LocalPublicationService,SiteConfigurationDraftService};
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

final class CmsAuditReadinessTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $c = DB::connection();
        if (!app()->environment('testing') || config('database.default') !== 'pgsql' || $c->getDriverName() !== 'pgsql'
            || !in_array($c->getConfig('host'), ['127.0.0.1','localhost','::1'], true)
            || $c->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('Tests require local PostgreSQL gef_platform_test. No database reset performed.');
        }
    }

    private function account(bool $admin = true): User
    {
        config(['gef_demo_auth.cms_admin_emails'=>['audit-admin@example.test'],'cache.default'=>'array','session.driver'=>'array']);
        return User::query()->create(['name'=>'Audit test account','email'=>$admin?'audit-admin@example.test':'audit-member@example.test','password'=>Hash::make('Local-test-password!')]);
    }

    private function page(User $actor)
    {
        return app(DraftContentService::class)->createPage($actor,'audit-page',['title'=>'Audit page alpha','body'=>'Private draft text','body_format'=>'plain']);
    }

    private function inLocalPanel(callable $check): void
    {
        // Migrations have already completed in testing. The actual panel middleware
        // deliberately allows local only. Simulate that environment for HTTP checks.
        $previous = app()->environment();
        app()->instance('env','local');
        try { $check(); } finally { app()->instance('env',$previous); }
    }

    public function test_audit_policy_allows_only_admin_reads_and_denies_mutations(): void
    {
        $admin = $this->account(); $member = $this->account(false);
        $this->page($admin); $log = CmsActivityLog::query()->firstOrFail();
        $gate = Gate::forUser($admin);
        $this->assertTrue($gate->allows('viewAny',CmsActivityLog::class));
        $this->assertTrue($gate->allows('view',$log));
        $this->assertTrue($gate->denies('create',CmsActivityLog::class));
        foreach (['update','delete','forceDelete','restore','replicate'] as $ability) $this->assertTrue($gate->denies($ability,$log));
        foreach (['deleteAny','forceDeleteAny','restoreAny','reorder'] as $ability) $this->assertTrue($gate->denies($ability,CmsActivityLog::class));
        $this->assertTrue(Gate::forUser($member)->denies('viewAny',CmsActivityLog::class));
        $this->assertTrue(Gate::forUser($member)->denies('view',$log));
    }

    public function test_audit_records_exact_revisions_and_publication_transitions(): void
    {
        // This test checks historical publication audit transitions, not approval enforcement.
        // Developers may have enabled either review gate in their local .env.
        config([
            'gef_cms.require_editorial_approval' => false,
            'gef_cms.require_page_review_approval' => false,
        ]);
        $actor = $this->account(); $page = $this->page($actor);
        $first = $page->latestRevision->getKey();
        $service = app(LocalPublicationService::class);
        $service->release($actor,'page',$page->getKey(),$first,0);
        $second = app(DraftContentService::class)->revisePage($actor,$page,1,['title'=>'Audit page beta','body'=>'Private revision two','body_format'=>'plain']);
        $service->release($actor,'page',$page->getKey(),$second->getKey(),$first);
        $service->release($actor,'page',$page->getKey(),$second->getKey(),$second->getKey(),true);
        $logs = CmsAuditEntry::withReferences(CmsActivityLog::query())->orderBy('id')->get();
        $this->assertSame(['draft.created','page.demo.published','draft.revised','page.demo.published','page.demo.withdrawn'],$logs->pluck('action')->all());
        $this->assertSame('None -> #'.$first,CmsAuditEntry::pointerChange($logs[1]));
        $this->assertSame('#'.$first.' -> #'.$second->getKey(),CmsAuditEntry::pointerChange($logs[3]));
        $this->assertSame('#'.$second->getKey().' -> None',CmsAuditEntry::pointerChange($logs[4]));
        $this->assertSame(route('gef.cms.pages.history',['page'=>$page->getKey(),'revision'=>1]),CmsAuditEntry::historyUrl($logs[0]));
        $this->assertSame(route('gef.cms.pages.history',['page'=>$page->getKey(),'revision'=>2]),CmsAuditEntry::historyUrl($logs[4]));
        $this->assertNull($page->fresh()->published_revision_id);
        $this->assertSame(2,$page->revisions()->count());
    }

    public function test_configuration_and_category_audits_resolve_to_correct_target(): void
    {
        $actor = $this->account();
        $category = app(DraftContentService::class)->createCategory($actor,'audit-news','Audit news');
        $menu = app(SiteConfigurationDraftService::class)->createMenu($actor,'header',['items'=>[['label'=>'About','target'=>'about','enabled'=>true,'new_tab'=>false]]]);
        $setting = app(SiteConfigurationDraftService::class)->createSettings($actor,['site_name'=>'Audit site']);
        $logs = CmsAuditEntry::withReferences(CmsActivityLog::query())->orderBy('id')->get();
        $this->assertSame('News category #'.$category->getKey(),CmsAuditEntry::label($logs[0]));
        $this->assertNull(CmsAuditEntry::historyUrl($logs[0]));
        $this->assertSame(route('gef.cms.menus.history',['menu'=>$menu->getKey(),'revision'=>1]),CmsAuditEntry::historyUrl($logs[1]));
        $this->assertSame(route('gef.cms.settings.history',['setting'=>$setting->getKey(),'revision'=>1]),CmsAuditEntry::historyUrl($logs[2]));
        $this->assertNull(CmsAuditEntry::column('unknown'));
    }

    public function test_admin_can_open_read_only_audit_table(): void
    {
        $actor = $this->account(); $this->page($actor);
        $this->inLocalPanel(function () use ($actor): void {
            $response = $this->actingAs($actor,'web')->get('/admin/cms-activity');
            $response->assertOk()->assertSee('Editorial audit')->assertSee('Draft created (page/article)')->assertSee($actor->email)
                ->assertDontSee('Private draft text')->assertHeader('X-Robots-Tag','noindex, nofollow');
            $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        });
        $this->assertFalse(Route::has('filament.admin.resources.cms-activity.create'));
        $this->assertFalse(Route::has('filament.admin.resources.cms-activity.edit'));
    }

    public function test_guests_and_regular_members_cannot_open_audit(): void
    {
        $actor = $this->account(); $this->page($actor); $member = $this->account(false);
        $this->inLocalPanel(function () use ($member): void {
            $this->get('/admin/cms-activity')->assertRedirect(url('/login'));
            $this->actingAs($member,'web')->get('/admin/cms-activity')->assertForbidden();
        });
    }

    public function test_postgresql_rejects_mutation_of_existing_audit_records(): void
    {
        $actor = $this->account(); $this->page($actor);
        $log = CmsActivityLog::query()->firstOrFail();
        foreach ([fn () => DB::table('cms_activity_logs')->where('id',$log->getKey())->update(['action'=>'changed']), fn () => DB::table('cms_activity_logs')->where('id',$log->getKey())->delete()] as $attempt) {
            try { DB::transaction($attempt); $this->fail('Audit mutation unexpectedly succeeded.'); }
            catch (QueryException $error) { $this->assertSame('55000',(string)($error->errorInfo[0] ?? $error->getCode())); }
        }
        $this->assertDatabaseHas('cms_activity_logs',['id'=>$log->getKey(),'action'=>'draft.created']);
    }

    public function test_readiness_command_reports_routes_policies_and_history_constraints(): void
    {
        $admin = $this->account(); $this->account(false); $this->page($admin);
        $before = CmsActivityLog::query()->count();
        $this->artisan('gef:cms-check')->expectsOutput('PASS  gef.cms.pages.history registered and protected')
            ->expectsOutput('PASS  Audit append-only trigger enabled')->assertExitCode(0);
        $this->assertSame($before,CmsActivityLog::query()->count());
    }
}
