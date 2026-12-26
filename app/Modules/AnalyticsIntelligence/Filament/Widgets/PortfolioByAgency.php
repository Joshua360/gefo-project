<?php

namespace App\Modules\AnalyticsIntelligence\Filament\Widgets;

use App\Modules\AnalyticsIntelligence\Totals\PortfolioBreakdowns;
use App\Modules\AnalyticsIntelligence\Totals\PortfolioRow;

/** The portfolio by implementing agency: a joint project counts under each of its agencies. */
final class PortfolioByAgency extends PortfolioTable
{
    protected static ?int $sort = 15;

    protected function heading(): string
    {
        return 'By agency';
    }

    protected function description(): string
    {
        return 'By the GEF agency that implements each project. A joint project counts under each of its agencies, with its whole grant, so these lines can add up to more than the totals above.';
    }

    protected function groupLabel(): string
    {
        return 'Agency';
    }

    protected function rows(PortfolioBreakdowns $breakdowns, array $figures): array
    {
        return $breakdowns->byAgency($figures);
    }

    protected function projectsFilters(PortfolioRow $row): ?array
    {
        return $row->isNone() ? null : ['agency' => ['value' => $row->key]];
    }
}
