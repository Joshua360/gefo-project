<?php

namespace Tests\Feature\Shared;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

final class DemoAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    // RefreshDatabase can run migrate:fresh. Never run it against the dev DB.
    protected function beforeRefreshingDatabase(): void
    {
        $connection = DB::connection();
        if (! app()->environment('testing')
            || $connection->getDriverName() !== 'pgsql'
            || ! in_array($connection->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
            || $connection->selectOne('SELECT current_database() AS name')->name !== 'gef_platform_test') {
            throw new RuntimeException('Authentication tests require local PostgreSQL gef_platform_test; no migration was run.');
        }
    }

    private function account(string $email = 'member@example.test'): User
    {
        // Every signed-in staff page needs two-factor set up (step 5).
        return User::factory()->withTwoFactor()->create([
            'name' => 'GEF Test User',
            'email' => $email,
            'password' => Hash::make('Local-test-password!'),
        ]);
    }

    public function test_login_sends_staff_to_the_admin_panel_login(): void
    {
        $this->get('/login')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk()->assertSee('Sign in');
    }

    public function test_the_demo_login_form_no_longer_accepts_passwords(): void
    {
        $user = $this->account();
        $this->post('/login', ['email' => $user->email, 'password' => 'Local-test-password!'])->assertStatus(405);
        $this->assertGuest('web');
    }

    public function test_guests_cannot_access_members_or_cms(): void
    {
        foreach (['/members', '/members/profile', '/cms-preview'] as $path) {
            $this->get($path)->assertRedirect(route('login'));
        }
    }

    public function test_members_without_two_factor_are_sent_to_set_it_up(): void
    {
        $user = User::factory()->create(['email' => 'new-member@example.test']);
        $this->actingAs($user, 'web')->get('/members')
            ->assertRedirect(route('filament.admin.auth.multi-factor-authentication.set-up-required'));
    }

    public function test_logout_requires_post_and_ends_the_session(): void
    {
        $user = $this->account();
        $this->actingAs($user, 'web')->get('/logout')->assertStatus(405);
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest('web');
        $this->get('/members')->assertRedirect(route('login'));
    }

    public function test_members_can_read_their_profile(): void
    {
        $user = $this->account();
        $this->actingAs($user, 'web')->get('/members/profile')
            ->assertOk()->assertSee($user->email);
    }

    public function test_regular_member_cannot_access_cms(): void
    {
        config(['gef_demo_auth.cms_admin_emails' => ['admin@example.test']]);
        $this->actingAs($this->account(), 'web')->get('/cms-preview')->assertForbidden();
    }

    public function test_allowlisted_admin_can_access_cms(): void
    {
        config(['gef_demo_auth.cms_admin_emails' => ['admin@example.test']]);
        $this->actingAs($this->account('admin@example.test'), 'web')->get('/cms-preview')
            ->assertOk()->assertSee('CMS workspace');
    }
}
