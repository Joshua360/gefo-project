<?php

namespace App\Modules\AnalyticsIntelligence\Figures;

/**
 * Which projects the dashboard counts (step 10, S1): every project in the
 * portal, drafts too, so the totals can match the reconciled master list; or
 * only the published ones, which match the home page.
 */
enum PortfolioScope: string
{
    case All = 'all';
    case Published = 'published';

    public function label(): string
    {
        return match ($this) {
            self::All => 'All projects, drafts included',
            self::Published => 'Published projects only',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $scope) {
            $options[$scope->value] = $scope->label();
        }

        return $options;
    }

    /** A filter's value, which the browser sends: anything unknown counts every project. */
    public static function fromFilter(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom($value) ?? self::All) : self::All;
    }
}
