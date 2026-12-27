<?php

namespace App\Modules\ProjectPortfolio\GefSync;

use App\Models\User;
use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExportFetcher;
use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExports;
use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExportSource;
use App\Modules\ProjectPortfolio\GefSync\Database\GefDatabaseNormaliser;
use App\Modules\ProjectPortfolio\GefSync\Database\GefDatabaseProject;
use App\Modules\ProjectPortfolio\GefSync\Database\ReadDatabaseExport;
use App\Modules\ProjectPortfolio\GefSync\Enums\FeedOrigin;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\Events\SyncRunFinished;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\GefSyncException;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidActivity;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidFeed;
use App\Modules\ProjectPortfolio\GefSync\Feed\FeedFetcher;
use App\Modules\ProjectPortfolio\GefSync\Feed\FetchedFeed;
use App\Modules\ProjectPortfolio\GefSync\Feed\KnownVersion;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRunFile;
use App\Modules\ProjectPortfolio\GefSync\Parsing\FeedValues;
use App\Modules\ProjectPortfolio\GefSync\Parsing\GefActivity;
use App\Modules\ProjectPortfolio\GefSync\Parsing\GefActivityNormaliser;
use App\Modules\ProjectPortfolio\GefSync\Parsing\IatiFeedReader;
use App\Modules\ProjectPortfolio\GefSync\Running\SyncLock;
use App\Modules\ProjectPortfolio\GefSync\Running\SyncRuns;
use App\Modules\ProjectPortfolio\GefSync\Sync\LatestFeedFiles;
use App\Modules\ProjectPortfolio\GefSync\Sync\ProjectReconciler;
use App\Modules\ProjectPortfolio\GefSync\Uploads\UploadedFeedFetcher;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Contracts\Events\Dispatcher;
use LogicException;
use Throwable;

/**
 * One GEF sync run (F01): fetch GEF's IATI files, downloading them only if
 * they changed, and GEF's project database export (D21), or take the files
 * an approver uploaded in their place; read the Kenyan activities and
 * projects; apply the changes by the review rules. Only one run happens at
 * a time. Every run is recorded in sync_runs, including failed ones, a
 * failed run changes no project, and SyncRunFinished announces the end of
 * each.
 */
