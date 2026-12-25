<?php

namespace App\Modules\BusinessProcesses\Approvals;

use App\Models\User;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\BusinessProcesses\Policies\ApprovalItemPolicy;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which items a user sees in Approvals, as one query: the list rule that
 * matches ApprovalItemPolicy::view for each item.
 */
final readonly class ApprovalInbox
{
    public function __construct(private ApprovalItemPolicy $policy) {}

    /** @return Builder<ApprovalItem> */
    public function itemsFor(User $user): Builder
    {
        $items = ApprovalItem::query()->whereHas('project', static function (Builder $projects) use ($user): void {
            /** @var Builder<Project> $projects */
            $projects->visibleTo($user);
        });

        if ($this->policy->mayApprove($user)) {
            return $items;
        }

        $kinds = $this->policy->kindsUserMaySend($user);

        return $kinds === [] ? $items->whereRaw('1 = 0') : $items->whereIn('kind', $kinds);
    }

    /**
     * What waits for the user: for approvers, items nobody has taken yet;
     * for everyone, items returned to them.
     */
    public function waitingFor(User $user): int
    {
        return $this->itemsFor($user)
            ->where(function (Builder $items) use ($user): void {
                if ($this->policy->mayApprove($user)) {
                    $items->orWhere('status', ApprovalStatus::Submitted->value);
                }

                $items->orWhere(static function (Builder $returned) use ($user): void {
                    $returned->where('status', ApprovalStatus::Returned->value)
                        ->where('submitted_by', $user->getKey());
                });
            })
            ->count();
    }
}
