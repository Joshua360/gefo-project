<?php

namespace App\Modules\AnalyticsIntelligence\RiskFlags;

use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use LogicException;

/**
 * The risk rules (step 10c), as each module tags them with RiskRule::TAG,
 * and checking a project against all of them. Only projects under
 * implementation are checked (S8): for any other, no rule applies, so its
 * flags clear.
 */
final readonly class RiskRules
{
    /** @var array<string, RiskRule> */
    private array $rules;

    /** @param  iterable<RiskRule>  $rules */
    public function __construct(iterable $rules)
    {
        $byKey = [];

        foreach ($rules as $rule) {
            $key = $rule->key();

            if (preg_match('/^[a-z][a-z_]{1,39}$/', $key) !== 1 || isset($byKey[$key])) {
                throw new LogicException("Risk rule key \"{$key}\" is not valid, or is used twice.");
            }

            $byKey[$key] = $rule;
        }

        $this->rules = $byKey;
    }

    /** @return array<string, RiskRule> by key, in the order they were tagged */
    public function all(): array
    {
        return $this->rules;
    }

    /** A flag's name: the rule's label, or for a rule no longer checked, its key in words. */
    public function label(string $key): string
    {
        return isset($this->rules[$key]) ? $this->rules[$key]->label() : ucfirst(str_replace('_', ' ', $key));
    }

    /** @return array<string, string> each rule's label by key, for a filter */
    public function options(): array
    {
        return array_map(static fn (RiskRule $rule): string => $rule->label(), $this->rules);
    }

    /**
     * @param  string  $today  the date in Nairobi, "2026-12-26"
     * @return array<string, RiskCheck> by rule key
     */
    public function check(RiskSubject $project, string $today): array
    {
        if ($project->stage !== ProjectStage::UnderImplementation) {
            $why = 'Not under implementation'.($project->stage === null ? '' : ' ('.$project->stage->label().')').', so the portal no longer checks it.';

            return array_map(static fn (): RiskCheck => RiskCheck::notApplicable($why), $this->rules);
        }

        return array_map(static fn (RiskRule $rule): RiskCheck => $rule->check($project, $today), $this->rules);
    }

    /**
     * What stops the rules checking a project under implementation:
     * "no milestones; no PIR ratings". Null when nothing does.
     *
     * @param  array<string, RiskCheck>  $checks
     */
    public static function missing(array $checks): ?string
    {
        $missing = [];

        foreach ($checks as $check) {
            if ($check->outcome === RiskOutcome::CannotCheck && ! in_array($check->text, $missing, true)) {
                $missing[] = $check->text;
            }
        }

        return $missing === [] ? null : implode('; ', $missing);
    }
}
