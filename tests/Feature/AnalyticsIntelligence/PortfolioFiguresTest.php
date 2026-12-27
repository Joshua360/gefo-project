<?php

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Figures\DisbursementSource;
use App\Modules\AnalyticsIntelligence\Figures\PortfolioFigures;
use App\Modules\AnalyticsIntelligence\Figures\PortfolioScope;
use App\Modules\AnalyticsIntelligence\Figures\ProjectFigures;
use App\Modules\AnalyticsIntelligence\Totals\PortfolioBreakdowns;
use App\Modules\AnalyticsIntelligence\Totals\PortfolioRow;
use App\Modules\AnalyticsIntelligence\Totals\PortfolioTotal;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Tracking\ReportedDisbursements;
use App\Modules\ProjectPortfolio\Enums\GefProjectType;
use App\Modules\ProjectPortfolio\Enums\KenyaCount;
use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\EloquentPortfolioSummary;
use App\Modules\ProjectPortfolio\Support\Usd;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/*
| The dashboard's figures from the database (step 10b): each project's
| amounts, its disbursed figure by the S4 rule, how its money counts in
| Kenya's totals (step 3e), and only the projects the reader may reach. The
| published totals match the home page's.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    $this->travelTo('2026-12-26 09:00:00');
    $this->approver = figuresStaff(Role::OfpApprover);
    $this->figures = app(PortfolioFigures::class);
});

function figuresStaff(Role $role): User
{
    $user = User::factory()->withTwoFactor()->create();
    $user->assignRole($role->value);

    return $user;
}

function gefPayment(Project $project, string $on, string $amount): void
{
    DB::table('gef_disbursements')->insert(['project_id' => $project->id, 'disbursed_on' => $on, 'amount_usd' => $amount, 'created_at' => now()]);
}

/** @param  list<ProjectFigures>  $figures */
function figuresOf(array $figures, Project $project): ProjectFigures
{
    foreach ($figures as $figure) {
        if ($figure->projectId === $project->id) {
            return $figure;
        }
    }

    throw new RuntimeException("No figures for GEF {$project->gef_project_id}.");
}

it('reads each project’s amounts, focal areas, agencies and cycle', function () {
    $undp = Agency::query()->where('code', 'UNDP')->sole();
    $unep = Agency::query()->where('code', 'UNEP')->sole();
    $project = Project::factory()->implementedBy($unep)->implementedBy($undp)->executedBy(Agency::factory()->create())->create([
        'cycle_id' => Cycle::query()->where('code', 'GEF-7')->value('id'),
        'gef_focal_areas' => ['Biodiversity', 'Land Degradation'],
        'gef_grant_usd' => '4200000.00',
        'gef_co_financing_usd' => '12500000.50',
        'gef_kenya_share_percent' => '100',
    ]);

    $figure = figuresOf($this->figures->reachableBy($this->approver, PortfolioScope::All), $project);

    expect($figure->cycleId)->toBe($project->cycle_id)
        ->and($figure->isPublished)->toBeFalse()
        ->and($figure->focalAreas)->toBe(['Biodiversity', 'Land Degradation'])
        // Implementing agencies only, not the executing partner.
        ->and($figure->agencyIds)->toBe(collect([$undp->id, $unep->id])->sort()->values()->all())
        ->and($figure->grantCents)->toBe(420_000_000)
        ->and($figure->coFinancingCents)->toBe(1_250_000_050)
        ->and($figure->kenyasPart->count)->toBe(KenyaCount::InFull);
});

it('reads how each project counts in Kenya’s totals, from its share, scope and type (step 3e)', function () {
    $byShare = Project::factory()->create(['gef_grant_usd' => '4200000.00', 'gef_kenya_share_percent' => '7.6923', 'gef_scope' => ProjectScope::Global]);
    $byHand = Project::factory()->create(['gef_grant_usd' => '1000000.00', 'gef_kenya_share_percent' => null, 'gef_scope' => null]);
    $apart = Project::factory()->create(['gef_grant_usd' => '3000000.00', 'gef_kenya_share_percent' => null, 'gef_scope' => ProjectScope::Regional]);
    $programme = Project::factory()->create(['gef_kenya_share_percent' => '10', 'gef_project_type' => GefProjectType::Programme]);
    $noGrant = Project::factory()->create(['gef_grant_usd' => null, 'gef_co_financing_usd' => null, 'gef_kenya_share_percent' => '50']);

    $figures = $this->figures->reachableBy($this->approver, PortfolioScope::All);

    // 4,200,000.00 × 7.6923% = 323,076.60.
    expect(figuresOf($figures, $byShare)->kenyasPart->count)->toBe(KenyaCount::ByShare)
        ->and(figuresOf($figures, $byShare)->kenyasPart->part(420_000_000))->toBe(32_307_660)
        ->and(figuresOf($figures, $byHand)->kenyasPart->count)->toBe(KenyaCount::InFull)
        ->and(figuresOf($figures, $apart)->kenyasPart->count)->toBe(KenyaCount::Apart)
        ->and(figuresOf($figures, $programme)->kenyasPart->count)->toBe(KenyaCount::Programme)
        ->and(figuresOf($figures, $noGrant))
        ->grantCents->toBeNull()
        ->coFinancingCents->toBeNull();
});

