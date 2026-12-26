<?php

namespace App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns;

use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\Pages\ListSyncRuns;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\Feed\FeedLabel;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRunFile;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncUpload;
use App\Modules\ProjectPortfolio\GefSync\Running\SyncRuns;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Number;

/**
 * The GEF sync screen (step 6, DC1, AP6, SA3): the run history, with
 * "Fetch latest from GEF", a retry for a failed run, and the upload of GEF's
 * files for approvers. Runs are read-only: only the sync writes them. See
 * SyncRunPolicy and SyncRunActions.
 */
final class SyncRunResource extends Resource
{
    protected static ?string $model = SyncRun::class;

    protected static ?string $slug = 'gef-sync';

    protected static ?string $modelLabel = 'sync run';

    protected static ?string $navigationLabel = 'GEF sync';

    protected static string|\UnitEnum|null $navigationGroup = 'Projects';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path-rounded-square';

    protected static ?int $navigationSort = 10;

    public static function getRecordTitle(?Model $record): string
    {
        return $record instanceof SyncRun ? "Run #{$record->id}" : 'Run';
    }

    /** @return Builder<SyncRun> */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<SyncRun> $runs */
        $runs = parent::getEloquentQuery();

        return $runs->with(['startedBy:id,name', 'files']);
    }

    public static function table(Table $table): Table
    {
        $timezone = self::displayTimezone();

        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('Run')
                    ->formatStateUsing(fn (int $state): string => "#{$state}")
                    ->sortable(),
                TextColumn::make('created_at')
                    ->label('Requested (Nairobi time)')
                    ->dateTime('j M Y, H:i', $timezone)
                    ->sortable(),
                TextColumn::make('startedBy')
                    ->label('Started by')
                    ->state(fn (SyncRun $record): string => SyncRunText::startedBy($record))
                    ->description(fn (SyncRun $record): ?string => $record->started_by === null ? null : $record->trigger->label()),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (SyncStatus $state): string => $state->label())
                    ->color(fn (SyncStatus $state): string => $state->color())
                    ->description(fn (SyncRun $record): ?string => SyncRunText::shortError($record))
                    ->wrap(),
                TextColumn::make('gefFiles')
                    ->label("GEF's files")
                    ->state(fn (SyncRun $record): ?string => SyncRunText::gefFiles($record, $timezone))
                    ->placeholder('-'),
                TextColumn::make('result')
                    ->label('Result')
                    ->state(fn (SyncRun $record): ?string => SyncRunText::result($record))
                    ->placeholder('-')
                    ->wrap(),
                TextColumn::make('reason')
                    ->label('Reason')
                    ->limit(60)
                    ->tooltip(fn (SyncRun $record): ?string => $record->reason)
                    ->placeholder('-')
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(array_column(array_map(fn (SyncStatus $status): array => [$status->value, $status->label()], SyncStatus::cases()), 1, 0)),
                SelectFilter::make('trigger')
                    ->label('Started by')
                    ->options(array_column(array_map(fn (SyncTrigger $trigger): array => [$trigger->value, $trigger->label()], SyncTrigger::cases()), 1, 0)),
            ])
            ->recordActions([
                ViewAction::make()->label('Details'),
                SyncRunActions::retry(),
            ])
            ->toolbarActions([])
            // While a run waits or goes, the list follows it: queued, running, done.
            ->poll(fn (): ?string => app(SyncRuns::class)->active() === null ? null : '5s')
            ->defaultSort('id', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        $timezone = self::displayTimezone();

        return $schema->components([
            Section::make('Run')
                ->columns(2)
                ->schema([
                    TextEntry::make('status')
                        ->label('Status')
                        ->badge()
                        ->formatStateUsing(fn (SyncStatus $state): string => $state->label())
                        ->color(fn (SyncStatus $state): string => $state->color()),
                    TextEntry::make('startedBy')
                        ->label('Started by')
                        ->state(fn (SyncRun $record): string => SyncRunText::startedBy($record).($record->started_by === null ? '' : ', with '.$record->trigger->label())),
                    TextEntry::make('reason')
                        ->label('Reason')
                        ->placeholder('-')
                        ->columnSpanFull(),
                    TextEntry::make('created_at')
                        ->label('Requested (Nairobi time)')
                        ->dateTime('j M Y, H:i:s', $timezone),
                    TextEntry::make('started_at')
                        ->label('Started')
                        ->dateTime('j M Y, H:i:s', $timezone)
                        ->placeholder('Not started'),
                    TextEntry::make('finished_at')
                        ->label('Finished')
                        ->dateTime('j M Y, H:i:s', $timezone)
                        ->placeholder('Not finished'),
                    TextEntry::make('error')
                        ->label('Why it failed')
                        ->color('danger')
                        ->visible(fn (SyncRun $record): bool => is_string($record->error))
                        ->columnSpanFull(),
                ]),
            Section::make('What it found')
                ->columns(3)
                ->visible(fn (SyncRun $record): bool => $record->status === SyncStatus::Succeeded)
                ->schema([
                    TextEntry::make('activities')->label('Kenyan activities read'),
                    TextEntry::make('activities_skipped')->label('Activities skipped'),
                    TextEntry::make('projects_created')->label('New projects (drafts)'),
                    TextEntry::make('changes_applied')->label('Changes applied'),
                    TextEntry::make('changes_pending')->label('Waiting for review'),
                    TextEntry::make('conflicts')->label('Conflicts'),
                    TextEntry::make('warnings')
                        ->label('Why activities were skipped')
                        ->listWithLineBreaks()
                        ->bulleted()
                        ->visible(fn (SyncRun $record): bool => $record->warnings !== [])
                        ->columnSpanFull(),
                ]),
            Section::make("GEF's files")
                ->visible(fn (SyncRun $record): bool => $record->files->isNotEmpty())
                ->schema([
                    RepeatableEntry::make('files')
                        ->hiddenLabel()
                        ->schema([
                            TextEntry::make('feed')
                                ->label('File')
                                ->state(fn (SyncRunFile $record): string => FeedLabel::of($record->feed)),
                            TextEntry::make('summary')
                                ->hiddenLabel()
                                ->state(fn (SyncRunFile $record): string => SyncRunText::file($record, $timezone)),
                            TextEntry::make('sha256')
                                ->label('SHA-256')
                                ->placeholder('-')
                                ->fontFamily('mono')
                                ->size('xs'),
                        ]),
                ]),
            Section::make('Uploaded files')
                ->visible(fn (SyncRun $record): bool => $record->trigger === SyncTrigger::Upload)
                ->schema([
                    RepeatableEntry::make('uploads')
                        ->hiddenLabel()
                        // Without the files' contents, which can be megabytes each.
                        ->state(fn (SyncRun $record) => $record->uploads()->orderBy('feed')->get(['id', 'sync_run_id', 'feed', 'file_name', 'sha256', 'bytes']))
                        ->schema([
                            TextEntry::make('file_name')
                                ->label(fn (SyncUpload $record): string => FeedLabel::of($record->feed))
                                ->placeholder('No name')
                                ->state(fn (SyncUpload $record): ?string => $record->file_name === null ? null : $record->file_name.' ('.Number::fileSize($record->bytes).')'),
                            TextEntry::make('sha256')
                                ->label('SHA-256')
                                ->fontFamily('mono')
                                ->size('xs'),
                        ]),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListSyncRuns::route('/')];
    }

    /** Staff screens show times in Nairobi (gef_staff.display_timezone). */
    public static function displayTimezone(): string
    {
        $timezone = config('gef_staff.display_timezone');

        return is_string($timezone) ? $timezone : 'UTC';
    }
}
