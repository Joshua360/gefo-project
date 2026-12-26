<?php

namespace App\Modules\BusinessProcesses\Listeners;

use App\Models\User;
use App\Modules\BusinessProcesses\Enums\NoticeType;
use App\Modules\BusinessProcesses\Events\ApprovalStepTaken;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\BusinessProcesses\Notices\ApprovalNoticeRecipients;
use App\Modules\BusinessProcesses\Notices\ApprovalNotices;
use App\Modules\BusinessProcesses\Notices\NoticeSender;
use Throwable;

/**
 * Tells the right people about a step in Approvals (step 9d, TOR M09-008):
 * the approvers when something is sent or sent again, and the people who
 * sent it when it is approved, returned or rejected. Taking, putting back
 * and withdrawing tell nobody. The step is saved before this runs, and a
 * problem here is reported, never thrown, so it can't spoil the step.
 */
final readonly class SendApprovalNotices
{
    public function __construct(
        private ApprovalNotices $notices,
        private ApprovalNoticeRecipients $recipients,
        private NoticeSender $sender,
    ) {}

    public function handle(ApprovalStepTaken $event): void
    {
        $type = NoticeType::forStep($event->step);

        if ($type === null) {
            return;
        }

        try {
            $item = ApprovalItem::query()->with(['project', 'latestRevision'])->find($event->itemId);
            $actor = User::query()->find($event->userId);

            if ($item === null || $actor === null) {
                return;
            }

            $recipients = $type->isForApprovers()
                ? $this->recipients->approvers($item, except: $actor)
                : $this->recipients->senders($item, except: $actor);

            if ($recipients->isNotEmpty()) {
                $this->sender->send($this->notices->about($item, $type, $actor, $event->text), $recipients, $item);
            }
        } catch (Throwable $failure) {
            report($failure);
        }
    }
}
