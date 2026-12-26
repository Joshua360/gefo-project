<?php

namespace App\Modules\AnalyticsIntelligence\Filament\Widgets;

use App\Modules\AnalyticsIntelligence\Totals\PortfolioBreakdowns;
use App\Modules\AnalyticsIntelligence\Totals\PortfolioRow;

/** The portfolio by GEF cycle, oldest first: each project counts once. */
final class PortfolioByCycle extends PortfolioTable
{
    protected static ?int $sort = 11;

    protected function heading(): string
    {
        return 'By cycle';
    }

    protected function description(): string
    {
        return 'Each project counts once, under the GEF cycle it belongs to. Open a line to see its projects.';
    }

    protected function groupLabel(): string
    {
        return 'Cycle';
    }

    protected function rows(PortfolioBreakdowns $breakdowns, array $figures): array
    {
        return $breakdowns->byCycle($figures);
    }

    protected function projectsFilters(PortfolioRow $row): ?array
    {
        return $row->isNone() ? null : ['cycle_id' => ['value' => $row->key]];
    }
}
