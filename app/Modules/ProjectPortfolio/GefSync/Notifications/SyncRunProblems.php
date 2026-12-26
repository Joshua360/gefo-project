<?php

namespace App\Modules\ProjectPortfolio\GefSync\Notifications;

use App\Modules\ProjectPortfolio\GefSync\Enums\FeedOrigin;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\Feed\FeedLabel;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRunFile;
use App\Modules\ProjectPortfolio\GefSync\Sync\LatestFeedFiles;
use Illuminate\Support\Arr;

/**
 * What about a finished run needs someone's attention: it failed, GEF's host
 * was down, files were uploaded by hand, or GEF's data has grown old.
 */
final readonly class SyncRunProblems
{
    public function __construct(
        private GefSyncSettings $settings,
        private LatestFeedFiles $latestFiles,
    ) {}

    /** @return list<string> one sentence each; empty when all is well */
    public function of(SyncRun $run): array
    {
        $problems = [];

        if ($run->status === SyncStatus::Failed) {
            $problems[] = 'The run failed: '.$run->error;
        }

        if ($run->trigger === SyncTrigger::Upload) {
            // An approver may upload only the files that couldn't be downloaded.
            $uploaded = $run->uploads()->orderBy('id')->pluck('feed')
                ->map(static fn (string $feed): string => 'the '.lcfirst(FeedLabel::of($feed)))
                ->all();

            $problems[] = sprintf(
                '%s uploaded %s by hand instead of downloading %s. Reason given: %s',
                $run->startedBy === null ? 'A server operator' : $run->startedBy->name,
                Arr::join($uploaded, ', ', ' and '),
                count($uploaded) === 1 ? 'it' : 'them',
                $run->reason ?? '(none)',
            );
        }

        foreach ($run->files as $file) {
            if ($file->origin === FeedOrigin::IatiCopy) {
                $problems[] = "GEF's host could not be reached, so the {$file->feed} file came from IATI's cached copy. Check that GEF still publishes it at the configured address.";
            }
        }

        $stale = $this->staleData($run);

        if ($stale !== null) {
            $problems[] = $stale;
        }

        return $problems;
    }

    /**
     * Said once, by the first run that finds the data older than the limit,
     * not by every run after it.
     */
    private function staleData(SyncRun $run): ?string
    {
        if (! in_array($run->status, [SyncStatus::Succeeded, SyncStatus::UpToDate], true) || $run->finished_at === null) {
            return null;
        }

        $oldest = collect($this->latestFiles->all())
            ->filter(static fn (SyncRunFile $file): bool => $file->generated_at !== null)
            ->sortBy(static fn (SyncRunFile $file): int => (int) $file->generated_at?->getTimestamp())
            ->first();

        if ($oldest === null || $oldest->generated_at === null) {
            return null;
        }

        $staleFrom = $oldest->generated_at->addDays($this->settings->staleDataDays);

        if ($run->finished_at->lessThan($staleFrom)) {
            return null;
        }

        $previous = SyncRun::query()
            ->whereIn('status', [SyncStatus::Succeeded->value, SyncStatus::UpToDate->value])
            ->where('id', '<', $run->id)
            ->latest('id')
            ->first();

        if ($previous?->finished_at !== null && $previous->finished_at->greaterThanOrEqualTo($staleFrom)) {
            return null;
        }

        return sprintf(
            "GEF's data is %d days old: GEF generated its %s file on %s. GEF regenerates its files from time to time; if this goes on, ask the GEF Secretariat.",
            (int) $oldest->generated_at->diffInDays($run->finished_at),
            $oldest->feed,
            $oldest->generated_at->toFormattedDateString(),
        );
    }
}
