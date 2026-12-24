<?php

namespace App\Models;

use App\Modules\IdentityAdministration\Access\StaffAccess;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Project;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use SensitiveParameter;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property string|null $password null until the person accepts their invitation
 * @property string|null $app_authentication_secret
 * @property list<string>|null $app_authentication_recovery_codes hashed by Filament
 * @property CarbonImmutable|null $deactivated_at
 * @property CarbonImmutable|null $last_login_at
 * @property CarbonImmutable|null $sessions_revoked_at sessions begun before this end at their next request
 * @property CarbonImmutable|null $invitation_requested_at the invitee asked for a new invitation
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /**
     * The admin panel is for active staff with a role (F07, step 5). Who sees
     * what inside it depends on their permissions.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin'
            && $this->exists
            && app(StaffAccess::class)->canEnterPanel($this);
    }

    /**
     * Agencies whose projects this person reaches (agency staff, UJ4): every
     * project the agency implements, including ones added later.
     *
     * @return BelongsToMany<Agency, $this>
     */
    public function agencies(): BelongsToMany
    {
        return $this->belongsToMany(Agency::class)->withTimestamps();
    }

    /**
     * Projects this person was given one by one (agency staff, UJ4).
     *
     * @return BelongsToMany<Project, $this>
     */
    public function assignedProjects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)->withTimestamps();
    }

    /** The person's one role (step 5), or null for an account without one. */
    public function staffRole(): ?Role
    {
        $name = $this->roles->first()?->getAttribute('name');

        return is_string($name) ? Role::tryFrom($name) : null;
    }

    /** Invited people have no password until they accept the invitation. */
    public function hasJoined(): bool
    {
        return $this->password !== null;
    }

    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    public function hasTwoFactor(): bool
    {
        return filled($this->app_authentication_secret);
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->app_authentication_secret = $secret;
        $this->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    /** @return list<string>|null */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    /** @param  array<string>|null  $codes */
    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $this->app_authentication_recovery_codes = $codes === null ? null : array_values($codes);
        $this->save();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            // Encrypted with the app key; the recovery codes are also hashed.
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
            'deactivated_at' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
            'sessions_revoked_at' => 'immutable_datetime',
            'invitation_requested_at' => 'immutable_datetime',
        ];
    }
}
