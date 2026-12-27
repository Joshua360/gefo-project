<?php

use App\Modules\AnalyticsIntelligence\Figures\DisbursedFigure;
use App\Modules\AnalyticsIntelligence\Figures\DisbursementSource;
use App\Modules\AnalyticsIntelligence\Figures\PortfolioScope;
use App\Modules\AnalyticsIntelligence\Figures\ProjectFigures;
use App\Modules\AnalyticsIntelligence\Filament\PortfolioText;
use App\Modules\AnalyticsIntelligence\Totals\PortfolioBreakdown;
use App\Modules\AnalyticsIntelligence\Totals\PortfolioRow;
use App\Modules\AnalyticsIntelligence\Totals\PortfolioTotal;
use App\Modules\ProjectPortfolio\Enums\GefProjectType;
use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Support\KenyasPart;

/*
| The dashboard's arithmetic (step 10b): which disbursed figure counts (S4),
| what a set of projects adds up to, in whole cents, with every gap counted
| rather than read as zero, and how a breakdown counts a project in several
| groups (S3) or in none.
*/

/**
 * @param  list<string>  $focalAreas
 * @param  list<int>  $agencyIds
 */
function totalsProject(
    int $id = 1,
    ?int $grant = 100_000_00,
    ?int $coFinancing = 50_000_00,
    ?DisbursedFigure $disbursed = null,
    bool $published = false,
    ?int $cycle = 1,
    array $focalAreas = ['Biodiversity'],
    array $agencyIds = [1],
    ?KenyasPart $part = null,
): ProjectFigures {
    return new ProjectFigures(
        projectId: $id,
        cycleId: $cycle,
        isPublished: $published,
        focalAreas: $focalAreas,
        agencyIds: $agencyIds,
        grantCents: $grant,
        coFinancingCents: $coFinancing,
        disbursed: $disbursed ?? DisbursedFigure::choose(null, null, 0, null, null),
        kenyasPart: $part ?? KenyasPart::of(ProjectScope::National, null, null),
    );
}

it('counts the agency’s latest total before GEF’s payments, and nothing as zero', function () {
    $agency = DisbursedFigure::choose('1500000.00', '2026-09-30', 3, '1200000.00', '2026-10-20');
    $gef = DisbursedFigure::choose(null, null, 3, '1200000.50', '2026-10-20');
    $reversedToZero = DisbursedFigure::choose(null, null, 2, '0.00', '2026-10-20');
    $none = DisbursedFigure::choose(null, null, 0, null, '2026-10-20');

    expect([$agency->cents, $agency->source, $agency->asOf])->toBe([150_000_000, DisbursementSource::Agency, '2026-09-30'])
        ->and([$gef->cents, $gef->source, $gef->asOf])->toBe([120_000_050, DisbursementSource::Gef, '2026-10-20'])
        ->and([$reversedToZero->cents, $reversedToZero->source])->toBe([0, DisbursementSource::Gef])
        ->and([$none->cents, $none->source, $none->asOf])->toBe([0, DisbursementSource::None, null]);
});

it('adds up the projects that have each amount, and counts those that don’t', function () {
    $total = PortfolioTotal::of([
        totalsProject(1, grant: 100_000_00, coFinancing: 40_000_00, published: true,
            disbursed: DisbursedFigure::choose('30000.00', '2026-06-30', 0, null, null)),
        totalsProject(2, grant: 300_000_01, coFinancing: null,
            disbursed: DisbursedFigure::choose(null, null, 2, '60000.00', '2026-10-20')),
        // No grant: its disbursement counts in the total, not against the grant.
        totalsProject(3, grant: null, coFinancing: 10_000_00,
            disbursed: DisbursedFigure::choose('5000.00', '2025-12-31', 0, null, null)),
        totalsProject(4, grant: 50_000_00, coFinancing: null, published: true),
    ]);

    expect($total->projects)->toBe(4)
        ->and($total->published)->toBe(2)
        ->and([$total->counted, $total->byShare, $total->apart, $total->programmes])->toBe([4, 0, 0, 0])
        ->and([$total->grantCents, $total->withoutGrant])->toBe([450_000_01, 1])
        ->and([$total->coFinancingCents, $total->withoutCoFinancing])->toBe([50_000_00, 2])
        ->and($total->disbursedCents)->toBe(95_000_00)
        ->and($total->disbursedOfGrantCents)->toBe(90_000_00)
        ->and([$total->fromAgency, $total->fromGef, $total->withoutDisbursement])->toBe([2, 1, 1])
        ->and($total->oldestFigureOn)->toBe('2025-12-31')
        // 90,000.00 of 450,000.01.
        ->and($total->disbursedShare())->toBe('20.0%');
});

