<?php

namespace App\Modules\AnalyticsIntelligence\RiskFlags;

use InvalidArgumentException;

/**
 * What checking a project against one rule found, with the reason in plain
 * words: why it is flagged, why not, or what is missing. A flag keeps the
 * reason, so the manual check of 10 projects is a lookup, not a calculation.
 */
final readonly class RiskCheck
{
    private function __construct(
        public RiskOutcome $outcome,
        public string $text,
    ) {
        if (trim($text) === '') {
            throw new InvalidArgumentException('A risk check says why.');
        }
    }

    public static function flagged(string $reason): self
    {
        return new self(RiskOutcome::Flagged, $reason);
    }

    public static function clear(string $note): self
    {
        return new self(RiskOutcome::Clear, $note);
    }

    /** @param  string  $missing  what the project lacks: "no PIR ratings" */
    public static function cannotCheck(string $missing): self
    {
        return new self(RiskOutcome::CannotCheck, $missing);
    }

    public static function notApplicable(string $why): self
    {
        return new self(RiskOutcome::NotApplicable, $why);
    }

    public function isFlagged(): bool
    {
        return $this->outcome === RiskOutcome::Flagged;
    }
}
