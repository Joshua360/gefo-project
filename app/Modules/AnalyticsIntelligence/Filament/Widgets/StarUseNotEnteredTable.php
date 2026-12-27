<?php

namespace App\Modules\AnalyticsIntelligence\Filament\Widgets;

use App\Modules\AnalyticsIntelligence\Filament\StarUseAction;
use App\Modules\AnalyticsIntelligence\Star\StarCycles;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectResource;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectText;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Support\Usd;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * The projects STAR counts (StarCycles::projects) whose STAR use isn't
 * entered (step 10e, S12), on the dashboard below STAR, so the gaps behind
 * what is left are in plain view. Those who may enter it do so here, from
 * the project's GEF documents.
 */
final class StarUseNotEnteredTable extends TableWidget
{
    use ShowsDashboardFigures;

    protected static ?int $sort = 17;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('STAR use not entered')
            ->description('Projects in STAR’s cycles whose STAR use isn’t entered, so STAR counts them as programming nothing. Projects funded outside STAR, by GEF’s project database, and programmes aren’t listed. Enter each from the project’s GEF documents, such as its CEO endorsement request, which give the resources by focal area.')
            ->query(fn (): Builder => StarCycles::projects(Project::query()->visibleTo($this->viewer()))
                ->whereDoesntHave('starUse')
                ->with(['cycle:id,code,name', 'starUse']))
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('cycle_id')->orderBy('gef_project_id'))
            ->columns([
                TextColumn::make('gef_project_id')
                    ->label('Project')
                    ->formatStateUsing(fn (string $state): string => "GEF {$state}")
                    ->description(fn (Project $record): string => Str::limit((string) $record->gef_title, 80))
                    ->wrap(),
                TextColumn::make('cycle.name')
                    ->label('Cycle'),
                TextColumn::make('focalAreas')
                    ->label('Focal areas')
                    ->state(fn (Project $record): ?string => ProjectText::focalAreas($record))
                    ->placeholder('None set'),
                TextColumn::make('gef_grant_usd')
                    ->label('GEF grant')
                    ->formatStateUsing(fn (?string $state): string => Usd::show($state))
                    ->placeholder('-'),
            ])
            ->recordActions([StarUseAction::make()])
            ->recordUrl(fn (Project $record): string => ProjectResource::getUrl('view', ['record' => $record]))
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Every project’s STAR use is entered')
            ->emptyStateDescription('Each project in STAR’s cycles that you reach has its STAR use, so STAR counts them all.');
    }
}
