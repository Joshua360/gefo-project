<?php

namespace App\Modules\BusinessProcesses\Filament\Resources\Approvals;

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\ApprovalInbox;
use App\Modules\BusinessProcesses\Approvals\ApprovalKind;
use App\Modules\BusinessProcesses\Approvals\ApprovalKinds;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Approvals\OverdueRule;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Enums\DeliveryStatus;
use App\Modules\BusinessProcesses\Enums\NoticeType;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\Pages\ListApprovals;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\Pages\ViewApproval;
use App\Modules\BusinessProcesses\Filament\Resources\NoticeDeliveries\NoticeDeliveryResource;
use App\Modules\BusinessProcesses\Models\ApprovalEvent;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\BusinessProcesses\Models\NoticeDelivery;
use App\Modules\BusinessProcesses\Policies\ApprovalItemPolicy;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectResource;
use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\SyncRunResource;
use Closure;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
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
use Illuminate\Support\Facades\Gate;

/**
 * Approvals (step 9, AP1): what waits for an OFP approver before the public
 * sees it, oldest first. Approvers take an item, then approve it, return it
 * with what should change, or reject it. The people who sent it follow it
 * here, send it again once fixed, or withdraw it. An item waiting too long
 * for an approver is marked overdue (OverdueRule). Who sees which items is
 * ApprovalInbox's rule; ApprovalActions has the buttons.
 */
final class ApprovalResource extends Resource
{
    protected static ?string $model = ApprovalItem::class;

    protected static ?string $slug = 'approvals';

    protected static ?string $modelLabel = 'item';

    protected static ?string $navigationLabel = 'Approvals';

    protected static string|\UnitEnum|null $navigationGroup = 'Projects';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-check-badge';

    protected static ?int $navigationSort = 1;

    public static function getRecordTitle(?Model $record): string
    {
        return $record instanceof ApprovalItem ? "Item #{$record->id}" : 'Item';
    }

    /** An address that holds no id the database could hold is no item: a 404, not a database error. */
    public static function resolveRecordRouteBinding(int|string $key, ?Closure $modifyQuery = null): ?Model
    {
        if (preg_match('/^[1-9][0-9]{0,17}$/', (string) $key) !== 1) {
            return null;
        }

        return parent::resolveRecordRouteBinding($key, $modifyQuery);
    }

    /** What waits for the signed-in user, beside the menu entry. */
    public static function getNavigationBadge(): ?string
    {
        $user = Filament::auth()->user();
        $waiting = $user instanceof User ? app(ApprovalInbox::class)->waitingFor($user) : 0;

        return $waiting === 0 ? null : (string) $waiting;
    }

    /** Red for an approver while anything they can reach is overdue. */
    public static function getNavigationBadgeColor(): ?string
    {
        return self::anyOverdue() ? 'danger' : null;
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return self::anyOverdue() ? 'Items waiting for you. Some are overdue.' : 'Items waiting for you';
    }

    private static function anyOverdue(): bool
    {
        return once(static function (): bool {
            $user = Filament::auth()->user();

            if (! $user instanceof User || ! app(ApprovalItemPolicy::class)->mayApprove($user)) {
                return false;
            }

            $items = app(ApprovalInbox::class)->itemsFor($user);
            app(OverdueRule::class)->scope($items);

            return $items->exists();
        });
    }

