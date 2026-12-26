<?php

namespace App\Modules\AnalyticsIntelligence\Filament\Widgets;

use App\Modules\AnalyticsIntelligence\Filament\RiskText;
use App\Modules\AnalyticsIntelligence\Models\RiskFlag;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskRules;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectResource;
use App\Modules\ProjectPortfolio\Models\Project;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * The open risk flags on the dashboard (AP3, step 10c), newest first, each
 * with why it was raised, so a manual check is a lookup. Each opens the
 * project's page, where its Risk flags tab has the history.
 */
final class RiskFlagsTable extends TableWidget
{
    use ShowsDashboardFigures;

    protected static ?int $sort = 11;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        $rules = app(RiskRules::class);

        return $table
            ->heading('Risk flags')
            ->description('Open flags on projects under implementation, newest first. The portal checks each project after every GEF sync, whenever its tracking data changes, and every night. A flag clears itself once the data no longer shows the risk; nobody dismisses one.')
            ->query(fn (): Builder => RiskFlag::query()
                ->open()
                ->with('project:id,gef_project_id,gef_title')
                ->whereHas('project', function (Builder $projects): void {
                    /** @var Builder<Project> $projects */
                    $projects->visibleTo($this->viewer());
                }))
            ->defaultSort('raised_at', 'desc')
            ->columns([
                TextColumn::make('project.gef_project_id')
                    ->label('Project')
                    ->formatStateUsing(fn (string $state): string => "GEF {$state}")
                    ->description(fn (RiskFlag $record): string => Str::limit((string) $record->project->gef_title, 80))
                    ->wrap(),
                TextColumn::make('rule')
                    ->label('Flag')
                    ->badge()
                    ->color('danger')
                    ->formatStateUsing(fn (string $state): string => $rules->label($state)),
                TextColumn::make('reason')
                    ->label('Why')
                    ->wrap(),
                TextColumn::make('raised_at')
                    ->label('Raised')
                    ->formatStateUsing(fn (RiskFlag $record): string => RiskText::moment($record->raised_at))
                    ->description(fn (RiskFlag $record): string => 'Still there on '.RiskText::moment($record->checked_at))
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('rule')
                    ->label('Flag')
                    ->options($rules->options()),
            ])
            ->recordUrl(fn (RiskFlag $record): string => ProjectResource::getUrl('view', ['record' => $record->project]))
            ->paginated([10, 25, 50])
            ->emptyStateHeading('No open flags')
            ->emptyStateDescription('No project under implementation shows a risk the portal checks for. Projects it can’t check fully are listed below.');
    }
}
