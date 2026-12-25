<?php

namespace App\Modules\MonitoringEvaluation\Enums;

/**
 * How a project stands, as a progress update says (step 9c). Optional, and
 * shown on the public site as the project's implementation status. The
 * OFP's default until it confirms its own scale (step 9 proposal).
 */
enum ProgressStatus: string
{
    case OnTrack = 'on_track';
    case SomeDelays = 'some_delays';
    case OffTrack = 'off_track';

    public function label(): string
    {
        return match ($this) {
            self::OnTrack => 'On track',
            self::SomeDelays => 'Some delays',
            self::OffTrack => 'Off track',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::OnTrack => 'success',
            self::SomeDelays => 'warning',
            self::OffTrack => 'danger',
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
