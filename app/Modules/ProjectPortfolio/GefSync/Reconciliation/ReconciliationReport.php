<?php

namespace App\Modules\ProjectPortfolio\GefSync\Reconciliation;

use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExportRow;
use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExportSource;
use App\Modules\ProjectPortfolio\GefSync\Database\GefDatabaseNormaliser;
use App\Modules\ProjectPortfolio\GefSync\Database\GefDatabaseProject;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeStatus;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidActivity;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Models\SourceSnapshot;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Parsing\FeedValues;
use App\Modules\ProjectPortfolio\GefSync\Sync\LatestFeedFiles;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFieldText;
use App\Modules\ProjectPortfolio\Models\Project;

/**
 * Compares the portal's projects with GEF's feed (build plan, "Reconciliation"):
 * the projects on the portal's list that GEF's feed lacks, the new ones in
 * the feed that a clerk hasn't checked yet, and the reverse. GEF's feed is
 * its IATI files and its project database export (D21), and where both give
 * a project's status or grant and they differ, the portal shows IATI's (G6):
 * the report lists those too. It reads what the latest successful run
 * recorded, so it downloads nothing.
 */
final readonly class ReconciliationReport
{
    public function __construct(
        private GefSyncSettings $settings,
        private LatestFeedFiles $latestFiles,
        private GefDatabaseNormaliser $normaliser,
    ) {}

    /** Null until a successful run has read every one of GEF's files. */
    public function build(): ?Reconciliation
    {
        $files = $this->latestFiles->all();

        if (count($files) < count($this->settings->feeds)) {
            return null;
        }

        $export = $this->latestFiles->for(DatabaseExportSource::KEY);

        if ($export !== null) {
            $files[DatabaseExportSource::KEY] = $export;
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
                static fn (int|string $gefProjectId): ReconciledProject => new ReconciledProject((string) $gefProjectId, null, null, null, "The sync skipped it, or it waits for GEF to approve its concept: the run's warnings say why."),
                array_values($notInPortal),
            ),
            sourcesDiffer: $export === null ? [] : $this->sourcesDiffer(array_map('strval', $export->gef_project_ids ?? [])),
        );
    }

    /**
     * The projects in both of GEF's sources whose status or grant differ,
     * from the row of GEF's database the sync kept last.
     *
     * @param  list<string>  $inDatabase  the GEF project IDs in the latest export
     * @return list<ReconciledProject>
     */
    private function sourcesDiffer(array $inDatabase): array
    {
        $projects = Project::query()
            ->with('overrides')
            ->where('source', ProjectSource::Iati->value)
            ->whereNotNull('iati_identifier')
            ->whereIn('gef_project_id', $inDatabase)
            ->get()
            ->sortBy('gef_project_id', SORT_NATURAL);
        // Each project's latest row.
        $rows = SourceSnapshot::query()
            ->whereIn('id', SourceSnapshot::query()
                ->selectRaw('max(id)')
                ->where('feed', DatabaseExportSource::KEY)
                ->whereIn('project_id', $projects->modelKeys())
                ->groupBy('project_id'))
            ->pluck('payload', 'project_id');
        $lines = [];

        foreach ($projects as $project) {
            $database = $this->databaseProject($rows->get($project->id));

            if ($database === null) {
                continue;
            }

            $iatiStage = self::iatiValue($project, 'gef_stage', $project->gef_stage->value);
            $iatiGrant = self::iatiValue($project, 'gef_grant_usd', $project->gef_grant_usd);
            $differences = [];

            if ($database->stage !== null && $database->stage->value !== $iatiStage) {
                $differences[] = sprintf('status: IATI says %s, GEF’s database %s', SyncedFieldText::value('gef_stage', $iatiStage), $database->stage->label());
            }

            if ($database->grantUsd !== null && is_string($iatiGrant) && FeedValues::cents($database->grantUsd, 'grant') !== FeedValues::cents($iatiGrant, 'grant')) {
                $differences[] = sprintf('grant: IATI says %s, GEF’s database %s', SyncedFieldText::value('gef_grant_usd', $iatiGrant), SyncedFieldText::value('gef_grant_usd', $database->grantUsd));
            }

            if ($differences !== []) {
                $lines[] = $this->line($project, 'The portal shows IATI’s '.implode('; ', $differences).'.');
            }
        }

        return $lines;
    }

    /** IATI's value of a field: what the project shows, or GEF's kept beside a staff correction. */
    private static function iatiValue(Project $project, string $field, mixed $shown): mixed
    {
        $correction = $project->overrides->firstWhere('field', $field);

        return $correction === null ? $shown : $correction->gef_value;
    }

    /** The project in a kept row of GEF's database, read as the sync reads it; null when it no longer reads. */
    private function databaseProject(?string $payload): ?GefDatabaseProject
    {
        $values = is_string($payload) ? json_decode($payload, true) : null;

        if (! is_array($values) || array_filter($values, is_string(...)) !== $values) {
            return null;
        }

        try {
            return $this->normaliser->normalise(new DatabaseExportRow(0, $values));
        } catch (InvalidActivity) {
            return null;
        }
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
