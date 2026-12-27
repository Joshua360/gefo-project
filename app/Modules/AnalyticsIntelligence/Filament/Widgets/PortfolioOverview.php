<?php

namespace App\Modules\AnalyticsIntelligence\Filament\Widgets;

use App\Modules\AnalyticsIntelligence\Figures\PortfolioFigures;
use App\Modules\AnalyticsIntelligence\Figures\PortfolioScope;
use App\Modules\AnalyticsIntelligence\Figures\ProjectFigures;
use App\Modules\AnalyticsIntelligence\Filament\PortfolioText;
use App\Modules\AnalyticsIntelligence\Totals\PortfolioTotal;
use App\Modules\ProjectPortfolio\Enums\KenyaCount;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectResource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * The portfolio's headline figures (AP3, step 10b): every project in the
 * portal, with the published projects' figures beside them, which match the
 * home page's. Since step 3e the amounts are Kenya's money (G4), with the
 * projects they leave out counted beside them (G3, G4).
 */
final class PortfolioOverview extends StatsOverviewWidget
{
    use ShowsDashboardFigures;

    protected static ?int $sort = 10;

    // Figures change when staff record them, not by the second.
    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Portfolio';

    protected ?string $description = 'Every project in the portal, drafts included, from GEF’s files and what staff record. The amounts are Kenya’s: a national project’s in full, and a regional or global one’s by the share GEF gives Kenya. Regional or global projects without that share, and programmes, are listed apart. An amount adds up the projects that have one, and says how many don’t.';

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
            Stat::make('GEF grant to Kenya', PortfolioText::amount($all->grantCents, $all->withoutGrant, $all->counted))
                ->description(PortfolioText::join(
                    self::basis($all),
                    PortfolioText::without($all->withoutGrant, $all->counted),
                    PortfolioText::published($published->grantCents, $published->withoutGrant, $published->counted),
                )),
            Stat::make('Co-financing', PortfolioText::amount($all->coFinancingCents, $all->withoutCoFinancing, $all->counted))
                ->description(PortfolioText::join(
                    PortfolioText::without($all->withoutCoFinancing, $all->counted),
                    PortfolioText::published($published->coFinancingCents, $published->withoutCoFinancing, $published->counted),
                )),
            Stat::make('Disbursed', PortfolioText::amount($all->disbursedCents, $all->withoutDisbursement, $all->counted))
                ->description(PortfolioText::join(
                    $all->disbursedShare() === null ? null : $all->disbursedShare().' of the grant',
                    PortfolioText::sources($all),
                )),
            Stat::make('Regional or global, Kenya’s share unknown', PortfolioText::amount($all->apartGrantCents, $all->apartWithoutGrant, $all->apart))
                ->description(PortfolioText::join(
                    $all->apart === 0
                        ? 'None: GEF gives Kenya’s share of every regional or global project'
                        : self::wholeGrants($all->apart, 'project').': GEF’s files don’t give Kenya’s share, so '.($all->apart === 1 ? 'it isn’t' : 'they aren’t').' in the totals',
                    PortfolioText::without($all->apartWithoutGrant, $all->apart),
                ))
                ->url(self::projectsUrl(KenyaCount::Apart, $all->apart)),
            Stat::make('Programmes (PFDs)', PortfolioText::amount($all->programmeGrantCents, $all->programmesWithoutGrant, $all->programmes))
                ->description(PortfolioText::join(
                    $all->programmes === 0
                        ? 'None'
                        : self::wholeGrants($all->programmes, 'programme').': '.($all->programmes === 1 ? 'its projects carry the money, so it isn’t' : 'their projects carry the money, so they aren’t').' in the totals',
                    PortfolioText::without($all->programmesWithoutGrant, $all->programmes, 'programme'),
                ))
                ->url(self::projectsUrl(KenyaCount::Programme, $all->programmes)),
        ];
    }

    /** "National projects in full, and Kenya’s share of 2 regional or global projects". */
    private static function basis(PortfolioTotal $total): string
    {
        $byShare = PortfolioText::byShare($total);

        return $byShare === null ? 'National projects in full' : "National projects in full, and {$byShare}";
    }

    /** "Whole grant of 1 project", "Whole grants of 12 programmes". */
    private static function wholeGrants(int $count, string $noun): string
    {
        return $count === 1 ? "Whole grant of 1 {$noun}" : 'Whole grants of '.number_format($count)." {$noun}s";
    }

    /** The Projects list with just the projects counted that way, for checking; null when there are none or the user can't open it. */
    private static function projectsUrl(KenyaCount $count, int $projects): ?string
    {
        if ($projects === 0 || ! ProjectResource::canAccess()) {
            return null;
        }

        return ProjectResource::getUrl('index', ['filters' => ['counts' => ['value' => $count->value]]]);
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
}
