<?php

namespace App\Modules\AnalyticsIntelligence\Filament;

use App\Modules\AnalyticsIntelligence\Star\StarArea;
use App\Modules\AnalyticsIntelligence\Star\StarCycles;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Support\Usd;
use Filament\Forms\Components\TextInput;

/** How STAR figures read on staff screens (step 10e). */
final class StarText
{
    /** What an amount field accepts: digits, commas and spaces, then at most two decimals. */
    public const string AMOUNT_PATTERN = '/^\s*[0-9][0-9, ]*(\.[0-9]{1,2})?\s*$/';

    /** "Biodiversity USD 4,000,000.00 · Climate Change USD 0.00 · …", or why there is none. */
    public static function use(Project $project): string
    {
        $why = StarCycles::whyNone($project);

        if ($why !== null) {
            return $why;
        }

        $use = $project->starUse;

        if ($use === null) {
            return 'Not entered yet, so the project counts as programming nothing.';
        }

        return implode(' · ', array_map(
            fn (StarArea $area): string => $area->label().' '.Usd::format($use->cents($area)),
            StarArea::cases(),
        ));
    }

    /** "USD 1,000,000.00 left", "USD 250,000.00 over", or "Not entered". */
    public static function remaining(?int $cents): string
    {
        return match (true) {
            $cents === null => 'Not entered',
            $cents < 0 => Usd::format(-$cents).' over',
            default => Usd::format($cents).' left',
        };
    }

    /** "Allocated USD 8,000,000.00 · programmed USD 7,000,000.00". */
    public static function allocatedAndProgrammed(?int $allocated, int $programmed): string
    {
        return ($allocated === null ? '' : 'Allocated '.Usd::format($allocated).' · ').'programmed '.Usd::format($programmed);
    }

    /** An amount field for one STAR focal area. */
    public static function amountField(StarArea $area, string $label, bool $required): TextInput
    {
        return TextInput::make($area->value)
            ->label($label)
            ->prefix('USD')
            ->required($required)
            ->maxLength(24)
            ->regex(self::AMOUNT_PATTERN);
    }
}
