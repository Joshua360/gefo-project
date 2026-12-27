<?php

namespace App\Modules\AnalyticsIntelligence\Filament\Widgets;

use App\Modules\AnalyticsIntelligence\Figures\PortfolioFigures;
use App\Modules\AnalyticsIntelligence\Figures\PortfolioScope;
use App\Modules\AnalyticsIntelligence\Figures\ProjectFigures;
use App\Modules\AnalyticsIntelligence\Filament\PortfolioText;
use App\Modules\AnalyticsIntelligence\Totals\PortfolioBreakdowns;
use App\Modules\AnalyticsIntelligence\Totals\PortfolioRow;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectResource;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * A breakdown of the portfolio on the dashboard (AP3, step 10b): one line
 * per group, with what its projects add up to. Each line opens the Projects
 * list with just those projects, for checking. Every project in the portal
 * counts by default; a filter keeps only the published ones. The amounts are
 * Kenya's money, and the last column the whole grants the totals leave out
 * (step 3e, G3 and G4).
 */
abstract class PortfolioTable extends TableWidget
{
    use ShowsDashboardFigures;

    protected int|string|array $columnSpan = 'full';

    abstract protected function heading(): string;

    abstract protected function description(): string;

    /** The heading of the first column: "Cycle", "Focal area" or "Agency". */
    abstract protected function groupLabel(): string;

    /**
     * @param  list<ProjectFigures>  $figures
     * @return list<PortfolioRow>
     */
    abstract protected function rows(PortfolioBreakdowns $breakdowns, array $figures): array;

    /**
     * The Projects list's filters that show a line's projects, or null when
     * the list has no filter for them.
     *
     * @return array<string, array{value: string}>|null
     */
    abstract protected function projectsFilters(PortfolioRow $row): ?array;

    public function table(Table $table): Table
    {
        return $table
            ->heading($this->heading())
            ->description($this->description())
            ->records(fn (array $filters): array => $this->records(PortfolioScope::fromFilter($filters['scope']['value'] ?? null)))
            ->columns([
                TextColumn::make('label')
                    ->label($this->groupLabel())
                    ->weight(FontWeight::Medium)
                    ->description(fn (array $record): ?string => $record['detail']),
                TextColumn::make('projects')
                    ->label('Projects')
                    ->alignment(Alignment::End)
                    ->description(fn (array $record): ?string => $record['projects_note']),
                self::amountColumn('grant', 'GEF grant to Kenya'),
                self::amountColumn('co_financing', 'Co-financing'),
                TextColumn::make('disbursed')
                    ->label('Disbursed')
                    ->alignment(Alignment::End)
                    ->description(fn (array $record): ?string => $record['disbursed_note'])
                    ->wrap(),
                TextColumn::make('share')
                    ->label('Of the grant')
                    ->alignment(Alignment::End)
                    ->description(fn (array $record): ?string => $record['share_note']),
                self::amountColumn('apart', 'Listed apart')
                    ->tooltip('Whole grants of the regional or global projects without Kenya’s share, and of the programmes: not in the totals.')
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('scope')
                    ->label('Projects counted')
                    ->options(PortfolioScope::options())
                    ->default(PortfolioScope::All->value)
                    ->selectablePlaceholder(false),
            ], layout: FiltersLayout::AboveContent)
            ->recordUrl(fn (array $record): ?string => $record['url'])
            ->paginated(false)
            ->emptyStateHeading('No projects yet')
            ->emptyStateDescription('Projects appear here once a sync brings them in, or staff add them by hand.');
    }

    /** @return array<string, array<string, string|null>> */
    private function records(PortfolioScope $scope): array
    {
        $figures = app(PortfolioFigures::class)->reachableBy($this->viewer(), $scope);
        $records = [];

        foreach ($this->rows(app(PortfolioBreakdowns::class), $figures) as $row) {
            $records[$row->key] = [...PortfolioText::row($row, $scope), 'url' => $this->projectsUrl($row, $scope)];
        }

        return $records;
    }

    private function projectsUrl(PortfolioRow $row, PortfolioScope $scope): ?string
    {
        $filters = $row->total->projects === 0 ? null : $this->projectsFilters($row);

        if ($filters === null || ! ProjectResource::canAccess()) {
            return null;
        }

        if ($scope === PortfolioScope::Published) {
            $filters['visibility'] = ['value' => ProjectVisibility::Published->value];
        }

        return ProjectResource::getUrl('index', ['filters' => $filters]);
    }

    private static function amountColumn(string $name, string $label): TextColumn
    {
        return TextColumn::make($name)
            ->label($label)
            ->alignment(Alignment::End)
            ->description(fn (array $record): ?string => $record["{$name}_note"]);
    }
}
