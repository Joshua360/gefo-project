<?php

namespace App\Modules\ProjectPortfolio\Corrections;

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\ApprovalField;
use App\Modules\BusinessProcesses\Approvals\ApprovalKind;
use App\Modules\BusinessProcesses\Approvals\ApprovalRefused;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFields;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFieldText;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * DC3: staff propose new values for one or more of a project's GEF fields,
 * with a reason; once an approver approves, the project shows them, marked
 * "Differs from GEF" on the public site (ProjectCorrections). Until then
 * nothing changes. One correction waits per project at a time.
 *
 * The snapshot keeps, for each field that changes, the value the project
 * showed when it was sent ("from") and the new one ("to"). If the project
 * shows something else by the time an approver decides, because GEF or
 * someone else changed the field, the correction can only be returned.
 */
final readonly class ProjectCorrectionApproval implements ApprovalKind
{
    public const string KEY = 'project_correction';

    public function __construct(private ProjectCorrections $corrections) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Correct GEF fields';
    }

    public function describe(array $snapshot, Project $project): string
    {
        return 'Correct '.implode(', ', array_map(SyncedFieldText::label(...), array_keys(self::changes($snapshot))));
    }

    public function submitPermission(): Permission
    {
        return Permission::ProjectsProposeCorrection;
    }

    /** DC3, D15: every correction says why. */
    public function needsReason(): bool
    {
        return true;
    }

    /**
     * $proposal holds the new value of each field to correct, as the form
     * gives them. Fields whose value is what the project shows are left out.
     */
    public function snapshot(Project $project, ?int $subjectId, array $proposal): array
    {
        $shown = SyncedFields::fromProject($project);
        $changes = [];

        try {
            foreach ($proposal as $field => $value) {
                $field = (string) $field;

                if (! CorrectableFields::isCorrectable($field)) {
                    throw new InvalidValue(SyncedFieldText::label($field).' can’t be corrected here.');
                }

                $value = CorrectableFields::normalise($field, $value);

                if (! SyncedFields::same($value, $shown[$field])) {
                    $changes[$field] = ['from' => $shown[$field], 'to' => $value];
                }
            }

            CorrectableFields::checkDates(
                self::date($changes['gef_start_date']['to'] ?? $shown['gef_start_date']),
                self::date($changes['gef_end_date']['to'] ?? $shown['gef_end_date']),
            );
        } catch (InvalidValue $invalid) {
            throw new ApprovalRefused($invalid->getMessage().' Nothing was changed.', previous: $invalid);
        }

        if ($changes === []) {
            throw new ApprovalRefused('Nothing would change: each value is what the project shows now. Nothing was changed.');
        }

        // In the order the public pages list the fields.
        return ['changes' => array_intersect_key(array_replace(CorrectableFields::PUBLIC_NAMES, $changes), $changes)];
    }

    public function proposal(array $snapshot): array
    {
        return array_map(static fn (array $change): mixed => $change['to'] ?? null, self::changes($snapshot));
    }

    public function whyNotSubmittable(Project $project, ?int $subjectId): ?string
    {
        return self::waitingInReviewQueue($project);
    }

    public function compare(array $snapshot, Project $project, ?int $subjectId): array
    {
        $public = $project->visibility === ProjectVisibility::Published;
        $gef = $project->source === ProjectSource::Manual ? null : SyncedFields::gefValues($project);
        $fields = [];

        foreach (self::changes($snapshot) as $field => $change) {
            $from = SyncedFieldText::value($field, $change['from'] ?? null);
            $to = SyncedFieldText::value($field, $change['to'] ?? null);

            if ($gef !== null && SyncedFields::same($change['to'] ?? null, $gef[$field])) {
                $to .= ' (GEF’s value: the correction is removed)';
            }

            $fields[] = new ApprovalField(
                SyncedFieldText::label($field),
                $public ? $from : null,
                $public ? $to : "{$to} (the draft shows {$from})",
            );
        }

        return $fields;
    }

    public function whyNotApprovable(array $snapshot, Project $project, ?int $subjectId): ?string
    {
        $waiting = self::waitingInReviewQueue($project);

        if ($waiting !== null) {
            return $waiting;
        }

        $shown = SyncedFields::fromProject($project);
        $changed = array_keys(array_filter(
            self::changes($snapshot),
            static fn (array $change, string $field): bool => ! SyncedFields::same($change['from'] ?? null, $shown[$field]),
            ARRAY_FILTER_USE_BOTH,
        ));

        if ($changed === []) {
            return null;
        }

        $labels = implode(', ', array_map(SyncedFieldText::label(...), $changed));

        return "GEF {$project->gef_project_id} shows a different {$labels} than when the correction was sent, so it may no longer be right. Return it, so it can be sent again as the project is now.";
    }

    public function whatApprovingDoes(array $snapshot, Project $project): string
    {
        $mark = $project->source === ProjectSource::Manual ? '' : ', marked “Differs from GEF” where they differ from GEF’s';

        return $project->visibility === ProjectVisibility::Published
            ? "GEF {$project->gef_project_id} shows the new values on the public site at once{$mark}."
            : "GEF {$project->gef_project_id} shows the new values. It is a draft, so the public sees them once it is published{$mark}.";
    }

    /**
     * @throws AuthorizationException when the approver may not publish the project's data
     */
    public function publish(User $approver, ApprovalItem $item, array $snapshot, Project $project): void
    {
        $revision = $item->latestRevision;

        $this->corrections->apply(
            $approver,
            $project,
            $this->proposal($snapshot),
            (string) $revision->note,
            $revision->submitter,
            "item #{$item->id}",
        );
    }

    /**
     * The fields that change, by field, each with "from" and "to".
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, array<string, mixed>>
     */
    private static function changes(array $snapshot): array
    {
        $changes = $snapshot['changes'] ?? [];

        return is_array($changes) ? array_filter($changes, is_array(...)) : [];
    }

    private static function waitingInReviewQueue(Project $project): ?string
    {
        $waiting = $project->openReviewItems()->count();

        return $waiting === 0 ? null : "GEF {$project->gef_project_id} has {$waiting} ".($waiting === 1 ? 'item' : 'items')
            .' waiting in the review queue. Decide '.($waiting === 1 ? 'it' : 'them').' first.';
    }

    private static function date(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
