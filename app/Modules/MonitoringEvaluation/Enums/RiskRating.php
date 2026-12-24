<?php

namespace App\Modules\MonitoringEvaluation\Enums;

/**
 * The overall risk rating in a Project Implementation Report (AS3): GEF's
 * four-point scale, from Low to High.
 */
enum RiskRating: string
{
    case Low = 'L';
    case Moderate = 'M';
    case Substantial = 'S';
    case High = 'H';

    public function label(): string
    {
        return match ($this) {
            self::Low => 'Low',
            self::Moderate => 'Moderate',
            self::Substantial => 'Substantial',
            self::High => 'High',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Low => 'success',
            self::Moderate => 'gray',
            self::Substantial => 'warning',
            self::High => 'danger',
        };
    }

    /** @return array<string, string> labels by value, lowest first, for a form */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $rating) {
            $options[$rating->value] = $rating->label();
        }

        return $options;
    }
}
