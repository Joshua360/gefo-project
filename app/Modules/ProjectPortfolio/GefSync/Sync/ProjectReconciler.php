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
use App\Modules\ProjectPortfolio\GefSync\Parsing\FeedLocation;
use App\Modules\ProjectPortfolio\GefSync\Parsing\GefActivity;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * Applies what a run read from GEF's files to the projects, in one
 * transaction, following the review policy. Every difference is recorded in
 * sync_changes; the raw activity is kept whenever it changes. Projects are
 * never deleted and never published here: new ones are drafts.
 */
final readonly class ProjectReconciler
{
    public function __construct(
        private ReviewPolicy $policy,
        private GefSyncSettings $settings,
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
                    ->with(['cycle', 'implementingAgencies', 'locations', 'overrides'])
                    ->where('gef_project_id', $activity->gefProjectId)
                    ->lockForUpdate()
                    ->first();

                $project = $project === null
                    ? $this->create($run, $activity, $cycles, $agencies)
                    : $this->update($run, $project, $activity, $cycles, $agencies);

                $this->snapshot($run, $project, $activity);
            }

            foreach ($leaving as $project) {
                $project->forceFill(['gef_left_feed_at' => now()])->save();
                $this->record($run, $project, SyncChangeKind::LeftFeed, SyncChangeStatus::Applied, note: 'No longer in GEF\'s feed. The project is kept and flagged.');
            }
        });
    }

    private function create(SyncRun $run, GefActivity $activity, CycleLookup $cycles, AgencyLookup $agencies): Project
    {
        [$known, $unknown] = $this->resolveAgencies($activity, $agencies);
        $cycle = $cycles->forDate($activity->approvalDate);
        $fields = SyncedFields::fromActivity($activity, $cycle?->code, []);

        $project = new Project;
        $project->forceFill([
            ...array_intersect_key($fields, array_flip(SyncedFields::COLUMNS)),
            'gef_project_id' => $activity->gefProjectId,
            'source' => ProjectSource::Iati,
            'cycle_id' => $cycle?->id,
            'cycle_is_derived' => $cycle !== null,
            'gef_source_as_of' => $activity->sourceAsOf,
        ])->save();

        $project->implementingAgencies()->sync(array_map(static fn (Agency $agency): int => $agency->id, $known));
        $this->replaceLocations($project, $activity->locations);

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
        $current = SyncedFields::fromProject($project);
        $cycleIsOurs = $project->cycle_id !== null && ! $project->cycle_is_derived;

        foreach ($incoming as $field => $new) {
            $old = $current[$field];

            if (SyncedFields::same($old, $new) || ($field === SyncedFields::CYCLE && $cycleIsOurs)) {
                continue;
            }

            $decision = $this->policy->decide($project, $field, $old, $new);

            if ($decision->status === SyncChangeStatus::Applied) {
                $this->apply($project, $field, $new, $activity, $known, $cycles);
            } elseif ($this->alreadyWaiting($project, SyncChangeKind::FieldChanged, $field, $new)) {
                continue;
            }

            $this->record($run, $project, SyncChangeKind::FieldChanged, $decision->status, $field, $old, $new, $decision->note);
        }

        $this->recordUnknownAgencies($run, $project, $unknown);

        if ($project->gef_left_feed_at !== null) {
            $project->forceFill(['gef_left_feed_at' => null]);
            $this->record($run, $project, SyncChangeKind::ReturnedToFeed, SyncChangeStatus::Applied, note: 'Back in GEF\'s feed.');
        }

        if ($project->source === ProjectSource::Iati) {
            $project->forceFill(['gef_source_as_of' => $activity->sourceAsOf]);
        }

        $project->save();

        return $project;
    }

    /**
     * @param  list<Agency>  $known
     */
    private function apply(Project $project, string $field, mixed $value, GefActivity $activity, array $known, CycleLookup $cycles): void
    {
        match ($field) {
            SyncedFields::CYCLE => $project->forceFill([
                'cycle_id' => $cycles->byCode(is_string($value) ? $value : null)?->id,
                'cycle_is_derived' => $value !== null,
            ]),
            SyncedFields::IMPLEMENTING_AGENCIES => $project->implementingAgencies()->sync(
                array_map(static fn (Agency $agency): int => $agency->id, $known),
            ),
            SyncedFields::LOCATIONS => $this->replaceLocations($project, $activity->locations),
            default => $project->forceFill([$field => $value]),
        };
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
        foreach ($unknown as $reference) {
            if (! $this->alreadyWaiting($project, SyncChangeKind::UnknownAgency, null, $reference->toArray())) {
                $this->record($run, $project, SyncChangeKind::UnknownAgency, SyncChangeStatus::Pending,
                    new: $reference->toArray(),
                    note: 'GEF names an implementing agency the portal doesn\'t know. Add it, or record its IATI reference on an existing agency.',
                );
            }
        }
    }

    /** @param  list<FeedLocation>  $locations */
    private function replaceLocations(Project $project, array $locations): void
    {
        $project->locations()->where('source', ProjectSource::Iati->value)->delete();
        $project->locations()->createMany(array_map(static fn (FeedLocation $location): array => [
            'source' => ProjectSource::Iati,
            'name' => $location->name,
            'latitude' => $location->latitude,
            'longitude' => $location->longitude,
        ], $locations));
    }

    /** Whether the same change already waits in the review queue, so nightly runs don't repeat it. */
    private function alreadyWaiting(Project $project, SyncChangeKind $kind, ?string $field, mixed $new): bool
    {
        return $project->gefSyncChanges()
            ->where('kind', $kind->value)
            ->where('field', $field)
            ->whereIn('status', [SyncChangeStatus::Pending->value, SyncChangeStatus::Conflict->value])
            ->get()
            ->contains(static fn (SyncChange $change): bool => SyncedFields::same($change->new_value, $new));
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

        match ($status) {
            SyncChangeStatus::Applied => $run->changes_applied++,
            SyncChangeStatus::Pending => $run->changes_pending++,
            SyncChangeStatus::Conflict => $run->conflicts++,
        };
    }
}
