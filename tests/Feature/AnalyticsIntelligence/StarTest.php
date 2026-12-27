<?php

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Models\StarAllocation;
use App\Modules\AnalyticsIntelligence\Models\StarUse;
use App\Modules\AnalyticsIntelligence\Star\StarAllocations;
use App\Modules\AnalyticsIntelligence\Star\StarArea;
use App\Modules\AnalyticsIntelligence\Star\StarCycles;
use App\Modules\AnalyticsIntelligence\Star\StarProgramme;
use App\Modules\AnalyticsIntelligence\Star\StarRefused;
use App\Modules\AnalyticsIntelligence\Star\StarUses;
use App\Modules\IdentityAdministration\Audit\AuditEntry;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Enums\FundingSource;
use App\Modules\ProjectPortfolio\Enums\GefProjectType;
use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;

/*
| STAR (step 10e, S11 and S12): Kenya's STAR allocation for each cycle from
| GEF-5, by focal area, which the OFP enters; each project's STAR use, which
| staff enter from its GEF documents; and what each cycle has programmed
| and has left. Both save at once, and the audit log keeps every change.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    $this->travelTo('2026-12-26 06:00:00');
    $this->approver = starStaff(Role::OfpApprover, 'Achieng Approver');
    $this->gef8 = Cycle::query()->where('code', 'GEF-8')->sole();
    $this->gef4 = Cycle::query()->where('code', 'GEF-4')->sole();
    // National, in one STAR focal area: its grant is the starting value.
    $this->lake = starProject('9708', $this->gef8, ['Biodiversity'], '4000000.00', '100');
    $this->tana = starProject('5100', $this->gef8, ['Biodiversity', 'Land Degradation'], '3000000.00', '100');
    $this->regional = starProject('10234', $this->gef8, ['Climate Change'], '2000000.00', '25');
    $this->allocations = app(StarAllocations::class);
    $this->uses = app(StarUses::class);
});

function starStaff(Role $role, string $name): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

/** @param  list<string>  $focalAreas */
function starProject(string $gefId, ?Cycle $cycle, array $focalAreas, ?string $grant, ?string $kenyaShare): Project
{
    return Project::factory()->create([
        'gef_project_id' => $gefId,
        'gef_title' => "Project {$gefId}",
        'cycle_id' => $cycle?->id,
        'gef_focal_areas' => $focalAreas,
        'gef_grant_usd' => $grant,
        'gef_kenya_share_percent' => $kenyaShare,
    ]);
}

/**
 * A national GEF-8 project in Climate Change, with what GEF's project database says.
 *
 * @param  array<string, mixed>  $attributes
 */
function starProjectWith(string $gefId, Cycle $cycle, array $attributes): Project
{
    $project = starProject($gefId, $cycle, ['Climate Change'], '1000000.00', '100');
    $project->forceFill($attributes)->save();

    return $project;
}

/** @return array<string, string> by StarArea value */
function starAmounts(string $biodiversity, string $climateChange, string $landDegradation): array
{
    return ['biodiversity' => $biodiversity, 'climate_change' => $climateChange, 'land_degradation' => $landDegradation];
}

function starAudit(AuditEvent $event): Activity
{
    return Activity::query()->where('event', $event->value)->latest('id')->firstOrFail();
}

it('covers GEF-5 onwards, and a later cycle as soon as it exists', function () {
    expect(StarCycles::query()->pluck('code')->all())->toBe(['GEF-5', 'GEF-6', 'GEF-7', 'GEF-8', 'GEF-9'])
        ->and(StarCycles::covers($this->gef8))->toBeTrue()
        ->and(StarCycles::covers($this->gef4))->toBeFalse()
        ->and(StarCycles::covers(Cycle::query()->where('code', 'PILOT')->sole()))->toBeFalse()
        ->and(StarCycles::covers(null))->toBeFalse();

    Cycle::factory()->create(['code' => 'GEF-10', 'name' => 'GEF-10', 'starts_on' => '2030-07-01', 'ends_on' => '2034-06-30']);

    expect(StarCycles::query()->pluck('code')->last())->toBe('GEF-10');
});

