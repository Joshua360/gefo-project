<?php

namespace App\Modules\BusinessProcesses\Notices;

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\ApprovalInbox;
use App\Modules\BusinessProcesses\Approvals\FourEyesRule;
use App\Modules\BusinessProcesses\Approvals\OverdueRule;
use App\Modules\BusinessProcesses\Approvals\WorkingDays;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Enums\NoticeType;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\ApprovalResource;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\BusinessProcesses\Models\NoticeDelivery;
use App\Modules\BusinessProcesses\Policies\ApprovalItemPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The approvers' email each working day (step 9d, the OFP's default until it
 * confirms): what waits for an approver, oldest first, with the overdue
 * items marked. Only approvers with something to decide get it, and each
 * gets one a day, however often it runs. Items an approver sent are left
 * out while the four-eyes rule applies, as they can't decide them.
 */
final readonly class ApprovalsDigest
{
    /** The most items one email lists; the inbox has the rest. */
    public const int MAX_ITEMS = 50;

    public function __construct(
        private ApprovalNoticeRecipients $recipients,
        private ApprovalItemPolicy $policy,
        private ApprovalInbox $inbox,
        private ApprovalNotices $notices,
        private FourEyesRule $fourEyes,
        private OverdueRule $overdue,
        private WorkingDays $days,
        private NoticeSender $sender,
    ) {}

    public function send(?CarbonImmutable $now = null): DigestResult
    {
        $now ??= CarbonImmutable::now();

        if (! $this->days->isWorkingDay($now)) {
            return DigestResult::notAWorkingDay();
        }

        $today = $now->setTimezone($this->days->timezone)->startOfDay();
        $result = new DigestResult;

        foreach ($this->recipients->activeApprovers() as $approver) {
            if (! $this->policy->mayApprove($approver)) {
                continue;
            }

            $items = $this->waitingFor($approver);

            if ($items->isEmpty()) {
                $result->nothingWaiting++;
            } elseif ($this->hadOneAlready($approver, $today)) {
                $result->hadItAlready++;
            } elseif ($this->sender->send($this->notice($items, $now), [$approver], digestOn: $today) !== []) {
                $result->sent++;
            } else {
                $result->hadItAlready++;
            }
        }

        return $result;
    }

    /** @return Collection<int, ApprovalItem> oldest first */
    private function waitingFor(User $approver): Collection
    {
        return $this->inbox->itemsFor($approver)
            ->whereIn('status', ApprovalStatus::WITH_APPROVERS)
            ->when($this->fourEyes->applies(), static function (Builder $items) use ($approver): void {
                $items->whereDoesntHave('revisions', static function (Builder $revisions) use ($approver): void {
                    $revisions->where('submitted_by', $approver->getKey());
                });
            })
            ->with(['project', 'latestRevision', 'submitter:id,name', 'reviewer:id,name'])
            ->orderBy('submitted_at')
            ->orderBy('id')
            ->get();
    }

    private function hadOneAlready(User $approver, CarbonImmutable $today): bool
    {
        return NoticeDelivery::query()
            ->where('user_id', $approver->getKey())
            ->where('notice', NoticeType::ApprovalsDigest->value)
            ->whereDate('digest_on', $today->toDateString())
            ->exists();
    }

    /** @param  Collection<int, ApprovalItem>  $items */
    private function notice(Collection $items, CarbonImmutable $now): Notice
    {
        $overdue = $items->filter(fn (ApprovalItem $item): bool => $this->overdue->isOverdue($item, $now))->count();
        $waiting = $items->count() === 1 ? '1 item waits' : "{$items->count()} items wait";
        $subject = "Approvals: {$waiting} for an approver".($overdue === 0 ? '' : ", {$overdue} overdue");

        $lines = [
            "{$waiting} for an approver, oldest first. An item is overdue once it has waited {$this->overdue->workingDays} working days.",
        ];

        foreach ($items->take(self::MAX_ITEMS) as $item) {
            $lines[] = $this->line($item, $now);
        }

        if ($items->count() > self::MAX_ITEMS) {
            $lines[] = 'And '.($items->count() - self::MAX_ITEMS).' more in Approvals.';
        }

        return new Notice(
            type: NoticeType::ApprovalsDigest,
            subject: $subject,
            lines: $lines,
            url: ApprovalResource::getUrl(isAbsolute: false, panel: 'admin'),
            inApp: false,
        );
    }

    private function line(ApprovalItem $item, CarbonImmutable $now): string
    {
        $days = $this->overdue->waited($item, $now);
        $waited = match ($days) {
            0 => 'sent today',
            1 => 'waiting 1 working day',
            default => "waiting {$days} working days",
        };

        return implode(' · ', array_filter([
            $this->overdue->isOverdue($item, $now) ? "OVERDUE: item #{$item->id}" : "Item #{$item->id}",
            $this->notices->what($item),
            "GEF {$item->project->gef_project_id} {$item->project->gef_title}",
            'sent by '.($item->submitter->name ?? 'someone'),
            $waited,
            $item->status === ApprovalStatus::InReview ? 'in review with '.($item->reviewer->name ?? 'an approver') : null,
        ]));
    }
}
