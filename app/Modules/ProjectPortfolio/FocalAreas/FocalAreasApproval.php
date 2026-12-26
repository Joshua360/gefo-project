<?php

namespace App\Modules\ProjectPortfolio\FocalAreas;

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\ApprovalField;
use App\Modules\BusinessProcesses\Approvals\ApprovalKind;
use App\Modules\BusinessProcesses\Approvals\ApprovalRefused;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Step 10a: new focal areas for a project on the public site. Once an
 * approver approves, the public pages show them and filter on them
 * (ProjectFocalAreas::apply). A draft's focal areas change on its page
 * instead, so this kind is only for published projects. One change waits
 * per project at a time.
 *
 * The snapshot keeps the focal areas the project had when it was sent
 * ("from") and the new ones ("to"). If the project has others by the time
 * an approver decides, the change can only be returned.
 */
final readonly class FocalAreasApproval implements ApprovalKind
{
    public const string KEY = 'project_focal_areas';

    /** The proposal's one entry: the names chosen. */
    public const string FIELD = 'focal_areas';

    public function __construct(private ProjectFocalAreas $focalAreas) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Change focal areas';
    }

    public function describe(array $snapshot, Project $project): string
    {
        return 'Focal areas: '.FocalAreaList::describe($snapshot['to'] ?? []);
    }

    /** Whoever may correct the project's GEF fields may change its focal areas. */
    public function submitPermission(): Permission
    {
        return Permission::ProjectsProposeCorrection;
    }

    public function needsReason(): bool
    {
        return false;
    }

    /** $proposal holds the names chosen, under FIELD. */
    public function snapshot(Project $project, ?int $subjectId, array $proposal): array
    {
        try {
            $areas = FocalAreaList::from($proposal[self::FIELD] ?? null);
        } catch (InvalidFocalAreas $invalid) {
            throw new ApprovalRefused($invalid->getMessage().' Nothing was changed.', previous: $invalid);
        }

        if ($areas->isSameAs($project->gef_focal_areas)) {
            throw new ApprovalRefused('Nothing would change: the project has these focal areas already. Nothing was changed.');
        }

        return ['from' => array_values($project->gef_focal_areas ?? []), 'to' => $areas->values()];
    }

    public function proposal(array $snapshot): array
    {
        return [self::FIELD => $snapshot['to'] ?? []];
    }

    public function whyNotSubmittable(Project $project, ?int $subjectId): ?string
    {
        return $project->visibility === ProjectVisibility::Published
            ? null
            : "GEF {$project->gef_project_id} is a draft, so its focal areas change on its page, and the approver sees them when it is sent for publishing.";
    }

    public function compare(array $snapshot, Project $project, ?int $subjectId): array
    {
        $from = FocalAreaList::describe($snapshot['from'] ?? []);
        $to = FocalAreaList::describe($snapshot['to'] ?? []);

        return [new ApprovalField(
            'Focal areas',
            $project->visibility === ProjectVisibility::Published ? $from : null,
            $project->visibility === ProjectVisibility::Published ? $to : "{$to} (the draft has {$from})",
        )];
    }

    public function whyNotApprovable(array $snapshot, Project $project, ?int $subjectId): ?string
    {
        return FocalAreaList::same($snapshot['from'] ?? [], $project->gef_focal_areas)
            ? null
            : "GEF {$project->gef_project_id}’s focal areas changed since this was sent, so it may no longer be right. Return it, so it can be sent again as the project is now.";
    }

    public function whatApprovingDoes(array $snapshot, Project $project): string
    {
        $to = FocalAreaList::describe($snapshot['to'] ?? []);

        return $project->visibility === ProjectVisibility::Published
            ? "GEF {$project->gef_project_id} shows {$to} as its focal areas on the public site at once."
            : "GEF {$project->gef_project_id} gets {$to} as its focal areas. It is a draft, so the public sees them once it is published.";
    }

    /**
     * @throws AuthorizationException when the approver may not publish the project's data
     * @throws ApprovalRefused when the snapshot's focal areas aren't valid any more
     */
    public function publish(User $approver, ApprovalItem $item, array $snapshot, Project $project): void
    {
        try {
            $areas = FocalAreaList::from($snapshot['to'] ?? null);
        } catch (InvalidFocalAreas $invalid) {
            throw new ApprovalRefused($invalid->getMessage().' Nothing was changed.', previous: $invalid);
        }

        $revision = $item->latestRevision;

        $this->focalAreas->apply($approver, $project, $areas, $revision->note, $revision->submitter, "item #{$item->id}");
    }
}
