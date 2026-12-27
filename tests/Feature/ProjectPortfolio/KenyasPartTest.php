<?php

use App\Modules\ProjectPortfolio\Enums\GefProjectType;
use App\Modules\ProjectPortfolio\Enums\KenyaCount;
use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Support\KenyasPart;
use App\Modules\ProjectPortfolio\Support\Usd;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/*
| What of a project's money is Kenya's (step 3e: J2, G3 and G4), the one
| rule the home page, the dashboard, STAR and the Projects list share.
*/

uses(RefreshDatabase::class);

it('counts each project by its type, Kenya’s share and its scope, in that order', function (?ProjectScope $scope, ?GefProjectType $type, ?string $share, KenyaCount $count) {
    expect(KenyasPart::of($scope, $type, $share)->count)->toBe($count);
})->with([
    'a programme, even with Kenya’s share' => [ProjectScope::Global, GefProjectType::Programme, '1.7474', KenyaCount::Programme],
    'a national programme' => [ProjectScope::National, GefProjectType::Programme, null, KenyaCount::Programme],
    'IATI gives all of it to Kenya' => [ProjectScope::National, GefProjectType::FullSize, '100.0000', KenyaCount::InFull],
    'IATI gives Kenya a share' => [ProjectScope::Global, GefProjectType::FullSize, '5.7370', KenyaCount::ByShare],
    'IATI gives Kenya none of it' => [ProjectScope::Global, null, '0', KenyaCount::ByShare],
    'IATI’s share wins over the scope' => [ProjectScope::Regional, null, '100', KenyaCount::InFull],
    'national, only in GEF’s database' => [ProjectScope::National, GefProjectType::MediumSize, null, KenyaCount::InFull],
    'regional, only in GEF’s database' => [ProjectScope::Regional, GefProjectType::FullSize, null, KenyaCount::Apart],
    'global, only in GEF’s database' => [ProjectScope::Global, GefProjectType::EnablingActivity, null, KenyaCount::Apart],
    'entered by hand, with nothing from GEF' => [null, null, null, KenyaCount::InFull],
    'only in IATI, with part of it Kenya’s' => [null, null, '20.4374', KenyaCount::ByShare],
]);

it('works out Kenya’s part of an amount to the cent, and none for a project that doesn’t count', function () {
    $byShare = KenyasPart::of(ProjectScope::Global, null, '7.6923');

    expect($byShare->part(420_000_000))->toBe(32_307_660)
        ->and($byShare->part(null))->toBeNull()
        ->and(KenyasPart::of(ProjectScope::National, null, null)->part(123_456))->toBe(123_456)
        ->and(KenyasPart::of(ProjectScope::Regional, null, null)->part(123_456))->toBeNull()
        ->and(KenyasPart::of(null, GefProjectType::Programme, '50')->part(123_456))->toBeNull();
});

it('rounds a percentage of an amount half away from zero, exactly, as PostgreSQL does', function (int $cents, string $percent, int $part) {
    expect(Usd::percentOf($cents, $percent))->toBe($part);
})->with([
    'a quarter' => [100_000_000, '25', 25_000_000],
    'half a cent up' => [1, '50', 1],
    'just under half a cent' => [1, '49.9999', 0],
    'a reversal, half a cent down' => [-1, '50', -1],
    'all of it' => [Usd::MAX_CENTS, '100.0000', Usd::MAX_CENTS],
    'none of it' => [Usd::MAX_CENTS, '0', 0],
    'the largest amount, by a share with four decimals' => [Usd::MAX_CENTS, '33.3333', 333_333_000_000_000],
]);

it('agrees with PostgreSQL’s round() for every share GEF gives Kenya today', function () {
    $shares = ['5.737', '2.1183', '5.6012', '2.1267', '0', '10.9895', '12.8755', '1.7474', '5.5867', '20.4374', '9.8924', '30.0884', '5.0788'];
    $grants = ['7810682.00', '13647498.00', '0.01', '0.05', '45211963.99', '9999999999999.99'];

    foreach ($shares as $share) {
        foreach ($grants as $grant) {
            $database = DB::selectOne('select round(?::numeric(15, 2) * ?::numeric(7, 4) / 100, 2)::text as part', [$grant, $share])->part;

            expect(Usd::amount(Usd::percentOf(Usd::cents($grant), $share)))->toBe($database, "{$share}% of {$grant}");
        }
    }
});

it('refuses a percentage it can’t trust', function (string $percent) {
    expect(fn () => Usd::percentOf(100, $percent))->toThrow(InvalidArgumentException::class, "\"{$percent}\" is not a percentage from 0 to 100.");
})->with(['100.0001', '101', '-1', '5.12345', '1e2', '', ' 5', 'NaN']);

it('says a project the export doesn’t list is regional when IATI gives Kenya only part of it', function () {
    expect(ProjectScope::of(ProjectScope::Global, '100'))->toBe(ProjectScope::Global)
        ->and(ProjectScope::of(null, '99.9999'))->toBe(ProjectScope::Regional)
        ->and(ProjectScope::of(null, '100.0000'))->toBe(ProjectScope::National)
        ->and(ProjectScope::of(null, null))->toBe(ProjectScope::National);
});

it('gives the same answer in SQL, for every mix of scope, type and share', function () {
    $scopes = [null, ...ProjectScope::cases()];
    $types = [null, GefProjectType::FullSize, GefProjectType::Programme];
    $shares = [null, '0', '7.6923', '99.9999', '100'];

    foreach ($scopes as $scope) {
        foreach ($types as $type) {
            foreach ($shares as $share) {
                Project::factory()->create(['gef_scope' => $scope, 'gef_project_type' => $type, 'gef_kenya_share_percent' => $share]);
            }
        }
    }

    $projects = Project::query()->selectRaw('projects.*, ('.KenyasPart::sql().') as kenya_count')->get();

    expect($projects)->toHaveCount(count($scopes) * count($types) * count($shares))
        ->and($projects->every(fn (Project $project): bool => $project->getAttribute('kenya_count') === KenyasPart::forProject($project)->count->value))->toBeTrue()
        ->and($projects->pluck('kenya_count')->unique()->sort()->values()->all())->toBe(['apart', 'by_share', 'in_full', 'programme']);
});
