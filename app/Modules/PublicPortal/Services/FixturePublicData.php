<?php

namespace App\Modules\PublicPortal\Services;

use App\Shared\Contracts\PortfolioSummary;
use App\Shared\Contracts\PublicCycleCatalog;
use App\Shared\Contracts\PublicDocumentCatalog;
use App\Shared\Contracts\PublicInsightsService;
use App\Shared\Contracts\PublicProjectProgress;
use App\Shared\DTOs\PortfolioSummaryData;
use App\Shared\DTOs\PublicCycleData;
use App\Shared\DTOs\PublicDocumentData;
use App\Shared\DTOs\PublicInsightData;
use App\Shared\DTOs\PublicProjectData;
use App\Shared\DTOs\PublicProjectProgressData;

/** Synthetic preview data. Never bind in a production environment. */
final class FixturePublicData implements PortfolioSummary, PublicProjectProgress, PublicDocumentCatalog, PublicInsightsService, PublicCycleCatalog
{
    public function __construct(private FixturePublicProjectCatalog $projects) {}

    public function getSummary(): PortfolioSummaryData
    {
        $projects = $this->projects->listPublished();
        $cycles = array_unique(array_map(
            static fn (PublicProjectData $p): string => $p->cycle,
            $projects
        ));

        return new PortfolioSummaryData(
            projectCount: count($projects),
            representedCycleCount: count($cycles),
            gefGrantUsd: $this->sumMoney($projects, 'gefGrantUsd'),
            coFinancingUsd: $this->sumMoney($projects, 'coFinancingUsd'),
            isDemonstration: true,
        );
    }

    /** Exact integer cents for these small, non-negative fixture amounts only. */
    private function sumMoney(array $projects, string $field): ?string
    {
        $cents = 0;
        foreach ($projects as $project) {
            $amount = $project->{$field};
            if ($amount === null || !preg_match('/^[0-9]{1,10}\.[0-9]{2}$/D', $amount)) {
                return null;
            }
            [$dollars, $fraction] = explode('.', $amount);
            $cents += (int) $dollars * 100 + (int) $fraction;
        }
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    public function latestForProject(string $gefId): ?PublicProjectProgressData
    {
        $project = $this->projects->findPublishedByGefId($gefId);
        if ($project === null || $gefId !== 'DEMO-001') {
            return null;
        }

        return new PublicProjectProgressData(
            gefId: $gefId,
            reportingPeriod: 'Illustrative reporting period',
            implementationStatus: $project->implementationStatus,
            summary: 'Synthetic example of an approved progress update for the client preview.',
            milestones: ['Illustrative inception milestone', 'Illustrative field activity milestone'],
            isDemonstration: true,
        );
    }

    public function listPublicDocuments(?string $gefId = null): array
    {
        $items = [
            new PublicDocumentData(
                id: 'DEMO-DOC-001', title: 'Sample project overview report',
                projectGefId: 'DEMO-001', category: 'Project report',
                publishedAt: null, isDemonstration: true,
            ),
            new PublicDocumentData(
                id: 'DEMO-DOC-002', title: 'Sample portfolio briefing',
                projectGefId: null, category: 'Briefing',
                publishedAt: null, isDemonstration: true,
            ),
        ];
        return array_values(array_filter($items, fn (PublicDocumentData $item) =>
            ($item->projectGefId === null || $this->projects->findPublishedByGefId($item->projectGefId) !== null)
            && ($gefId === null || $item->projectGefId === $gefId)
        ));
    }

    /** The eight cycle labels the preview has always shown. */
    public function listCycles(): array
    {
        return array_map(
            static fn (int $number): PublicCycleData => new PublicCycleData(code: 'GEF-'.$number, name: 'GEF-'.$number),
            range(1, 8)
        );
    }

    public function listPublicInsights(?string $gefId = null): array
    {
        $items = [new PublicInsightData(
            id: 'DEMO-INSIGHT-001', title: 'Example project insight',
            summary: 'Illustration of how a reviewed insight will appear. No real AI analysis has been performed.',
            sourceLabel: 'Synthetic development fixtures', projectGefId: 'DEMO-001',
            isDemonstration: true,
        )];
        return array_values(array_filter($items, fn (PublicInsightData $item) =>
            $this->projects->findPublishedByGefId($item->projectGefId) !== null
            && ($gefId === null || $item->projectGefId === $gefId)
        ));
    }
}
