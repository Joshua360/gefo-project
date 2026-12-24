<?php

declare(strict_types=1);

namespace Tests\Feature\IntegratedPlatform;

use App\Models\User;
use App\Modules\IntegratedPlatform\Support\ModuleRegistry;
use App\Modules\IntegratedPlatform\Support\PresentationJourneys;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Frontend-only S09/S10 acceptance; does not write to PostgreSQL or call external services. */
final class PlatformPresentationAcceptanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'session.driver' => 'array',
            'cache.default' => 'array',
            'gef_demo_auth.cms_admin_emails' => ['admin@example.test'],
        ]);
    }

    private function account(bool $admin): User
    {
        return User::factory()->withTwoFactor()->make()->forceFill([
            'id' => $admin ? 94001 : 94002,
            'name' => $admin ? 'Preview Admin' : 'Preview Member',
            'email' => $admin ? 'admin@example.test' : 'member@example.test',
        ]);
    }

    public function test_guests_cannot_access_the_new_review_screens(): void
    {
        $this->get('/platform/tour')->assertRedirect(route('login'));
        $this->get('/platform/readiness')->assertRedirect(route('login'));
        $this->get('/platform/internal-review')->assertRedirect(route('login'));
    }

    public function test_all_eight_module_dashboards_and_registered_sections_render_for_admin(): void
    {
        $this->actingAs($this->account(true), 'web');
        $this->get('/platform')->assertOk()->assertSee('One platform.');
        foreach (ModuleRegistry::all() as $code => $module) {
            $this->get($code === 'f00' ? '/platform' : '/platform/'.$code)->assertOk();
            foreach (array_keys($module['sections']) as $slug) {
                $this->get('/platform/'.$code.'/'.$slug)
                    ->assertOk()
                    ->assertSee('FRONTEND PREVIEW');
            }
        }
    }

    public function test_tour_shows_real_existing_destinations_and_no_production_claims(): void
    {
        $this->actingAs($this->account(true), 'web');
        $this->get('/platform/tour')->assertOk()
            ->assertSee('GUIDED PRESENTATION')
            ->assertSee('/platform/f01/projects', false)
            ->assertSee('/platform/f02/progress', false)
            ->assertSee('/platform/f03/repository', false)
            ->assertSee('/platform/f04/approvals', false)
            ->assertSee('/platform/f05/portfolio', false)
            ->assertSee('/platform/f06/media', false)
            ->assertSee('/platform/f07/users', false)
            ->assertSee('not')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertCount(5, PresentationJourneys::all(true));
    }

    public function test_regular_member_sees_functional_modules_but_not_internal_review_or_identity(): void
    {
        $this->actingAs($this->account(false), 'web');
        foreach (['/platform/internal-review', '/platform/tour', '/platform/readiness', '/platform/f00/architecture'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get('/platform')->assertOk()
            ->assertDontSee('Presentation tour')
            ->assertDontSee('All screens &amp; QA', false)
            ->assertDontSee('href="'.route('gef.platform.module', ['module' => 'f07']).'"', false);
        $this->get('/platform/f07')->assertForbidden();
        $this->assertCount(4, PresentationJourneys::all(false));
    }

    public function test_readiness_directory_lists_all_registered_screens_and_assets(): void
    {
        $this->actingAs($this->account(true), 'web');
        $this->get('/platform/readiness')->assertOk()
            ->assertSee('SYSTEM-WIDE SCREEN DIRECTORY')
            ->assertSee('Browser verification checklist')
            ->assertSee('data-s09-inventory-search', false)
            ->assertSee('data-s09-check', false)
            ->assertSee('gef-integrated-platform/s09-s10.css')
            ->assertSee('0 / 8 reviewed');

        $this->assertTrue(Route::has('gef.platform.tour'));
        $this->assertTrue(Route::has('gef.platform.readiness'));
        $this->assertTrue(Route::has('gef.portal.home'));
        $this->assertTrue(Route::has('gef.members.dashboard'));
    }

    public function test_new_routes_remain_get_only_and_prior_workflows_untouched(): void
    {
        foreach (['gef.platform.internal', 'gef.platform.tour', 'gef.platform.readiness'] as $name) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertSame(['GET', 'HEAD'], $route->methods());
        }
        $this->actingAs($this->account(true), 'web');
        $this->post('/platform/tour', [])->assertStatus(405);
        $this->post('/platform/readiness', [])->assertStatus(405);
        $this->post('/platform/internal-review', [])->assertStatus(405);
        $this->get('/platform/f06')->assertOk();
        $this->get('/platform/f01/projects')->assertOk();
    }
}
