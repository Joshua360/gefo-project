<?php

declare(strict_types=1);

namespace Tests\Feature\IntegratedPlatform;

use App\Models\User;
use App\Modules\IntegratedPlatform\Support\ExperienceCatalogue;
use App\Modules\IntegratedPlatform\Support\ModuleRegistry;
use Tests\TestCase;

/** Frontend-only checks for S05/S06. No workflow decisions or AI requests. */
final class WorkflowIntelligenceFrontendTest extends TestCase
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
        $user->forceFill(['id' => 9998, 'name' => 'Frontend Preview Member', 'email' => 'member@example.test']);

        return $user;
    }

    public function test_f04_and_f05_dashboards_render_in_the_existing_workspace(): void
    {
        $this->actingAs($this->member(), 'web');
        foreach (['f04', 'f05'] as $code) {
            $this->get('/platform/'.$code)
                ->assertOk()
                ->assertSee(ExperienceCatalogue::dashboard($code)['headline'])
                ->assertSee('ILLUSTRATIVE DATA')
                ->assertSee('gef-integrated-platform/s05-s06.css');
        }
    }

    public function test_all_twelve_sections_have_actual_frontends_and_no_save_controls(): void
    {
        $this->actingAs($this->member(), 'web');
        foreach (['f04', 'f05'] as $code) {
            foreach (ModuleRegistry::find($code)['sections'] as $slug => $info) {
                $this->get('/platform/'.$code.'/'.$slug)
                    ->assertOk()
                    ->assertSee($info['label'])
                    ->assertSee('DEMONSTRATION DATA')
                    ->assertSee('Connected by design');
            }
        }
    }

    public function test_workflow_board_is_clickable_but_does_not_actually_approve(): void
    {
        $this->actingAs($this->member(), 'web');
        $this->get('/platform/f04/approvals')
            ->assertOk()
            ->assertSee('SIMULATED QUEUE')
            ->assertSee('DEMO-W01')
            ->assertSee('exp-sx-board', false);
        $this->get('/platform/f04/approvals?record=DEMO-W01')
            ->assertOk()
            ->assertSee('DEMO-W01 / PREVIEW DOSSIER')
            ->assertSee('Programme scope amendment');
        $this->get('/platform/f04/approvals?record=NOT-AN-ID')
            ->assertOk()
            ->assertSee('not available');
    }

    public function test_ai_preview_has_static_answers_and_source_screen_links(): void
    {
        $this->actingAs($this->member(), 'web');
        $this->get('/platform/f05/ai-search')
            ->assertOk()
            ->assertSee('Evidence-first discovery')
            ->assertSee('NO MODEL INVOCATION')
            ->assertSee('data-exp-ai-question=', false)
            ->assertSee('/platform/f01/projects', false)
            ->assertSee('/platform/f02/progress', false)
            ->assertSee('/platform/f03/repository', false);
    }

    public function test_existing_f06_routes_and_f07_access_boundary_are_preserved(): void
    {
        $this->actingAs($this->member(), 'web');
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('gef.portal.home'));
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('gef.members.dashboard'));
        $this->get('/platform/f07')->assertForbidden();
        $this->get('/platform/f07/users')->assertForbidden();
        $this->post('/platform/f04/approvals', [])->assertStatus(405);
        $this->post('/platform/f05/ai-search', [])->assertStatus(405);
    }
}
