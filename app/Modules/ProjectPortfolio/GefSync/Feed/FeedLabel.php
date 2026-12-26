<?php

namespace App\Modules\ProjectPortfolio\GefSync\Feed;

use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExportSource;

/** What staff call each of GEF's files: "Kenya file", or "Project database export". */
final class FeedLabel
{
    public static function of(string $feed): string
    {
        return $feed === DatabaseExportSource::KEY ? 'Project database export' : ucfirst($feed).' file';
    }

    /** What a file's count is of: IATI files hold activities, the export projects. */
    public static function items(string $feed): string
    {
        return $feed === DatabaseExportSource::KEY ? 'projects' : 'activities';
    }
}
