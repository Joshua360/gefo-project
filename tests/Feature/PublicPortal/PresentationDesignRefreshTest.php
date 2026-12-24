<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class PresentationDesignRefreshTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'array', 'cache.default' => 'array']);
    }

    public function test_portal_home_uses_a_photo_behind_overlay_copy(): void
    {
        $this->get('/portal')->assertOk()
            ->assertSee('gef-home-hero')
            ->assertSee('Investing in a', false)
            ->assertSee('presentation-refresh.css');
    }

    public function test_inner_sections_show_photographic_banners(): void
    {
        foreach (['/portal/about','/portal/cycles','/portal/projects','/portal/news','/portal/gallery','/portal/documents','/portal/community','/portal/contact','/portal/search','/portal/help','/portal/sitemap'] as $path) {
            $this->get($path)->assertOk()->assertSee('gef-inner-hero-image');
        }
        $this->get('/portal/projects/DEMO-001')->assertOk()->assertSee('gef-project-photo');
    }

    public function test_platform_has_fontawesome_navigation_and_new_stylesheet(): void
    {
        $user = User::factory()->withTwoFactor()->make();
        $user->forceFill(['id' => 8822, 'name' => 'Demo Member', 'email' => 'member@example.test']);
        $this->actingAs($user, 'web')->get('/platform')->assertOk()
            ->assertSee('fa-folder-tree')->assertSee('presentation-refresh.css');
        $this->get('/portal')->assertOk()->assertSee(route('gef.platform.home'), false);
    }

    public function test_existing_named_routes_remain_registered(): void
    {
        foreach (['gef.portal.home','gef.platform.home','gef.members.dashboard','login'] as $name) {
            $this->assertTrue(Route::has($name));
        }
    }
}
