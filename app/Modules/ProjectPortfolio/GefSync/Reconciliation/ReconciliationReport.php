<?php

namespace App\Modules\ProjectPortfolio\GefSync\Reconciliation;

use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeStatus;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Sync\LatestFeedFiles;
use App\Modules\ProjectPortfolio\Models\Project;

/**
 * Compares the portal's projects with GEF's feed (build plan, "Reconciliation"):
 * the projects on the portal's list that GEF's feed lacks, the new ones in
 * the feed that a clerk hasn't checked yet, and the reverse. It reads the
 * project IDs the latest successful run recorded, so it downloads nothing.
 */
final readonly class ReconciliationReport
{
    public function __construct(
        private GefSyncSettings $settings,
        private LatestFeedFiles $latestFiles,
    ) {}

    /** Null until a successful run has read every one of GEF's files. */
    public function build(): ?Reconciliation
    {
        $files = $this->latestFiles->all();

        if (count($files) < count($this->settings->feeds)) {
            return null;
        }

        $inFeed = [];

        foreach ($files as $file) {
            foreach ($file->gef_project_ids ?? [] as $gefProjectId) {
                $inFeed[(string) $gefProjectId] = true;
            }
        }

        $awaiting = SyncChange::query()
            ->where('kind', SyncChangeKind::NewProject->value)
            ->where('status', SyncChangeStatus::Pending->value)
            ->pluck('project_id')
            ->flip();

        $missingFromPortal = $inFeed;
        $matched = 0;
        $notInFeed = [];
        $awaitingClerk = [];

        $projects = Project::query()
            ->get(['id', 'gef_project_id', 'gef_title', 'source', 'visibility', 'gef_left_feed_at'])
            ->sortBy('gef_project_id', SORT_NATURAL);

        foreach ($projects as $project) {
            if (! isset($inFeed[$project->gef_project_id])) {
                $notInFeed[] = $this->line($project, match (true) {
                    $project->source === ProjectSource::Manual => "Entered by staff. Not in GEF's public feed.",
                    $project->gef_left_feed_at !== null => "Left GEF's feed on {$project->gef_left_feed_at->toDateString()}.",
                    default => "Not in GEF's latest files.",
                });

                continue;
            }

            unset($missingFromPortal[$project->gef_project_id]);

            if ($awaiting->has($project->id)) {
                $awaitingClerk[] = $this->line($project, 'New in GEF\'s feed and saved as a draft. A clerk checks it against the master list.');
            } else {
                $matched++;
            }
        }

        $notInPortal = array_keys($missingFromPortal);
        natsort($notInPortal);

        return new Reconciliation(
            files: $files,
            inFeed: count($inFeed),
            matched: $matched,
            notInFeed: $notInFeed,
            awaitingClerk: $awaitingClerk,
            notInPortal: array_map(
                static fn (int|string $gefProjectId): ReconciledProject => new ReconciledProject((string) $gefProjectId, null, null, null, "The sync skipped it: the run's warnings say why."),
                array_values($notInPortal),
            ),
        );
    }

    private function line(Project $project, string $note): ReconciledProject
    {
        return new ReconciledProject(
            $project->gef_project_id,
            $project->gef_title,
            $project->source->value,
            $project->visibility->value,
            $note,
        );
    }
}
