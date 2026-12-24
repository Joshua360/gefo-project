<?php

namespace App\Modules\MonitoringEvaluation\Enums;

/**
 * GEF's six-point scale for a project's development objective and its
 * implementation progress, as Project Implementation Reports give them (AS3).
 */
enum PerformanceRating: string
{
    case HighlySatisfactory = 'HS';
    case Satisfactory = 'S';
    case ModeratelySatisfactory = 'MS';
    case ModeratelyUnsatisfactory = 'MU';
    case Unsatisfactory = 'U';
    case HighlyUnsatisfactory = 'HU';

    public function label(): string
    {
        return match ($this) {
            self::HighlySatisfactory => 'Highly satisfactory (HS)',
            self::Satisfactory => 'Satisfactory (S)',
            self::ModeratelySatisfactory => 'Moderately satisfactory (MS)',
            self::ModeratelyUnsatisfactory => 'Moderately unsatisfactory (MU)',
            self::Unsatisfactory => 'Unsatisfactory (U)',
            self::HighlyUnsatisfactory => 'Highly unsatisfactory (HU)',
        };
    }

    /** Moderately unsatisfactory or worse: the ratings the dashboard will flag (step 10). */
    public function isOfConcern(): bool
    {
        return in_array($this, [self::ModeratelyUnsatisfactory, self::Unsatisfactory, self::HighlyUnsatisfactory], true);
    }

    public function color(): string
    {
        return $this->isOfConcern() ? 'danger' : 'success';
    }

    /** @return array<string, string> labels by value, best first, for a form */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $rating) {
            $options[$rating->value] = $rating->label();
        }

        return $options;
    }
}