final readonly class GefSync
{
    /** The most skipped-activity warnings kept with a run. */
    private const int MAX_WARNINGS = 200;

    public function __construct(
        private GefSyncSettings $settings,
        private FeedFetcher $fetcher,
        private DatabaseExportFetcher $exportFetcher,
        private IatiFeedReader $reader,
        private DatabaseExports $exports,
        private GefActivityNormaliser $normaliser,
        private ProjectReconciler $reconciler,
        private SyncLock $lock,
        private SyncRuns $runs,
        private LatestFeedFiles $latestFiles,
        private Dispatcher $events,
    ) {}

    /**
     * Records a run and does it now, in this process.
     *
     * @throws Throwable only for unexpected errors; the run is recorded as failed first
     */
    public function run(SyncTrigger $trigger, ?User $startedBy = null, ?string $reason = null): SyncRun
    {
        return $this->execute($this->runs->queue($trigger, $startedBy, $reason));
    }

    /**
     * Does a run recorded earlier, once another run has finished.
     *
     * @throws Throwable only for unexpected errors; the run is recorded as failed first
     */
    public function execute(SyncRun $run): SyncRun
    {
        if ($run->status !== SyncStatus::Queued) {
            throw new LogicException("Sync run #{$run->id} has already started.");
        }

        if (! $this->lock->acquire($this->settings->lockWaitSeconds)) {
            return $this->fail($run, 'Another GEF sync was still running, so this one did not start.');
        }

        try {
            $this->runs->closeAbandoned($run);

            return $this->perform($run);
        } finally {
            $this->lock->release();
        }
    }

    /** @throws Throwable only for unexpected errors; the run is recorded as failed first */
    private function perform(SyncRun $run): SyncRun
    {
        $run->forceFill(['status' => SyncStatus::Running, 'started_at' => now()])->save();

        try {
            $files = $this->fetchFiles($run->trigger === SyncTrigger::Upload ? UploadedFeedFetcher::forRun($run, $this->fetcher) : $this->fetcher);
            $export = $this->fetchExport($run);

            if ($this->noneChanged($files) && $this->exportUnchanged($export)) {
                foreach ($files as $file) {
                    $this->recordFile($run, $file);
                }

                $this->recordFile($run, FetchedFeed::notModified(DatabaseExportSource::KEY, $export->origin, $export->url));

                return $this->finish($run, SyncStatus::UpToDate);
            }

            [$activities, $idsInFeed, $warnings] = $this->readActivities($run, $this->downloadUnchanged($files));
            $read = $this->readExport($run, $export);
            $warnings = [
                ...$warnings,
                ...array_map(static fn (string $warning): string => DatabaseExportSource::KEY.": {$warning}", [...$read->warnings, ...$this->waitingForConcept($read, $activities)]),
            ];

            $run->forceFill([
                'activities' => count($activities),
                'activities_skipped' => count($warnings),
                'warnings' => array_slice($warnings, 0, self::MAX_WARNINGS),
            ]);

            $this->reconciler->reconcile(
                $run,
                $activities,
                $read->projects,
                // A project is Kenya's when either source says so (G1).
                array_values(array_unique([...$idsInFeed, ...$read->gefProjectIds])),
                // gef.org prepares the export as the run asks; an upload's date is unknown.
                $export->origin === FeedOrigin::GefWebsite ? now()->utc()->toDateString() : null,
            );

            return $this->finish($run, SyncStatus::Succeeded);
        } catch (GefSyncException $failure) {
            return $this->fail($run, $failure->getMessage());
        } catch (Throwable $failure) {
            $this->fail($run, 'The run stopped on an unexpected error. The application log has the details.');

            throw $failure;
        }
    }

    /** @return list<FetchedFeed> */
    private function fetchFiles(FeedFetcher $fetcher): array
    {
        $files = [];

        foreach ($this->settings->feeds as $feed) {
            $files[] = $fetcher->fetch($feed, $this->knownVersion($feed->key));
        }

        return $files;
    }

    /**
     * The export an approver uploaded for an upload run, or else a fresh one
     * from gef.org: gef.org prepares it anew for every download.
     */
    private function fetchExport(SyncRun $run): FetchedFeed
    {
        $upload = $run->trigger === SyncTrigger::Upload
            ? $run->uploads()->where('feed', DatabaseExportSource::KEY)->first()
            : null;

        return $upload === null
            ? $this->exportFetcher->fetch($this->settings->databaseExport)
            : FetchedFeed::downloaded(DatabaseExportSource::KEY, FeedOrigin::Upload, null, (string) $upload->content);
    }

    /** Whether the last successful run read this very export, the same way. */
    private function exportUnchanged(FetchedFeed $export): bool
    {
        $last = $this->latestFiles->for(DatabaseExportSource::KEY);

        return $last !== null
            && $last->sha256 === hash('sha256', (string) $export->body)
            && ($last->reader_version ?? 1) >= GefDatabaseNormaliser::READER_VERSION;
    }

    /** @param  list<FetchedFeed>  $files */
    private function noneChanged(array $files): bool
    {
        foreach ($files as $file) {
            if (! $file->notModified) {
                return false;
            }
        }

        return true;
    }

    /**
     * When one file changed, the run needs every file, to know which projects
     * are still in GEF's feed: download the unchanged ones in full.
     *
     * @param  list<FetchedFeed>  $files
     * @return list<FetchedFeed>
     */
    private function downloadUnchanged(array $files): array
    {
        $complete = [];

        foreach ($this->settings->feeds as $index => $feed) {
            $complete[] = $files[$index]->notModified ? $this->fetcher->fetch($feed, null) : $files[$index];
        }

        return $complete;
    }

    /**
     * The version of a file the last successful run processed; none when an
     * older normaliser read it, so the file is read again in full.
     */
    private function knownVersion(string $feed): ?KnownVersion
    {
        $file = $this->latestFiles->for($feed);

        if ($file === null || ($file->reader_version ?? 1) < GefActivityNormaliser::READER_VERSION) {
            return null;
        }

        return new KnownVersion($file->origin, $file->etag, $file->last_modified);
    }

    /**
     * @param  list<FetchedFeed>  $files
     * @return array{0: array<string, GefActivity>, 1: list<string>, 2: list<string>} the usable activities by GEF project ID, every GEF project ID seen, and the activities skipped and why
     */
    private function readActivities(SyncRun $run, array $files): array
    {
        $activities = [];
        $idsInFeed = [];
        $warnings = [];

        foreach ($files as $file) {
            try {
                $iati = $this->reader->read((string) $file->body);
            } catch (InvalidFeed $invalid) {
                throw new InvalidFeed("The {$file->key} file was refused. {$invalid->getMessage()}");
            }

            if ($iati->activities === []) {
                throw new InvalidFeed("The {$file->key} file holds no activities.");
            }

            $sourceAsOf = FeedValues::generatedOn($iati->generatedAt);
            $kept = 0;
            $idsInFile = [];

            foreach ($iati->activities as $rawXml) {
                try {
                    $activity = $this->normaliser->normalise($rawXml, $file->key, $sourceAsOf);
                } catch (InvalidActivity $invalid) {
                    $warnings[] = "{$file->key}: {$invalid->getMessage()}";

                    if ($invalid->gefProjectId !== null) {
                        $idsInFile[] = $invalid->gefProjectId;
                    }

                    continue;
                }

                if ($activity === null) {
                    continue;
                }

                $idsInFile[] = $activity->gefProjectId;

                if (isset($activities[$activity->gefProjectId])) {
                    $warnings[] = "{$file->key}: GEF project {$activity->gefProjectId} is also in the {$activities[$activity->gefProjectId]->feed} file; this copy was skipped.";

                    continue;
                }

                $activities[$activity->gefProjectId] = $activity;
                $kept++;
            }

            $idsInFile = array_values(array_unique($idsInFile));
            $idsInFeed = [...$idsInFeed, ...$idsInFile];
            $this->recordFile($run, $file, count($iati->activities), $kept, $iati->generatedAt, $idsInFile);
        }

        return [$activities, array_values(array_unique($idsInFeed)), $warnings];
    }

    /**
     * The projects only GEF's database lists that the portal doesn't add yet,
     * because GEF hasn't approved their concept (G2), so the run says why
     * they're missing.
     *
     * @param  array<string, GefActivity>  $activities
     * @return list<string>
     */
    private function waitingForConcept(ReadDatabaseExport $read, array $activities): array
    {
        $waiting = array_filter($read->projects, static fn (GefDatabaseProject $project): bool => $project->stage === null && ! isset($activities[$project->gefProjectId]));
        $inPortal = Project::query()->whereIn('gef_project_id', array_map('strval', array_keys($waiting)))->pluck('gef_project_id')->flip();

        return array_values(array_map(
            static fn (GefDatabaseProject $project): string => "GEF project {$project->gefProjectId} waits: GEF’s database says “{$project->gefStatus}”, and the portal adds a project once GEF approves its concept.",
            array_filter($waiting, static fn (GefDatabaseProject $project): bool => ! $inPortal->has($project->gefProjectId)),
        ));
    }

    /** Reads GEF's project database export and records it with the run's files. */
    private function readExport(SyncRun $run, FetchedFeed $export): ReadDatabaseExport
    {
        try {
            $read = $this->exports->read((string) $export->body);
        } catch (InvalidFeed $invalid) {
            throw new InvalidFeed("GEF’s project database export was refused. {$invalid->getMessage()}");
        }

        $this->recordFile(
            run: $run,
            file: $export,
            total: $read->rows,
            kept: count($read->projects),
            // gef.org prepares the export from its database as the run asks.
            generatedAt: $export->origin === FeedOrigin::GefWebsite ? now()->utc()->format('Y-m-d\TH:i:s') : null,
            gefProjectIds: $read->gefProjectIds,
            readerVersion: GefDatabaseNormaliser::READER_VERSION,
        );

        return $read;
    }

    /** @param  list<string>|null  $gefProjectIds */
    private function recordFile(SyncRun $run, FetchedFeed $file, ?int $total = null, ?int $kept = null, ?string $generatedAt = null, ?array $gefProjectIds = null, int $readerVersion = GefActivityNormaliser::READER_VERSION): void
    {
        $record = new SyncRunFile;
        $record->forceFill([
            'sync_run_id' => $run->id,
            'feed' => $file->key,
            'origin' => $file->origin,
            'url' => $file->url,
            'not_modified' => $file->notModified,
            'etag' => $file->etag,
            'last_modified' => $file->lastModified,
            'sha256' => $file->body === null ? null : hash('sha256', $file->body),
            'bytes' => $file->body === null ? null : strlen($file->body),
            'generated_at' => FeedValues::generatedAt($generatedAt),
            'activities_total' => $total,
            'activities_kept' => $kept,
            'gef_project_ids' => $gefProjectIds,
            'reader_version' => $gefProjectIds === null ? null : $readerVersion,
        ])->save();
    }

    private function finish(SyncRun $run, SyncStatus $status): SyncRun
    {
        $run->forceFill(['status' => $status, 'finished_at' => now()])->save();
        $this->events->dispatch(new SyncRunFinished($run));

        return $run;
    }

    private function fail(SyncRun $run, string $error): SyncRun
    {
        // The transaction was rolled back, so nothing the counts describe happened.
        $run->forceFill([
            'status' => SyncStatus::Failed,
            'error' => $error,
            'finished_at' => now(),
            'projects_created' => 0,
            'changes_applied' => 0,
            'changes_pending' => 0,
            'conflicts' => 0,
        ])->save();
        $this->events->dispatch(new SyncRunFinished($run));

        return $run;
    }
}
