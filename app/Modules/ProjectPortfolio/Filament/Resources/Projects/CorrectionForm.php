<?php

namespace App\Modules\ProjectPortfolio\Filament\Resources\Projects;

use App\Modules\BusinessProcesses\Filament\Proposals\ProposalForm;
use App\Modules\ProjectPortfolio\Corrections\CorrectableFields;
use App\Modules\ProjectPortfolio\Corrections\ProjectCorrectionApproval;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFields;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Project;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

/**
 * The GEF fields staff may correct (DC3), filled with what the project
 * shows, for "Propose correction" and for sending a returned correction
 * again. Adding a project by hand (DC4) uses the same fields. The form's
 * rules are a convenience: CorrectableFields checks every value again.
 */
final class CorrectionForm implements ProposalForm
{
    public function kind(): string
    {
        return ProjectCorrectionApproval::KEY;
    }

    public function components(Project $project): array
    {
        return self::fields();
    }

    /**
     * The fields, without a project: for a project added by hand.
     *
     * @return list<TextInput|Textarea|Select|DatePicker>
     */
    public static function fields(): array
    {
        return [
            TextInput::make('gef_title')
                ->label('Title')
                ->required()
                ->maxLength(CorrectableFields::MAX_TITLE_LENGTH),
            Select::make(SyncedFields::IMPLEMENTING_AGENCIES)
                ->label('Implementing agencies')
                ->multiple()
                ->searchable()
                ->required()
                ->maxItems(CorrectableFields::MAX_AGENCIES)
                ->options(fn (): array => Agency::query()->where('is_gef_agency', true)->orderBy('name')->pluck('name', 'code')->all()),
            Select::make('gef_stage')
                ->label('Status')
                ->required()
                ->options(collect(ProjectStage::cases())->mapWithKeys(static fn (ProjectStage $stage): array => [$stage->value => $stage->label()])->all()),
            TextInput::make('gef_grant_usd')
                ->label('GEF grant (USD)')
                ->helperText('In US dollars, such as 1250000 or 1250000.50. Leave it empty if it isn’t known.')
                ->maxLength(20),
            DatePicker::make('gef_start_date')
                ->label('Start date')
                ->minDate('1990-01-01')
                ->maxDate('2100-12-31'),
            DatePicker::make('gef_end_date')
                ->label('End date')
                ->minDate('1990-01-01')
                ->maxDate('2100-12-31'),
            Textarea::make('gef_description')
                ->label('Description')
                ->rows(4)
                ->maxLength(CorrectableFields::MAX_DESCRIPTION_LENGTH),
        ];
    }

    /** What the project shows, with the proposal's values in place of it. */
    public function fill(Project $project, array $proposal): array
    {
        $shown = array_intersect_key(SyncedFields::fromProject($project), array_flip(CorrectableFields::all()));

        return array_replace($shown, array_intersect_key($proposal, $shown));
    }

    /** Every field, as entered: the correction keeps those that change. */
    public function proposal(array $data): array
    {
        return array_intersect_key($data, array_flip(CorrectableFields::all()));
    }
}
