<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Services\Cms\DraftContentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

final class AdminDashboardPresentationTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        $connection = DB::connection();
        if (! app()->environment('testing') || config('database.default') !== 'pgsql' || $connection->getDriverName() !== 'pgsql'
            || ! in_array($connection->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
            || $connection->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('Tests require local PostgreSQL gef_platform_test. No database reset performed.');
        }
    }

    public function test_admin_dashboard_shows_editorial_overview_without_draft_body(): void
    {
        config(['gef_demo_auth.cms_admin_emails' => ['dashboard-admin@example.test'], 'cache.default' => 'array', 'session.driver' => 'array']);
        $admin = User::factory()->withTwoFactor()->create(['name' => 'Dashboard admin', 'email' => 'dashboard-admin@example.test', 'password' => Hash::make('Local-test-password!')]);
        app(DraftContentService::class)->createPage($admin, 'dashboard-test', ['title' => 'Dashboard test page', 'body' => 'Private body should not appear here.', 'body_format' => 'plain']);

        $previous = app()->environment();
        app()->instance('env', 'local');
        try {
            $this->actingAs($admin, 'web')->get('/admin')->assertOk()
                ->assertSee('Content administration')->assertSee('Content overview')
                ->assertSee('Recent activity')->assertSee('0 currently published')
                ->assertSee('dashboard.css')->assertDontSee('Private body should not appear here.');
        } finally {
            app()->instance('env', $previous);
        }
    }
}
