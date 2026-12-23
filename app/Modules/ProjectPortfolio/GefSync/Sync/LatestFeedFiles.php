<?php

namespace App\Modules\ProjectPortfolio\GefSync\Sync;

use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRunFile;
use Illuminate\Database\Eloquent\Builder;

/**
 * The newest copy of each of GEF's files that a successful run read in full:
 * what the portal's GEF data comes from now.
 */
final readonly class LatestFeedFiles
{
    public function __construct(private GefSyncSettings $settings) {}

    public function for(string $feed): ?SyncRunFile
    {
        return SyncRunFile::query()
            ->where('feed', $feed)
            ->where('not_modified', false)
            // Files read before their project IDs were recorded don't count,
            // so the first run after that change downloads them again.
            ->whereNotNull('gef_project_ids')
            ->whereHas('run', static function (Builder $run): void {
                $run->where('status', SyncStatus::Succeeded->value);
            })
            ->latest('id')
            ->first();
    }

    /** @return array<string, SyncRunFile> by feed; a feed no successful run has read is left out */
    public function all(): array
    {
        $files = [];

        foreach ($this->settings->feedKeys() as $feed) {
            $file = $this->for($feed);

            if ($file !== null) {
                $files[$feed] = $file;
            }
        }

        return $files;
    }
}
