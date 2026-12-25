<?php

namespace App\Modules\MonitoringEvaluation\Filament\RelationManagers;

use App\Modules\MonitoringEvaluation\Filament\DisbursementText;
use App\Modules\MonitoringEvaluation\Filament\TrackingActions;
use App\Modules\ProjectPortfolio\Support\Usd;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The payments GEF lists for the project, oldest first, with the running
 * total. Read only: they come from GEF's files, and the sync keeps them up
 * to date.
 */
final class GefDisbursementsRelationManager extends RelationManager
{
    protected static string $relationship = 'gefDisbursements';

    protected static ?string $title = 'GEF’s payments';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return TrackingActions::canView($ownerRecord);
    }

    public function table(Table $table): Table
    {
        $project = TrackingActions::project($this->getOwnerRecord());

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->select('gef_disbursements.*')
                ->selectRaw('sum(amount_usd) over (order by disbursed_on, amount_usd, id) as total_to_date'))
            ->defaultKeySort(false)
            ->heading('GEF’s payments')
            ->description('As GEF’s files list them'.($project->gef_source_as_of === null ? '' : ' (GEF data as of '.$project->gef_source_as_of->format('j M Y').')')
                .'. A negative amount reverses an earlier payment.'.DisbursementText::regionalNote($project))
            ->columns([
                TextColumn::make('disbursed_on')->label('Date')->date('j M Y'),
                TextColumn::make('amount_usd')
                    ->label('Amount')
                    ->formatStateUsing(fn (mixed $state): string => Usd::show($state))
                    ->color(fn (string $state): ?string => str_starts_with($state, '-') ? 'danger' : null),
                TextColumn::make('total_to_date')
                    ->label('Total to date')
                    ->formatStateUsing(fn (mixed $state): string => Usd::show($state)),
            ])
            ->paginated(false)
            ->emptyStateHeading('No payments from GEF')
            ->emptyStateDescription('GEF’s files list no payments for this project yet.');
    }
}
