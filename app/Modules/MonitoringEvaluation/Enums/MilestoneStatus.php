<?php

namespace App\Modules\MonitoringEvaluation\Enums;

/** Where a milestone stands, as the agency or the OFP reports it (AS2). */
enum MilestoneStatus: string
{
    case Planned = 'planned';

    /** Reached, on the date given. */
    case Done = 'done';

    /** Not reached by the planned date: it has a new date and a reason. */
    case Delayed = 'delayed';

    /** No longer planned, with a reason. */
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Planned',
            self::Done => 'Done',
            self::Delayed => 'Delayed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Planned => 'gray',
            self::Done => 'success',
            self::Delayed => 'warning',
            self::Cancelled => 'gray',
        };
    }

    /** @return array<string, string> labels by value, for a form */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }
}
