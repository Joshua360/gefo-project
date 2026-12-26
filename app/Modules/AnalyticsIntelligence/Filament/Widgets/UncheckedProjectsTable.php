<?php

namespace App\Modules\AnalyticsIntelligence\Filament\Widgets;

use App\Modules\AnalyticsIntelligence\RiskFlags\UncheckedProjects;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectResource;
use App\Modules\ProjectPortfolio\Models\Project;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * The projects under implementation that a risk rule can't check, and what
 * each lacks (S8), so none drops out of the flags silently. Worked out from
 * the data as it is now; each line opens the project's page, where staff
 * fill in what is missing.
 */
final class UncheckedProjectsTable extends TableWidget
{
    use ShowsDashboardFigures;

    protected static ?int $sort = 12;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading('Projects the flags can’t check fully')
            ->description('Under implementation, but missing something a check needs. Fill it in on the project’s page, and the check runs at once.')
            ->records(fn (): array => $this->records())
            ->columns([
                TextColumn::make('project')
                    ->label('Project')
                    ->description(fn (array $record): string => $record['title'])
                    ->wrap(),
                TextColumn::make('missing')
                    ->label('Missing')
                    ->wrap(),
            ])
            ->recordUrl(fn (array $record): string => $record['url'])
            ->paginated([10, 25, 50])
            ->emptyStateHeading('Every project can be checked')
            ->emptyStateDescription('Every project under implementation has the dates, grant, milestones and PIR ratings the checks need.');
    }

    /** @return array<int, array{project: string, title: string, missing: string, url: string}> */
    private function records(): array
    {
        $unchecked = app(UncheckedProjects::class)->reachableBy($this->viewer());
        $titles = Project::query()
            ->whereKey(array_map(static fn (array $line): int => $line['project']->projectId, $unchecked))
            ->pluck('gef_title', 'id');
        $records = [];

        foreach ($unchecked as $line) {
            $id = $line['project']->projectId;
            $records[$id] = [
                'project' => "GEF {$line['project']->gefProjectId}",
                'title' => (string) $titles->get($id),
                'missing' => ucfirst($line['missing']).'.',
                'url' => ProjectResource::getUrl('view', ['record' => $id]),
            ];
        }

        return $records;
    }
}
