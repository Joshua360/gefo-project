<?php

namespace App\Modules\AnalyticsIntelligence\Policies;

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Models\UpdateRequest;
use App\Modules\IdentityAdministration\Access\StaffAccess;
use App\Modules\IdentityAdministration\Enums\Permission;
use Illuminate\Contracts\Auth\Access\Gate;

/**
 * Who reads and answers requests for an update (step 10d): the approvers
 * who send them and the agency staff asked, on projects they reach.
 * Nobody creates one here, or changes or deletes one: UpdateRequests sends
 * them, and the database keeps them.
 */
final readonly class UpdateRequestPolicy
{
    public function __construct(
        private StaffAccess $access,
        private Gate $gate,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->access->allows($user, Permission::UpdatesRequest)
            || $this->access->allows($user, Permission::UpdatesAnswer);
    }

    public function view(User $user, UpdateRequest $request): bool
    {
        return $this->gate->forUser($user)->any(['requestUpdate', 'answerUpdateRequest'], $request->project);
    }

    /** Mark it done: while it is open, by those who may answer on its project. */
    public function answer(User $user, UpdateRequest $request): bool
    {
        return $request->isOpen()
            && $this->gate->forUser($user)->allows('answerUpdateRequest', $request->project);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, UpdateRequest $request): bool
    {
        return false;
    }

    public function delete(User $user, UpdateRequest $request): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, UpdateRequest $request): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, UpdateRequest $request): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, UpdateRequest $request): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return false;
    }
}
