<?php

namespace App\Modules\BusinessProcesses\Filament\Resources\NoticeDeliveries;

use App\Modules\BusinessProcesses\Enums\DeliveryStatus;
use App\Modules\BusinessProcesses\Enums\NoticeType;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\ApprovalResource;
use App\Modules\BusinessProcesses\Filament\Resources\NoticeDeliveries\Pages\ListNoticeDeliveries;
use App\Modules\BusinessProcesses\Models\NoticeDelivery;
use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\SyncRunResource;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Notices sent (step 9d, TOR M09-003): every notice the portal sent, to whom,
 * and what happened to it in the bell and by email, failures with their
 * error. OFP approvers and the super admin read it, as they read the audit
 * log. Read-only, here and in the database.
 */
final class NoticeDeliveryResource extends Resource
{
    protected static ?string $model = NoticeDelivery::class;

    protected static ?string $slug = 'notices-sent';

    protected static ?string $modelLabel = 'notice';

    protected static ?string $pluralModelLabel = 'notices sent';

    protected static ?string $navigationLabel = 'Notices sent';

    protected static string|\UnitEnum|null $navigationGroup = 'Users and access';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    protected static ?int $navigationSort = 21;

    /** @return Builder<NoticeDelivery> */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<NoticeDelivery> $deliveries */
        $deliveries = parent::getEloquentQuery();

        return $deliveries->with('user:id,name,email');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns(self::columns())
            ->filters([
                SelectFilter::make('notice')
                    ->label('Notice')
                    ->options(array_column(array_map(static fn (NoticeType $type): array => [$type->value, $type->label()], NoticeType::cases()), 1, 0)),
                SelectFilter::make('email_status')
                    ->label('Email')
                    ->options(array_column(array_map(static fn (DeliveryStatus $status): array => [$status->value, $status->label()], DeliveryStatus::cases()), 1, 0)),
                SelectFilter::make('in_app_status')
                    ->label('In the bell')
                    ->options([DeliveryStatus::Sent->value => DeliveryStatus::Sent->label(), DeliveryStatus::Failed->value => DeliveryStatus::Failed->label()]),
            ])
            ->recordActions([])
            ->toolbarActions([])
            ->defaultSort('created_at', 'desc');
    }

    /** @return list<TextColumn> */
    private static function columns(): array
    {
        $timezone = SyncRunResource::displayTimezone();

        return [
            TextColumn::make('created_at')
                ->label('When (Nairobi time)')
                ->dateTime('j M Y, H:i', $timezone)
                ->sortable(),
            TextColumn::make('notice')
                ->label('Notice')
                ->badge()
                ->formatStateUsing(fn (NoticeType $state): string => $state->label())
                ->color(fn (NoticeType $state): string => $state->color()),
            TextColumn::make('user.name')
                ->label('To')
                ->description(fn (NoticeDelivery $record): string => $record->user->email)
                ->searchable(),
            TextColumn::make('subject')
                ->label('Subject')
                ->wrap()
                ->searchable(),
            TextColumn::make('approval_item_id')
                ->label('Item')
                ->formatStateUsing(fn (int $state): string => "#{$state}")
                ->url(fn (NoticeDelivery $record): ?string => $record->approval_item_id === null
                    ? null
                    : ApprovalResource::getUrl('view', ['record' => $record->approval_item_id]))
                ->placeholder('-'),
            TextColumn::make('in_app_status')
                ->label('In the bell')
                ->badge()
                ->formatStateUsing(fn (DeliveryStatus $state): string => $state->label())
                ->color(fn (DeliveryStatus $state): string => $state->color())
                ->placeholder('-'),
            TextColumn::make('email_status')
                ->label('Email')
                ->badge()
                ->formatStateUsing(fn (DeliveryStatus $state): string => $state->label())
                ->color(fn (DeliveryStatus $state): string => $state->color())
                ->description(fn (NoticeDelivery $record): ?string => self::emailDetail($record))
                ->placeholder('In the bell only')
                ->wrap(),
        ];
    }

    /** When it was emailed, after how many attempts, or why it wasn't. */
    public static function emailDetail(NoticeDelivery $record): ?string
    {
        $attempts = $record->email_attempts > 1 ? " after {$record->email_attempts} attempts" : '';

        return match ($record->email_status) {
            DeliveryStatus::Sent => 'At '.$record->emailed_at?->setTimezone(SyncRunResource::displayTimezone())->format('H:i').$attempts
                .($record->email_error === null ? '' : ". Last error: {$record->email_error}"),
            DeliveryStatus::Waiting => $record->email_error === null ? null : "Trying again. Last error: {$record->email_error}",
            DeliveryStatus::Failed, DeliveryStatus::NotSent => $record->email_error,
            null => null,
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListNoticeDeliveries::route('/'),
        ];
    }
}
