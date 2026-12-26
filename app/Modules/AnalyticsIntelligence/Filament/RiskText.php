<?php

namespace App\Modules\AnalyticsIntelligence\Filament;

use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\SyncRunResource;
use Carbon\CarbonInterface;

/** How the risk flags' screens word times: in Nairobi, as every staff screen does. */
final class RiskText
{
    /** "26 Dec 2026, 09:00" */
    public static function moment(?CarbonInterface $moment): string
    {
        return $moment === null ? '' : $moment->setTimezone(SyncRunResource::displayTimezone())->format('j M Y, H:i');
    }

    /** "Can’t check: no milestones; no PIR ratings." */
    public static function cannotCheck(?string $missing): ?string
    {
        return $missing === null ? null : "Can’t check fully: {$missing}.";
    }
}
