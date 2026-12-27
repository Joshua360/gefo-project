<?php

namespace App\Modules\AnalyticsIntelligence\Filament\Widgets;

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Filament\StarText;
use App\Modules\AnalyticsIntelligence\Star\StarAllocations;
use App\Modules\AnalyticsIntelligence\Star\StarArea;
use App\Modules\AnalyticsIntelligence\Star\StarCycleFigures;
use App\Modules\AnalyticsIntelligence\Star\StarCycles;
use App\Modules\AnalyticsIntelligence\Star\StarProgramme;
use App\Modules\IdentityAdministration\Access\StaffAccess;
use App\Modules\MonitoringEvaluation\Filament\TrackingActions;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Support\Usd;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * STAR on the dashboard (step 10e): for each cycle from GEF-5, Kenya's
 * allocation by focal area as the OFP enters it, what the cycle's projects
 * have programmed, from the STAR use entered for them, and what is left.
 * Each cycle says how many of its projects lack STAR use, so what is left is
 * never quietly wrong. Those who may (star.manage) set the allocation here.
 */
final class StarTable extends TableWidget
{
    use ShowsDashboardFigures;

    protected static ?int $sort = 16;

    protected int|string|array $columnSpan = 'full';

    /** @var array<int, StarCycleFigures>|null this request's figures, by cycle id; read once the page is drawn, after any change */
    private ?array $figures = null;

    public function table(Table $table): Table
    {
        $areaColumns = array_map(
            fn (StarArea $area): TextColumn => TextColumn::make($area->value)
                ->label($area->label())
                ->state(fn (Cycle $record): string => StarText::remaining($this->figuresFor($record)->remaining($area)))
                ->description(fn (Cycle $record): string => StarText::allocatedAndProgrammed($this->figuresFor($record)->allocated($area), $this->figuresFor($record)->programmed($area)))
                ->color(fn (Cycle $record): ?string => ($this->figuresFor($record)->remaining($area) ?? 0) < 0 ? 'danger' : null),
            StarArea::cases(),
        );

        return $table
            ->heading('STAR')
            ->description('Kenya’s STAR allocation for each GEF cycle from GEF-5, by focal area, as the OFP enters it. Programmed is the STAR use entered for the cycle’s projects, drafts included, agency fees and project preparation grants too; what is left is the allocation less that. Projects GEF lists as funded from the LDCF, SCCF, CBIT, GBFF or NPIF, and programmes, whose projects carry their STAR use, aren’t counted. A project whose STAR use isn’t entered counts as nothing, so where some are missing, less may be left than shown.')
            ->query(fn (): Builder => StarCycles::query())
            ->columns([
                TextColumn::make('name')
                    ->label('Cycle')
                    ->description(fn (Cycle $record): string => $record->starts_on->format('j M Y').' to '.$record->ends_on->format('j M Y')),
                ...$areaColumns,
                TextColumn::make('total')
                    ->label('All three')
                    ->state(fn (Cycle $record): string => StarText::remaining($this->figuresFor($record)->remainingTotal()))
                    ->description(fn (Cycle $record): string => StarText::allocatedAndProgrammed($this->figuresFor($record)->allocatedTotal(), $this->figuresFor($record)->programmedTotal()))
                    ->color(fn (Cycle $record): ?string => ($this->figuresFor($record)->remainingTotal() ?? 0) < 0 ? 'danger' : null),
                TextColumn::make('notEntered')
                    ->label('STAR use not entered')
                    ->state(fn (Cycle $record): string => self::notEntered($this->figuresFor($record)))
                    ->badge()
                    ->color(fn (Cycle $record): string => $this->figuresFor($record)->notEntered > 0 ? 'warning' : 'success'),
            ])
            ->recordActions([$this->setAllocationAction()])
            ->paginated(false);
    }

    private function setAllocationAction(): Action
    {
        return Action::make('setAllocation')
            ->label('Set allocation')
            ->icon('heroicon-o-pencil-square')
            ->visible(fn (): bool => self::mayManage())
            ->modalHeading(fn (Cycle $record): string => "Kenya’s STAR allocation for {$record->name}")
            ->modalDescription('From GEF’s letter on the cycle’s country allocations. Leave an area empty until it is known.')
            ->fillForm(fn (Cycle $record): array => self::currentAllocation($record))
            ->schema([
                ...array_map(
                    fn (StarArea $area) => StarText::amountField($area, $area->label(), required: false)->placeholder('Not entered'),
                    StarArea::cases(),
                ),
                Textarea::make('note')
                    ->label('Source (optional)')
                    ->helperText('Where the figures come from, such as GEF’s letter on the cycle’s allocations.')
                    ->rows(2)
                    ->maxLength(TrackingInput::MAX_NOTE_LENGTH),
            ])
            ->modalSubmitActionLabel('Save')
            ->action(fn (Cycle $record, array $data, Action $action) => TrackingActions::attempt($action, "STAR allocation for {$record->name} saved.",
                fn () => app(StarAllocations::class)->set(TrackingActions::actor(), $record, $data, TrackingActions::text($data['note'] ?? null)),
            ));
    }

    private function figuresFor(Cycle $cycle): StarCycleFigures
    {
        $this->figures ??= app(StarProgramme::class)->forUser($this->viewer());

        return $this->figures[$cycle->id] ?? new StarCycleFigures($cycle, [], [], 0, 0);
    }

    /** @return array<string, string|null> the form's values */
    private static function currentAllocation(Cycle $cycle): array
    {
        $allocation = $cycle->starAllocation;
        $values = ['note' => $allocation?->note];

        foreach (StarArea::cases() as $area) {
            $cents = $allocation?->cents($area);
            $values[$area->value] = $cents === null ? null : Usd::amount($cents);
        }

        return $values;
    }

    private static function notEntered(StarCycleFigures $figures): string
    {
        return match (true) {
            $figures->projects === 0 => 'No projects',
            $figures->notEntered === 0 => 'None',
            default => "{$figures->notEntered} of {$figures->projects} ".Str::plural('project', $figures->projects),
        };
    }

    private static function mayManage(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && app(StaffAccess::class)->canManageStar($user);
    }
}
