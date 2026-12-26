<?php

namespace App\Modules\AnalyticsIntelligence\Filament\Resources\UpdateRequests;

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Filament\Resources\UpdateRequests\Pages\ListUpdateRequests;
use App\Modules\AnalyticsIntelligence\Filament\UpdateRequestTable;
use App\Modules\AnalyticsIntelligence\Models\UpdateRequest;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectResource;
use App\Modules\ProjectPortfolio\Models\Project;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Update requests (step 10d): every request for an update on the projects
 * the reader reaches, open ones first. Agency staff see what they are
 * asked for and mark it done; approvers follow up what they asked. Each
 * row opens its project. Nothing is created, changed or deleted here.
 */
final class UpdateRequestResource extends Resource
{
    protected static ?string $model = UpdateRequest::class;

    protected static ?string $slug = 'update-requests';

    protected static ?string $modelLabel = 'update request';

    protected static ?string $pluralModelLabel = 'update requests';

    protected static ?string $navigationLabel = 'Update requests';

    protected static string|\UnitEnum|null $navigationGroup = 'Projects';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?int $navigationSort = 3;

    /** @return Builder<UpdateRequest> only the requests on projects the reader reaches */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<UpdateRequest> $requests */
        $requests = parent::getEloquentQuery();
        $user = Filament::auth()->user();

        if (! $user instanceof User) {
            return $requests->whereRaw('1 = 0');
        }

        return $requests->whereHas('project', static function (Builder $projects) use ($user): void {
            /** @var Builder<Project> $projects */
            $projects->visibleTo($user);
        });
    }

    public static function getNavigationBadge(): ?string
    {
        $open = self::getEloquentQuery()->open()->count();

        return $open === 0 ? null : (string) $open;
    }

    public static function getNavigationBadgeColor(): string
    {
        return self::getEloquentQuery()->overdue(TrackingInput::today())->exists() ? 'danger' : 'warning';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Open requests for an update; red when one is overdue';
    }

    public static function table(Table $table): Table
    {
        return UpdateRequestTable::configure($table, withProject: true)
            ->recordUrl(fn (UpdateRequest $record): string => ProjectResource::getUrl('view', ['record' => $record->project_id]))
            ->emptyStateHeading('No requests for an update')
            ->emptyStateDescription('When an approver asks for an update on a flagged project, the request shows here.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUpdateRequests::route('/'),
        ];
    }
}
