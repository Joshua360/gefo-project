<?php

namespace App\Modules\AnalyticsIntelligence\Filament;

use App\Modules\AnalyticsIntelligence\Figures\PortfolioScope;
use App\Modules\AnalyticsIntelligence\Totals\PortfolioRow;
use App\Modules\AnalyticsIntelligence\Totals\PortfolioTotal;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\ProjectPortfolio\Support\Usd;

/**
 * How the dashboard words its figures. Amounts are exact, to the cent, so
 * they can be checked against the master list, and every gap is said. The
 * totals are Kenya's money (PortfolioTotal); what they leave out is said
 * beside them.
 */
final class PortfolioText
{
    /** What a line shows when it has no projects. */
    public const string NOTHING = '–';

    /** What an amount shows when no project on the line has one. */
    public const string NO_FIGURES = 'No figures';

    /**
     * One line of a breakdown, as its table shows it.
     *
     * @return array<string, string|null>
     */
    public static function row(PortfolioRow $row, PortfolioScope $scope): array
    {
        $total = $row->total;

        return [
            'label' => $row->label,
            'detail' => $row->detail,
            'projects' => number_format($total->projects),
            'projects_note' => $scope === PortfolioScope::All && $total->projects > 0 ? number_format($total->published).' published' : null,
            'grant' => self::amount($total->grantCents, $total->withoutGrant, $total->counted),
            'grant_note' => self::join(self::byShare($total), self::without($total->withoutGrant, $total->counted)),
            'co_financing' => self::amount($total->coFinancingCents, $total->withoutCoFinancing, $total->counted),
            'co_financing_note' => self::without($total->withoutCoFinancing, $total->counted),
            'disbursed' => self::amount($total->disbursedCents, $total->withoutDisbursement, $total->counted),
            'disbursed_note' => self::sources($total),
            'share' => $total->disbursedShare() ?? self::NOTHING,
            'share_note' => self::shareNote($total),
            'apart' => self::amount(
                $total->apartGrantCents + $total->programmeGrantCents,
                $total->apartWithoutGrant + $total->programmesWithoutGrant,
                $total->apart + $total->programmes,
            ),
            'apart_note' => self::join(
                self::apart($total->apart),
                self::programmes($total->programmes),
                self::without($total->apartWithoutGrant + $total->programmesWithoutGrant, $total->apart + $total->programmes),
            ),
        ];
    }

    /** "Kenya’s share of 2 regional or global projects"; null when every counted project is national. */
    public static function byShare(PortfolioTotal $total): ?string
    {
        return match ($total->byShare) {
            0 => null,
            1 => 'Kenya’s share of 1 regional or global project',
            default => 'Kenya’s share of '.number_format($total->byShare).' regional or global projects',
        };
    }

    /** "3 regional or global, Kenya’s share unknown"; null when there is none. */
    public static function apart(int $apart): ?string
    {
        return $apart === 0 ? null : number_format($apart).' regional or global, Kenya’s share unknown';
    }

    /** "1 programme"; null when there is none. */
    public static function programmes(int $programmes): ?string
    {
        return match ($programmes) {
            0 => null,
            1 => '1 programme',
            default => number_format($programmes).' programmes',
        };
    }

    /** The parts that aren't empty, joined with " · "; null when every part is. */
    public static function join(?string ...$parts): ?string
    {
        $parts = array_filter($parts, static fn (?string $part): bool => $part !== null && $part !== '');

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /**
     * "USD 1,234.50"; NO_FIGURES when no project has the amount, and NOTHING
     * when there is no project. $projects is how many projects the amount
     * counts: for Kenya's totals, PortfolioTotal::$counted.
     */
    public static function amount(int $cents, int $without, int $projects): string
    {
        return match (true) {
            $projects === 0 => self::NOTHING,
            $without === $projects => self::NO_FIGURES,
            default => Usd::format($cents),
        };
    }

    /**
     * "2 projects without a figure"; null when every project has one, or none
     * has (the amount says so). $noun names what is counted, such as "programme".
     */
    public static function without(int $without, int $projects, string $noun = 'project'): ?string
    {
        return match (true) {
            $without === 0, $without === $projects => null,
            $without === 1 => "1 {$noun} without a figure",
            default => number_format($without)." {$noun}s without a figure",
        };
    }

    /** "Published: USD 1,234.50", with any gap among the published projects. */
    public static function published(int $cents, int $without, int $projects): string
    {
        $gap = self::without($without, $projects);

        return 'Published: '.self::amount($cents, $without, $projects).($gap === null ? '' : ", {$gap}");
    }

    /**
     * Where the disbursed figures come from (S4): "Agency figures for 3,
     * GEF’s payments for 5 and neither for 1; the oldest from 30 Jun 2025."
     */
    public static function sources(PortfolioTotal $total): ?string
    {
        $parts = array_values(array_filter([
            $total->fromAgency > 0 ? 'agency figures for '.number_format($total->fromAgency) : null,
            $total->fromGef > 0 ? 'GEF’s payments for '.number_format($total->fromGef) : null,
            $total->withoutDisbursement > 0 && $total->withoutDisbursement < $total->counted ? 'neither for '.number_format($total->withoutDisbursement) : null,
        ]));

        if ($parts === []) {
            return null;
        }

        $last = array_pop($parts);
        $text = ucfirst($parts === [] ? $last : implode(', ', $parts).' and '.$last);

        return $text.($total->oldestFigureOn === null ? '.' : '; the oldest from '.TrackingInput::show($total->oldestFigureOn).'.');
    }

    /** Said when some projects have no grant figure, as the share leaves them out. */
    public static function shareNote(PortfolioTotal $total): ?string
    {
        return $total->withoutGrant > 0 && $total->disbursedShare() !== null ? 'Of the projects with a grant figure' : null;
    }
}
