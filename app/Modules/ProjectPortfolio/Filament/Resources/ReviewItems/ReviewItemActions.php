<?php

namespace App\Modules\ProjectPortfolio\Filament\Resources\ReviewItems;

use App\Models\User;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\FocalAreasForm;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\DecisionRefused;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Review\AgencyDecisions;
use App\Modules\ProjectPortfolio\GefSync\Review\FieldDecisions;
use App\Modules\ProjectPortfolio\GefSync\Review\ProjectDecisions;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFields;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Cycle;
use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/**
 * The review queue's decisions (DC2). Each shows only on the kind of item it
 * answers, asks SyncChangePolicy first and requires a reason; the decision
 * classes check everything again and do the work. A refusal is shown and
 * changes nothing.
 */
final class ReviewItemActions
{
    public static function acceptGef(): Action
    {
        return self::decision('acceptGef', SyncChangeKind::FieldChanged)
            ->label('Accept GEF')
            ->icon('heroicon-o-check')
            ->color('success')
            ->modalHeading(fn (SyncChange $record): string => 'Accept GEF’s '.mb_strtolower((string) ReviewItemText::field($record)).'?')
            ->modalDescription(fn (SyncChange $record): string => 'The portal will show GEF’s value: '.ReviewItemText::gefSays($record).'.'
                .(ReviewItemText::correction($record) === null ? '' : ' The staff correction of this field goes.'))
            ->schema([self::reason()])
            ->modalSubmitActionLabel('Accept GEF')
            ->action(fn (SyncChange $record, array $data, Action $action) => self::attempt($action, 'GEF’s value accepted.',
                fn () => app(FieldDecisions::class)->acceptGef(self::actor(), $record, self::text($data, 'reason')),
            ));
    }

    public static function keepOurs(): Action
    {
        return self::decision('keepOurs', SyncChangeKind::FieldChanged)
            ->visible(fn (SyncChange $record): bool => $record->isOpen()
                && $record->kind === SyncChangeKind::FieldChanged
                && SyncedFields::canKeepOurs((string) $record->field))
            ->label('Keep ours')
            ->icon('heroicon-o-hand-raised')
            ->color('gray')
            ->modalHeading(fn (SyncChange $record): string => 'Keep the portal’s '.mb_strtolower((string) ReviewItemText::field($record)).'?')
            ->modalDescription(fn (SyncChange $record): string => 'The portal keeps showing '.ReviewItemText::portalShows($record)
                .(SyncedFields::isKeptApart((string) $record->field) ? '' : ', as a correction with your reason')
                .'. GEF’s value is kept with it, and the sync asks again only if GEF changes it.')
            ->schema([self::reason()])
            ->modalSubmitActionLabel('Keep ours')
            ->action(fn (SyncChange $record, array $data, Action $action) => self::attempt($action, 'The portal’s value kept.',
                fn () => app(FieldDecisions::class)->keepOurs(self::actor(), $record, self::text($data, 'reason')),
            ));
    }

    public static function confirmProject(): Action
    {
        return self::decision('confirmProject', SyncChangeKind::NewProject)
            ->label('Confirm')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->modalHeading('Confirm the new project')
            ->modalDescription('Check it against the master list and GEF’s website. It stays a draft until an approver publishes it.')
            ->fillForm(fn (SyncChange $record): array => [
                'cycle' => $record->project->cycle_id,
                FocalAreasForm::FIELD => $record->project->gef_focal_areas ?? [],
            ])
            ->schema(fn (SyncChange $record): array => [
                Select::make('cycle')
                    ->label('Cycle')
                    ->options(fn (): array => Cycle::query()->orderBy('starts_on')->pluck('code', 'id')->all())
                    ->helperText(ReviewItemText::cycleSource($record->project).'Check it on GEF’s website. Leave it empty if the website doesn’t say, and the sync fills it from GEF.'),
                // GEF's database lacks focal areas for a few projects, so a clerk sets those.
                FocalAreasForm::field($record->project),
                self::reason(),
            ])
            ->modalSubmitActionLabel('Confirm')
            ->action(function (SyncChange $record, array $data, Action $action): void {
                $cycle = is_numeric($data['cycle'] ?? null) ? Cycle::query()->find((int) $data['cycle']) : null;

                self::attempt($action, 'Project confirmed. It waits for an approver to publish it.',
                    fn () => app(ProjectDecisions::class)->confirmNewProject(self::actor(), $record, $cycle, $data[FocalAreasForm::FIELD] ?? [], self::text($data, 'reason')),
                );
            });
    }

    /**
     * G7: on the queue's page, confirms together the new projects whose
     * cycle and focal areas GEF's project database gave, with one reason.
     */
    public static function confirmFilledFromGef(): Action
    {
        return Action::make('confirmFilledFromGef')
            ->label(fn (): string => 'Confirm '.self::filledFromGefCount().' filled in by GEF')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->visible(fn (): bool => Filament::auth()->user()?->can('viewAny', SyncChange::class) === true && self::filledFromGefCount() > 0)
            ->modalHeading('Confirm the new projects GEF filled in')
            ->modalDescription(fn (): string => sprintf(
                '%d new %s the cycle and focal areas GEF’s project database gives. Check them against the master list and GEF’s website, then confirm them together. Each stays a draft until an approver publishes it, and each confirmation goes to the audit log with your reason. Projects you can’t reach, or that change meanwhile, are left to confirm one at a time.',
                self::filledFromGefCount(),
                self::filledFromGefCount() === 1 ? 'project has' : 'projects have',
            ))
            ->schema([self::reason()])
            ->modalSubmitActionLabel('Confirm them')
            ->action(function (array $data, Action $action): void {
                try {
                    $confirmed = app(ProjectDecisions::class)->confirmFilledFromGef(self::actor(), self::text($data, 'reason'));
                } catch (DecisionRefused $refusal) {
                    self::refuse($action, $refusal->getMessage());

                    return;
                }

                $left = self::filledFromGefCount();
                Notification::make()->success()
                    ->title(sprintf('%d %s confirmed.', $confirmed, $confirmed === 1 ? 'project' : 'projects')
                        .($left === 0 ? ' They wait for an approver to publish them.' : " {$left} are left to confirm one at a time."))
                    ->send();
            });
    }

