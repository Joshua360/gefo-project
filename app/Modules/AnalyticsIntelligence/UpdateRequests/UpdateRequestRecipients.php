<?php

namespace App\Modules\AnalyticsIntelligence\UpdateRequests;

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Models\UpdateRequest;
use App\Modules\BusinessProcesses\Notices\ApprovalNoticeRecipients;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who hears about a request for an update (step 10d, S10). Deactivated
 * accounts hear nothing, and nobody hears about a project they can't reach.
 */
final readonly class UpdateRequestRecipients
{
    public function __construct(
        private ApprovalNoticeRecipients $approvers,
        private Gate $gate,
    ) {}

    /**
     * The agency staff who reach the project: those its request goes to.
     *
     * @return Collection<int, User> by name
     */
    public function agencyStaff(Project $project): Collection
    {
        return User::query()
            ->whereNull('deactivated_at')
            ->whereHas('roles', static function (Builder $roles): void {
                $roles->where('name', Role::AgencyStaff->value);
            })
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->filter(static fn (User $user): bool => $project->isVisibleTo($user))
            ->values()
            ->toBase();
    }

    /**
     * Who hears that a request was marked done: the approver who sent it, or,
     * once they can no longer act on it, every active OFP approver who can.
     *
     * @return Collection<int, User>
     */
    public function answerReceivers(UpdateRequest $request): Collection
    {
        // The same check as for sending one: it also shuts out deactivated accounts.
        $mayHear = fn (User $user): bool => $this->gate->forUser($user)->allows('requestUpdate', $request->project);
        $requester = $request->requestedBy;

        if ($mayHear($requester)) {
            return collect([$requester]);
        }

        return $this->approvers->activeApprovers()->filter($mayHear)->values();
    }
}
