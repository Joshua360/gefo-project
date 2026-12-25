<?php

namespace App\Modules\MonitoringEvaluation\Filament;

use App\Modules\MonitoringEvaluation\Models\Indicator;
use App\Modules\MonitoringEvaluation\Models\IndicatorFigure;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\ProjectPortfolio\Support\Quantity;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

/**
 * The fields for an indicator and for a figure, shared by the results
 * tables. The services check the same things again.
 */
final class ResultsForm
{
    /** Digits with commas or spaces, an optional minus and up to four decimals. */
    private const string NUMBER = '/^\s*-?[0-9][0-9, ]*(\.[0-9]{1,4})?\s*$/';

    /** @return list<DatePicker|TextInput> */
    public static function indicatorFields(): array
    {
        return [
            TextInput::make('name')
                ->label('Indicator')
                ->helperText('What is measured, such as “Area of land and ecosystems under restoration”.')
                ->required()
                ->maxLength(TrackingInput::MAX_INDICATOR_NAME_LENGTH),
            TextInput::make('unit')
                ->label('Unit')
                ->helperText('What it is counted in, such as hectares, people or tonnes of CO₂e.')
                ->required()
                ->maxLength(TrackingInput::MAX_UNIT_LENGTH),
            TextInput::make('baseline')
                ->label('Baseline (optional)')
                ->helperText('The value when the project began. Leave it empty if it counts from zero or isn’t known.')
                ->maxLength(32)
                ->regex(self::NUMBER),
            TextInput::make('target')
                ->label('Target (optional)')
                ->helperText('Leave it empty until it is agreed: the table flags an indicator without one.')
                ->maxLength(32)
                ->regex(self::NUMBER),
            DatePicker::make('target_date')
                ->label('Target date (optional)')
                ->minDate(TrackingInput::EARLIEST_DATE)
                ->maxDate(TrackingInput::LATEST_DATE),
        ];
    }

    /** @return array<string, string|null> */
    public static function indicatorValues(Indicator $indicator): array
    {
        return [
            'name' => $indicator->name,
            'unit' => $indicator->unit,
            'baseline' => self::number($indicator->baseline),
            'target' => self::number($indicator->target),
            'target_date' => $indicator->target_date,
        ];
    }

    /** @return list<DatePicker|TextInput|Textarea> */
    public static function figureFields(?string $unit): array
    {
        return [
            DatePicker::make('as_of')
                ->label('Date')
                ->helperText('The date the figure is for, such as the end of the reporting period.')
                ->required()
                ->minDate(TrackingInput::EARLIEST_DATE)
                ->maxDate(TrackingInput::today()),
            TextInput::make('value')
                ->label($unit === null ? 'Figure' : "Figure ({$unit})")
                ->helperText('The actual on that date: for a total, everything achieved since the project began. Commas are fine.')
                ->required()
                ->maxLength(32)
                ->regex(self::NUMBER),
            Textarea::make('note')
                ->label('Where it comes from (optional)')
                ->helperText('The evidence, such as the agency’s PIR for 2026, page 12.')
                ->rows(2)
                ->maxLength(TrackingInput::MAX_NOTE_LENGTH),
        ];
    }

    /** @return array<string, string|null> */
    public static function figureValues(IndicatorFigure $figure): array
    {
        return [
            'as_of' => $figure->as_of,
            'value' => self::number($figure->value),
            'note' => $figure->note,
        ];
    }

    /** A stored number as the form shows it: "19000.0000" is "19,000". */
    public static function number(?string $value): ?string
    {
        return $value === null ? null : Quantity::show($value);
    }
}
