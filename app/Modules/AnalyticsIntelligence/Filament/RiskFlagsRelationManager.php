<?php

namespace App\Modules\AnalyticsIntelligence\Filament;

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Models\RiskFlag;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskRules;
use App\Modules\AnalyticsIntelligence\RiskFlags\UncheckedProjects;
use App\Modules\IdentityAdministration\Access\StaffAccess;
use App\Modules\ProjectPortfolio\Models\Project;
use Filament\Facades\Filament;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A project's risk flags (step 10c), open ones first, then the cleared ones
 * with when and why they cleared. Only those who may see the dashboard
 * (dashboard.view) see the tab, and only on projects they reach. Nothing
 * here changes a flag: the portal raises and clears them.
 */
final class RiskFlagsRelationManager extends RelationManager
{
    protected static string $relationship = 'riskFlags';

    protected static ?string $title = 'Risk flags';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User
            && $ownerRecord instanceof Project
            && app(StaffAccess::class)->canViewDashboard($user)
            && $ownerRecord->isVisibleTo($user);
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $open = $ownerRecord instanceof Project ? $ownerRecord->riskFlags()->open()->count() : 0;

        return $open === 0 ? null : (string) $open;
    }

    public static function getBadgeColor(Model $ownerRecord, string $pageClass): string
    {
        return 'danger';
    }

    public function table(Table $table): Table
    {
        $rules = app(RiskRules::class);
        $project = $this->getOwnerRecord();
        $missing = $project instanceof Project ? RiskText::cannotCheck(app(UncheckedProjects::class)->missingFor($project)) : null;

        return $table
            ->heading('Risk flags')
            ->description(trim('The portal raises and clears these itself, after every GEF sync, whenever this project’s tracking data changes, and every night. '.($missing ?? '')))
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->reorder()
                ->orderByRaw('cleared_at is not null')
                ->orderByDesc('raised_at')
                ->orderByDesc('id'))
            ->columns([
                TextColumn::make('rule')
                    ->label('Flag')
                    ->badge()
                    ->color(fn (RiskFlag $record): string => $record->isOpen() ? 'danger' : 'gray')
                    ->formatStateUsing(fn (string $state): string => $rules->label($state)),
                TextColumn::make('reason')
                    ->label('Why it was raised')
                    ->wrap(),
                TextColumn::make('raised_at')
                    ->label('Raised')
                    ->formatStateUsing(fn (RiskFlag $record): string => RiskText::moment($record->raised_at)),
                TextColumn::make('cleared_at')
                    ->label('Cleared')
                    ->formatStateUsing(fn (RiskFlag $record): string => RiskText::moment($record->cleared_at))
                    ->description(fn (RiskFlag $record): ?string => $record->cleared_note)
                    ->placeholder('Open')
                    ->wrap(),
            ])
            ->paginated([10, 25])
            ->emptyStateHeading('No risk flags')
            ->emptyStateDescription('The portal hasn’t flagged this project.');
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}