it('has no share of the grant when no project has a grant figure', function () {
    expect(PortfolioTotal::of([totalsProject(grant: null)])->disbursedShare())->toBeNull()
        ->and(PortfolioTotal::of([])->disbursedShare())->toBeNull()
        ->and(PortfolioTotal::of([])->projects)->toBe(0);
});

it('counts a project in each of its groups, and one in none on a line of its own', function () {
    $rows = PortfolioBreakdown::rows(
        [
            totalsProject(1, focalAreas: ['Biodiversity', 'Land Degradation'], grant: 100_00),
            totalsProject(2, focalAreas: ['Land Degradation'], grant: 200_00),
            totalsProject(3, focalAreas: [], grant: 400_00),
        ],
        ['Biodiversity' => 'Biodiversity', 'Climate Change' => 'Climate Change', 'Land Degradation' => 'Land Degradation'],
        static fn (ProjectFigures $project): array => $project->focalAreas,
        'None set yet',
        keepEmpty: true,
    );

    expect(array_map(static fn (PortfolioRow $row): array => [$row->key, $row->total->projects, $row->total->grantCents], $rows))
        ->toBe([
            ['Biodiversity', 1, 100_00],
            ['Climate Change', 0, 0],
            ['Land Degradation', 2, 300_00],
            [PortfolioRow::NONE, 1, 400_00],
        ])
        ->and($rows[3]->label)->toBe('None set yet')
        ->and($rows[3]->isNone())->toBeTrue();
});

it('leaves out empty groups unless asked, keeps the order given, and gives details by key', function () {
    $rows = PortfolioBreakdown::rows(
        [totalsProject(1, agencyIds: [7, 3]), totalsProject(2, agencyIds: [3, 3])],
        [7 => 'WB', 3 => 'UNDP', 9 => 'FAO'],
        static fn (ProjectFigures $project): array => $project->agencyIds,
        'No implementing agency',
        details: [3 => 'United Nations Development Programme'],
    );

    expect(array_map(static fn (PortfolioRow $row): array => [$row->key, $row->label, $row->detail, $row->total->projects], $rows))
        ->toBe([
            ['7', 'WB', null, 1],
            // A project listed twice under one agency counts once.
            ['3', 'UNDP', 'United Nations Development Programme', 2],
        ]);
});

it('counts a project whose group is unknown on the line for none, so it is never lost', function () {
    $rows = PortfolioBreakdown::rows(
        [totalsProject(1, cycle: 99)],
        [1 => 'GEF-7'],
        static fn (ProjectFigures $project): array => $project->cycleId === null ? [] : [$project->cycleId],
        'No cycle yet',
    );

    expect($rows)->toHaveCount(1)
        ->and($rows[0]->key)->toBe(PortfolioRow::NONE)
        ->and($rows[0]->total->projects)->toBe(1);
});

it('says when a line has no projects, no figures, or some without a figure', function () {
    expect(PortfolioText::amount(0, 0, 0))->toBe('–')
        ->and(PortfolioText::amount(0, 2, 2))->toBe('No figures')
        ->and(PortfolioText::amount(123_456_789, 1, 3))->toBe('USD 1,234,567.89')
        ->and(PortfolioText::without(0, 3))->toBeNull()
        ->and(PortfolioText::without(3, 3))->toBeNull()
        ->and(PortfolioText::without(1, 3))->toBe('1 project without a figure')
        ->and(PortfolioText::without(2, 3))->toBe('2 projects without a figure')
        ->and(PortfolioText::without(1, 3, 'programme'))->toBe('1 programme without a figure')
        ->and(PortfolioText::without(2, 3, 'programme'))->toBe('2 programmes without a figure')
        ->and(PortfolioText::published(5_000_00, 1, 2))->toBe('Published: USD 5,000.00, 1 project without a figure')
        ->and(PortfolioText::published(0, 0, 0))->toBe('Published: –');
});

it('says where the disbursed figures come from, and the oldest date', function () {
    $mixed = PortfolioTotal::of([
        totalsProject(1, disbursed: DisbursedFigure::choose('10.00', '2025-06-30', 0, null, null)),
        totalsProject(2, disbursed: DisbursedFigure::choose(null, null, 1, '10.00', '2026-10-20')),
        totalsProject(3),
    ]);
    $gefOnly = PortfolioTotal::of([totalsProject(1, disbursed: DisbursedFigure::choose(null, null, 1, '10.00', null))]);

    expect(PortfolioText::sources($mixed))->toBe('Agency figures for 1, GEF’s payments for 1 and neither for 1; the oldest from 30 Jun 2025.')
        ->and(PortfolioText::sources($gefOnly))->toBe('GEF’s payments for 1.')
        ->and(PortfolioText::sources(PortfolioTotal::of([totalsProject()])))->toBeNull();
});

