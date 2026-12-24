<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Recovery codes the withTwoFactor() state gives every user, for tests
     * that sign in with one.
     *
     * @var list<string>
     */
    public const array RECOVERY_CODES = [
        'test-recovery-1', 'test-recovery-2', 'test-recovery-3', 'test-recovery-4',
        'test-recovery-5', 'test-recovery-6', 'test-recovery-7', 'test-recovery-8',
    ];

    /**
     * A staff member who has set up two-factor, which every signed-in staff
     * page requires (F07, step 5).
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'app_authentication_secret' => app(Google2FA::class)->generateSecretKey(),
            'app_authentication_recovery_codes' => array_map(
                static fn (string $code): string => Hash::make($code),
                self::RECOVERY_CODES,
            ),
        ]);
    }

    /** Invited, but hasn't accepted the invitation: no password yet. */
    public function invited(): static
    {
        return $this->state(fn (array $attributes) => [
            'password' => null,
            'email_verified_at' => null,
            'remember_token' => null,
        ]);
    }

    public function deactivated(): static
    {
        return $this->state(fn (array $attributes) => [
            'deactivated_at' => now(),
        ]);
    }
}
