<?php

namespace App\Modules\PublicPortal\Console;

use App\Models\User;
use App\Modules\PublicPortal\Models\Cms\{CmsActivityLog,CmsCategory};
use App\Modules\PublicPortal\Services\Cms\LocalPublicationService;
use App\Shared\DemoAuth\Http\Middleware\{AuthenticateGefAdmin,DemoAuthOnly};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Throwable;

/** Diagnostic only: never runs migrations, changes accounts or publishes content. */
final class CheckCmsReadiness extends Command
{
    protected $signature = 'gef:cms-check';
    protected $description = 'Verify local F06 CMS registration, access policies and PostgreSQL history safeguards';
    private int $failures = 0;

    private function check(string $label, callable $callback): bool
    {
        try { $ok = (bool) $callback(); } catch (Throwable) { $ok = false; }
        if ($ok) $this->info('PASS  '.$label);
        else { $this->error('FAIL  '.$label); $this->failures++; }
        return $ok;
    }

    private function hasRoute(string $name, string $method, string $uri, array $middleware): bool
    {
        $route = Route::getRoutes()->getByName($name);
        return $route !== null && $route->uri() === $uri && in_array($method, $route->methods(), true)
            && array_diff($middleware, $route->gatherMiddleware()) === [];
    }

    private function hasConstraint(string $table, string $name, string $type): bool
    {
        return (int) DB::selectOne('SELECT count(*) AS n FROM pg_constraint WHERE conrelid = to_regclass(?) AND conname = ? AND contype = ? AND convalidated', [$table,$name,$type])->n === 1;
    }

    private function hasHistoryTrigger(string $table): bool
    {
        return (int) DB::selectOne("SELECT count(*) AS n FROM pg_trigger t JOIN pg_proc p ON p.oid = t.tgfoid WHERE t.tgrelid = to_regclass(?) AND t.tgname = 'gef_f06_append_only' AND NOT t.tgisinternal AND t.tgenabled IN ('O','A') AND t.tgtype::integer = 27 AND p.proname = 'gef_f06_cms_reject_history_mutation'", [$table])->n === 1;
    }

