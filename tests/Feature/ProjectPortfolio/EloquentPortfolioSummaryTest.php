<?php

use App\Modules\ProjectPortfolio\Enums\GefProjectType;
use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\EloquentPortfolioSummary;
use App\Shared\DTOs\PortfolioSummaryData;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('adds up published projects only, to the cent', function () {
    $gef7 = Cycle::factory()->create();
    $gef8 = Cycle::factory()->create();

    Project::factory()->published()->for($gef7)->create(['gef_grant_usd' => '1000000.10', 'gef_co_financing_usd' => '3000000.00', 'gef_source_as_of' => '2026-09-01']);
    Project::factory()->published()->for($gef7)->create(['gef_grant_usd' => '2000000.25', 'gef_co_financing_usd' => '0.00', 'gef_source_as_of' => '2026-10-20']);
    Project::factory()->published()->for($gef8)->create(['gef_grant_usd' => '0.05', 'gef_co_financing_usd' => '1.00', 'gef_source_as_of' => '2026-10-20']);
    Project::factory()->create(['gef_grant_usd' => '999999999.99']);

    $summary = app(EloquentPortfolioSummary::class)->getSummary();

    expect($summary->projectCount)->toBe(3)
        ->and($summary->regionalProjectCount)->toBe(0)
        ->and($summary->representedCycleCount)->toBe(2)
        ->and($summary->gefGrantUsd)->toBe('3000000.40')
        ->and($summary->coFinancingUsd)->toBe('3000001.00')
        ->and($summary->sourceAsOf)->toBe('2026-10-20')
        ->and($summary->isDemonstration)->toBeFalse();
});

it('shows a total as unavailable when a published project lacks the amount', function () {
    Project::factory()->published()->create(['gef_grant_usd' => '1000000.00', 'gef_co_financing_usd' => null]);
    Project::factory()->published()->create(['gef_grant_usd' => '2000000.00', 'gef_co_financing_usd' => '5.00']);

    $summary = app(EloquentPortfolioSummary::class)->getSummary();

    expect($summary->gefGrantUsd)->toBe('3000000.00')
        ->and($summary->coFinancingUsd)->toBeNull();
});

it('reports zeros when nothing is published yet', function () {
    Project::factory()->create();

    $summary = app(EloquentPortfolioSummary::class)->getSummary();

    expect($summary->projectCount)->toBe(0)
        ->and($summary->representedCycleCount)->toBe(0)
        ->and($summary->gefGrantUsd)->toBe('0.00')
        ->and($summary->coFinancingUsd)->toBe('0.00')
        ->and($summary->sourceAsOf)->toBeNull();
});

it('reports no regional or global projects when the data leaves their count out, as the demonstration data does (J2)', function () {
    $summary = new PortfolioSummaryData(projectCount: 3, representedCycleCount: 1, gefGrantUsd: '1.00', coFinancingUsd: '2.00');

    expect($summary->regionalProjectCount)->toBe(0);
});

it('counts Kenya’s money once: national projects in full, shared ones by Kenya’s share, never a programme (J2)', function () {
    Project::factory()->published()->create(['gef_grant_usd' => '1000000.00', 'gef_co_financing_usd' => '2000000.00', 'gef_scope' => ProjectScope::National, 'gef_kenya_share_percent' => '100']);
    // Only GEF's project database lists it, so IATI gives no share: national, in full.
    Project::factory()->published()->create(['gef_grant_usd' => '500000.00', 'gef_co_financing_usd' => '0.00', 'gef_scope' => ProjectScope::National, 'gef_kenya_share_percent' => null]);
    // Entered by hand, with no scope: national, as J1's default says.
    Project::factory()->published()->create(['gef_grant_usd' => '250000.00', 'gef_co_financing_usd' => '1.00', 'gef_scope' => null, 'gef_kenya_share_percent' => null]);
    // 5.737% of 7,810,682.00 is 448,098.83; of 3,000,000.00, 172,110.00.
    Project::factory()->published()->create(['gef_grant_usd' => '7810682.00', 'gef_co_financing_usd' => '3000000.00', 'gef_scope' => ProjectScope::Global, 'gef_kenya_share_percent' => '5.737']);
    // Shared without Kenya's share, even without a co-financing figure: counted as regional, left out of the money.
    Project::factory()->published()->create(['gef_grant_usd' => '30000000.00', 'gef_co_financing_usd' => null, 'gef_scope' => ProjectScope::Regional]);
    // A programme, even with Kenya's share: its projects carry the money (G3).
    Project::factory()->published()->create(['gef_grant_usd' => '306439005.00', 'gef_co_financing_usd' => null, 'gef_scope' => ProjectScope::Global, 'gef_kenya_share_percent' => '1.7474', 'gef_project_type' => GefProjectType::Programme]);
    // Only IATI has it, with part of it Kenya's: regional, by that share.
    Project::factory()->published()->create(['gef_grant_usd' => '100.00', 'gef_co_financing_usd' => '100.00', 'gef_scope' => null, 'gef_kenya_share_percent' => '20.4374']);
    // A draft counts nowhere.
    Project::factory()->create(['gef_grant_usd' => '999999999.99', 'gef_scope' => ProjectScope::Regional]);

    $summary = app(EloquentPortfolioSummary::class)->getSummary();

    expect([$summary->projectCount, $summary->regionalProjectCount])->toBe([3, 4])
        ->and($summary->gefGrantUsd)->toBe('2198119.27')
        ->and($summary->coFinancingUsd)->toBe('2172131.44');
});

it('leaves a total unavailable only for a gap in a project it counts', function () {
    Project::factory()->published()->create(['gef_grant_usd' => '1000000.00', 'gef_co_financing_usd' => '1.00', 'gef_scope' => ProjectScope::National]);
    Project::factory()->published()->create(['gef_grant_usd' => null, 'gef_co_financing_usd' => null, 'gef_scope' => ProjectScope::Regional]);

    expect(app(EloquentPortfolioSummary::class)->getSummary())
        ->gefGrantUsd->toBe('1000000.00')
        ->coFinancingUsd->toBe('1.00');

    Project::factory()->published()->create(['gef_grant_usd' => '50.00', 'gef_co_financing_usd' => null, 'gef_scope' => ProjectScope::Global, 'gef_kenya_share_percent' => '10']);

    expect(app(EloquentPortfolioSummary::class)->getSummary())
        ->gefGrantUsd->toBe('1000005.00')
        ->coFinancingUsd->toBeNull();
});
