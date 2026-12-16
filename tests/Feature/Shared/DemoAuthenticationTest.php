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
        return User::query()->create([
            'name' => 'GEF Test User',
            'email' => $email,
            'password' => Hash::make('Local-test-password!'),
        ]);
    }

    public function test_login_page_is_available(): void
    {
        $this->get('/login')->assertOk()->assertSee('Welcome back');
    }

    public function test_guests_cannot_access_members_or_cms(): void
    {
        foreach (['/members', '/members/profile', '/cms-preview'] as $path) {
            $this->get($path)->assertRedirect(route('login'));
        }
    }

    public function test_valid_credentials_start_a_session(): void
    {
        $user = $this->account();
        $this->post('/login', ['email' => $user->email, 'password' => 'Local-test-password!'])
            ->assertRedirect(route('gef.members.dashboard'));
        $this->assertAuthenticatedAs($user, 'web');
        $this->get('/members')->assertOk()->assertSee($user->name);
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $user = $this->account();
        $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'incorrect'])
            ->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertGuest('web');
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

    public function test_login_attempts_are_throttled(): void
    {
        $email = 'throttle@example.test';
        for ($i = 0; $i < 5; $i++) {
            $this->from('/login')->post('/login', ['email' => $email, 'password' => 'incorrect'])
                ->assertRedirect('/login');
        }
        $this->post('/login', ['email' => $email, 'password' => 'incorrect'])->assertStatus(429);
        $this->assertGuest('web');
    }
}
