<?php

namespace App\Modules\PublicPortal\Console;

use App\Modules\PublicPortal\Http\Middleware\PresentationOnly;
use App\Modules\PublicPortal\Services\PresentationContent;
use App\Shared\Contracts\PortfolioSummary;
use App\Shared\Contracts\PublicDocumentCatalog;
use App\Shared\Contracts\PublicInsightsService;
use App\Shared\Contracts\PublicProjectCatalog;
use App\Shared\Contracts\PublicProjectProgress;
use App\Shared\DemoAuth\Http\Middleware\DemoAuthOnly;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Throwable;

final class CheckPresentationReadiness extends Command
{
    protected $signature = 'gef:demo-check {--require-home : Require the GEF homepage at /}';
    protected $description = 'Read-only local GEF presentation readiness checks (no migrations or account changes)';
    private int $failures = 0;

    private function result(bool $ok, string $label): void
    {
        if ($ok) {
            $this->info('PASS  '.$label);
        } else {
            $this->error('FAIL  '.$label);
            $this->failures++;
        }
    }

    private function check(string $label, callable $callback): void
    {
        try {
            $this->result((bool) $callback(), $label);
        } catch (Throwable) {
            // Never print SQL, environment variables, credentials or account details.
            $this->result(false, $label.' (check raised an error)');
        }
    }

    private function matches(string $method, string $path, string $name, array $requiredMiddleware): bool
    {
        $route = Route::getRoutes()->match(Request::create($path, $method));

        return $route->getName() === $name
            && array_diff($requiredMiddleware, $route->middleware()) === [];
    }

