<?php

namespace App\Modules\BusinessProcesses\Filament\Resources\Approvals;

use App\Modules\BusinessProcesses\Approvals\ApprovalField;
use App\Modules\BusinessProcesses\Approvals\ApprovalKinds;
use App\Modules\BusinessProcesses\Approvals\OverdueRule;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\SyncRunResource;
use Carbon\CarbonImmutable;

/** The words the Approvals screen uses for an item. */
final class ApprovalText
{
    public const string NEW = 'New';

    public const string CHANGED = 'Changed';

    public const string SAME = 'Same';

    /** What the item asks for, as its kind describes it; the kind's key for a kind the app no longer knows. */
    public static function what(ApprovalItem $item): string
    {
        $kinds = app(ApprovalKinds::class);

        return $kinds->has($item->kind)
            ? $kinds->get($item->kind)->describe($item->latestRevision->snapshot, $item->project)
            : $item->kind;
    }

    /** What approving the item does, as its kind says. */
    public static function approving(ApprovalItem $item): string
    {
        $kinds = app(ApprovalKinds::class);

        return $kinds->has($item->kind)
            ? $kinds->get($item->kind)->whatApprovingDoes($item->latestRevision->snapshot, $item->project)
            : '';
    }

    public static function project(ApprovalItem $item): string
    {
        return "GEF {$item->project->gef_project_id} · {$item->project->gef_title}";
    }

    /** Where the item is, with who has it or decided it. */
    public static function where(ApprovalItem $item): string
    {
        return match ($item->status) {
            ApprovalStatus::InReview => 'In review with '.($item->reviewer->name ?? 'an approver'),
            ApprovalStatus::Approved => 'Approved by '.($item->reviewer->name ?? 'an approver').($item->self_approved ? ' (self-approved: the four-eyes rule was off)' : ''),
            ApprovalStatus::Returned => 'Returned for changes by '.($item->reviewer->name ?? 'an approver'),
            ApprovalStatus::Rejected => 'Rejected by '.($item->reviewer->name ?? 'an approver'),
            default => $item->status->label(),
        };
    }

    /** How long it has waited for an approver, in working days, and whether that is too long. */
    public static function waited(ApprovalItem $item, OverdueRule $rule): string
    {
        $days = $rule->waited($item);
        $waited = match ($days) {
            0 => 'Less than a working day',
            1 => '1 working day',
            default => "{$days} working days",
        };

        return $rule->isOverdue($item) ? "Overdue: {$waited}" : $waited;
    }

    public static function sent(ApprovalItem $item): string
    {
        $times = $item->revision_count === 1 ? '' : " (sent {$item->revision_count} times)";

        return ($item->submitter->name ?? 'Someone').', '.self::when($item->submitted_at).$times;
    }

    public static function when(?CarbonImmutable $moment): string
    {
        return $moment === null ? '-' : $moment->setTimezone(SyncRunResource::displayTimezone())->format('j M Y, H:i');
    }

    /**
     * The comparison as rows for the screen.
     *
     * @param  list<ApprovalField>  $fields
     * @return list<array{label: string, publicNow: string|null, proposed: string|null, change: string}>
     */
    public static function rows(array $fields): array
    {
        return array_map(static fn (ApprovalField $field): array => [
            'label' => $field->label,
            'publicNow' => $field->publicNow,
            'proposed' => $field->proposed,
            'change' => match (true) {
                ! $field->changes() => self::SAME,
                $field->publicNow === null => self::NEW,
                default => self::CHANGED,
            },
        ], $fields);
    }
}