it('sets a cycle’s allocation, leaving unknown areas empty, and records each change', function () {
    $allocation = $this->allocations->set($this->approver, $this->gef8, starAmounts('8,000,000', '   ', ' 2000000.5 '), 'GEF letter of 1 July 2022.');

    expect($allocation->fresh()?->only(['cycle_id', 'biodiversity_usd', 'climate_change_usd', 'land_degradation_usd', 'note', 'updated_by']))->toBe([
        'cycle_id' => $this->gef8->id,
        'biodiversity_usd' => '8000000.00',
        'climate_change_usd' => null,
        'land_degradation_usd' => '2000000.50',
        'note' => 'GEF letter of 1 July 2022.',
        'updated_by' => $this->approver->id,
    ])
        ->and(starAudit(AuditEvent::StarAllocationSet)->causer_id)->toBe($this->approver->id)
        ->and(AuditEntry::details(starAudit(AuditEvent::StarAllocationSet)))->toBe('Note: GEF letter of 1 July 2022.; Biodiversity: USD 8,000,000.00; Climate Change: not entered; Land Degradation: USD 2,000,000.50');

    $this->allocations->set($this->approver, $this->gef8, starAmounts('8000000', '3000000', '2000000.50'), 'GEF letter of 1 July 2022.');

    expect(AuditEntry::details(starAudit(AuditEvent::StarAllocationSet)))->toBe('Climate Change: not entered → USD 3,000,000.00')
        ->and(AuditEntry::about(starAudit(AuditEvent::StarAllocationSet)))->toBe('STAR allocation, GEF-8');

    // Saving the same figures changes nothing, and records nothing.
    $this->allocations->set($this->approver, $this->gef8, starAmounts('8000000.00', '3,000,000', '2000000.5'), 'GEF letter of 1 July 2022.');

    expect(Activity::query()->where('event', AuditEvent::StarAllocationSet->value)->count())->toBe(2)
        ->and(StarAllocation::query()->count())->toBe(1);
});

it('refuses an allocation for a cycle before STAR, or one that isn’t an amount', function (string $cycle, array $amounts, string $why) {
    $cycle = Cycle::query()->where('code', $cycle)->sole();

    expect(fn () => $this->allocations->set($this->approver, $cycle, $amounts, null))->toThrow(StarRefused::class, $why)
        ->and(StarAllocation::query()->count())->toBe(0);
})->with([
    'GEF-4' => ['GEF-4', starAmounts('1000', '', ''), 'STAR began with GEF-5, so GEF-4 has no STAR allocation. Nothing was changed.'],
    'negative' => ['GEF-8', starAmounts('-1000', '', ''), 'Give the Biodiversity allocation in US dollars, such as 1250000 or 1250000.50. Nothing was changed.'],
    'not a number' => ['GEF-8', starAmounts('', 'a lot', ''), 'Give the Climate Change allocation in US dollars'],
    'three decimals' => ['GEF-8', starAmounts('', '', '10.505'), 'Give the Land Degradation allocation in US dollars'],
]);

