<?php

namespace App\Modules\AnalyticsIntelligence\RiskFlags;

use App\Modules\AnalyticsIntelligence\Models\RiskFlag;
use App\Modules\ProjectPortfolio\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Raises and clears the risk flags (step 10c), after each sync, whenever a
 * project's tracking data changes, and every night. Each project is checked
 * against every rule: a rule that holds raises a flag, or keeps the open one
 * with the latest reason; one that no longer holds clears it, saying why.
 * Nobody dismisses a flag (S9), so the flags always match the data.
 *
 * Recalculations take turns (a PostgreSQL advisory lock), so two at once
 * can't raise the same flag twice; the database also allows one open flag
 * per project and rule.
 */
final readonly class RiskFlagUpdater
{
    public function __construct(
        private RiskRules $rules,
        private RiskSubjects $subjects,
        private ConnectionInterface $db,
        private Repository $config,
    ) {}

    /** @param  list<int>|null  $projectIds  the projects to check; null for every project */
    public function recalculate(?array $projectIds = null, ?CarbonImmutable $now = null): RecalculationResult
    {
        $now ??= CarbonImmutable::now();
        $today = $now->setTimezone($this->timezone())->toDateString();

        return $this->db->transaction(function () use ($projectIds, $now, $today): RecalculationResult {
            $this->db->select("select pg_advisory_xact_lock(hashtext('gef_risk_flags'))");

            $projects = Project::query();

            if ($projectIds !== null) {
                $projects->whereKey(array_values(array_unique($projectIds)));
            }

            $subjects = $this->subjects->of($projects);
            $open = $this->openFlags($projectIds === null ? null : array_map(static fn (RiskSubject $subject): int => $subject->projectId, $subjects));
            $result = new RecalculationResult;
            $result->projects = count($subjects);

            foreach ($subjects as $subject) {
                foreach ($this->rules->check($subject, $today) as $key => $check) {
                    $this->apply($open->get("{$subject->projectId}|{$key}"), $subject, $key, $check, $now, $result);
                }
            }

            return $result;
        });
    }

    private function apply(?RiskFlag $flag, RiskSubject $subject, string $key, RiskCheck $check, CarbonImmutable $now, RecalculationResult $result): void
    {
        if ($check->isFlagged()) {
            if ($flag === null) {
                (new RiskFlag)->forceFill([
                    'project_id' => $subject->projectId,
                    'rule' => $key,
                    'reason' => $check->text,
                    'raised_at' => $now,
                    'checked_at' => $now,
                ])->save();
                $result->raised++;
            } else {
                $flag->forceFill(['reason' => $check->text, 'checked_at' => $now])->save();
                $result->stillOpen++;
            }

            return;
        }

        if ($flag !== null) {
            $flag->forceFill(['cleared_at' => $now, 'cleared_note' => self::clearedNote($check)])->save();
            $result->cleared++;
        }
    }

    /**
     * @param  list<int>|null  $projectIds
     * @return Collection<string, RiskFlag> keyed "project id|rule"
     */
    private function openFlags(?array $projectIds): Collection
    {
        $flags = RiskFlag::query()->open();

        if ($projectIds !== null) {
            $flags->whereIn('project_id', $projectIds);
        }

        return $flags->get()->keyBy(static fn (RiskFlag $flag): string => "{$flag->project_id}|{$flag->rule}");
    }

    private static function clearedNote(RiskCheck $check): string
    {
        return $check->outcome === RiskOutcome::CannotCheck
            ? "Can’t be checked any more: {$check->text}."
            : $check->text;
    }

    private function timezone(): string
    {
        $timezone = $this->config->get('gef_staff.display_timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : 'Africa/Nairobi';
    }
}