    /** @return Builder<ApprovalItem> */
    public static function getEloquentQuery(): Builder
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User) {
            return ApprovalItem::query()->whereRaw('1 = 0');
        }

        return app(ApprovalInbox::class)->itemsFor($user)
            // The whole project: the item's page works out what the public would see from it.
            ->with(['project', 'latestRevision', 'submitter:id,name', 'reviewer:id,name,deactivated_at']);
    }

    public static function table(Table $table): Table
    {
        $timezone = SyncRunResource::displayTimezone();
        $overdue = app(OverdueRule::class);

        return $table
            ->columns([
                TextColumn::make('id')
                    ->label('Item')
                    ->formatStateUsing(fn (int $state): string => "#{$state}")
                    ->sortable(),
                TextColumn::make('submitted_at')
                    ->label('Sent (Nairobi time)')
                    ->dateTime('j M Y, H:i', $timezone)
                    ->description(fn (ApprovalItem $record): ?string => $record->revision_count === 1 ? null : "Sent {$record->revision_count} times")
                    ->sortable(),
                TextColumn::make('kind')
                    ->label('What')
                    ->badge()
                    ->state(fn (ApprovalItem $record): string => ApprovalText::what($record)),
                TextColumn::make('project.gef_title')
                    ->label('Project')
                    ->state(fn (ApprovalItem $record): string => ApprovalText::project($record))
                    ->wrap(),
                TextColumn::make('submitter.name')
                    ->label('Sent by'),
                TextColumn::make('status')
                    ->label('Where it is')
                    ->badge()
                    ->formatStateUsing(fn (ApprovalStatus $state): string => $state->label())
                    ->color(fn (ApprovalStatus $state): string => $state->color())
                    ->description(fn (ApprovalItem $record): ?string => $record->status === ApprovalStatus::InReview
                        ? 'With '.($record->reviewer->name ?? 'an approver')
                        : null),
                TextColumn::make('waited')
                    ->label('Waiting')
                    ->badge()
                    ->state(fn (ApprovalItem $record): ?string => self::withApprovers($record) ? ApprovalText::waited($record, $overdue) : null)
                    ->color(fn (ApprovalItem $record): string => $overdue->isOverdue($record) ? 'danger' : 'gray')
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('state')
                    ->label('Show')
                    ->options([
                        'waiting' => 'Waiting for an approver',
                        'overdue' => "Overdue: waiting {$overdue->workingDays} working days or more",
                        'returned' => 'Returned for changes',
                        'decided' => 'Approved, rejected or withdrawn',
                    ])
                    ->default('waiting')
                    ->query(function (Builder $query, array $data) use ($overdue): void {
                        match ($data['value'] ?? null) {
                            'waiting' => $query->whereIn('status', ApprovalStatus::WITH_APPROVERS),
                            'overdue' => $overdue->scope($query),
                            'returned' => $query->where('status', ApprovalStatus::Returned->value),
                            'decided' => $query->whereIn('status', ApprovalStatus::FINAL),
                            default => null,
                        };
                    }),
                SelectFilter::make('kind')
                    ->label('What')
                    ->options(fn (): array => array_column(array_map(
                        static fn (ApprovalKind $kind): array => [$kind->key(), $kind->label()],
                        app(ApprovalKinds::class)->all(),
                    ), 1, 0)),
            ])
            ->recordActions([
                ViewAction::make()->label('Open'),
            ])
            ->toolbarActions([])
            // AP1: oldest first, so nothing waits forever.
            ->defaultSort('submitted_at');
    }

    public static function infolist(Schema $schema): Schema
    {
        $timezone = SyncRunResource::displayTimezone();
        $overdue = app(OverdueRule::class);

        return $schema->components([
            Section::make('Item')
                ->columns(2)
                ->schema([
                    TextEntry::make('kind')
                        ->label('What')
                        ->badge()
                        ->state(fn (ApprovalItem $record): string => ApprovalText::what($record)),
                    TextEntry::make('project')
                        ->label('Project')
                        ->state(fn (ApprovalItem $record): string => ApprovalText::project($record))
                        ->url(fn (ApprovalItem $record): ?string => Gate::allows('view', $record->project)
                            ? ProjectResource::getUrl('view', ['record' => $record->project])
                            : null),
                    TextEntry::make('status')
                        ->label('Where it is')
                        ->badge()
                        ->state(fn (ApprovalItem $record): string => ApprovalText::where($record))
                        ->color(fn (ApprovalItem $record): string => $record->status->color()),
                    TextEntry::make('submitted_at')
                        ->label('Sent by')
                        ->state(fn (ApprovalItem $record): string => ApprovalText::sent($record).' Nairobi time'),
                    TextEntry::make('waited')
                        ->label('Waiting for an approver')
                        ->badge()
                        ->visible(fn (ApprovalItem $record): bool => self::withApprovers($record))
                        ->state(fn (ApprovalItem $record): string => ApprovalText::waited($record, $overdue))
                        ->color(fn (ApprovalItem $record): string => $overdue->isOverdue($record) ? 'danger' : 'gray')
                        ->helperText("Overdue after {$overdue->workingDays} working days."),
                    TextEntry::make('note')
                        ->label(fn (ApprovalItem $record): string => app(ApprovalKinds::class)->has($record->kind) && app(ApprovalKinds::class)->get($record->kind)->needsReason()
                            ? 'Their reason'
                            : 'Their note')
                        ->state(fn (ApprovalItem $record): ?string => $record->latestRevision->note)
                        ->placeholder('No note')
                        ->columnSpanFull(),
                ]),
            Section::make('It can’t be approved as it was sent')
                ->visible(fn (ApprovalItem $record): bool => $record->status->isActive() && app(Approvals::class)->whyNotApprovable($record) !== null)
                ->schema([
                    TextEntry::make('whyNot')
                        ->hiddenLabel()
                        ->color('danger')
                        ->state(fn (ApprovalItem $record): ?string => app(Approvals::class)->whyNotApprovable($record)),
                ]),
            Section::make('What the public would see')
                ->description('Once approved, the public site shows what is in “Once approved”.')
                ->schema([
                    RepeatableEntry::make('fields')
                        ->hiddenLabel()
                        ->columns(4)
                        ->state(fn (ApprovalItem $record): array => ApprovalText::rows(app(ApprovalKinds::class)->has($record->kind)
                            ? app(ApprovalKinds::class)->get($record->kind)->compare($record->latestRevision->snapshot, $record->project, $record->subject_id)
                            : []))
                        ->schema([
                            TextEntry::make('label')
                                ->label('Field')
                                ->weight('bold'),
                            TextEntry::make('publicNow')
                                ->label('The public site shows now')
                                ->placeholder('Nothing: it isn’t on the public site'),
                            TextEntry::make('proposed')
                                ->label('Once approved')
                                ->placeholder('Nothing'),
                            TextEntry::make('change')
                                ->label('Change')
                                ->badge()
                                ->color(fn (string $state): string => $state === ApprovalText::SAME ? 'gray' : 'success'),
                        ]),
                ]),
            Section::make('History')
                ->description('Every step, with the reason or note given. It goes to the audit log too.')
                ->schema([
                    RepeatableEntry::make('events')
                        ->hiddenLabel()
                        ->columns(4)
                        ->schema([
                            TextEntry::make('created_at')
                                ->label('When (Nairobi time)')
                                ->dateTime('j M Y, H:i', $timezone),
                            TextEntry::make('user.name')
                                ->label('Who'),
                            TextEntry::make('step')
                                ->label('What')
                                ->state(fn (ApprovalEvent $record): string => $record->step->label()
                                    .($record->revision > 1 ? " (sending {$record->revision})" : '')),
                            TextEntry::make('text')
                                ->label('Reason or note')
                                ->placeholder('-'),
                        ]),
                ]),
            Section::make('Notices')
                ->description('Who was told about this item, in the bell and by email. “Notices sent” lists every notice.')
                ->visible(fn (): bool => Gate::allows('viewAny', NoticeDelivery::class))
                ->collapsible()
                ->schema([
                    RepeatableEntry::make('noticeDeliveries')
                        ->hiddenLabel()
                        ->placeholder('Nobody was sent a notice about it.')
                        ->columns(5)
                        ->schema([
                            TextEntry::make('created_at')
                                ->label('When (Nairobi time)')
                                ->dateTime('j M Y, H:i', $timezone),
                            TextEntry::make('notice')
                                ->label('Notice')
                                ->formatStateUsing(fn (NoticeType $state): string => $state->label()),
                            TextEntry::make('user.name')
                                ->label('To'),
                            TextEntry::make('in_app_status')
                                ->label('In the bell')
                                ->badge()
                                ->formatStateUsing(fn (DeliveryStatus $state): string => $state->label())
                                ->color(fn (DeliveryStatus $state): string => $state->color())
                                ->placeholder('-'),
                            TextEntry::make('email_status')
                                ->label('Email')
                                ->badge()
                                ->formatStateUsing(fn (DeliveryStatus $state): string => $state->label())
                                ->color(fn (DeliveryStatus $state): string => $state->color())
                                ->helperText(fn (NoticeDelivery $record): ?string => NoticeDeliveryResource::emailDetail($record))
                                ->placeholder('In the bell only; approvers get the daily digest'),
                        ]),
                ]),
        ]);
    }

    /** Waiting for an approver: sent and not taken, or in review. */
    private static function withApprovers(ApprovalItem $item): bool
    {
        return in_array($item->status->value, ApprovalStatus::WITH_APPROVERS, true);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListApprovals::route('/'),
            'view' => ViewApproval::route('/{record}'),
        ];
    }
}
