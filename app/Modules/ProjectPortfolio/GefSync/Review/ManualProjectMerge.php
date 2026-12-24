<?php

namespace App\Modules\ProjectPortfolio\GefSync\Review;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Models\SourceSnapshot;
use App\Modules\ProjectPortfolio\GefSync\Parsing\GefActivity;
use App\Modules\ProjectPortfolio\GefSync\Sync\LatestFeedFiles;
use App\Modules\ProjectPortfolio\Models\Project;

/**
 * DC4: a project staff entered by hand joins the sync once GEF's feed has it
 * and every field that differed from GEF's is decided: GEF's value accepted,
 * or ours kept as a correction. From then on GEF's changes apply to it as to
 * any other project. Its IATI identifier always differs until accepted, since
 * only GEF sets it, so in practice a person makes the last decision.
 */
final readonly class ManualProjectMerge
{
    public function __construct(
        private LatestFeedFiles $files,
        private AuditTrail $audit,
    ) {}

    /** After staff decide one of the project's items. */
    public function afterDecision(Project $project, User $user): void
    {
        if ($this->isReady($project)) {
            $this->complete($project, $this->sourceAsOf($project), $user);
        }
    }

    /** After a sync compared the project with GEF's activity, and found nothing left to decide. */
    public function afterSync(Project $project, GefActivity $activity): void
    {
        if ($this->isReady($project)) {
            $this->complete($project, $activity->sourceAsOf, null);
        }
    }

    private function isReady(Project $project): bool
    {
        return $project->source === ProjectSource::Manual
            && $project->iati_identifier !== null
            && ! $project->gefSyncChanges()->open()->where('kind', SyncChangeKind::FieldChanged->value)->exists();
    }

    private function complete(Project $project, ?string $sourceAsOf, ?User $user): void
    {
        $project->forceFill(['source' => ProjectSource::Iati, 'gef_source_as_of' => $sourceAsOf])->save();

        $this->audit->record(AuditEvent::GefProjectMerged, $project, ['GEF_data_as_of' => $sourceAsOf ?? 'unknown'], $user);
    }

    /** The date of the newest of GEF's files the project is in. */
    private function sourceAsOf(Project $project): ?string
    {
        $feed = SourceSnapshot::query()->where('project_id', $project->id)->latest('id')->value('feed');

        return is_string($feed) ? $this->files->for($feed)?->generated_at?->toDateString() : null;
    }
}
