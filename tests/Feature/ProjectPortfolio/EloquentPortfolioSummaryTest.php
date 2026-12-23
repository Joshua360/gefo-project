<?php

use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\EloquentPortfolioSummary;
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
