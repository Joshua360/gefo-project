<?php

namespace App\Modules\MonitoringEvaluation\Filament;

use App\Modules\BusinessProcesses\Filament\Proposals\ProposalForm;
use App\Modules\MonitoringEvaluation\Enums\MilestoneStatus;
use App\Modules\MonitoringEvaluation\Enums\ProgressStatus;
use App\Modules\MonitoringEvaluation\Models\Milestone;
use App\Modules\MonitoringEvaluation\Progress\ProgressUpdateApproval;
use App\Modules\MonitoringEvaluation\Progress\ProgressUpdateInput;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\ProjectPortfolio\Models\Project;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Grid;

/**
 * A progress update as staff write it (step 9c), for "Write progress
 * update" and for sending a returned one again. The milestones to choose
 * from are the project's milestones marked done. The form's rules are a
 * convenience: ProgressUpdateApproval checks every value again.
 */
final class ProgressUpdateForm implements ProposalForm
{
    public function kind(): string
    {
        return ProgressUpdateApproval::KEY;
    }

    public function components(Project $project): array
    {
        $today = TrackingInput::today();
        $done = self::milestonesDone($project);

        return [
            Grid::make(2)->schema([
                DatePicker::make('period_start')
                    ->label('Period from')
                    ->required()
                    ->minDate(TrackingInput::EARLIEST_DATE)
                    ->maxDate($today),
                DatePicker::make('period_end')
                    ->label('Period to')
                    ->helperText('Today at the latest: an update reports on a period that has ended.')
                    ->required()
                    ->minDate(TrackingInput::EARLIEST_DATE)
                    ->maxDate($today),
            ]),
            Select::make('status')
                ->label('Implementation status')
                ->options(ProgressStatus::options())
                ->placeholder('Not given')
                ->helperText('Optional. The public site shows it as the project’s implementation status.'),
            Textarea::make('summary')
                ->label('Summary')
                ->helperText('For the public, in plain words: what the project did in the period, and what comes next.')
                ->required()
                ->rows(6)
                ->maxLength(ProgressUpdateInput::MAX_SUMMARY_LENGTH),
            CheckboxList::make('milestones')
                ->label('Milestones reached')
                ->options($done)
                ->helperText($done === []
                    ? 'No milestone is marked done yet. Mark them done in the Milestones tab to list them here.'
                    : 'The milestones marked done in the Milestones tab. The public sees their names as they are when you send this.'),
        ];
    }

    /** The proposal, with the milestones that are still done; nothing else is filled in for a new update. */
    public function fill(Project $project, array $proposal): array
    {
        $values = array_intersect_key($proposal, array_flip(ProgressUpdateInput::KEYS));
        $chosen = is_array($values['milestones'] ?? null) ? $values['milestones'] : [];
        // PHP keeps numeric keys as integers.
        $done = array_map(strval(...), array_keys(self::milestonesDone($project)));

        $values['milestones'] = array_values(array_filter(
            array_map(static fn (mixed $id): string => is_scalar($id) ? (string) $id : '', $chosen),
            static fn (string $id): bool => in_array($id, $done, true),
        ));

        return $values;
    }

    public function proposal(array $data): array
    {
        return array_intersect_key($data, array_flip(ProgressUpdateInput::KEYS));
    }

    /**
     * The project's milestones marked done, in the order they were done.
     *
     * @return array<int, string> names with the date, by id
     */
    private static function milestonesDone(Project $project): array
    {
        $done = [];

        $milestones = Milestone::query()
            ->where('project_id', $project->getKey())
            ->where('status', MilestoneStatus::Done->value)
            ->orderBy('completed_on')
            ->orderBy('id')
            ->get();

        foreach ($milestones as $milestone) {
            $done[(int) $milestone->getKey()] = "{$milestone->title} (done ".TrackingInput::show($milestone->completed_on).')';
        }

        return $done;
    }
}
