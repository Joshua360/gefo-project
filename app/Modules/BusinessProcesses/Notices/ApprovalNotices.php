<?php

namespace App\Modules\BusinessProcesses\Notices;

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\ApprovalKinds;
use App\Modules\BusinessProcesses\Enums\NoticeType;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\ApprovalResource;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use InvalidArgumentException;

/**
 * What each Approvals notice says (step 9d). Approvers hear in the bell when
 * something is sent or sent again, and by email in the daily digest. The
 * people who sent it hear in the bell and by email when it is decided,
 * with the approver's reason or note (user journeys AS4).
 */
final readonly class ApprovalNotices
{
    public function __construct(private ApprovalKinds $kinds) {}

    /** @param  string|null  $text  the reason or note given with the step */
    public function about(ApprovalItem $item, NoticeType $type, User $actor, ?string $text): Notice
    {
        $what = $this->what($item);
        $project = "GEF {$item->project->gef_project_id} · {$item->project->gef_title}";
        $number = "item #{$item->id}";

        [$subject, $lines] = match ($type) {
            NoticeType::ApprovalSubmitted => ["Sent for approval: {$what}", [
                "{$actor->name} sent {$number} for approval, for {$project}.",
                $this->senderText($item, $text),
                'Take it to review in Approvals.',
            ]],
            NoticeType::ApprovalResubmitted => ["Sent again: {$what}", [
                "{$actor->name} changed {$number} and sent it again, for {$project}.",
                $this->senderText($item, $text),
                'Take it to review in Approvals.',
            ]],
            NoticeType::ApprovalApproved => ["Approved: {$what}", [
                "{$actor->name} approved {$number}, for {$project}.",
                $text === null ? null : "Their note: {$text}",
            ]],
            NoticeType::ApprovalReturned => ["Changes requested: {$what}", [
                "{$actor->name} returned {$number}, for {$project}, for changes.",
                "What to change: {$text}",
                'Change it and send it again from the item’s page, or withdraw it.',
            ]],
            NoticeType::ApprovalRejected => ["Rejected: {$what}", [
                "{$actor->name} rejected {$number}, for {$project}.",
                "Their reason: {$text}",
                'It can be sent again later, as a new item.',
            ]],
            default => throw new InvalidArgumentException("{$type->value} isn't about one Approvals item."),
        };

        return new Notice(
            type: $type,
            subject: $subject,
            lines: array_values(array_filter($lines, is_string(...))),
            url: self::itemUrl($item),
            // Approvers get their email in the daily digest.
            email: ! $type->isForApprovers(),
        );
    }

    /** What the item asks for, as its kind describes it. */
    public function what(ApprovalItem $item): string
    {
        return $this->kinds->has($item->kind)
            ? $this->kinds->get($item->kind)->describe($item->latestRevision->snapshot, $item->project)
            : $item->kind;
    }

    /** The item's page, as a path: the bell opens it as is, and emails add the site's address. */
    public static function itemUrl(ApprovalItem $item): string
    {
        return ApprovalResource::getUrl('view', ['record' => $item], isAbsolute: false, panel: 'admin');
    }

    private function senderText(ApprovalItem $item, ?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        $needsReason = $this->kinds->has($item->kind) && $this->kinds->get($item->kind)->needsReason();

        return ($needsReason ? 'Their reason: ' : 'Their note: ').$text;
    }
}
