<?php

namespace App\Modules\ProjectPortfolio\GefSync\Sync;

use App\Modules\ProjectPortfolio\Enums\FocalArea;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExportSource;
use App\Modules\ProjectPortfolio\GefSync\Database\GefDatabaseProject;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeStatus;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\SyncAborted;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Models\SourceSnapshot;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Parsing\AgencyReference;
use App\Modules\ProjectPortfolio\GefSync\Parsing\GefActivity;
use App\Modules\ProjectPortfolio\GefSync\Review\ManualProjectMerge;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Applies what a run read from GEF's sources to the projects, in one
 * transaction, following the review policy: GEF's IATI files and its project
 * database export, matched on the GEF project ID (D21). Every difference is
 * recorded in sync_changes; the raw activity and the export's row are kept
 * whenever they change. Projects are never deleted and never published here:
 * new ones are drafts, and one GEF hasn't approved the concept of yet isn't
 * created (G2).
 *
 * The review queue holds at most one open item per project and field, so a
 * decision always answers GEF's latest value: an item GEF has since changed
 * again, or no longer asks about, is closed as superseded.
 */
final readonly class ProjectReconciler
{
    public function __construct(
        private ReviewPolicy $policy,
        private GefSyncSettings $settings,
        private SyncedFieldWriter $writer,
        private ManualProjectMerge $merge,
        private GefDisbursementWriter $disbursements,
        private GefResultWriter $results,
    ) {}

    /**
     * @param  array<string, GefActivity>  $activities  keyed by GEF project ID
     * @param  array<string, GefDatabaseProject>  $databaseProjects  Kenya's projects in GEF's database export, keyed by GEF project ID
     * @param  list<string>  $idsInFeed  every GEF project ID in GEF's sources, including skipped ones
     * @param  string|null  $databaseAsOf  the date of GEF's database export: the "GEF data as of" date of projects only it lists
     *
     * @throws SyncAborted
     */
    public function reconcile(SyncRun $run, array $activities, array $databaseProjects, array $idsInFeed, ?string $databaseAsOf): void
    {
        DB::transaction(function () use ($run, $activities, $databaseProjects, $idsInFeed, $databaseAsOf): void {
            $leaving = Project::query()
                ->where('source', ProjectSource::Iati->value)
                ->whereNull('gef_left_feed_at')
                ->whereNotIn('gef_project_id', $idsInFeed)
                ->lockForUpdate()
                ->get();

            if ($leaving->count() > $this->settings->maxProjectsLeavingPerRun) {
                throw new SyncAborted(sprintf(
                    '%d projects would be marked as gone from GEF\'s feed at once, more than the limit of %d, so nothing was changed. Check GEF\'s files before running again.',
                    $leaving->count(),
                    $this->settings->maxProjectsLeavingPerRun,
                ));
            }

            $cycles = CycleLookup::fromDatabase();
            $agencies = AgencyLookup::fromDatabase();

            // IATI's activities in their files' order, then the projects only GEF's database lists.
            foreach (array_unique([...array_keys($activities), ...array_keys($databaseProjects)]) as $gefProjectId) {
                $gefProjectId = (string) $gefProjectId;
                $sources = new GefSources($gefProjectId, $activities[$gefProjectId] ?? null, $databaseProjects[$gefProjectId] ?? null);
                $project = Project::query()
                    ->with(['cycle', 'gefDatabaseCycle', 'implementingAgencies', 'locations', 'overrides', 'openReviewItems'])
                    ->where('gef_project_id', $gefProjectId)
                    ->lockForUpdate()
                    ->first();

                if ($project === null && $sources->stage() === null) {
                    // G2: GEF hasn't approved the concept yet, so the project waits.
                    continue;
                }

                $asOf = $sources->activity !== null ? $sources->activity->sourceAsOf : $databaseAsOf;
                $project = $project === null
                    ? $this->create($run, $sources, $asOf, $cycles, $agencies)
                    : $this->update($run, $project, $sources, $asOf, $cycles, $agencies);

                $this->snapshot($run, $project, $sources);
                $this->merge->afterSync($project, $asOf);
            }

            foreach ($leaving as $project) {
                $project->forceFill(['gef_left_feed_at' => now()])->save();
                $this->record($run, $project, SyncChangeKind::LeftFeed, SyncChangeStatus::Pending, note: 'No longer in GEF\'s feed. The project is kept, with a "No longer in GEF\'s feed" flag; a clerk acknowledges it.');
            }
        });
    }

    /**
     * A new draft, with GEF's cycle and focal areas where GEF's database
     * gives them, so the clerk who confirms it checks rather than types (G7).
     */
    private function create(SyncRun $run, GefSources $sources, ?string $asOf, CycleLookup $cycles, AgencyLookup $agencies): Project
    {
        [$known, $unknown] = $this->resolveAgencies($sources, $agencies);
        $databaseCycle = $cycles->byCode($sources->database?->cycleCode);
        $cycle = $databaseCycle ?? $cycles->forDate($sources->activity?->approvalDate);
        $focalAreas = $this->databaseFocalAreas($sources);
        $fields = SyncedFields::fromSources($sources, $cycle?->code, array_map(static fn (Agency $agency): string => $agency->code, $known));

        $project = new Project;
        $project->forceFill([
            ...array_intersect_key($fields, array_flip(SyncedFields::COLUMNS)),
            'gef_project_id' => $sources->gefProjectId,
            'source' => ProjectSource::Iati,
            'cycle_id' => $cycle?->id,
            'cycle_is_derived' => $cycle !== null,
            SyncedFields::FOCAL_AREAS => $focalAreas ?? [],
            'gef_database_focal_areas' => $focalAreas,
            'gef_database_cycle_id' => $databaseCycle?->id,
            'gef_source_as_of' => $asOf,
        ])->save();
        $project->setRelation('openReviewItems', new Collection);

        $this->writer->write($project, SyncedFields::IMPLEMENTING_AGENCIES, $fields[SyncedFields::IMPLEMENTING_AGENCIES]);

        if ($sources->activity !== null) {
            $this->writer->write($project, SyncedFields::LOCATIONS, $fields[SyncedFields::LOCATIONS]);
            $this->disbursements->write($project, $sources->activity->disbursements);
            $this->results->write($project, $sources->activity->results);
        }

        $run->projects_created++;
        $this->record($run, $project, SyncChangeKind::NewProject, SyncChangeStatus::Pending,
            new: ['title' => $sources->title(), 'feed' => $sources->feed()],
            note: ($sources->activity === null ? 'New in GEF\'s project database' : 'New in GEF\'s feed')
                .' and created as a draft. A clerk checks it against the master list before an approver publishes it.',
        );
        $this->recordUnknownAgencies($run, $project, $unknown);

        return $project;
    }

    private function update(SyncRun $run, Project $project, GefSources $sources, ?string $asOf, CycleLookup $cycles, AgencyLookup $agencies): Project
    {
        [$known, $unknown] = $this->resolveAgencies($sources, $agencies);
        $databaseCycle = $cycles->byCode($sources->database?->cycleCode);
        $incoming = SyncedFields::fromSources(
            $sources,
            $cycles->forDate($sources->activity?->approvalDate)?->code,
            array_map(static fn (Agency $agency): string => $agency->code, $known),
        );

        if ($databaseCycle !== null) {
            // GEF's database's cycle, compared below with staff's, replaces the one derived from dates.
            unset($incoming[SyncedFields::CYCLE]);
        }

        // IATI wins where both sources give a field (G6). While a project IATI
        // has listed is missing from its files, or skipped, IATI's last values
        // stand, so a bad night doesn't swap them for the database's and back.
        $iatiStands = $sources->activity === null && $project->iati_identifier !== null;

        if ($iatiStands) {
            $incoming = array_diff_key($incoming, array_flip(SyncedFields::IATI_FIRST));
        }

        // GEF's last values: where staff corrected a field, the GEF value kept with the correction.
        $current = SyncedFields::gefValues($project);
        $cycleIsOurs = $project->cycle_id !== null && ! $project->cycle_is_derived;

        foreach ($incoming as $field => $new) {
            $old = $current[$field];
            $waiting = $this->waiting($project, SyncChangeKind::FieldChanged, $field);

            if ($field === SyncedFields::CYCLE && $cycleIsOurs) {
                $waiting?->supersede('Staff confirmed the cycle, so the sync no longer changes it.');

                continue;
            }

            if (SyncedFields::same($old, $new)) {
                $waiting?->supersede("GEF's files no longer change this field (run #{$run->id}).");

                continue;
            }

            $decision = $this->policy->decide($project, $field, $old, $new);

            if ($decision->status !== SyncChangeStatus::Applied && $waiting !== null && SyncedFields::same($waiting->new_value, $new)) {
                // Already waiting for someone, so nightly runs don't queue it again.
                continue;
            }

            $waiting?->supersede($decision->status === SyncChangeStatus::Applied
                ? "Applied automatically in run #{$run->id}."
                : "GEF changed this field again, in run #{$run->id}.");

            if ($decision->status === SyncChangeStatus::Applied) {
                $this->writer->write($project, $field, $new);
            }

            $this->record($run, $project, SyncChangeKind::FieldChanged, $decision->status, $field, $old, $new, $decision->note);
        }

        $this->keptApart($run, $project, SyncedFields::FOCAL_AREAS, $this->databaseFocalAreas($sources));
        $this->keptApart($run, $project, SyncedFields::CYCLE, $databaseCycle?->code);

        if ($sources->activity !== null) {
            $this->writeGefFigures($run, $project, $sources->activity);
        }

        if (! $iatiStands) {
            $this->recordUnknownAgencies($run, $project, $unknown);
        }

        if ($project->gef_left_feed_at !== null) {
            $project->forceFill(['gef_left_feed_at' => null]);
            $this->waiting($project, SyncChangeKind::LeftFeed, null)?->supersede("Back in GEF's feed in run #{$run->id}.");
            $this->record($run, $project, SyncChangeKind::ReturnedToFeed, SyncChangeStatus::Applied, note: 'Back in GEF\'s feed.');
        }

        // IATI's date stays with IATI's values, and an uploaded export's date is unknown.
        if ($project->source === ProjectSource::Iati && ($sources->activity !== null || ($asOf !== null && ! $iatiStands))) {
            $project->forceFill(['gef_source_as_of' => $asOf]);
        }

        $project->save();

        return $project;
    }

    private function writeGefFigures(SyncRun $run, Project $project, GefActivity $activity): void
    {
        $payments = $this->disbursements->write($project, $activity->disbursements);

        if ($payments !== null) {
            $this->record($run, $project, SyncChangeKind::FieldChanged, SyncChangeStatus::Applied, GefDisbursementWriter::FIELD, $payments[0], $payments[1],
                'GEF’s list of payments changed. Applied: these are GEF’s own figures, shown beside what the agency reports.');
        }

        $results = $this->results->write($project, $activity->results);

        if ($results !== null) {
            $this->record($run, $project, SyncChangeKind::FieldChanged, SyncChangeStatus::Applied, GefResultWriter::FIELD, $results[0], $results[1],
                'GEF’s results changed. Applied: these are GEF’s own figures, shown beside the indicators staff track.');
        }
    }

    /**
     * Focal areas and the cycle from GEF's database. Staff set them too
     * (step 10a, confirming a new project), so GEF's value is kept beside
     * the portal's. The portal follows GEF while it shows GEF's last value,
     * or none, or a cycle derived from dates. Where staff chose another, the
     * sync asks once each time GEF's value changes, and never overwrites
     * theirs. Null when GEF's database gives none: staff's value stands, and
     * a cycle is derived from dates as before.
     */
    private function keptApart(SyncRun $run, Project $project, string $field, mixed $gefNew): void
    {
        $gefOld = SyncedFields::gefDatabaseValue($project, $field);
        $shown = $field === SyncedFields::CYCLE ? $project->cycle?->code : array_values($project->gef_focal_areas ?? []);
        $waiting = $this->waiting($project, SyncChangeKind::FieldChanged, $field);

        $this->writer->writeGefDatabaseValue($project, $field, $gefNew);

        if ($gefNew === null) {
            if ($field === SyncedFields::FOCAL_AREAS) {
                $waiting?->supersede("GEF's project database no longer gives focal areas (run #{$run->id}).");
            }

            return;
        }

        if (SyncedFields::same($shown, $gefNew)) {
            $waiting?->supersede("The portal shows GEF's value now (run #{$run->id}).");

            return;
        }

        $followsGef = $shown === null || $shown === [] || SyncedFields::same($shown, $gefOld)
            || ($field === SyncedFields::CYCLE && $project->cycle_is_derived);

        if ($followsGef) {
            $decision = $this->policy->decide($project, $field, $shown, $gefNew);
        } elseif (! SyncedFields::same($gefOld, $gefNew)) {
            $decision = new ReviewDecision(SyncChangeStatus::Pending, 'Staff chose another value, and GEF’s project database gives this one. Accept GEF’s, or keep the portal’s: the sync asks again only if GEF changes it.');
        } else {
            // Staff chose their own, and GEF's value hasn't changed since.
            return;
        }

        if ($decision->status !== SyncChangeStatus::Applied && $waiting !== null && SyncedFields::same($waiting->new_value, $gefNew)) {
            return;
        }

        $waiting?->supersede($decision->status === SyncChangeStatus::Applied
            ? "Applied automatically in run #{$run->id}."
            : "GEF changed this field again, in run #{$run->id}.");

        if ($decision->status === SyncChangeStatus::Applied) {
            $this->writer->write($project, $field, $gefNew);
        }

        $this->record($run, $project, SyncChangeKind::FieldChanged, $decision->status, $field, $shown, $gefNew, $decision->note);
    }

    /** @return list<string>|null the names of GEF's database's focal areas for the project; null when it gives none */
    private function databaseFocalAreas(GefSources $sources): ?array
    {
        $areas = array_map(static fn (FocalArea $area): string => $area->value, $sources->database->focalAreas ?? []);

        return $areas === [] ? null : $areas;
    }

    /**
     * IATI's implementing agencies, or else the names GEF's database gives.
     *
     * @return array{0: list<Agency>, 1: list<AgencyReference>} the agencies the portal knows, and the others
     */
    private function resolveAgencies(GefSources $sources, AgencyLookup $agencies): array
    {
        $known = [];
        $unknown = [];
        $references = $sources->activity !== null
            ? $sources->activity->implementingAgencies
            : array_map(static fn (string $name): AgencyReference => new AgencyReference(null, $name), $sources->database->agencies ?? []);

        foreach ($references as $reference) {
            $agency = $agencies->find($reference);

            if ($agency === null) {
                $unknown[] = $reference;
            } else {
                $known[$agency->id] = $agency;
            }
        }

        return [array_values($known), $unknown];
    }

    /** @param  list<AgencyReference>  $unknown */
    private function recordUnknownAgencies(SyncRun $run, Project $project, array $unknown): void
    {
        $references = array_map(static fn (AgencyReference $reference): array => $reference->toArray(), $unknown);

        foreach ($this->allWaiting($project, SyncChangeKind::UnknownAgency) as $waiting) {
            $stillUnknown = array_filter($references, static fn (array $reference): bool => SyncedFields::same($waiting->new_value, $reference));

            if ($stillUnknown === []) {
                $waiting->supersede("GEF no longer names this agency for the project, or the portal now knows it (run #{$run->id}).");
            }
        }

        foreach ($references as $reference) {
            $alreadyWaiting = array_filter(
                $this->allWaiting($project, SyncChangeKind::UnknownAgency),
                static fn (SyncChange $waiting): bool => SyncedFields::same($waiting->new_value, $reference),
            );

            if ($alreadyWaiting === []) {
                $this->record($run, $project, SyncChangeKind::UnknownAgency, SyncChangeStatus::Pending,
                    new: $reference,
                    note: 'GEF names an implementing agency the portal doesn\'t know. Link it to an agency the portal has, or add it.',
                );
            }
        }
    }

    /** The project's open item of this kind about this field, if one waits. */
    private function waiting(Project $project, SyncChangeKind $kind, ?string $field): ?SyncChange
    {
        foreach ($this->allWaiting($project, $kind) as $item) {
            if ($item->field === $field) {
                return $item;
            }
        }

        return null;
    }

    /**
     * The project's open items of a kind, from the ones loaded with it and
     * the ones this run added.
     *
     * @return list<SyncChange>
     */
    private function allWaiting(Project $project, SyncChangeKind $kind): array
    {
        return array_values($project->openReviewItems
            ->filter(static fn (SyncChange $item): bool => $item->kind === $kind && $item->isOpen())
            ->all());
    }

    /** Keeps the activity's XML and the export's row, each when it changed since GEF last sent it. */
    private function snapshot(SyncRun $run, Project $project, GefSources $sources): void
    {
        if ($sources->activity !== null) {
            $this->keep($run, $project, $sources->activity->feed, $sources->activity->rawXml, false);
        }

        if ($sources->database !== null) {
            $row = (string) json_encode($sources->database->source, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
            $this->keep($run, $project, DatabaseExportSource::KEY, $row, true);
        }
    }

    private function keep(SyncRun $run, Project $project, string $feed, string $payload, bool $fromDatabase): void
    {
        $sha256 = hash('sha256', $payload);
        $latest = SourceSnapshot::query()
            ->where('project_id', $project->id)
            ->where('feed', $fromDatabase ? '=' : '<>', DatabaseExportSource::KEY)
            ->latest('id')
            ->value('sha256');

        if ($latest === $sha256) {
            return;
        }

        $snapshot = new SourceSnapshot;
        $snapshot->forceFill([
            'sync_run_id' => $run->id,
            'project_id' => $project->id,
            'feed' => $feed,
            'sha256' => $sha256,
            'payload' => $payload,
        ])->save();
    }

    private function record(
        SyncRun $run,
        Project $project,
        SyncChangeKind $kind,
        SyncChangeStatus $status,
        ?string $field = null,
        mixed $old = null,
        mixed $new = null,
        ?string $note = null,
    ): void {
        $change = new SyncChange;
        $change->forceFill([
            'sync_run_id' => $run->id,
            'project_id' => $project->id,
            'kind' => $kind,
            'field' => $field,
            'old_value' => $old,
            'new_value' => $new,
            'status' => $status,
            'note' => $note,
        ])->save();

        if ($change->isOpen() && $project->relationLoaded('openReviewItems')) {
            $project->openReviewItems->push($change);
        }

        match ($status) {
            SyncChangeStatus::Applied => $run->changes_applied++,
            SyncChangeStatus::Pending => $run->changes_pending++,
            SyncChangeStatus::Conflict => $run->conflicts++,
            SyncChangeStatus::Resolved => throw new LogicException('The sync records what it finds; only the review queue and supersede() close items.'),
        };
    }
}