it('adds up Kenya’s money once, and counts the projects it leaves out apart (G3, G4)', function () {
    $clerk = figuresStaff(Role::DataClerk);
    $national = Project::factory()->create(['gef_grant_usd' => '4000000.00', 'gef_co_financing_usd' => '8000000.00', 'gef_kenya_share_percent' => '100', 'gef_scope' => ProjectScope::National]);
    $shared = Project::factory()->create(['gef_grant_usd' => '2000000.00', 'gef_co_financing_usd' => null, 'gef_kenya_share_percent' => '12.5', 'gef_scope' => ProjectScope::Global]);
    $noGrant = Project::factory()->create(['gef_grant_usd' => null, 'gef_co_financing_usd' => '100.00', 'gef_scope' => ProjectScope::National]);
    Project::factory()->create(['gef_grant_usd' => '30000000.00', 'gef_scope' => ProjectScope::Regional]);
    Project::factory()->create(['gef_grant_usd' => null, 'gef_scope' => ProjectScope::Global]);
    Project::factory()->create(['gef_grant_usd' => '500000000.00', 'gef_kenya_share_percent' => '1.7474', 'gef_scope' => ProjectScope::Global, 'gef_project_type' => GefProjectType::Programme]);
    app(ReportedDisbursements::class)->record($clerk, $national, '2026-09-30', '1000000');
    gefPayment($shared, '2025-01-01', '800000.00');
    app(ReportedDisbursements::class)->record($clerk, $noGrant, '2026-06-30', '50');

    $total = PortfolioTotal::of($this->figures->reachableBy($this->approver, PortfolioScope::All));

    expect([$total->projects, $total->counted, $total->byShare])->toBe([6, 3, 1])
        // 4,000,000 in full and 12.5% of 2,000,000; one counted project has no grant figure.
        ->and([$total->grantCents, $total->withoutGrant])->toBe([425_000_000, 1])
        ->and([$total->coFinancingCents, $total->withoutCoFinancing])->toBe([800_010_000, 1])
        // 1,000,000 from the agency, 12.5% of GEF's 800,000, and 50 for the project without a grant.
        ->and($total->disbursedCents)->toBe(110_005_000)
        // Of the grant: (1,000,000 + 100,000) of 4,250,000, the project without a grant left out.
        ->and($total->disbursedShare())->toBe('25.9%')
        ->and([$total->apart, $total->apartGrantCents, $total->apartWithoutGrant])->toBe([2, 3_000_000_000, 1])
        ->and([$total->programmes, $total->programmeGrantCents, $total->programmesWithoutGrant])->toBe([1, 50_000_000_000, 0]);
});

it('takes the agency’s latest total, else the sum of GEF’s payments, else nothing', function () {
    $clerk = figuresStaff(Role::DataClerk);
    $reported = Project::factory()->create(['gef_source_as_of' => '2026-10-20']);
    $paidOnly = Project::factory()->create(['gef_source_as_of' => '2026-10-20']);
    $nothing = Project::factory()->create();

    gefPayment($reported, '2024-03-01', '900000.00');
    app(ReportedDisbursements::class)->record($clerk, $reported, '2026-03-31', '1000000');
    app(ReportedDisbursements::class)->record($clerk, $reported, '2026-09-30', '1250000.50');
    app(ReportedDisbursements::class)->record($clerk, $reported, '2025-12-31', '800000');
    gefPayment($paidOnly, '2023-05-01', '700000.00');
    gefPayment($paidOnly, '2024-05-01', '500000.25');
    gefPayment($paidOnly, '2024-06-01', '-100000.00');

    $figures = $this->figures->reachableBy($this->approver, PortfolioScope::All);

    expect(figuresOf($figures, $reported)->disbursed)
        ->cents->toBe(125_000_050)
        ->source->toBe(DisbursementSource::Agency)
        ->asOf->toBe('2026-09-30')
        // A reversal counts against GEF's total; the date is GEF's file's.
        ->and(figuresOf($figures, $paidOnly)->disbursed)
        ->cents->toBe(110_000_025)
        ->source->toBe(DisbursementSource::Gef)
        ->asOf->toBe('2026-10-20')
        ->and(figuresOf($figures, $nothing)->disbursed)
        ->cents->toBe(0)
        ->source->toBe(DisbursementSource::None);
});

