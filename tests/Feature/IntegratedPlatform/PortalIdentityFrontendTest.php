<?php

declare(strict_types=1);

namespace Tests\Feature\IntegratedPlatform;

use App\Models\User;
use App\Modules\IntegratedPlatform\Support\Experience\IdentityPreview;
use App\Modules\IntegratedPlatform\Support\Experience\PortalGatewayPreview;
use App\Modules\IntegratedPlatform\Support\ModuleRegistry;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Frontend and authorization checks only; no database writes or live F07 roles. */
final class PortalIdentityFrontendTest extends TestCase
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

    private function account(string $email): User
    {
        $user = User::factory()->withTwoFactor()->make();
        $user->forceFill(['id' => $email === 'admin@example.test' ? 97001 : 97002, 'name' => 'Sample Signed-In Account', 'email' => $email]);
        return $user;
    }

    public function test_member_sees_existing_public_f06_destinations_without_cms_admin_links(): void
    {
        $this->actingAs($this->account('member@example.test'), 'web');
        $this->get('/platform/f06')->assertOk()
            ->assertSee('From editorial work to public experience.')
            ->assertSee('/portal', false)
            ->assertDontSee('Open existing Filament CMS');
        $this->get('/platform/f06/pages')->assertOk()
            ->assertSee('Public website')
            ->assertSee('/portal/about', false)
            ->assertSee('Administrator access required')
            ->assertDontSee('/admin/pages', false);
        $this->get('/platform/f06/media')->assertOk()
            ->assertSee('/portal/gallery', false)
            ->assertDontSee('/admin/media', false);
    }

    public function test_every_f06_and_f07_section_renders_for_current_demo_admin(): void
    {
        $this->actingAs($this->account('admin@example.test'), 'web');
        foreach (['f06', 'f07'] as $code) {
            $this->get('/platform/'.$code)->assertOk()
                ->assertSee('INTEGRATED FRONTEND')
                ->assertSee('gef-integrated-platform/s07-s08.css');
            foreach (ModuleRegistry::find($code)['sections'] as $slug => $info) {
                $this->get('/platform/'.$code.'/'.$slug)
                    ->assertOk()->assertSee($info['label'])
                    ->assertSee('gef-integrated-platform/s07-s08.css');
            }
        }
    }

    public function test_f06_links_reuse_existing_routes_and_not_a_second_cms(): void
    {
        $this->actingAs($this->account('admin@example.test'), 'web');
        $this->get('/platform/f06/pages')->assertOk()->assertSee('/admin/pages', false);
        $this->get('/platform/f06/news')->assertOk()->assertSee('/admin/articles', false);
        $this->get('/platform/f06/banners')->assertOk()->assertSee('/admin/banners', false);
        $this->get('/platform/f06/media')->assertOk()->assertSee('/admin/media', false);
        $this->get('/platform/f06/publishing')->assertOk()->assertSee('/admin/cms-activity', false);
        $this->get('/platform/f06/settings')->assertOk()->assertSee('/admin/settings', false);
        foreach (['gef.portal.home', 'gef.members.dashboard', 'gef.cms.preview'] as $name) {
            $this->assertTrue(Route::has($name));
        }
        $this->assertSame(array_keys(ModuleRegistry::find('f06')['sections']), array_keys(PortalGatewayPreview::screens()));
    }

    public function test_f07_remains_admin_only_and_never_writes(): void
    {
        $this->actingAs($this->account('member@example.test'), 'web');
        $this->get('/platform/f07')->assertForbidden();
        $this->get('/platform/f07/users')->assertForbidden();
        $this->get('/platform/f07/audit')->assertForbidden();

        $this->actingAs($this->account('admin@example.test'), 'web');
        $this->get('/platform/f07/users')->assertOk()->assertSee('DEMO-U01')->assertSee('data-s78-user-search', false);
        $this->get('/platform/f07/users?record=DEMO-U01')->assertOk()->assertSee('DEMO-U01 / SYNTHETIC PROFILE');
        $this->get('/platform/f07/users?record=999999')->assertOk()->assertSee('demo record was not found');
        $this->get('/platform/f07/permissions')->assertOk()->assertSee('not represent the permissions');
        $this->get('/platform/f07/audit')->assertOk()->assertSee('NOT A REAL EVENT');
        $this->assertSame(array_keys(ModuleRegistry::find('f07')['sections']), array_keys(IdentityPreview::screens()));
        $this->post('/platform/f07/users', [])->assertStatus(405);
        $this->post('/platform/f07/configuration', [])->assertStatus(405);
    }
}
