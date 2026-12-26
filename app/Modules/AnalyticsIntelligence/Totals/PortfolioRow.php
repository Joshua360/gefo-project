<?php

namespace App\Modules\AnalyticsIntelligence\Totals;

/** One line of a breakdown: a cycle, a focal area or an agency, and what its projects add up to. */
final readonly class PortfolioRow
{
    /** The key of the line for projects in no group: no cycle, no focal area or no agency. */
    public const string NONE = 'none';

    /**
     * @param  string  $key  the group's key: a cycle's or agency's id, a focal area's name, or NONE
     * @param  string|null  $detail  more about the group, such as an agency's full name
     */
    public function __construct(
        public string $key,
        public string $label,
        public ?string $detail,
        public PortfolioTotal $total,
    ) {}

    public function isNone(): bool
    {
        return $this->key === self::NONE;
    }
}
