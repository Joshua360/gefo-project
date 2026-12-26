<?php

namespace App\Modules\AnalyticsIntelligence\Filament\Widgets;

use App\Modules\AnalyticsIntelligence\Figures\PortfolioFigures;
use App\Modules\AnalyticsIntelligence\Figures\PortfolioScope;
use App\Modules\AnalyticsIntelligence\Figures\ProjectFigures;
use App\Modules\AnalyticsIntelligence\Filament\PortfolioText;
use App\Modules\AnalyticsIntelligence\Totals\PortfolioTotal;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * The portfolio's headline figures (AP3, step 10b): every project in the
 * portal, with the published projects' figures beside them, which match the
 * home page's.
 */
final class PortfolioOverview extends StatsOverviewWidget
{
    use ShowsDashboardFigures;

    protected static ?int $sort = 10;

    // Figures change when staff record them, not by the second.
    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Portfolio';

    protected ?string $description = 'Every project in the portal, drafts included, from GEF’s files and what staff record. An amount adds up the projects that have one, and says how many don’t.';

    /** @return list<Stat> */
    protected function getStats(): array
    {
        $figures = app(PortfolioFigures::class)->reachableBy($this->viewer(), PortfolioScope::All);
        $publishedFigures = array_values(array_filter($figures, static fn (ProjectFigures $project): bool => $project->isPublished));
        $all = PortfolioTotal::of($figures);
        $published = PortfolioTotal::of($publishedFigures);

        return [
            Stat::make('Projects', number_format($all->projects))
                ->description(self::projects($all, $published, $publishedFigures)),
            Stat::make('GEF grant', PortfolioText::amount($all->grantCents, $all->withoutGrant, $all->projects))
                ->description(self::join(
                    PortfolioText::without($all->withoutGrant, $all->projects),
                    PortfolioText::published($published->grantCents, $published->withoutGrant, $published->projects),
                )),
            Stat::make('Kenya’s share of the grant', PortfolioText::amount($all->kenyaShareCents, $all->withoutKenyaShare, $all->projects))
                ->description(self::join(
                    'For a project in several countries, the part GEF gives Kenya',
                    PortfolioText::without($all->withoutKenyaShare, $all->projects),
                )),
            Stat::make('Co-financing', PortfolioText::amount($all->coFinancingCents, $all->withoutCoFinancing, $all->projects))
                ->description(self::join(
                    PortfolioText::without($all->withoutCoFinancing, $all->projects),
                    PortfolioText::published($published->coFinancingCents, $published->withoutCoFinancing, $published->projects),
                )),
            Stat::make('Disbursed', PortfolioText::amount($all->disbursedCents, $all->withoutDisbursement, $all->projects))
                ->description(self::join(
                    $all->disbursedShare() === null ? null : $all->disbursedShare().' of the grant',
                    PortfolioText::sources($all),
                )),
        ];
    }

    /**
     * "12 published, in 4 cycles; 28 drafts". The count of cycles is the
     * home page's: the cycles with a published project.
     *
     * @param  list<ProjectFigures>  $publishedFigures
     */
    private static function projects(PortfolioTotal $all, PortfolioTotal $published, array $publishedFigures): string
    {
        $cycles = count(array_unique(array_filter(
            array_map(static fn (ProjectFigures $project): ?int => $project->cycleId, $publishedFigures),
            static fn (?int $cycle): bool => $cycle !== null,
        )));
        $drafts = $all->projects - $published->projects;

        return sprintf(
            '%s published%s; %s %s',
            number_format($published->projects),
            $published->projects === 0 ? '' : ', in '.$cycles.($cycles === 1 ? ' cycle' : ' cycles'),
            number_format($drafts),
            $drafts === 1 ? 'draft' : 'drafts',
        );
    }

    private static function join(?string ...$parts): string
    {
        return implode(' · ', array_filter($parts, static fn (?string $part): bool => $part !== null && $part !== ''));
    }
}
