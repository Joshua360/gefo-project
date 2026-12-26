<?php

namespace App\Modules\AnalyticsIntelligence\RiskFlags\Rules;

use App\Modules\AnalyticsIntelligence\RiskFlags\RiskCheck;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskRule;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskSubject;
use App\Modules\MonitoringEvaluation\Enums\MilestoneStatus;
use App\Modules\MonitoringEvaluation\Models\Milestone;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;

/**
 * Delayed milestones (S6, the OFP's default until it confirms): a milestone
 * marked delayed, whatever its new date, or one still planned after its
 * date.
 */
final class DelayedMilestonesRule implements RiskRule
{
    public const string KEY = 'delayed_milestones';

    /** The most milestones a reason names; it counts the rest. */
    public const int MAX_NAMED = 5;

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return 'Delayed milestones';
    }

    public function check(RiskSubject $project, string $today): RiskCheck
    {
        if ($project->milestones === []) {
            return RiskCheck::cannotCheck('no milestones');
        }

        $behind = array_values(array_filter(
            $project->milestones,
            static fn (Milestone $milestone): bool => $milestone->status === MilestoneStatus::Delayed
                || ($milestone->status === MilestoneStatus::Planned && $milestone->planned_on < $today),
        ));

        if ($behind === []) {
            return RiskCheck::clear('No milestone is delayed or past its date.');
        }

        $count = count($behind);
        $named = array_map(self::describe(...), array_slice($behind, 0, self::MAX_NAMED));
        $more = $count > self::MAX_NAMED ? '; and '.($count - self::MAX_NAMED).' more' : '';

        return RiskCheck::flagged(($count === 1 ? '1 milestone is' : "{$count} milestones are").' behind: '.implode('; ', $named).$more.'.');
    }

    private static function describe(Milestone $milestone): string
    {
        $planned = TrackingInput::show($milestone->planned_on);

        return $milestone->status === MilestoneStatus::Delayed
            ? "“{$milestone->title}”, planned for {$planned}, delayed to ".TrackingInput::show($milestone->revised_on)
            : "“{$milestone->title}”, planned for {$planned} and not marked done";
    }
}
