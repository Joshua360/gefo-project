<?php

namespace Tests\Feature\PublicPortal;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** No migrations or writes: array sessions/cache, unsaved test users. */
final class PresentationReadinessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'array', 'cache.default' => 'array', 'gef_demo_auth.cms_admin_emails' => ['admin@example.test']]);
    }

    public function test_public_journey_and_empty_states(): void
    {
        $this->get('/portal')->assertOk()
            ->assertSee(route('gef.portal.cycles.index'), false)
            ->assertSee(route('gef.portal.projects.index'), false)
            ->assertSee(route('login'), false);
        $this->get('/portal/cycles')->assertOk()->assertSee(route('gef.portal.cycles.show', 'GEF-8'), false);
        $this->get('/portal/cycles/GEF-8')->assertOk()->assertSee('DEMO-001')->assertSee('DEMO-003')->assertDontSee('DEMO-002');
        $this->get('/portal/projects/DEMO-001')->assertOk()->assertSee('Sample project overview report')->assertSee('Example project insight');
        $this->get('/portal/projects?q=not-a-real-project')->assertOk()->assertSee('No matching sample projects');
        $this->get('/portal/projects/DEMO-003')->assertOk()->assertSee('No published progress record in the sample dataset.');
        $this->get('/portal/documents?q=not-a-real-document')->assertOk()->assertSee('No matching public document records');
    }

    public function test_admin_journey_preserves_auth_and_preview_labelling(): void
    {
        $admin = User::factory()->withTwoFactor()->make();
        $admin->forceFill(['id'=>9001, 'name'=>'Demo Administrator', 'email'=>'admin@example.test']);
        $this->actingAs($admin, 'web');
        $this->get('/portal')->assertOk()->assertSee(route('gef.platform.home'), false);
        $this->get('/members')->assertOk()->assertSee('Demo Administrator')->assertSee(route('gef.cms.preview'), false);
        $this->get('/cms-preview')->assertOk()->assertSee('CMS workspace')->assertSee(route('gef.cms.section', ['section'=>'pages']), false);
        $this->get('/cms-preview/pages/home/edit')->assertOk()->assertSee('Unsaved preview only');
        $this->get('/cms-preview/publishing')->assertOk()->assertSee('DEVELOPMENT PREVIEW');
        $this->get('/members/profile')->assertOk()->assertSee('admin@example.test');
    }

    public function test_successful_public_and_auth_responses_are_not_indexable_or_cacheable(): void
    {
        foreach (['/portal', '/admin/login'] as $path) {
            $response = $this->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
        $admin = User::factory()->withTwoFactor()->make();
        $admin->forceFill(['id'=>9001, 'name'=>'Demo Administrator', 'email'=>'admin@example.test']);
        $this->actingAs($admin, 'web');
        foreach (['/members', '/cms-preview', '/cms-preview/pages/home/edit'] as $path) {
            $response = $this->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        }
    }

    public function test_demo_routes_fail_closed_in_production_even_if_registered(): void
    {
        $rootEnabled = Route::has('gef.portal.entry');
        $previous = app()->environment();
        app()->instance('env', 'production');
        try {
            foreach (array_merge(['/portal', '/login', '/members', '/cms-preview', '/cms-preview/pages/home/edit'], $rootEnabled ? ['/'] : []) as $path) {
                $this->get($path)->assertNotFound();
            }
            $this->post('/login', ['email'=>'admin@example.test', 'password'=>'example'])->assertNotFound();
            $this->post('/logout')->assertNotFound();
        } finally {
            app()->instance('env', $previous);
        }
    }

    public function test_root_homepage_when_enabled(): void
    {
        if (! Route::has('gef.portal.entry')) {
            $this->markTestSkipped('Root switch is optional; /portal remains available.');
        }
        $this->get('/')->assertOk()->assertSee('Portfolio in numbers')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/portal')->assertOk()->assertSee('Portfolio in numbers');
    }

    public function test_required_assets_are_bundled(): void
    {
        $files = ['gef-portal-preview/portal.css', 'gef-portal-preview/portal.js', 'gef-demo-auth/auth.css', 'gef-demo-auth/workspace.js'];
        foreach (['landscape','forest','climate','waters','land','community','circular'] as $art) {
            $files[] = 'gef-portal-preview/images/'.$art.'.svg';
        }
        foreach ($files as $file) {
            $this->assertFileExists(public_path($file));
            $this->assertGreaterThan(0, filesize(public_path($file)));
        }
    }
}
