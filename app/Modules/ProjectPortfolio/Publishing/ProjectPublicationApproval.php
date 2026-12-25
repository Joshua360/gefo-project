<?php

namespace App\Modules\ProjectPortfolio\Publishing;

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\ApprovalField;
use App\Modules\BusinessProcesses\Approvals\ApprovalKind;
use App\Modules\BusinessProcesses\Approvals\ApprovalRefused;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\PublicProjectMapper;
use App\Modules\ProjectPortfolio\Support\Usd;
use Carbon\CarbonImmutable;

/**
 * Putting a draft project on the public site (step 9a, AP2). A clerk sends
 * it once the review queue has nothing about it; an approver approves it,
 * and ProjectPublishing publishes it. What the approver sees is what the
 * public would see: the data PublicProjectMapper gives the public pages.
 *
 * The people who decide new projects in the review queue (sync.resolve:
 * clerks, approvers and the super admin; DC2) send them on to an approver.
 * Taking a project off the public site stays immediate (ProjectPublishing::
 * unpublish), since it only removes public data and may be urgent.
 */
final readonly class ProjectPublicationApproval implements ApprovalKind
{
    public const string KEY = 'project_publication';

    /** What the public pages show of a project, with the label staff see. */
    private const array FIELDS = [
        'gefId' => 'GEF ID',
        'title' => 'Title',
        'cycle' => 'Cycle',
        'approvalStage' => 'Status',
        'implementingAgencies' => 'Implementing agencies',
        'focalAreas' => 'Focal areas',
        'gefGrantUsd' => 'GEF grant',
        'coFinancingUsd' => 'Co-financing',
        'startDate' => 'Start date',
        'endDate' => 'End date',
        'description' => 'Description',
        'correctedFields' => 'Differs from GEF',
        'inGefFeed' => 'In GEF’s public feed',
    ];

    public function __construct(
        private PublicProjectMapper $mapper,
        private ProjectPublishing $publishing,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Publish a project';
    }

    public function describe(array $snapshot, Project $project): string
    {
        return $project->source === ProjectSource::Manual ? 'Publish a project added by hand' : 'Publish a project';
    }

    public function submitPermission(): Permission
    {
        return Permission::SyncResolve;
    }

    public function needsReason(): bool
    {
        return false;
    }

    /** What the project would show: a project has no proposal, so $proposal is ignored. */
    public function snapshot(Project $project, ?int $subjectId, array $proposal = []): array
    {
        $data = get_object_vars($this->mapper->toData($project));

        return array_intersect_key($data, self::FIELDS);
    }

    public function proposal(array $snapshot): array
    {
        return [];
    }

    public function whyNotSubmittable(Project $project, ?int $subjectId): ?string
    {
        return $this->whyNotNow($project);
    }

    public function compare(array $snapshot, Project $project, ?int $subjectId): array
    {
        $public = $project->visibility === ProjectVisibility::Published ? $this->snapshot($project, null) : [];
        $fields = [];

        foreach (self::FIELDS as $key => $label) {
            $fields[] = new ApprovalField(
                $label,
                $public === [] ? null : self::show($key, $public[$key] ?? null),
                self::show($key, $snapshot[$key] ?? null),
            );
        }

        return $fields;
    }

    public function whyNotApprovable(array $snapshot, Project $project, ?int $subjectId): ?string
    {
        $why = $this->whyNotNow($project);

        if ($why !== null) {
            return $why;
        }

        $now = $this->snapshot($project, null);
        $changed = array_keys(array_filter(self::FIELDS, static fn (string $label, string $key): bool => ($snapshot[$key] ?? null) !== ($now[$key] ?? null), ARRAY_FILTER_USE_BOTH));

        if ($changed === []) {
            return null;
        }

        $labels = implode(', ', array_map(static fn (string $key): string => self::FIELDS[$key], $changed));

        return "GEF {$project->gef_project_id} changed after it was sent ({$labels}), so the public would see something nobody approved. Return it, so it can be sent again as it is now.";
    }

    public function whatApprovingDoes(array $snapshot, Project $project): string
    {
        return "GEF {$project->gef_project_id} goes on the public site at once: its page, the lists, the totals and the CSV export.";
    }

    public function publish(User $approver, ApprovalItem $item, array $snapshot, Project $project): void
    {
        try {
            $this->publishing->publish($approver, $project, "Approved in Approvals, item #{$item->id}.");
        } catch (PublishingRefused $refusal) {
            throw new ApprovalRefused($refusal->getMessage(), previous: $refusal);
        }
    }

    /** What stops a project going public now, whatever was sent. */
    private function whyNotNow(Project $project): ?string
    {
        if ($project->visibility === ProjectVisibility::Published) {
            return "GEF {$project->gef_project_id} is on the public site already.";
        }

        $waiting = $project->openReviewItems()->count();

        if ($waiting > 0) {
            return "GEF {$project->gef_project_id} has {$waiting} ".($waiting === 1 ? 'item' : 'items')
                .' waiting in the review queue. Decide '.($waiting === 1 ? 'it' : 'them').' first.';
        }

        return null;
    }

    /** A value as staff read it: amounts in USD, dates in words, lists joined; null when there is none. */
    private static function show(string $key, mixed $value): ?string
    {
        if ($key === 'inGefFeed') {
            return $value === false ? 'No' : 'Yes';
        }

        if ($key === 'correctedFields') {
            $labels = array_map(static fn (mixed $field): string => is_string($field) ? self::FIELDS[$field] ?? $field : '', is_array($value) ? $value : []);

            return $labels === [] ? 'None' : implode(', ', $labels);
        }

        if (is_array($value)) {
            $value = implode(', ', array_map(static fn (mixed $part): string => is_scalar($part) ? (string) $part : '', $value));
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return match ($key) {
            'gefGrantUsd', 'coFinancingUsd' => Usd::show($value),
            'startDate', 'endDate' => CarbonImmutable::parse($value)->format('j M Y'),
            default => $value,
        };
    }
}