it('reads one row per project, however many payments, figures and agencies it has', function () {
    $clerk = figuresStaff(Role::DataClerk);
    $project = Project::factory()
        ->implementedBy(Agency::query()->where('code', 'UNDP')->sole())
        ->implementedBy(Agency::query()->where('code', 'FAO')->sole())
        ->create();
    gefPayment($project, '2024-03-01', '100.00');
    gefPayment($project, '2024-04-01', '100.00');
    app(ReportedDisbursements::class)->record($clerk, $project, '2026-03-31', '150');
    app(ReportedDisbursements::class)->record($clerk, $project, '2026-06-30', '250');

    expect($this->figures->reachableBy($this->approver, PortfolioScope::All))->toHaveCount(1);
});

it('counts only published projects when asked', function () {
    $published = Project::factory()->published()->create();
    Project::factory()->create();

    expect(array_map(static fn (ProjectFigures $figure): int => $figure->projectId, $this->figures->reachableBy($this->approver, PortfolioScope::Published)))
        ->toBe([$published->id])
        ->and($this->figures->reachableBy($this->approver, PortfolioScope::All))->toHaveCount(2);
});

it('reads only the projects the reader may reach', function () {
    $undp = Agency::query()->where('code', 'UNDP')->sole();
    $theirs = Project::factory()->implementedBy($undp)->create();
    $assigned = Project::factory()->create();
    Project::factory()->create();
    $agencyStaff = figuresStaff(Role::AgencyStaff);
    $agencyStaff->agencies()->attach($undp);
    $assigned->assignedUsers()->attach($agencyStaff);

    $ids = static fn (array $figures): array => collect($figures)->map(static fn (ProjectFigures $figure): int => $figure->projectId)->sort()->values()->all();

    expect($ids($this->figures->reachableBy($agencyStaff, PortfolioScope::All)))->toBe(collect([$theirs->id, $assigned->id])->sort()->values()->all())
        ->and($this->figures->reachableBy(figuresStaff(Role::ContentEditor), PortfolioScope::All))->toBe([])
        ->and($this->figures->reachableBy($this->approver, PortfolioScope::All))->toHaveCount(3);
});

it('matches the home page’s totals for the published projects', function () {
    Project::factory()->count(3)->published()->create();
    Project::factory()->published()->create(['gef_grant_usd' => '1234567.89', 'gef_co_financing_usd' => '0.01']);
    Project::factory()->published()->create(['gef_grant_usd' => '7654321.00', 'gef_co_financing_usd' => '333.33', 'gef_kenya_share_percent' => '33.3333', 'gef_scope' => ProjectScope::Global]);
    Project::factory()->published()->create(['gef_scope' => ProjectScope::Regional]);
    Project::factory()->published()->create(['gef_project_type' => GefProjectType::Programme, 'gef_scope' => ProjectScope::Global]);
    Project::factory()->count(2)->create();

    // The home page's own figures (tests bind Joshua's fixture data to the contract).
    $summary = app(EloquentPortfolioSummary::class)->getSummary();
    $published = PortfolioTotal::of($this->figures->reachableBy($this->approver, PortfolioScope::Published));

    expect($published->projects)->toBe($summary->projectCount + $summary->regionalProjectCount)
        ->and([$summary->projectCount, $summary->regionalProjectCount])->toBe([4, 3])
        ->and(Usd::amount($published->grantCents))->toBe($summary->gefGrantUsd)
        ->and(Usd::amount($published->coFinancingCents))->toBe($summary->coFinancingUsd);
});

it('breaks the portfolio down by cycle, focal area and agency from the database', function () {
    $gef7 = Cycle::query()->where('code', 'GEF-7')->sole();
    $gef6 = Cycle::query()->where('code', 'GEF-6')->sole();
    $undp = Agency::query()->where('code', 'UNDP')->sole();
    Project::factory()->implementedBy($undp)->create(['cycle_id' => $gef7->id, 'gef_focal_areas' => ['Climate Change', 'Biodiversity']]);
    Project::factory()->create(['cycle_id' => $gef6->id, 'gef_focal_areas' => []]);
    Project::factory()->create(['cycle_id' => null]);

    $figures = $this->figures->reachableBy($this->approver, PortfolioScope::All);
    $lines = static fn (array $rows): array => array_map(static fn (PortfolioRow $row): array => [$row->label, $row->total->projects], $rows);
    $breakdowns = app(PortfolioBreakdowns::class);

    expect($lines($breakdowns->byCycle($figures)))->toBe([['GEF-6', 1], ['GEF-7', 1], ['No cycle yet', 1]])
        ->and($lines($breakdowns->byFocalArea($figures)))->toBe([
            ['Biodiversity', 2], ['Climate Change', 1], ['International Waters', 0], ['Land Degradation', 0],
            ['Chemicals & Waste', 0], ['None set yet', 1],
        ])
        ->and($lines($breakdowns->byAgency($figures)))->toBe([['UNDP', 1], ['No implementing agency', 2]])
        ->and($breakdowns->byAgency($figures)[0]->detail)->toBe('United Nations Development Programme');
});