    public function handle(): int
    {
        $this->failures = 0;
        if (!app()->environment(['local','testing'])) { $this->error('Local/testing CMS only.'); return self::FAILURE; }
        $this->info('GEF F06 | CMS readiness (read-only)');
        $expected = app()->environment('testing') ? 'gef_platform_test' : 'gef_platform';
        $connected = $this->check('Connected to expected local PostgreSQL '.$expected, function () use ($expected): bool {
            $connection = DB::connection();
            return config('database.default') === 'pgsql' && $connection->getDriverName() === 'pgsql'
                && in_array($connection->getConfig('host'), ['127.0.0.1','localhost','::1'], true)
                && $connection->selectOne('SELECT current_database() AS name')->name === $expected;
        });
        if (!$connected) { $this->error('Database checks stopped; verify your local .env configuration.'); return self::FAILURE; }

        $this->newLine(); $this->line('Administration and history routes');
        $this->check('Admin dashboard protected', fn (): bool => $this->hasRoute('filament.admin.pages.dashboard','GET','admin',[AuthenticateGefAdmin::class]));
        foreach (['pages','articles','news-categories','banners','menus','settings','cms-activity'] as $slug) {
            $this->check('/admin/'.$slug.' registered and protected', fn (): bool => $this->hasRoute('filament.admin.resources.'.$slug.'.index','GET','admin/'.$slug,[AuthenticateGefAdmin::class]));
        }
        foreach (LocalPublicationService::HISTORY as $kind => $name) {
            $this->check($name.' registered and protected', fn (): bool => $this->hasRoute($name,'GET','admin/cms-'.$kind.'-history/{'.$kind.'}/{revision?}',[DemoAuthOnly::class,'web','auth:web','can:gef-demo-cms']));
        }
        $this->check('Publication endpoint is a protected POST (no GET release)', function (): bool {
            $route = Route::getRoutes()->getByName('gef.cms.release');
            return $this->hasRoute('gef.cms.release','POST','admin/cms-publication/{kind}/{record}',[DemoAuthOnly::class,'web','auth:web','can:gef-cms-publish','throttle:10,1']) && $route->methods() === ['POST'];
        });
        $this->check('Page review endpoint is protected and rate-limited', fn (): bool => $this->hasRoute('gef.cms.pages.review','POST','admin/cms-page-review/{page}',[DemoAuthOnly::class,'web','auth:web','can:gef-demo-cms','throttle:15,1']));
        $this->check('Shared content review endpoint is protected and rate-limited', fn (): bool => $this->hasRoute('gef.cms.content.review','POST','admin/cms-content-review/{kind}/{record}',[DemoAuthOnly::class,'web','auth:web','can:gef-demo-cms','throttle:15,1']));
        $this->check('Audit route has no create or edit endpoints', fn (): bool => !Route::has('filament.admin.resources.cms-activity.create') && !Route::has('filament.admin.resources.cms-activity.edit'));

        $this->newLine(); $this->line('Database schema and history protection');
        $schema = DB::connection()->getSchemaBuilder();
        foreach (LocalPublicationService::TYPES as $kind => $model) {
            $table = 'cms_'.$kind.'s'; $history = 'cms_'.$kind.'_revisions';
            $this->check($table.' and revision table present', fn (): bool => $schema->hasColumns($table,['id','published_revision_id','published_at']) && $schema->hasColumns($history,['id',$kind.'_id','revision_number']));
            $this->check($kind.' publication ownership and timestamp constraints', fn (): bool => $this->hasConstraint($table,'cms_'.$kind.'_published_revision_fk','f') && $this->hasConstraint($table,'cms_'.$kind.'_publication_pair','c'));
            $this->check($history.' append-only trigger enabled', fn (): bool => $this->hasHistoryTrigger($history));
        }
        $this->check('Rich content and visual block columns present', fn (): bool => $schema->hasColumns('cms_page_revisions',['body_format','content_blocks']) && $schema->hasColumn('cms_article_revisions','body_format'));
        $this->check('Audit target constraint and reference columns present', fn (): bool => $schema->hasColumns('cms_activity_logs',['id','actor_id','action','created_at','page_revision_id','article_revision_id','category_id','banner_revision_id','menu_revision_id','setting_revision_id']) && $this->hasConstraint('cms_activity_logs','cms_activity_one_target','c'));
        $this->check('Audit append-only trigger enabled', fn (): bool => $this->hasHistoryTrigger('cms_activity_logs'));
        foreach (['cms_page_review_events', 'cms_content_review_events', 'cms_media_metadata_revisions',
            'cms_media_lifecycle_events', 'cms_staff_access_events'] as $history) {
            $this->check($history.' append-only history is protected',
                fn (): bool => $schema->hasTable($history) && $this->hasHistoryTrigger($history));
        }


        $this->newLine(); $this->line('Local permission checks (no accounts modified)');
        $admin = $member = null;
        $this->check('CMS administrator and regular member exist', function () use (&$admin,&$member): bool {
            $allowlist = config('gef_demo_auth.cms_admin_emails', []);
            if (!is_array($allowlist) || !$allowlist) return false;
            $admin = User::query()->whereIn(DB::raw('lower(btrim(email))'),$allowlist)->first();
            $member = User::query()->whereNotIn(DB::raw('lower(btrim(email))'),$allowlist)->first();
            return $admin !== null && $member !== null;
        });
        if ($admin && $member) {
            foreach (array_merge(LocalPublicationService::TYPES,['category'=>CmsCategory::class,'audit'=>CmsActivityLog::class]) as $kind => $model) {
                $this->check($kind.' policy: admin may view; member denied; deletion denied', fn (): bool => Gate::getPolicyFor($model) !== null && Gate::forUser($admin)->allows('viewAny',$model) && Gate::forUser($member)->denies('viewAny',$model) && Gate::forUser($admin)->denies('deleteAny',$model));
            }
            $this->check('Audit policy rejects creation and modification even for admin', fn (): bool => Gate::forUser($admin)->denies('create',CmsActivityLog::class) && Gate::forUser($admin)->denies('update',new CmsActivityLog));
        }
        $this->newLine();
        if ($this->failures) { $this->error($this->failures.' CMS readiness check(s) failed. Resolve before continuing.'); return self::FAILURE; }
        $this->info('PASS: CMS prerequisites are ready. Run integration tests and browser checks; this is not production certification.');
        return self::SUCCESS;
    }
}