it('words a line for its table, noting published projects only when all count', function () {
    $row = new PortfolioRow('3', 'GEF-7', null, PortfolioTotal::of([
        totalsProject(1, grant: 100_000_00, published: true, disbursed: DisbursedFigure::choose('25000.00', '2026-06-30', 0, null, null)),
        totalsProject(2, grant: null),
    ]));

    expect(PortfolioText::row($row, PortfolioScope::All))->toBe([
        'label' => 'GEF-7',
        'detail' => null,
        'projects' => '2',
        'projects_note' => '1 published',
        'grant' => 'USD 100,000.00',
        'grant_note' => '1 project without a figure',
        'co_financing' => 'USD 100,000.00',
        'co_financing_note' => null,
        'disbursed' => 'USD 25,000.00',
        'disbursed_note' => 'Agency figures for 1 and neither for 1; the oldest from 30 Jun 2026.',
        'share' => '25.0%',
        'share_note' => 'Of the projects with a grant figure',
        'apart' => '–',
        'apart_note' => null,
    ])
        ->and(PortfolioText::row($row, PortfolioScope::Published)['projects_note'])->toBeNull();
});

it('counts Kenya’s share of a shared project, and lists apart what the totals leave out (G3, G4)', function () {
    $row = new PortfolioRow('3', 'GEF-7', null, PortfolioTotal::of([
        totalsProject(1, grant: 100_000_00, coFinancing: 10_000_00),
        // A quarter of each amount, the disbursement too: 50,000.00, 25,000.00 and 5,000.00.
        totalsProject(2, grant: 200_000_00, coFinancing: 100_000_00, part: KenyasPart::of(ProjectScope::Global, null, '25'),
            disbursed: DisbursedFigure::choose('20000.00', '2026-06-30', 0, null, null)),
        totalsProject(3, grant: 1_000_000_00, coFinancing: 1_000_000_00, part: KenyasPart::of(ProjectScope::Regional, null, null),
            disbursed: DisbursedFigure::choose('900000.00', '2026-06-30', 0, null, null)),
        totalsProject(4, grant: null, part: KenyasPart::of(ProjectScope::Global, null, null)),
        totalsProject(5, grant: 5_000_000_00, part: KenyasPart::of(ProjectScope::Global, GefProjectType::Programme, '10')),
    ]));

    expect(PortfolioText::row($row, PortfolioScope::Published))->toMatchArray([
        'projects' => '5',
        'grant' => 'USD 150,000.00',
        'grant_note' => 'Kenya’s share of 1 regional or global project',
        'co_financing' => 'USD 35,000.00',
        'disbursed' => 'USD 5,000.00',
        'disbursed_note' => 'Agency figures for 1 and neither for 1; the oldest from 30 Jun 2026.',
        // 5,000.00 of 150,000.00: the shared project's own 10%, weighed by Kenya's share.
        'share' => '3.3%',
        'apart' => 'USD 6,000,000.00',
        'apart_note' => '2 regional or global, Kenya’s share unknown · 1 programme · 1 project without a figure',
    ]);
});

it('words Kenya’s totals by the projects they count, and the gaps among those listed apart (G3, G4)', function () {
    $row = new PortfolioRow('3', 'GEF-7', null, PortfolioTotal::of([
        // The one project the totals count has no grant, co-financing or disbursement.
        totalsProject(1, grant: null, coFinancing: null),
        totalsProject(2, grant: 1_000_000_00, part: KenyasPart::of(ProjectScope::Regional, null, null),
            disbursed: DisbursedFigure::choose('900000.00', '2026-06-30', 0, null, null)),
        // A programme without a grant figure is a gap among those listed apart.
        totalsProject(3, grant: null, part: KenyasPart::of(ProjectScope::Global, GefProjectType::Programme, null)),
    ]));

    expect(PortfolioText::row($row, PortfolioScope::Published))->toMatchArray([
        'projects' => '3',
        'grant' => PortfolioText::NO_FIGURES,
        'grant_note' => null,
        'co_financing' => PortfolioText::NO_FIGURES,
        'disbursed' => PortfolioText::NO_FIGURES,
        'disbursed_note' => null,
        'share' => PortfolioText::NOTHING,
        'apart' => 'USD 1,000,000.00',
        'apart_note' => '1 regional or global, Kenya’s share unknown · 1 programme · 1 project without a figure',
    ]);
});

it('counts every project for an unknown or missing scope, as the browser sends it', function (mixed $value, PortfolioScope $scope) {
    expect(PortfolioScope::fromFilter($value))->toBe($scope);
})->with([
    'all' => ['all', PortfolioScope::All],
    'published' => ['published', PortfolioScope::Published],
    'unknown' => ['drafts', PortfolioScope::All],
    'missing' => [null, PortfolioScope::All],
    'an array' => [['published'], PortfolioScope::All],
]);
