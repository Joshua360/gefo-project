<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use App\Modules\PublicPortal\Services\CmsPreviewContent;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class AuthenticatedPresentationTest extends TestCase
{
    // Unsaved users and in-memory sessions: no database migrations or writes.
    private const CMS_SECTIONS = ['pages', 'news', 'banners', 'media', 'publishing', 'analytics', 'menus', 'settings'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'array', 'cache.default' => 'array', 'gef_demo_auth.cms_admin_emails' => ['admin@example.test']]);
    }

    private function account(bool $admin = false): User
    {
        $user = User::factory()->withTwoFactor()->make();
        $user->forceFill(['id' => $admin ? 901 : 902, 'name' => $admin ? 'Demo Admin' : 'Demo Member', 'email' => $admin ? 'admin@example.test' : 'member@example.test']);
        return $user;
    }

    private function cmsPaths(): array
    {
        return array_merge(['/cms-preview', '/cms-preview/pages/home/edit'], array_map(fn ($s) => '/cms-preview/'.$s, self::CMS_SECTIONS));
    }

    public function test_guests_cannot_open_any_new_workspace_pages(): void
    {
        foreach (array_merge(['/members', '/members/profile', '/members/projects', '/members/notifications'], $this->cmsPaths()) as $path) {
            $this->get($path)->assertRedirect(route('login'));
        }
    }

    public function test_members_can_open_the_shared_workspace_pages(): void
    {
        $this->actingAs($this->account(), 'web');
        $this->get('/members')->assertOk()->assertSee('Demo Member')->assertDontSee('CMS overview');
        $this->get('/members/profile')->assertOk()->assertSee('member@example.test');
        $this->get('/members/projects')->assertOk()->assertSee('DEMO-001')->assertSee('not projects assigned');
        $this->get('/members/notifications')->assertOk()->assertSee('Not actual notifications');
    }

    public function test_every_cms_route_is_denied_to_regular_members(): void
    {
        $this->actingAs($this->account(), 'web');
        foreach ($this->cmsPaths() as $path) {
            $this->get($path)->assertForbidden();
        }
    }

    public function test_admin_can_open_every_cms_screen(): void
    {
        $this->actingAs($this->account(true), 'web');
        foreach ($this->cmsPaths() as $path) {
            $response = $this->get($path)->assertOk()->assertSee('DEVELOPMENT PREVIEW');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
    }

    public function test_editor_supports_known_pages_only(): void
    {
        $this->actingAs($this->account(true), 'web');
        foreach (app(CmsPreviewContent::class)->pages() as $page) {
            $this->get('/cms-preview/pages/'.$page['slug'].'/edit')->assertOk()->assertSee('Unsaved preview only');
        }
        $this->get('/cms-preview/pages/unknown/edit')->assertNotFound();
        $this->get('/cms-preview/unknown')->assertNotFound();
    }


    public function test_cms_preview_registers_no_mutating_routes(): void
    {
        $previewRouteCount = 0;

        foreach (Route::getRoutes() as $route) {
            $uri = ltrim($route->uri(), '/');

            // Only test the read-only CMS demonstration routes.
            // Real CMS administration may legitimately use POST.
            if (
                $uri === 'cms-preview'
                || str_starts_with($uri, 'cms-preview/')
            ) {
                $previewRouteCount++;

                $this->assertSame(
                    ['GET', 'HEAD'],
                    $route->methods()
                );
            }
        }

        // Ensure the test actually inspected preview routes.
        $this->assertGreaterThan(0, $previewRouteCount);

        $this->actingAs($this->account(true), 'web')
            ->post('/cms-preview/pages/home/edit', [
                'title' => 'No change',
            ])
            ->assertStatus(405);
    }

}
