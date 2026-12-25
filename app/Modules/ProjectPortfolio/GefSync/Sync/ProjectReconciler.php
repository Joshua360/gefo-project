<?php

namespace App\Modules\ProjectPortfolio\GefSync\Sync;

use App\Modules\ProjectPortfolio\Enums\ProjectSource;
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
 * Applies what a run read from GEF's files to the projects, in one
 * transaction, following the review policy. Every difference is recorded in
 * sync_changes; the raw activity is kept whenever it changes. Projects are
 * never deleted and never published here: new ones are drafts.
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
     * @param  list<string>  $idsInFeed  every GEF project ID in the files, including skipped activities
     *
     * @throws SyncAborted
     */
    public function reconcile(SyncRun $run, array $activities, array $idsInFeed): void
    {
        DB::transaction(function () use ($run, $activities, $idsInFeed): void {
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

            foreach ($activities as $activity) {
                $project = Project::query()
                    ->with(['cycle', 'implementingAgencies', 'locations', 'overrides', 'openReviewItems'])
                    ->where('gef_project_id', $activity->gefProjectId)
                    ->lockForUpdate()
                    ->first();

                $project = $project === null
                    ? $this->create($run, $activity, $cycles, $agencies)
                    : $this->update($run, $project, $activity, $cycles, $agencies);

                $this->snapshot($run, $project, $activity);
                $this->merge->afterSync($project, $activity);
            }

            foreach ($leaving as $project) {
                $project->forceFill(['gef_left_feed_at' => now()])->save();
                $this->record($run, $project, SyncChangeKind::LeftFeed, SyncChangeStatus::Pending, note: 'No longer in GEF\'s feed. The project is kept, with a "No longer in GEF\'s feed" flag; a clerk acknowledges it.');
            }
        });
    }

    private function create(SyncRun $run, GefActivity $activity, CycleLookup $cycles, AgencyLookup $agencies): Project
    {
        [$known, $unknown] = $this->resolveAgencies($activity, $agencies);
        $cycle = $cycles->forDate($activity->approvalDate);
        $fields = SyncedFields::fromActivity($activity, $cycle?->code, array_map(static fn (Agency $agency): string => $agency->code, $known));

        $project = new Project;
        $project->forceFill([
            ...array_intersect_key($fields, array_flip(SyncedFields::COLUMNS)),
            'gef_project_id' => $activity->gefProjectId,
            'source' => ProjectSource::Iati,
            'cycle_id' => $cycle?->id,
            'cycle_is_derived' => $cycle !== null,
            'gef_source_as_of' => $activity->sourceAsOf,
        ])->save();
        $project->setRelation('openReviewItems', new Collection);

        $this->writer->write($project, SyncedFields::IMPLEMENTING_AGENCIES, $fields[SyncedFields::IMPLEMENTING_AGENCIES]);
        $this->writer->write($project, SyncedFields::LOCATIONS, $fields[SyncedFields::LOCATIONS]);
        $this->disbursements->write($project, $activity->disbursements);
        $this->results->write($project, $activity->results);

        $run->projects_created++;
        $this->record($run, $project, SyncChangeKind::NewProject, SyncChangeStatus::Pending,
            new: ['title' => $activity->title, 'feed' => $activity->feed],
            note: 'New in GEF\'s feed and created as a draft. A clerk checks it against the master list before an approver publishes it.',
        );
        $this->recordUnknownAgencies($run, $project, $unknown);

        return $project;
    }

    private function update(SyncRun $run, Project $project, GefActivity $activity, CycleLookup $cycles, AgencyLookup $agencies): Project
    {
        [$known, $unknown] = $this->resolveAgencies($activity, $agencies);
        $incoming = SyncedFields::fromActivity(
            $activity,
            $cycles->forDate($activity->approvalDate)?->code,
            array_map(static fn (Agency $agency): string => $agency->code, $known),
        );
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

        $this->recordUnknownAgencies($run, $project, $unknown);

        if ($project->gef_left_feed_at !== null) {
            $project->forceFill(['gef_left_feed_at' => null]);
            $this->waiting($project, SyncChangeKind::LeftFeed, null)?->supersede("Back in GEF's feed in run #{$run->id}.");
            $this->record($run, $project, SyncChangeKind::ReturnedToFeed, SyncChangeStatus::Applied, note: 'Back in GEF\'s feed.');
        }

        if ($project->source === ProjectSource::Iati) {
            $project->forceFill(['gef_source_as_of' => $activity->sourceAsOf]);
        }

        $project->save();

        return $project;
    }

    /**
     * @return array{0: list<Agency>, 1: list<AgencyReference>} the agencies the portal knows, and the others
     */
    private function resolveAgencies(GefActivity $activity, AgencyLookup $agencies): array
    {
        $known = [];
        $unknown = [];

        foreach ($activity->implementingAgencies as $reference) {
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

    private function snapshot(SyncRun $run, Project $project, GefActivity $activity): void
    {
        $latest = SourceSnapshot::query()->where('project_id', $project->id)->latest('id')->value('sha256');

        if ($latest === $activity->sha256) {
            return;
        }

        $snapshot = new SourceSnapshot;
        $snapshot->forceFill([
            'sync_run_id' => $run->id,
            'project_id' => $project->id,
            'feed' => $activity->feed,
            'sha256' => $activity->sha256,
            'payload' => $activity->rawXml,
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
