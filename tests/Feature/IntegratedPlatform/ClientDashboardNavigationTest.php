<?php

declare(strict_types=1);

namespace Tests\Feature\IntegratedPlatform;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class ClientDashboardNavigationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'array', 'cache.default' => 'array',
            'gef_demo_auth.cms_admin_emails' => ['admin@example.test']]);
    }

    private function login(bool $admin): void
    {
        $user = User::factory()->withTwoFactor()->make()->forceFill([
            'id' => $admin ? 95211 : 95212,
            'name' => $admin ? 'Preview Admin' : 'Preview Member',
            'email' => $admin ? 'admin@example.test' : 'member@example.test',
        ]);
        $this->actingAs($user, 'web');
    }

    public function test_client_sidebar_omits_technical_codes_and_private_tools(): void
    {
        $this->login(false);
        $this->get('/platform')->assertOk()
            ->assertSee('Project portfolio')
            ->assertSee('Monitoring &amp; evaluation', false)
            ->assertDontSee('F01')
            ->assertDontSee('F02')
            ->assertDontSee('F00 · SCREENS')
            ->assertDontSee('Presentation tour')
            ->assertDontSee('All screens &amp; QA', false)
            ->assertDontSee('/platform/internal-review', false);
        $this->get('/platform/f01')->assertOk()->assertSee('Project portfolio')->assertDontSee('F01');
        $this->get('/platform/f03/repository')->assertOk()->assertDontSee('F03');
    }

    public function test_internal_review_is_unlisted_and_admin_only(): void
    {
        $this->get('/platform/internal-review')->assertRedirect(route('login'));
        $this->login(false);
        foreach (['/platform/internal-review', '/platform/tour', '/platform/readiness', '/platform/f00/architecture', '/platform/f00/deliverables'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->login(true);
        $this->get('/platform/internal-review')->assertOk()->assertSee('Private project');
        $this->get('/platform/tour')->assertOk();
        $this->get('/platform/readiness')->assertOk();
        $this->get('/platform/f00/architecture')->assertOk();
        $this->get('/platform')->assertDontSee('href="'.route('gef.platform.internal').'"', false);
        $this->assertTrue(Route::has('gef.platform.internal'));
    }

    public function test_page_flow_stylesheets_and_existing_routes_remain_registered(): void
    {
        $this->login(true);
        $this->get('/platform')->assertOk()->assertSee('client-page-flow.css');
        $this->assertFileExists(public_path('gef-integrated-platform/client-page-flow.css'));
        $this->assertFileExists(public_path('css/gef-admin/page-flow.css'));
        foreach (['gef.portal.home', 'gef.members.dashboard', 'gef.platform.home', 'gef.platform.tour'] as $name) {
            $this->assertTrue(Route::has($name), $name);
        }
    }
}
