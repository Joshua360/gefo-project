<?php

namespace App\Modules\IdentityAdministration\Users;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Where someone's account stands, as the Users screen shows it. */
enum StaffStatus: string
{
    case Invited = 'invited';
    case AskedForNewInvitation = 'asked';
    case Active = 'active';
    case Deactivated = 'deactivated';

    public static function of(User $user): self
    {
        return match (true) {
            $user->isDeactivated() => self::Deactivated,
            $user->hasJoined() => self::Active,
            $user->invitation_requested_at !== null => self::AskedForNewInvitation,
            default => self::Invited,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Invited => 'Invited',
            self::AskedForNewInvitation => 'Asks for a new invitation',
            self::Active => 'Active',
            self::Deactivated => 'Deactivated',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Invited => 'info',
            self::AskedForNewInvitation => 'warning',
            self::Active => 'success',
            self::Deactivated => 'gray',
        };
    }

    /** @param  Builder<User>  $query */
    public function constrain(Builder $query): void
    {
        match ($this) {
            self::Deactivated => $query->whereNotNull('deactivated_at'),
            self::Active => $query->whereNull('deactivated_at')->whereNotNull('password'),
            self::AskedForNewInvitation => $query->whereNull('deactivated_at')->whereNull('password')->whereNotNull('invitation_requested_at'),
            self::Invited => $query->whereNull('deactivated_at')->whereNull('password')->whereNull('invitation_requested_at'),
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $status): array => [$status->value, $status->label()], self::cases()), 1, 0);
    }
}
