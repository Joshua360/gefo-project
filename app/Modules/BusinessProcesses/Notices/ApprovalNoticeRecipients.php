<?php

namespace App\Modules\BusinessProcesses\Notices;

use App\Models\User;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Enums\Role;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who hears about an Approvals item (user journeys, "Notifications"). Each
 * person must still reach the item under ApprovalItemPolicy, so a notice
 * never tells anyone about a project they can't see. Deactivated accounts,
 * and whoever took the step, hear nothing.
 */
final readonly class ApprovalNoticeRecipients
{
    public function __construct(private Gate $gate) {}

    /**
     * The OFP approvers who may decide the item. The super admin isn't one,
     * as with the four-eyes rule.
     *
     * @return Collection<int, User>
     */
    public function approvers(ApprovalItem $item, ?User $except = null): Collection
    {
        return $this->activeApprovers()
            ->reject(static fn (User $user): bool => $user->is($except))
            ->filter(fn (User $user): bool => $this->gate->forUser($user)->allows('decide', $item))
            ->values();
    }

    /**
     * Everyone who sent a version of the item and may still see it.
     *
     * @return Collection<int, User>
     */
    public function senders(ApprovalItem $item, ?User $except = null): Collection
    {
        return User::query()
            ->whereNull('deactivated_at')
            ->whereIn('id', $item->revisions()->select('submitted_by'))
            ->when($except !== null, static function (Builder $users) use ($except): void {
                $users->whereKeyNot($except?->getKey());
            })
            ->orderBy('id')
            ->get()
            ->filter(fn (User $user): bool => $this->gate->forUser($user)->allows('view', $item))
            ->values()
            ->toBase();
    }

    /** @return Collection<int, User> the active OFP approvers */
    public function activeApprovers(): Collection
    {
        return User::query()
            ->whereNull('deactivated_at')
            ->whereHas('roles', static function (Builder $roles): void {
                $roles->where('name', Role::OfpApprover->value);
            })
            ->orderBy('id')
            ->get()
            ->toBase();
    }
}
