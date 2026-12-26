<?php

namespace App\Modules\ProjectPortfolio\FocalAreas;

use App\Models\User;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Facades\DB;

/**
 * Step 10a: a project's focal areas, which GEF's files don't carry. A clerk
 * sets them when confirming a new project (ProjectDecisions) or adding one
 * by hand (ManualProjects). Afterwards, whoever may correct the project
 * changes them on its page: on a draft at once, since the approver sees them
 * when it is sent for publishing; on a published project through Approvals
 * (FocalAreasApproval), since the public sees them. The audit log keeps
 * each change with the focal areas it replaced.
 */
final readonly class ProjectFocalAreas
{
    public const int MAX_NOTE_LENGTH = 1000;

    public function __construct(
        private Gate $gate,
        private AuditTrail $audit,
    ) {}

    /**
     * Sets a draft's focal areas at once.
     *
     * @throws AuthorizationException when the user may not change the project's focal areas
     * @throws FocalAreasRefused when they aren't valid, change nothing, or can't change now (whyNotOnDraft)
     */
    public function setOnDraft(User $user, Project $project, mixed $values, ?string $note = null): Project
    {
        $note = self::note($note);

        try {
            $areas = FocalAreaList::from($values);
        } catch (InvalidFocalAreas $invalid) {
            throw new FocalAreasRefused($invalid->getMessage().' Nothing was changed.', previous: $invalid);
        }

        return DB::transaction(function () use ($user, $project, $areas, $note): Project {
            $project = Project::query()->whereKey($project->getKey())->lockForUpdate()->firstOrFail();
            $this->gate->forUser($user)->authorize('setFocalAreas', $project);

            $why = self::whyNotOnDraft($project);

            if ($why !== null) {
                throw new FocalAreasRefused($why.' Nothing was changed.');
            }

            if ($areas->isSameAs($project->gef_focal_areas)) {
                throw new FocalAreasRefused('Nothing would change: the project has these focal areas already. Nothing was changed.');
            }

            $was = FocalAreaList::describe($project->gef_focal_areas);
            $project->forceFill(['gef_focal_areas' => $areas->values()])->save();

            $this->audit->record(AuditEvent::ProjectFocalAreasSet, $project, array_filter([
                'was' => $was,
                'now' => $areas->text(),
                'note' => $note,
            ], static fn (?string $value): bool => $value !== null), $user);

            return $project;
        });
    }

    /**
     * Puts approved focal areas on a project. Called by FocalAreasApproval
     * inside Approvals' transaction, with the project locked and the change
     * checked.
     *
     * @throws AuthorizationException when the approver may not publish the project's data
     */
    public function apply(User $approver, Project $project, FocalAreaList $areas, ?string $note, User $sender, string $approvedIn): void
    {
        $this->gate->forUser($approver)->authorize('publish', $project);

        $was = FocalAreaList::describe($project->gef_focal_areas);
        $project->forceFill(['gef_focal_areas' => $areas->values()])->save();

        $this->audit->record(AuditEvent::ProjectFocalAreasSet, $project, array_filter([
            'was' => $was,
            'now' => $areas->text(),
            // Approvals limited the note when it was sent.
            'note' => self::trimmed($note),
            'proposed_by' => $sender->name,
            'approved_in' => $approvedIn,
        ], static fn (?string $value): bool => $value !== null), $approver);
    }

    /**
     * Why the project's page can't set its focal areas at once; null when it
     * can. A published project's go to Approvals instead, and a draft's wait
     * while it is with an approver to be published as it was sent.
     */
    public static function whyNotOnDraft(Project $project): ?string
    {
        if ($project->visibility === ProjectVisibility::Published) {
            return "GEF {$project->gef_project_id} is on the public site, so a change to its focal areas goes to Approvals.";
        }

        if ($project->focalAreasApproval !== null) {
            return "A change to GEF {$project->gef_project_id}’s focal areas is in Approvals already, as item #{$project->focalAreasApproval->id}.";
        }

        if (in_array($project->publicationApproval?->status->value, ApprovalStatus::WITH_APPROVERS, true)) {
            return "GEF {$project->gef_project_id} waits in Approvals to be published as it was sent. Withdraw it, or ask the approver to return it, to change its focal areas.";
        }

        return null;
    }

    /** @throws FocalAreasRefused when the note is too long */
    private static function note(?string $note): ?string
    {
        $note = self::trimmed($note);

        if ($note !== null && mb_strlen($note) > self::MAX_NOTE_LENGTH) {
            throw new FocalAreasRefused('The note is longer than '.self::MAX_NOTE_LENGTH.' characters. Nothing was changed.');
        }

        return $note;
    }

    private static function trimmed(?string $note): ?string
    {
        $note = trim((string) $note);

        return $note === '' ? null : $note;
    }
}
