<?php

namespace Tests\Feature\PublicPortal;

use Tests\TestCase;
use App\Modules\PublicPortal\Services\FixturePublicData;
use App\Modules\PublicPortal\Services\FixturePublicProjectCatalog;
use App\Shared\Contracts\PortfolioSummary;
use App\Shared\Contracts\PublicProjectProgress;
use App\Shared\Contracts\PublicDocumentCatalog;
use App\Shared\Contracts\PublicInsightsService;

final class PublicDataContractsTest extends TestCase
{
    private function fixtures(): FixturePublicData
    {
        return new FixturePublicData(new FixturePublicProjectCatalog());
    }

    public function test_all_contracts_are_bound(): void
    {
        foreach ([PortfolioSummary::class, PublicProjectProgress::class, PublicDocumentCatalog::class, PublicInsightsService::class] as $contract) {
            $this->assertInstanceOf($contract, app($contract));
        }
    }

    public function test_summary_reconciles_with_phase_two_a_fixtures(): void
    {
        $summary = $this->fixtures()->getSummary();
        $this->assertSame(3, $summary->projectCount);
        $this->assertSame(2, $summary->representedCycleCount);
        $this->assertSame('12700000.00', $summary->gefGrantUsd);
        $this->assertSame('30000000.00', $summary->coFinancingUsd);
        $this->assertTrue($summary->isDemonstration);
    }

    public function test_progress_is_optional(): void
    {
        $service = $this->fixtures();
        $this->assertSame('DEMO-001', $service->latestForProject('DEMO-001')?->gefId);
        $this->assertNull($service->latestForProject('UNKNOWN'));
        $this->assertNull($service->latestForProject('DEMO-002'));
    }

    public function test_document_filters_and_preview_only_links(): void
    {
        $service = $this->fixtures();
        $this->assertCount(2, $service->listPublicDocuments());
        $items = $service->listPublicDocuments('DEMO-001');
        $this->assertCount(1, $items);
        $this->assertTrue($items[0]->isDemonstration);
        $this->assertNull($items[0]->downloadUrl);
        $this->assertSame([], $service->listPublicDocuments('UNKNOWN'));
    }

    public function test_insights_are_labelled_as_demonstration(): void
    {
        $service = $this->fixtures();
        $items = $service->listPublicInsights('DEMO-001');
        $this->assertCount(1, $items);
        $this->assertTrue($items[0]->isDemonstration);
        $this->assertSame([], $service->listPublicInsights('UNKNOWN'));
    }
}
