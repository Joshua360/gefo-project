<?php

namespace App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\Pages;

use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\SyncRunActions;
use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\SyncRunResource;
use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExportSource;
use App\Modules\ProjectPortfolio\GefSync\Feed\FeedLabel;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRunFile;
use App\Modules\ProjectPortfolio\GefSync\Sync\LatestFeedFiles;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Arr;

final class ListSyncRuns extends ListRecords
{
    protected static string $resource = SyncRunResource::class;

    public function getTitle(): string
    {
        return 'GEF sync';
    }

    /** Where the portal's GEF data comes from now, and when it is next refreshed. */
    public function getSubheading(): string
    {
        $settings = app(GefSyncSettings::class);
        $latest = app(LatestFeedFiles::class);
        $files = $latest->all();
        $export = $latest->for(DatabaseExportSource::KEY);

        if ($export !== null) {
            $files[DatabaseExportSource::KEY] = $export;
        }

        $source = $files === []
            ? 'No run has read GEF’s files yet.'
            : 'The portal has GEF’s data from '.Arr::join(array_map(
                fn (string $feed, SyncRunFile $file): string => 'the '.lcfirst(FeedLabel::of($feed)).' '.($file->generated_at === null
                    ? '(no date in the file)'
                    : 'generated '.$file->generated_at->setTimezone(SyncRunResource::displayTimezone())->format('j M Y')),
                array_keys($files),
                $files,
            ), ', ', ' and ').'.';

        $zone = $settings->timezone === 'Africa/Nairobi' ? 'Nairobi time' : $settings->timezone;

        return "{$source} The sync runs every night at {$settings->nightlyAt} {$zone}; fetch now when you need GEF’s latest sooner.";
    }

    protected function getHeaderActions(): array
    {
        return [
            SyncRunActions::fetch(),
            SyncRunActions::upload(),
        ];
    }
}
