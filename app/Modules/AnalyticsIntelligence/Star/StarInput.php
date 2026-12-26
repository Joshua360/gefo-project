<?php

namespace App\Modules\AnalyticsIntelligence\Star;

use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\MonitoringEvaluation\Tracking\TrackingRefused;

/**
 * What a STAR allocation or a project's STAR use may say (step 10e): amounts
 * in US dollars and cents, never negative, checked the same way whichever
 * screen sends them.
 */
final class StarInput
{
    /**
     * An allocation, or null when the OFP hasn't entered it: "8000000.00".
     *
     * @throws StarRefused
     */
    public static function allocation(mixed $value, StarArea $area): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : self::amount($value, "{$area->label()} allocation");
    }

    /**
     * A project's STAR use in one area, which every area needs, 0 included.
     *
     * @throws StarRefused
     */
    public static function use(mixed $value, StarArea $area): string
    {
        $value = is_string($value) ? trim($value) : '';

        if ($value === '') {
            throw new StarRefused("Give the {$area->label()} STAR use, or 0 if the project uses none. Nothing was changed.");
        }

        return self::amount($value, "{$area->label()} STAR use");
    }

    /** @throws StarRefused */
    public static function note(?string $note): ?string
    {
        try {
            return TrackingInput::note($note, false, 'note');
        } catch (TrackingRefused $refusal) {
            throw new StarRefused($refusal->getMessage());
        }
    }

    /** @throws StarRefused */
    private static function amount(string $value, string $what): string
    {
        try {
            return TrackingInput::amount($value);
        } catch (TrackingRefused) {
            throw new StarRefused("Give the {$what} in US dollars, such as 1250000 or 1250000.50. Nothing was changed.");
        }
    }
}
