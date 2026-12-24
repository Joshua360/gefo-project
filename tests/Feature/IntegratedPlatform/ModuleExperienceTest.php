<?php

declare(strict_types=1);

namespace Tests\Feature\IntegratedPlatform;

use App\Models\User;
use App\Modules\IntegratedPlatform\Support\ExperienceCatalogue;
use App\Modules\IntegratedPlatform\Support\ModuleRegistry;
use Tests\TestCase;

/** Feature tests for the frontend-only S02/S03/S04 layouts. */
final class ModuleExperienceTest extends TestCase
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

    private function member(): User
    {
        $user = User::factory()->withTwoFactor()->make();
        $user->forceFill([
            'id' => 9998,
            'name' => 'Frontend Demonstration Member',
            'email' => 'member@example.test',
        ]);
        return $user;
    }

    public function test_all_three_module_dashboards_render_with_specific_design_and_navigation(): void
    {
        $this->actingAs($this->member(), 'web');
        foreach (['f01', 'f02', 'f03'] as $code) {
            $this->get('/platform/'.$code)
                ->assertOk()
                ->assertSee('exp-hero', false)
                ->assertSee(ExperienceCatalogue::dashboard($code)['headline'])
                ->assertSee('ILLUSTRATIVE DATA')
                ->assertSee('gef-integrated-platform/experience.css');
        }
    }

    public function test_all_eighteen_sections_use_complete_frontend_templates(): void
    {
        $this->actingAs($this->member(), 'web');
        foreach (['f01', 'f02', 'f03'] as $code) {
            foreach (ModuleRegistry::find($code)['sections'] as $slug => $definition) {
                $this->get('/platform/'.$code.'/'.$slug)
                    ->assertOk()
                    ->assertSee($definition['label'])
                    ->assertSee('gef-experience', false)
                    ->assertSee('DEMONSTRATION DATA')
                    ->assertSee('Connected by design');
            }
        }
    }

    public function test_drilldown_links_show_only_whitelisted_sample_records(): void
    {
        $this->actingAs($this->member(), 'web');
        $this->get('/platform/f01/projects?record=DEMO-P01')
            ->assertOk()->assertSee('DEMO-P01 / PREVIEW DOSSIER')->assertSee('Catchment rehabilitation programme');
        $this->get('/platform/f02/indicators?record=DEMO-I01')
            ->assertOk()->assertSee('DEMO-I01 / PREVIEW DOSSIER');
        $this->get('/platform/f03/repository?record=DEMO-D01')
            ->assertOk()->assertSee('DEMO-D01 / PREVIEW DOSSIER')->assertSee('No underlying file');
        $this->get('/platform/f03/repository?record=DOES-NOT-EXIST')
            ->assertOk()->assertSee('not available');
    }

    public function test_old_routes_remain_registered_and_f07_is_still_protected(): void
    {
        $this->actingAs($this->member(), 'web');
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('gef.portal.home'));
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('gef.members.dashboard'));
        $this->get('/platform/f07')->assertForbidden();
        $this->get('/platform/f07/users')->assertForbidden();
    }

    public function test_preview_route_rejects_post_and_does_not_define_write_endpoints(): void
    {
        $this->actingAs($this->member(), 'web');
        $this->post('/platform/f01/project-entry', [])->assertStatus(405);
        $this->post('/platform/f03/upload', [])->assertStatus(405);
    }
}