    public function handle(): int
    {
        if (! app()->environment('local')) {
            $this->error('Run this check only with APP_ENV=local.');
            return self::FAILURE;
        }
        $this->failures = 0;
        $this->info('GEF F06 | Local client presentation readiness');
        $this->line('Read-only configuration, route, data and asset checks.');
        $this->check('Application key configured', fn () => filled(config('app.key')));
        $this->check('Web guard uses Laravel session authentication', fn () => config('auth.guards.web.driver') === 'session');
        $this->check('Database-backed sessions enabled', fn () => config('session.driver') === 'database');
        $this->check('Database-backed cache enabled', fn () => config('cache.default') === 'database');
        $this->check('Local HTTP session cookie setting', fn () => config('session.secure') !== true);

        $this->newLine();
        $this->info('Database and presentation accounts');
        $localPg = false;
        try {
            $connection = DB::connection();
            $localPg = $connection->getDriverName() === 'pgsql'
                && in_array($connection->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
                && $connection->getDatabaseName() === 'gef_platform';
        } catch (Throwable) {
            // No database query is attempted for an unrecognised connection.
        }
        $this->result($localPg, 'Connection configured for local PostgreSQL gef_platform');
        if ($localPg) {
            $connected = false;
            try {
                $connected = DB::connection()->selectOne('SELECT current_database() AS name')->name === 'gef_platform';
            } catch (Throwable) {
                // Do not expose the underlying connection error or credentials.
            }
            $this->result($connected, 'Connected to the expected PostgreSQL database');
            if ($connected) {
                $this->check('Required users, sessions, cache and cache_locks tables exist', function (): bool {
                    $schema = DB::connection()->getSchemaBuilder();
                    foreach (['users', 'sessions', 'cache', 'cache_locks'] as $table) {
                        if (! $schema->hasTable($table)) { return false; }
                    }
                    return true;
                });
                $admins = config('gef_demo_auth.cms_admin_emails', []);
                $this->check('At least one registered CMS administrator', fn () => is_array($admins) && $admins !== [] && DB::table('users')->whereIn(DB::raw('lower(btrim(email))'), $admins)->exists());
                $this->check('At least one regular member for access-denial demonstration', fn () => is_array($admins) && DB::table('users')->whereNotIn(DB::raw('lower(btrim(email))'), $admins)->exists());
            }
        }

        $this->newLine();
        $this->info('Public navigation');
        $public = [
            '/portal'=>'home', '/portal/about'=>'about', '/portal/cycles'=>'cycles.index',
            '/portal/cycles/GEF-8'=>'cycles.show', '/portal/projects'=>'projects.index',
            '/portal/projects/DEMO-001'=>'projects.show', '/portal/news'=>'news.index',
            '/portal/news/portfolio-briefing-preview'=>'news.show', '/portal/gallery'=>'gallery',
            '/portal/documents'=>'documents', '/portal/community'=>'community', '/portal/contact'=>'contact',
            '/portal/search'=>'search', '/portal/sitemap'=>'sitemap', '/portal/help'=>'help',
        ];
        foreach ($public as $path => $name) {
            $this->check($path, fn () => $this->matches('GET', $path, 'gef.portal.'.$name, ['web', PresentationOnly::class]));
        }
        if ($this->option('require-home') || Route::has('gef.portal.entry')) {
            $this->check('/ renders the GEF homepage', fn () => $this->matches('GET', '/', 'gef.portal.entry', [PresentationOnly::class]));
        } else {
            $this->warn('NOTE  /portal remains the demo entry. The optional root switch is not enabled.');
        }

        $this->newLine();
        $this->info('Authentication and protected navigation');
        $guard = [DemoAuthOnly::class, 'web'];
        $member = [...$guard, 'auth:web'];
        $cms = [...$member, 'can:gef-demo-cms'];
        $this->check('GET /login', fn () => $this->matches('GET', '/login', 'login', [...$guard, 'guest:web']));
        $this->check('POST /login with throttle', fn () => $this->matches('POST', '/login', 'gef.auth.authenticate', [...$guard, 'guest:web', 'throttle:gef-demo-login']));
        $this->check('POST /logout', fn () => $this->matches('POST', '/logout', 'logout', $member));
        foreach (['/members'=>'dashboard', '/members/profile'=>'profile', '/members/projects'=>'projects', '/members/notifications'=>'notifications'] as $path => $name) {
            $this->check($path, fn () => $this->matches('GET', $path, 'gef.members.'.$name, $member));
        }
        $this->check('/cms-preview', fn () => $this->matches('GET', '/cms-preview', 'gef.cms.preview', $cms));
        foreach (['pages','news','banners','media','menus','publishing','analytics','settings'] as $section) {
            $path = '/cms-preview/'.$section;
            $this->check($path, fn () => $this->matches('GET', $path, 'gef.cms.section', $cms));
        }
        foreach (['home', 'about', 'contact', 'help'] as $slug) {
            $path = '/cms-preview/pages/'.$slug.'/edit';
            $this->check($path, fn () => $this->matches('GET', $path, 'gef.cms.pages.edit', $cms));
        }
        $this->check('CMS preview GET routes are read-only (editorial POST endpoints excluded)', function (): bool {
            foreach (Route::getRoutes() as $route) {
                if (str_starts_with($route->getName() ?? '', 'gef.cms.')
                    && !in_array($route->getName(), ['gef.cms.release', 'gef.cms.pages.review', 'gef.cms.content.review'], true)
                    && array_diff($route->methods(), ['GET', 'HEAD']) !== []) {
                    return false;
                }
            }
            return true;
        });

        $this->check('Local CMS release uses authenticated administrator POST', fn () => $this->matches('POST', '/admin/cms-publication/page/1', 'gef.cms.release', [...$member, 'can:gef-cms-publish', 'throttle:10,1']));
        $this->check('Custom published page route', fn () => $this->matches('GET', '/portal/pages/example', 'gef.portal.pages.show', ['web', PresentationOnly::class]));
        $this->check('CMS content and revision tables exist', function (): bool {
            foreach (['cms_pages','cms_page_revisions','cms_articles','cms_article_revisions','cms_categories','cms_banners','cms_banner_revisions','cms_menus','cms_menu_revisions','cms_settings','cms_setting_revisions','cms_activity_logs'] as $table) {
                if (!\Illuminate\Support\Facades\Schema::hasTable($table)) return false;
            }
            return true;
        });

        $this->newLine();
        $this->info('Demonstration content and local assets');
        $this->check('Synthetic catalogue has three demo projects', function (): bool {
            $projects = app(PublicProjectCatalog::class)->listPublished();
            return count($projects) === 3 && count(array_filter($projects, fn ($p) => str_starts_with($p->gefId, 'DEMO-'))) === 3;
        });
        $this->check('GEF-8 filter and DEMO-001 detail available', fn () => count(app(PublicProjectCatalog::class)->listPublished(cycle: 'GEF-8')) === 2 && app(PublicProjectCatalog::class)->findPublishedByGefId('DEMO-001') !== null);
        $this->check('Portfolio summary agrees with synthetic catalogue', function (): bool {
            $s = app(PortfolioSummary::class)->getSummary();
            return $s->isDemonstration && $s->projectCount === 3 && $s->representedCycleCount === 2
                && $s->gefGrantUsd === '12700000.00' && $s->coFinancingUsd === '30000000.00';
        });
        $this->check('Sample progress, report metadata and insights available', fn () => app(PublicProjectProgress::class)->latestForProject('DEMO-001')?->isDemonstration === true
            && count(app(PublicDocumentCatalog::class)->listPublicDocuments('DEMO-001')) === 1
            && count(app(PublicInsightsService::class)->listPublicInsights('DEMO-001')) === 1);
        $this->check('Three illustrative news articles', fn () => count(app(PresentationContent::class)->articles()) === 3);
        foreach (['gef-portal-preview/portal.css', 'gef-portal-preview/portal.js', 'gef-demo-auth/auth.css', 'gef-demo-auth/workspace.js'] as $asset) {
            $this->check($asset, fn () => is_file(public_path($asset)) && filesize(public_path($asset)) > 0);
        }
        foreach (['landscape','forest','climate','waters','land','community','circular'] as $asset) {
            $path = 'gef-portal-preview/images/'.$asset.'.svg';
            $this->check($path, fn () => is_file(public_path($path)) && filesize(public_path($path)) > 0);
        }
        $this->newLine();
        if ($this->failures > 0) {
            $this->error($this->failures.' check(s) failed. Review the listed items before presenting.');
            return self::FAILURE;
        }
        $this->info('PASS: static/runtime prerequisites are ready. Still run the feature tests and browser rehearsal.');
        return self::SUCCESS;
    }
}
