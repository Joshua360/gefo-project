<?php

namespace App\Modules\IdentityAdministration\Filament\Resources\AuditLog;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEntry;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Filament\Resources\AuditLog\Pages\ListAuditLog;
use App\Modules\ProjectPortfolio\Models\Project;
use Carbon\Exceptions\InvalidFormatException;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/**
 * The Audit log screen (step 5b): OFP approvers and the super admin search
 * the platform's audit log by person, project, event and date, and download
 * what they found as CSV. Read-only, here and in the database.
 */
final class AuditLogResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static ?string $slug = 'audit-log';

    protected static ?string $modelLabel = 'audit log entry';

    protected static ?string $pluralModelLabel = 'audit log';

    protected static ?string $navigationLabel = 'Audit log';

    protected static string|\UnitEnum|null $navigationGroup = 'Users and access';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static ?int $navigationSort = 20;

    /** @return Builder<Activity> */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<Activity> $entries */
        $entries = parent::getEloquentQuery();

        return $entries->with(['causer', 'subject']);
    }

    public static function table(Table $table): Table
    {
        $timezone = self::timezone();

        return $table
            ->columns([
                TextColumn::make('created_at')
                    ->label('When (Nairobi time)')
                    ->dateTime('j M Y, H:i:s', $timezone)
                    ->sortable(),
                TextColumn::make('what')
                    ->label('What')
                    ->state(fn (Activity $record): string => AuditEntry::what($record))
                    ->wrap(),
                TextColumn::make('by')
                    ->label('By')
                    ->state(fn (Activity $record): string => AuditEntry::by($record))
                    ->wrap(),
                TextColumn::make('about')
                    ->label('About')
                    ->state(fn (Activity $record): string => AuditEntry::about($record))
                    ->placeholder('-')
                    ->wrap(),
                TextColumn::make('details')
                    ->label('Details')
                    ->state(fn (Activity $record): string => AuditEntry::details($record))
                    ->placeholder('-')
                    ->wrap(),
                TextColumn::make('ip')
                    ->label('IP address')
                    ->state(fn (Activity $record): string => AuditEntry::ip($record))
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('browser')
                    ->label('Browser')
                    ->state(fn (Activity $record): string => Str::limit(AuditEntry::browser($record), 60))
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('person')
                    ->label('Person (by or about)')
                    ->searchable()
                    ->options(fn (): array => User::query()->orderBy('name')->get(['id', 'name', 'email'])
                        ->mapWithKeys(fn (User $user): array => [$user->id => "{$user->name} ({$user->email})"])->all())
                    ->query(function (Builder $query, array $data): Builder {
                        $id = self::id($data['value'] ?? null);

                        if ($id === null) {
                            return $query;
                        }

                        $type = (new User)->getMorphClass();

                        return $query->where(fn (Builder $either): Builder => $either
                            ->where(fn (Builder $by): Builder => $by->where('causer_type', $type)->where('causer_id', $id))
                            ->orWhere(fn (Builder $about): Builder => $about->where('subject_type', $type)->where('subject_id', $id)));
                    }),
                SelectFilter::make('project')
                    ->label('Project')
                    ->searchable()
                    ->options(fn (): array => Project::query()->orderBy('gef_project_id')->get(['id', 'gef_project_id', 'gef_title'])
                        ->mapWithKeys(fn (Project $project): array => [$project->id => 'GEF '.$project->gef_project_id.' · '.Str::limit((string) $project->gef_title, 60)])->all())
                    ->query(function (Builder $query, array $data): Builder {
                        $id = self::id($data['value'] ?? null);

                        return $id === null ? $query : $query
                            ->where('subject_type', (new Project)->getMorphClass())
                            ->where('subject_id', $id);
                    }),
                SelectFilter::make('event')
                    ->label('Event')
                    ->options(array_column(array_map(fn (AuditEvent $event): array => [$event->value, $event->description()], AuditEvent::cases()), 1, 0)),
                Filter::make('dates')
                    ->schema([
                        DatePicker::make('from')->label('From'),
                        DatePicker::make('until')->label('Until'),
                    ])
                    ->query(function (Builder $query, array $data) use ($timezone): Builder {
                        $from = self::day($data['from'] ?? null, $timezone);
                        $until = self::day($data['until'] ?? null, $timezone);

                        return $query
                            ->when($from, fn (Builder $q, Carbon $day): Builder => $q->where('created_at', '>=', $day->startOfDay()->utc()))
                            ->when($until, fn (Builder $q, Carbon $day): Builder => $q->where('created_at', '<=', $day->endOfDay()->utc()));
                    }),
            ])
            ->recordActions([])
            ->toolbarActions([])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => ListAuditLog::route('/')];
    }

    private static function id(mixed $value): ?int
    {
        return is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : null;
    }

    /** A date from the filter, read as a day in Nairobi. */
    private static function day(mixed $value, string $timezone): ?Carbon
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            $day = Carbon::createFromFormat('!Y-m-d', $value, $timezone);
        } catch (InvalidFormatException) {
            return null;
        }

        return $day instanceof Carbon ? $day : null;
    }

    private static function timezone(): string
    {
        $timezone = config('gef_staff.display_timezone');

        return is_string($timezone) ? $timezone : 'UTC';
    }
}
