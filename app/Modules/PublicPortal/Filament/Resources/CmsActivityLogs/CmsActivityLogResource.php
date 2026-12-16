<?php

namespace App\Modules\PublicPortal\Filament\Resources\CmsActivityLogs;

use App\Modules\PublicPortal\Filament\Resources\CmsActivityLogs\Pages\ListCmsActivityLogs;
use App\Modules\PublicPortal\Models\Cms\CmsActivityLog;
use App\Modules\PublicPortal\Services\Cms\CmsAuditEntry;
use App\Shared\DemoAuth\Http\Middleware\DemoAuthOnly;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

final class CmsActivityLogResource extends Resource
{
    protected static ?string $model = CmsActivityLog::class;
    protected static ?string $slug = 'cms-activity';
    protected static ?string $modelLabel = 'editorial activity';
    protected static ?string $pluralModelLabel = 'editorial activity';
    protected static ?string $navigationLabel = 'Editorial audit';
    protected static string | \UnitEnum | null $navigationGroup = 'Governance';
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-clipboard-document-list';
    protected static ?int $navigationSort = 10;
    protected static string | array $routeMiddleware = [DemoAuthOnly::class];

    public static function getEloquentQuery(): Builder
    {
        return CmsAuditEntry::withReferences(parent::getEloquentQuery());
    }

    public static function table(Table $table): Table
    {
        $table->columns([
            TextColumn::make('id')->label('Event #')->sortable(),
            TextColumn::make('created_at')->label('Recorded at')->dateTime()->sortable(),
            TextColumn::make('actor.email')->label('Account (current email)')->searchable()->wrap(),
            TextColumn::make('action')->label('Activity')->formatStateUsing(fn (string $state): string => CmsAuditEntry::actions()[$state] ?? $state)->searchable()->wrap(),
            TextColumn::make('subject')->label('Record / revision')->state(fn (CmsActivityLog $record): string => CmsAuditEntry::label($record))
                ->url(fn (CmsActivityLog $record): ?string => CmsAuditEntry::historyUrl($record))->wrap(),
            TextColumn::make('revision_pointer')->label('Publication pointer (revision IDs)')->state(fn (CmsActivityLog $record): ?string => CmsAuditEntry::pointerChange($record))->placeholder('-')->wrap(),
        ])->filters([
            SelectFilter::make('action')->label('Activity')->options(CmsAuditEntry::actions()),
            SelectFilter::make('target_kind')->label('Content type')->options(CmsAuditEntry::TARGETS)
                ->query(function (Builder $query, array $data): Builder {
                    $kind = $data['value'] ?? null;
                    if (!is_string($kind) || $kind === '') return $query;
                    $column = CmsAuditEntry::column($kind);
                    return $column === null ? $query->whereRaw('1 = 0') : $query->whereNotNull('cms_activity_logs.'.$column);
                }),
        ])->recordActions([])->toolbarActions([])->defaultSort('id','desc');

        // The list has no mutation actions, including on earlier Filament 5 releases.
        // Enable the additional native read-only table guard when available.
        if (method_exists($table, 'readOnly')) $table->readOnly();
        return $table;
    }

    public static function getPages(): array
    {
        return ['index' => ListCmsActivityLogs::route('/')];
    }
}
