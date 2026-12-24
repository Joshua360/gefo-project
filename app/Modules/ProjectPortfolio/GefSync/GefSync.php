<?php

namespace App\Modules\ProjectPortfolio\GefSync;

use App\Models\User;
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
use Illuminate\Contracts\Events\Dispatcher;
use LogicException;
use Throwable;

/**
 * One GEF sync run (F01): fetch GEF's files, downloading them only if they
 * changed, or take the files an approver uploaded; read the Kenyan
 * activities; apply the changes by the review rules. Only one run happens at
 * a time. Every run is recorded in sync_runs, including failed ones, a failed
 * run changes no project, and SyncRunFinished announces the end of each.
 */
final readonly class GefSync
{
    /** The most skipped-activity warnings kept with a run. */
    private const int MAX_WARNINGS = 200;

    public function __construct(
        private GefSyncSettings $settings,
        private FeedFetcher $fetcher,
        private IatiFeedReader $reader,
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
            $files = $this->fetchFiles($run->trigger === SyncTrigger::Upload ? UploadedFeedFetcher::forRun($run) : $this->fetcher);

            if ($this->noneChanged($files)) {
                foreach ($files as $file) {
                    $this->recordFile($run, $file);
                }

                return $this->finish($run, SyncStatus::UpToDate);
            }

            [$activities, $idsInFeed] = $this->readActivities($run, $this->downloadUnchanged($files));
            $this->reconciler->reconcile($run, $activities, $idsInFeed);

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
     * @return array{0: array<string, GefActivity>, 1: list<string>} the usable activities by GEF project ID, and every GEF project ID seen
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

        $run->forceFill([
            'activities' => count($activities),
            'activities_skipped' => count($warnings),
            'warnings' => array_slice($warnings, 0, self::MAX_WARNINGS),
        ]);

        return [$activities, array_values(array_unique($idsInFeed))];
    }

    /** @param  list<string>|null  $gefProjectIds */
    private function recordFile(SyncRun $run, FetchedFeed $file, ?int $total = null, ?int $kept = null, ?string $generatedAt = null, ?array $gefProjectIds = null): void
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
            'reader_version' => $gefProjectIds === null ? null : GefActivityNormaliser::READER_VERSION,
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