    public static function linkAgency(): Action
    {
        return self::decision('linkAgency', SyncChangeKind::UnknownAgency)
            ->label('Link to an agency')
            ->icon('heroicon-o-link')
            ->modalHeading('Link to an agency the portal has')
            ->modalDescription(fn (SyncChange $record): string => 'GEF names '.ReviewItemText::gefSays($record).'. The agency you choose keeps GEF’s reference, so later syncs recognise it. It joins every project waiting for this agency.')
            ->schema([
                Select::make('agency')
                    ->label('Agency')
                    ->options(fn (): array => Agency::query()->orderBy('code')->get()->mapWithKeys(
                        static fn (Agency $agency): array => [$agency->id => "{$agency->code} · {$agency->name}"],
                    )->all())
                    ->searchable()
                    ->required(),
                self::reason(),
            ])
            ->modalSubmitActionLabel('Link')
            ->action(function (SyncChange $record, array $data, Action $action): void {
                $agency = Agency::query()->find(is_numeric($data['agency'] ?? null) ? (int) $data['agency'] : 0);

                if ($agency === null) {
                    self::refuse($action, 'Choose an agency. Nothing was changed.');

                    return;
                }

                self::attempt($action, "Linked to {$agency->code}.",
                    fn () => app(AgencyDecisions::class)->link(self::actor(), $record, $agency, self::text($data, 'reason')),
                );
            });
    }

    public static function addAgency(): Action
    {
        return self::decision('addAgency', SyncChangeKind::UnknownAgency)
            ->label('Add agency')
            ->icon('heroicon-o-plus')
            ->color('gray')
            ->modalHeading('Add the agency GEF names')
            ->modalDescription('It is added as a GEF agency with GEF’s reference, and joins every project waiting for it.')
            ->fillForm(fn (SyncChange $record): array => [
                'name' => is_array($record->new_value) && is_string($record->new_value['name'] ?? null) ? $record->new_value['name'] : null,
            ])
            ->schema([
                TextInput::make('code')
                    ->label('Code')
                    ->helperText('Capital letters, digits and hyphens, such as UNDP or WWF-US.')
                    ->required()
                    ->maxLength(32),
                TextInput::make('name')
                    ->label('Name')
                    ->required()
                    ->maxLength(255),
                self::reason(),
            ])
            ->modalSubmitActionLabel('Add agency')
            ->action(fn (SyncChange $record, array $data, Action $action) => self::attempt($action, 'Agency added.',
                fn () => app(AgencyDecisions::class)->add(self::actor(), $record, self::text($data, 'code'), self::text($data, 'name'), self::text($data, 'reason')),
            ));
    }

    public static function acknowledge(): Action
    {
        return self::decision('acknowledge', SyncChangeKind::LeftFeed)
            ->label('Acknowledge')
            ->icon('heroicon-o-eye')
            ->color('gray')
            ->modalHeading('Acknowledge that the project left GEF’s feed?')
            ->modalDescription('The project stays as it is, flagged “No longer in GEF’s feed”.')
            ->schema([self::reason()])
            ->modalSubmitActionLabel('Acknowledge')
            ->action(fn (SyncChange $record, array $data, Action $action) => self::attempt($action, 'Acknowledged.',
                fn () => app(ProjectDecisions::class)->acknowledgeLeftFeed(self::actor(), $record, self::text($data, 'reason')),
            ));
    }

    /** The new projects waiting that GEF filled in, among those the signed-in person reaches. */
    private static function filledFromGefCount(): int
    {
        $user = Filament::auth()->user();

        return $user instanceof User
            ? ProjectDecisions::filledFromGef()->whereHas('project', static fn (Builder $project) => $project->visibleTo($user))->count()
            : 0;
    }

    /** A button shown on the open items of one kind, for whoever may decide them. */
    private static function decision(string $name, SyncChangeKind $kind): Action
    {
        return Action::make($name)
            ->visible(fn (SyncChange $record): bool => $record->isOpen() && $record->kind === $kind)
            ->authorize('decide');
    }

    private static function reason(): Textarea
    {
        return Textarea::make('reason')
            ->label('Reason')
            ->helperText('Required. It is kept with the decision and in the audit log.')
            ->required()
            ->rows(2)
            ->maxLength(SyncChange::MAX_REASON_LENGTH);
    }

    /**
     * Makes the decision; on a refusal, says why and keeps the window open.
     *
     * @param  Closure(): SyncChange  $decide
     */
    private static function attempt(Action $action, string $done, Closure $decide): void
    {
        try {
            $decide();
        } catch (DecisionRefused $refusal) {
            self::refuse($action, $refusal->getMessage());

            return;
        }

        Notification::make()->success()->title($done)->send();
    }

    private static function refuse(Action $action, string $why): void
    {
        Notification::make()->danger()->title($why)->send();
        $action->halt();
    }

    /** @param  array<string, mixed>  $data */
    private static function text(array $data, string $key): string
    {
        return is_string($data[$key] ?? null) ? $data[$key] : '';
    }

    private static function actor(): User
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User) {
            throw new AuthorizationException;
        }

        return $user;
    }
}
