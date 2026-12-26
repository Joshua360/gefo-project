<?php

namespace App\Modules\AnalyticsIntelligence\Filament\Widgets;

use App\Modules\AnalyticsIntelligence\Totals\PortfolioBreakdowns;
use App\Modules\AnalyticsIntelligence\Totals\PortfolioRow;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectResource;

/** The portfolio by GEF focal area (step 10a): a project with several counts under each. */
final class PortfolioByFocalArea extends PortfolioTable
{
    protected static ?int $sort = 12;

    protected function heading(): string
    {
        return 'By focal area';
    }

    protected function description(): string
    {
        return 'A project with several focal areas counts under each, with its whole grant, so these lines add up to more than the totals above.';
    }

    protected function groupLabel(): string
    {
        return 'Focal area';
    }

    protected function rows(PortfolioBreakdowns $breakdowns, array $figures): array
    {
        return $breakdowns->byFocalArea($figures);
    }

    /** @return array<string, array{value: string}> */
    protected function projectsFilters(PortfolioRow $row): array
    {
        return ['focal_area' => ['value' => $row->isNone() ? ProjectResource::NO_FOCAL_AREAS : $row->key]];
    }
}
