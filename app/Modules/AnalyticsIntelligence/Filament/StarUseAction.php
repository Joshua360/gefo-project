<?php

namespace App\Modules\AnalyticsIntelligence\Filament;

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Star\StarArea;
use App\Modules\AnalyticsIntelligence\Star\StarCycles;
use App\Modules\AnalyticsIntelligence\Star\StarUses;
use App\Modules\MonitoringEvaluation\Filament\TrackingActions;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\ProjectPortfolio\Models\Project;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Illuminate\Support\Facades\Gate;

/**
 * Enter or change a project's STAR use (step 10e, S12), on its page and on
 * the dashboard's list of projects without it. Shown to those who may
 * (ProjectPolicy::setStarUse), on projects in STAR's cycles.
 */
final class StarUseAction
{
    public static function make(): Action
    {
        return Action::make('setStarUse')
            ->label(fn (Project $record): string => $record->starUse === null ? 'Enter STAR use' : 'STAR use')
            ->icon('heroicon-o-chart-pie')
            ->color('gray')
            ->visible(fn (Project $record): bool => StarCycles::whyNone($record) === null
                && self::may($record))
            ->modalHeading(fn (Project $record): string => "STAR use: GEF {$record->gef_project_id}")
            ->modalDescription(fn (Project $record): string => self::description($record))
            ->fillForm(fn (Project $record): array => [...StarUses::startingValues($record), 'note' => $record->starUse?->note])
            ->schema([
                ...array_map(
                    fn (StarArea $area) => StarText::amountField($area, $area->label(), required: true),
                    StarArea::cases(),
                ),
                Textarea::make('note')
                    ->label('Source (optional)')
                    ->helperText('Where the figures come from, such as the project’s CEO endorsement request.')
                    ->rows(2)
                    ->maxLength(TrackingInput::MAX_NOTE_LENGTH),
            ])
            ->modalSubmitActionLabel('Save')
            ->action(fn (Project $record, array $data, Action $action) => TrackingActions::attempt($action, 'STAR use saved.',
                fn () => app(StarUses::class)->set(TrackingActions::actor(), $record, $data, TrackingActions::text($data['note'] ?? null)),
            ));
    }

    private static function may(Project $project): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && Gate::forUser($user)->allows('setStarUse', $project);
    }

    private static function description(Project $project): string
    {
        $cycle = $project->cycle->name ?? '';
        $description = "How much of Kenya’s {$cycle} STAR allocation the project uses, by focal area, from its GEF documents, agency fees and project preparation grants included. Enter 0 where it uses none, and 0 everywhere for a project funded outside STAR, such as by the LDCF or SCCF, where GEF’s project database doesn’t say so.";

        if ($project->starUse === null && array_filter(StarUses::startingValues($project)) !== []) {
            $description .= ' As a national project in one focal area, its GEF grant is filled in to start with: check it against the documents.';
        }

        return $description;
    }
}