it('lets only those with star.manage set an allocation', function (string $who) {
    $user = match ($who) {
        'clerk' => starStaff(Role::DataClerk, 'Wanjiru Clerk'),
        'agency staff' => starStaff(Role::AgencyStaff, 'Wanjiku Agency'),
        'content editor' => starStaff(Role::ContentEditor, 'Editor'),
        'deactivated approver' => starStaff(Role::OfpApprover, 'Gone Approver'),
        'approver without the permission' => $this->approver,
    };

    if ($who === 'deactivated approver') {
        $user->forceFill(['deactivated_at' => now()])->save();
    }

    if ($who === 'approver without the permission') {
        Spatie\Permission\Models\Role::findByName(Role::OfpApprover->value)->revokePermissionTo(Permission::StarManage->value);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    expect(fn () => $this->allocations->set($user, $this->gef8, starAmounts('1000', '', ''), null))->toThrow(AuthorizationException::class)
        ->and(StarAllocation::query()->count())->toBe(0);
})->with(['clerk', 'agency staff', 'content editor', 'deactivated approver', 'approver without the permission']);

it('lets the super admin set one too', function () {
    expect($this->allocations->set(starStaff(Role::SuperAdmin, 'Kamau Admin'), $this->gef8, starAmounts('1000', '', ''), null)->biodiversity_usd)->toBe('1000.00');
});

it('enters a project’s STAR use, then changes it, recording both', function () {
    $use = $this->uses->set($this->approver, $this->lake, starAmounts('4,100,000', '0', '0'), 'CEO endorsement request, table D.');

    expect($use->fresh()?->only(['project_id', 'biodiversity_usd', 'climate_change_usd', 'land_degradation_usd', 'note', 'recorded_by', 'updated_by']))->toBe([
        'project_id' => $this->lake->id,
        'biodiversity_usd' => '4100000.00',
        'climate_change_usd' => '0.00',
        'land_degradation_usd' => '0.00',
        'note' => 'CEO endorsement request, table D.',
        'recorded_by' => $this->approver->id,
        'updated_by' => $this->approver->id,
    ])
        ->and(AuditEntry::about(starAudit(AuditEvent::StarUseSet)))->toBe('GEF 9708 · Project 9708')
        ->and(AuditEntry::details(starAudit(AuditEvent::StarUseSet)))->toBe('Note: CEO endorsement request, table D.; STAR use, Biodiversity: USD 4,100,000.00; STAR use, Climate Change: USD 0.00; STAR use, Land Degradation: USD 0.00');

    $admin = starStaff(Role::SuperAdmin, 'Kamau Admin');
    $this->uses->set($admin, $this->lake, starAmounts('4000000', '0', '0'), 'CEO endorsement request, table D.');

    expect($use->fresh()?->only(['biodiversity_usd', 'recorded_by', 'updated_by']))->toBe(['biodiversity_usd' => '4000000.00', 'recorded_by' => $this->approver->id, 'updated_by' => $admin->id])
        ->and(AuditEntry::details(starAudit(AuditEvent::StarUseSet)))->toBe('STAR use, Biodiversity: USD 4,100,000.00 → USD 4,000,000.00')
        ->and(StarUse::query()->count())->toBe(1);
});

it('refuses STAR use outside STAR’s cycles, or without every amount', function (string $which, array $amounts, string $why) {
    $project = match ($which) {
        'GEF-4' => starProject('3000', $this->gef4, ['Biodiversity'], '1000000.00', '100'),
        'no cycle' => starProject('3001', null, ['Biodiversity'], '1000000.00', '100'),
        'GEF-8' => $this->lake,
        'LDCF' => starProjectWith('3002', $this->gef8, ['gef_funding_source' => FundingSource::Ldcf]),
        'programme' => starProjectWith('3003', $this->gef8, ['gef_project_type' => GefProjectType::Programme]),
    };

    expect(fn () => $this->uses->set($this->approver, $project, $amounts, null))->toThrow(StarRefused::class, $why)
        ->and(StarUse::query()->count())->toBe(0);
})->with([
    'a GEF-4 project' => ['GEF-4', starAmounts('1000', '0', '0'), 'STAR began with GEF-5, and the project is in GEF-4, so it has no STAR use. Nothing was changed.'],
    'a project without a cycle' => ['no cycle', starAmounts('1000', '0', '0'), 'The project has no GEF cycle yet, so its STAR use can’t count against an allocation. Set its cycle first. Nothing was changed.'],
    'an amount left out' => ['GEF-8', starAmounts('1000', ' ', '0'), 'Give the Climate Change STAR use, or 0 if the project uses none. Nothing was changed.'],
    'a negative amount' => ['GEF-8', starAmounts('1000', '0', '-1'), 'Give the Land Degradation STAR use in US dollars'],
    'an LDCF project (G5)' => ['LDCF', starAmounts('0', '0', '0'), 'GEF’s project database lists it as funded from the Least Developed Countries Fund (LDCF), which STAR doesn’t allocate, so it has no STAR use. Nothing was changed.'],
    'a programme (G3)' => ['programme', starAmounts('0', '0', '0'), 'A programme’s STAR use is its projects’, so the programme itself has none. Nothing was changed.'],
]);

it('leaves out of STAR the projects from funds STAR doesn’t allocate, and programmes, on its own (G3, G5)', function () {
    $fund = function (string $gefId, ?FundingSource $source, ?GefProjectType $type = null): Project {
        $project = starProjectWith($gefId, $this->gef8, ['gef_funding_source' => $source, 'gef_project_type' => $type]);
        // Written straight to the table, as if entered before GEF's database said which fund.
        DB::table('star_uses')->insert(['project_id' => $project->id, 'biodiversity_usd' => '0', 'climate_change_usd' => '100', 'land_degradation_usd' => '0', 'recorded_by' => $this->approver->id, 'updated_by' => $this->approver->id, 'created_at' => now(), 'updated_at' => now()]);

        return $project;
    };
    $trustFund = $fund('8000', FundingSource::GefTrustFund);
    $several = $fund('8001', FundingSource::MultiTrustFund);
    $unknown = $fund('8002', null);
    // G5's five funds, named here rather than read from StarCycles, so a fund dropped from its list is caught.
    $outsideFunds = [FundingSource::Ldcf, FundingSource::Sccf, FundingSource::Cbit, FundingSource::Gbff, FundingSource::Npif];
    $outside = array_map(fn (int $i, FundingSource $source): Project => $fund("810{$i}", $source), array_keys($outsideFunds), $outsideFunds);
    $programme = $fund('8200', FundingSource::GefTrustFund, GefProjectType::Programme);
    $lake = $this->lake->fresh();

    $gef8 = app(StarProgramme::class)->forUser($this->approver)[$this->gef8->id];

    // The trust fund, several funds and an unknown fund count; the five outside STAR and the programme don't.
    expect($gef8->programmed(StarArea::ClimateChange))->toBe(30_000)
        ->and([$gef8->projects, $gef8->notEntered])->toBe([6, 3])
        ->and(StarCycles::whyNone($trustFund))->toBeNull()
        ->and(StarCycles::whyNone($several))->toBeNull()
        ->and(StarCycles::whyNone($unknown))->toBeNull()
        ->and(StarCycles::whyNone($lake))->toBeNull()
        ->and(array_map(fn (Project $project): bool => StarCycles::whyNone($project) !== null, $outside))->each->toBeTrue()
        ->and(StarCycles::whyNone($programme))->toBe('A programme’s STAR use is its projects’, so the programme itself has none.');

    // The list and the refusal agree for every project.
    $listed = StarCycles::projects(Project::query())->pluck('gef_project_id')->sort()->values()->all();
    $allowed = Project::query()->with('cycle')->get()->filter(fn (Project $project): bool => StarCycles::whyNone($project) === null)->pluck('gef_project_id')->sort()->values()->all();

    expect($listed)->toBe($allowed);
});

it('checks the note too', function () {
    expect(fn () => $this->uses->set($this->approver, $this->lake, starAmounts('1000', '0', '0'), str_repeat('a', 1001)))
        ->toThrow(StarRefused::class, 'The note is longer than 1000 characters. Nothing was changed.');
});

it('lets only those with star.manage enter STAR use, on projects they reach', function (string $who) {
    $user = match ($who) {
        'clerk' => starStaff(Role::DataClerk, 'Wanjiru Clerk'),
        'agency staff' => starStaff(Role::AgencyStaff, 'Wanjiku Agency'),
        'approver who can’t reach it' => $this->approver,
    };

    if ($who === 'approver who can’t reach it') {
        Spatie\Permission\Models\Role::findByName(Role::OfpApprover->value)->revokePermissionTo(Permission::ProjectsAccessAll->value);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    expect(fn () => $this->uses->set($user, $this->lake, starAmounts('1000', '0', '0'), null))->toThrow(AuthorizationException::class)
        ->and(StarUse::query()->count())->toBe(0);
})->with(['clerk', 'agency staff', 'approver who can’t reach it']);

it('starts the form from the grant only for a national project in one STAR focal area', function () {
    $waters = starProject('6000', $this->gef8, ['International Waters'], '1000000.00', '100');
    $noGrant = starProject('6001', $this->gef8, ['Biodiversity'], null, '100');
    // Only GEF's project database lists these, so IATI gives no share: its scope decides (step 3e).
    $exportNational = starProject('6002', $this->gef8, ['Land Degradation'], '1000000.00', null);
    $exportNational->forceFill(['gef_scope' => ProjectScope::National])->save();
    $exportRegional = starProject('6003', $this->gef8, ['Land Degradation'], '1000000.00', null);
    $exportRegional->forceFill(['gef_scope' => ProjectScope::Regional])->save();
    // Entered by hand, with neither: national, as J1's default says.
    $byHand = starProject('6004', $this->gef8, ['Climate Change'], '500000.00', null);
    $none = ['biodiversity' => null, 'climate_change' => null, 'land_degradation' => null];

    expect(StarUses::startingValues($this->lake))->toBe(['biodiversity' => '4000000.00', 'climate_change' => '0.00', 'land_degradation' => '0.00'])
        ->and(StarUses::startingValues($this->tana))->toBe($none)
        ->and(StarUses::startingValues($this->regional))->toBe($none)
        ->and(StarUses::startingValues($waters))->toBe($none)
        ->and(StarUses::startingValues($noGrant))->toBe($none)
        ->and(StarUses::startingValues($exportNational))->toBe(['biodiversity' => '0.00', 'climate_change' => '0.00', 'land_degradation' => '1000000.00'])
        ->and(StarUses::startingValues($exportRegional))->toBe($none)
        ->and(StarUses::startingValues($byHand))->toBe(['biodiversity' => '0.00', 'climate_change' => '500000.00', 'land_degradation' => '0.00']);

    $this->uses->set($this->approver, $this->tana, starAmounts('1000000', '0', '2000000'), null);

    expect(StarUses::startingValues($this->tana->fresh()))->toBe(['biodiversity' => '1000000.00', 'climate_change' => '0.00', 'land_degradation' => '2000000.00']);

    $this->uses->set($this->approver, $this->lake, starAmounts('4100000', '250000', '0'), null);

    expect(StarUses::startingValues($this->lake->fresh()))->toBe(['biodiversity' => '4100000.00', 'climate_change' => '250000.00', 'land_degradation' => '0.00']);
});

it('adds up what each cycle has programmed and has left, and counts the projects without STAR use', function () {
    $this->allocations->set($this->approver, $this->gef8, starAmounts('8000000', '1500000', ''), null);
    $this->uses->set($this->approver, $this->lake, starAmounts('4000000', '0', '0'), null);
    $this->uses->set($this->approver, $this->tana, starAmounts('1000000.25', '2000000', '500000'), null);
    // An LDCF project in a STAR cycle: entered, as using no STAR.
    $this->uses->set($this->approver, starProject('7000', $this->gef8, ['Climate Change'], '5000000.00', '100'), starAmounts('0', '0', '0'), 'LDCF.');
    // Before STAR: not counted, even with figures written straight to the table.
    $old = starProject('3000', $this->gef4, ['Biodiversity'], '1000000.00', '100');
    DB::table('star_uses')->insert(['project_id' => $old->id, 'biodiversity_usd' => '999', 'climate_change_usd' => '0', 'land_degradation_usd' => '0', 'recorded_by' => $this->approver->id, 'updated_by' => $this->approver->id, 'created_at' => now(), 'updated_at' => now()]);

    $figures = app(StarProgramme::class)->forUser($this->approver);
    $gef8 = $figures[$this->gef8->id];
    $gef7 = $figures[Cycle::query()->where('code', 'GEF-7')->sole()->id];

    expect(array_map(fn ($cycle) => $cycle->cycle->code, array_values($figures)))->toBe(['GEF-5', 'GEF-6', 'GEF-7', 'GEF-8', 'GEF-9'])
        ->and([$gef8->allocated(StarArea::Biodiversity), $gef8->programmed(StarArea::Biodiversity), $gef8->remaining(StarArea::Biodiversity)])->toBe([800_000_000, 500_000_025, 299_999_975])
        ->and([$gef8->allocated(StarArea::ClimateChange), $gef8->programmed(StarArea::ClimateChange), $gef8->remaining(StarArea::ClimateChange)])->toBe([150_000_000, 200_000_000, -50_000_000])
        ->and([$gef8->allocated(StarArea::LandDegradation), $gef8->programmed(StarArea::LandDegradation), $gef8->remaining(StarArea::LandDegradation)])->toBe([null, 50_000_000, null])
        ->and([$gef8->allocatedTotal(), $gef8->programmedTotal(), $gef8->remainingTotal()])->toBe([null, 750_000_025, null])
        ->and([$gef8->projects, $gef8->notEntered])->toBe([4, 1])
        ->and([$gef7->projects, $gef7->programmedTotal(), $gef7->allocated(StarArea::Biodiversity)])->toBe([0, 0, null]);

    $this->allocations->set($this->approver, $this->gef8, starAmounts('8000000', '1500000', '1000000'), null);
    $gef8 = app(StarProgramme::class)->forUser($this->approver)[$this->gef8->id];

    expect([$gef8->allocatedTotal(), $gef8->remainingTotal()])->toBe([1_050_000_000, 299_999_975]);
});

it('counts only the projects the reader reaches', function () {
    $this->uses->set($this->approver, $this->lake, starAmounts('4000000', '0', '0'), null);
    $this->uses->set($this->approver, $this->tana, starAmounts('1000000', '0', '0'), null);
    $assigned = starStaff(Role::OfpApprover, 'Otieno Approver');
    Spatie\Permission\Models\Role::findByName(Role::OfpApprover->value)->revokePermissionTo(Permission::ProjectsAccessAll->value);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $assigned->assignedProjects()->attach([$this->lake->id, $this->regional->id]);

    $gef8 = app(StarProgramme::class)->forUser($assigned)[$this->gef8->id];

    expect([$gef8->programmed(StarArea::Biodiversity), $gef8->projects, $gef8->notEntered])->toBe([400_000_000, 2, 1]);
});

it('keeps amounts in the database never negative, and a note never blank', function () {
    $insert = fn (array $values) => fn () => DB::transaction(fn () => DB::table('star_uses')->insert([
        'project_id' => $this->lake->id, 'biodiversity_usd' => '0', 'climate_change_usd' => '0', 'land_degradation_usd' => '0',
        'recorded_by' => $this->approver->id, 'updated_by' => $this->approver->id, 'created_at' => now(), 'updated_at' => now(), ...$values,
    ]));

    expect($insert(['climate_change_usd' => '-1']))->toThrow(QueryException::class, 'star_uses_climate_change_usd_not_negative')
        ->and($insert(['note' => '  ']))->toThrow(QueryException::class, 'star_uses_note_present')
        ->and(fn () => DB::transaction(fn () => DB::table('star_allocations')->insert([
            'cycle_id' => $this->gef8->id, 'land_degradation_usd' => '-0.01', 'updated_by' => $this->approver->id, 'created_at' => now(), 'updated_at' => now(),
        ])))->toThrow(QueryException::class, 'star_allocations_land_degradation_usd_not_negative');

    $this->uses->set($this->approver, $this->lake, starAmounts('1', '0', '0'), null);
    $this->allocations->set($this->approver, $this->gef8, starAmounts('1', '', ''), null);

    expect($insert([]))->toThrow(QueryException::class, 'star_uses_project_id_unique')
        ->and(fn () => DB::transaction(fn () => DB::table('star_allocations')->insert([
            'cycle_id' => $this->gef8->id, 'updated_by' => $this->approver->id, 'created_at' => now(), 'updated_at' => now(),
        ])))->toThrow(QueryException::class, 'star_allocations_cycle_id_unique');
});

it('refuses to roll back while STAR figures exist, and rolls back otherwise', function () {
    $migration = require database_path('migrations/2026_12_26_130000_create_star_tables.php');

    $migration->down();
    $migration->up();
    $this->uses->set($this->approver, $this->lake, starAmounts('1', '0', '0'), null);

    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Kenya’s STAR allocations or projects’ STAR use have been entered, and rolling back would erase them. Nothing was changed.')
        ->and(StarUse::query()->count())->toBe(1);
});

it('describes the STAR changes in the audit log', function () {
    expect(AuditEvent::StarAllocationSet->description())->toBe('Set Kenya’s STAR allocation for a GEF cycle')
        ->and(AuditEvent::StarUseSet->description())->toBe('Entered or changed a project’s STAR use')
        ->and(StarArea::ClimateChange->label())->toBe('Climate Change')
        ->and(StarArea::ClimateChange->column())->toBe('climate_change_usd');
});
