<?php

declare(strict_types=1);

namespace Tests\Feature\IntegratedPlatform;

use App\Models\User;
use App\Modules\IntegratedPlatform\Support\ModuleRegistry;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class FrontendNavigationTest extends TestCase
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
        $user = User::factory()->withTwoFactor()->make();

        $user->forceFill([
            'id' => $admin ? 991 : 992,
            'name' => $admin ? 'Workspace Admin' : 'Workspace Member',
            'email' => $admin ? 'admin@example.test' : 'member@example.test',
        ]);

        return $user;
    }

    public function test_guests_are_redirected_to_existing_login(): void
    {
        $this->get('/platform')->assertRedirect(route('login'));
        $this->get('/platform/f01/projects')->assertRedirect(route('login'));
    }

    public function test_an_authenticated_member_can_navigate_f00_through_f06(): void
    {
        $this->actingAs($this->account(false), 'web');

        $this->get('/platform')
            ->assertOk()
            ->assertSee('One platform.');

        foreach (ModuleRegistry::all() as $key => $module) {
            if (($module['admin_only'] ?? false) === true) {
                continue;
            }

            $path = $key === 'f00'
                ? '/platform'
                : '/platform/'.$key;

            // F00 displays its client-facing name, not its internal title.
            $expectedTitle = $key === 'f00'
                ? $module['short']
                : $module['title'];

            $this->get($path)
                ->assertOk()
                ->assertSee($expectedTitle);
        }
    }

    public function test_every_registered_section_has_a_real_get_page(): void
    {
        $this->actingAs($this->account(true), 'web');

        foreach (ModuleRegistry::all() as $key => $module) {
            foreach ($module['sections'] as $slug => $section) {
                $this->get('/platform/'.$key.'/'.$slug)
                    ->assertOk()
                    ->assertSee($section['label'])
                    ->assertSee('FRONTEND PREVIEW');
            }
        }
    }

    public function test_f07_is_only_visible_to_local_cms_administrators(): void
    {
        $this->actingAs($this->account(false), 'web');

        $this->get('/platform/f07')->assertForbidden();
        $this->get('/platform/f07/users')->assertForbidden();

        $this->get('/platform')->assertDontSee(
            'href="'.route('gef.platform.module', ['module' => 'f07']).'"',
            false
        );

        $this->actingAs($this->account(true), 'web');

        $this->get('/platform/f07')
            ->assertOk()
            ->assertSee('Identity &amp; Administration', false);

        $this->get('/platform/f07/users')->assertOk();
    }

    public function test_invalid_modules_and_sections_return_404(): void
    {
        $this->actingAs($this->account(true), 'web');

        $this->get('/platform/f99')->assertNotFound();
        $this->get('/platform/f01/not-a-real-screen')->assertNotFound();
    }

    public function test_platform_routes_are_read_only(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'gef.platform.')) {
                $this->assertSame(['GET', 'HEAD'], $route->methods());
            }
        }

        $this->actingAs($this->account(true), 'web');

        $this->post('/platform/f01/projects')->assertStatus(405);
    }
}
