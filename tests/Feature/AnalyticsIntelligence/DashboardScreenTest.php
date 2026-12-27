<?php

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Filament\Widgets\PortfolioByAgency;
use App\Modules\AnalyticsIntelligence\Filament\Widgets\PortfolioByCycle;
use App\Modules\AnalyticsIntelligence\Filament\Widgets\PortfolioByFocalArea;
use App\Modules\AnalyticsIntelligence\Filament\Widgets\PortfolioOverview;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Tracking\ReportedDisbursements;
use App\Modules\ProjectPortfolio\Enums\GefProjectType;
use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\PermissionRegistrar;

/*
| The dashboard's portfolio figures (step 10b, AP3): headline totals, and
| the portfolio by cycle, focal area and agency, for OFP approvers and the
| super admin only. Each line opens the Projects list with its projects.
*/

uses(RefreshDatabase::class);

const DASHBOARD_WIDGETS = [PortfolioOverview::class, PortfolioByCycle::class, PortfolioByFocalArea::class, PortfolioByAgency::class];

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    Filament::setCurrentPanel('admin');
    $this->travelTo('2026-12-26 09:00:00');
    $this->approver = dashboardStaff(Role::OfpApprover);
    $this->gef7 = Cycle::query()->where('code', 'GEF-7')->sole();
    $this->gef6 = Cycle::query()->where('code', 'GEF-6')->sole();
    $this->undp = Agency::query()->where('code', 'UNDP')->sole();

    $this->published = Project::factory()->published()->implementedBy($this->undp)->create([
        'gef_project_id' => '9708',
        'cycle_id' => $this->gef7->id,
        'gef_focal_areas' => ['Biodiversity', 'Land Degradation'],
        'gef_grant_usd' => '4000000.00',
        'gef_co_financing_usd' => '10000000.00',
        'gef_kenya_share_percent' => '100',
        'gef_source_as_of' => '2026-10-20',
    ]);
    $this->draft = Project::factory()->create([
        'gef_project_id' => '10234',
        'cycle_id' => $this->gef6->id,
        'gef_focal_areas' => ['Climate Change'],
        'gef_grant_usd' => '1000000.00',
        'gef_co_financing_usd' => null,
        'gef_kenya_share_percent' => '25',
        'gef_source_as_of' => '2026-10-20',
    ]);
    DB::table('gef_disbursements')->insert([
        ['project_id' => $this->published->id, 'disbursed_on' => '2024-03-01', 'amount_usd' => '1000000.00', 'created_at' => now()],
        ['project_id' => $this->draft->id, 'disbursed_on' => '2025-03-01', 'amount_usd' => '100000.00', 'created_at' => now()],
    ]);
    app(ReportedDisbursements::class)->record(dashboardStaff(Role::DataClerk), $this->published, '2026-09-30', '2000000');

    $this->actingAs($this->approver);
});

/**
 * The query string of a link to the Projects list, encoded as Laravel encodes it.
 *
 * @param  array<string, mixed>  $query
 */
function projectsQuery(array $query): string
{
    return http_build_query($query, '', '&', PHP_QUERY_RFC3986);
}

function dashboardStaff(Role $role): User
{
    $user = User::factory()->withTwoFactor()->create();
    $user->assignRole($role->value);

    return $user;
}

it('shows OFP approvers the portfolio’s totals, with the published figures beside them', function () {
    Livewire::test(PortfolioOverview::class)
        ->assertSee('Portfolio')
        ->assertSee('1 published, in 1 cycle; 1 draft')
        // Kenya's money (G4): all of 9708's grant and a quarter of 10234's.
        ->assertSee('GEF grant to Kenya')
        ->assertSee('USD 4,250,000.00')
        ->assertSee('National projects in full, and Kenya’s share of 1 regional or global project')
        ->assertSee('Published: USD 4,000,000.00')
        ->assertDontSee('USD 5,000,000.00')
        ->assertSee('USD 10,000,000.00')
        ->assertSee('1 project without a figure')
        // 2,000,000 from the agency for 9708 and a quarter of GEF's 100,000 for 10234, of 4,250,000.
        ->assertSee('USD 2,025,000.00')
        ->assertSee('47.6% of the grant')
        ->assertSee('Agency figures for 1 and GEF’s payments for 1; the oldest from 30 Sep 2026.')
        ->assertSee('None: GEF gives Kenya’s share of every regional or global project');
});

it('counts regional or global projects without Kenya’s share, and programmes, apart with their whole grants (G3, G4)', function () {
    Project::factory()->create(['gef_project_id' => '11698', 'cycle_id' => null, 'gef_grant_usd' => '17429002.00', 'gef_scope' => ProjectScope::Regional]);
    Project::factory()->create(['gef_project_id' => '11699', 'cycle_id' => null, 'gef_grant_usd' => '1000000.00', 'gef_scope' => ProjectScope::Global]);
    Project::factory()->create(['gef_project_id' => '10201', 'cycle_id' => null, 'gef_grant_usd' => '306439005.00', 'gef_kenya_share_percent' => '1.7474', 'gef_scope' => ProjectScope::Global, 'gef_project_type' => GefProjectType::Programme]);
    $list = '/admin/projects?';

    Livewire::test(PortfolioOverview::class)
        // The totals are unchanged.
        ->assertSee('USD 4,250,000.00')
        ->assertSee('Regional or global, Kenya’s share unknown')
        ->assertSee('USD 18,429,002.00')
        ->assertSee('Whole grants of 2 projects: GEF’s files don’t give Kenya’s share, so they aren’t in the totals')
        ->assertSee('Programmes (PFDs)')
        ->assertSee('USD 306,439,005.00')
        ->assertSee('Whole grant of 1 programme: its projects carry the money, so it isn’t in the totals')
        ->assertSeeHtml(e($list.projectsQuery(['filters' => ['counts' => ['value' => 'apart']]])))
        ->assertSeeHtml(e($list.projectsQuery(['filters' => ['counts' => ['value' => 'programme']]])));

    Livewire::test(PortfolioByCycle::class)
        ->assertSee('Listed apart')
        // The three have no cycle; their whole grants are listed apart on their line.
        ->assertSeeInOrder(['No cycle yet', '3', '–', 'USD 324,868,007.00', '2 regional or global, Kenya’s share unknown · 1 programme']);
});

it('says how many programmes have no grant figure', function () {
    Project::factory()->create(['gef_project_id' => '10201', 'gef_grant_usd' => '306439005.00', 'gef_scope' => ProjectScope::Global, 'gef_project_type' => GefProjectType::Programme]);
    // GEF's database leaves this programme's grant blank.
    Project::factory()->create(['gef_project_id' => '11148', 'gef_grant_usd' => null, 'gef_scope' => ProjectScope::Global, 'gef_project_type' => GefProjectType::Programme]);

    Livewire::test(PortfolioOverview::class)
        ->assertSeeInOrder(['Programmes (PFDs)', 'USD 306,439,005.00', 'Whole grants of 2 programmes: their projects carry the money, so they aren’t in the totals', '1 programme without a figure']);
});

it('breaks the portfolio down by cycle, and counts only published projects when asked', function () {
    Livewire::test(PortfolioByCycle::class)
        ->assertSee('By cycle')
        ->assertSeeInOrder(['GEF-6', 'USD 250,000.00', 'GEF-7', 'USD 4,000,000.00'])
        ->assertSee('0 published')
        ->assertSee('50.0%')
        ->filterTable('scope', 'published')
        ->assertDontSee('GEF-6')
        ->assertSee('GEF-7')
        ->assertDontSee('1 published');
});

it('counts a project under each of its focal areas, and says so', function () {
    Livewire::test(PortfolioByFocalArea::class)
        ->assertSee('A project with several focal areas counts under each')
        ->assertSeeInOrder(['Biodiversity', 'USD 4,000,000.00', 'Climate Change', 'USD 250,000.00', 'International Waters', '–', 'Land Degradation', 'USD 4,000,000.00', 'Chemicals & Waste']);
});

it('breaks the portfolio down by implementing agency, with each agency’s full name', function () {
    Livewire::test(PortfolioByAgency::class)
        ->assertSeeInOrder(['UNDP', 'United Nations Development Programme', 'USD 4,000,000.00', 'No implementing agency', 'USD 250,000.00']);
});

it('opens the Projects list with a line’s projects, published only when only those count', function () {
    $list = '/admin/projects?';

    Livewire::test(PortfolioByCycle::class)
        ->assertSeeHtml(e($list.projectsQuery(['filters' => ['cycle_id' => ['value' => (string) $this->gef7->id]]])))
        ->filterTable('scope', 'published')
        ->assertSeeHtml(e($list.projectsQuery(['filters' => ['cycle_id' => ['value' => (string) $this->gef7->id], 'visibility' => ['value' => 'published']]])));

    Livewire::test(PortfolioByFocalArea::class)
        ->assertSeeHtml(e($list.projectsQuery(['filters' => ['focal_area' => ['value' => 'Land Degradation']]])))
        // No project has this one, so there is nothing to open.
        ->assertDontSeeHtml(e($list.projectsQuery(['filters' => ['focal_area' => ['value' => 'International Waters']]])));

    Livewire::test(PortfolioByAgency::class)
        ->assertSeeHtml(e($list.projectsQuery(['filters' => ['agency' => ['value' => (string) $this->undp->id]]])));
});

it('shows names from GEF’s files as text, never as HTML', function () {
    $agency = Agency::factory()->create(['code' => '<b>X</b>', 'name' => '<script>alert(1)</script>']);
    Project::factory()->implementedBy($agency)->create();

    Livewire::test(PortfolioByAgency::class)
        ->assertSee('<b>X</b>')
        ->assertDontSeeHtml('<b>X</b>')
        ->assertDontSeeHtml('<script>alert(1)</script>');
});

it('shows the figures to the super admin too', function () {
    $this->actingAs(dashboardStaff(Role::SuperAdmin));

    Livewire::test(PortfolioOverview::class)->assertSee('USD 4,250,000.00');
});

it('refuses the figures to every other role, and without the permission', function (Role $role) {
    $this->actingAs(dashboardStaff($role));

    foreach (DASHBOARD_WIDGETS as $widget) {
        expect($widget::canView())->toBeFalse();
        Livewire::test($widget)->assertForbidden();
    }
})->with([
    'a data clerk' => [Role::DataClerk],
    'agency staff' => [Role::AgencyStaff],
    'a content editor' => [Role::ContentEditor],
]);

it('refuses the figures to a deactivated approver, and to one without two-factor where it is required', function () {
    $deactivated = dashboardStaff(Role::OfpApprover);
    $deactivated->forceFill(['deactivated_at' => now()])->save();
    $this->actingAs($deactivated);

    Livewire::test(PortfolioOverview::class)->assertForbidden();

    $noTwoFactor = User::factory()->create();
    $noTwoFactor->assignRole(Role::OfpApprover->value);
    $this->actingAs($noTwoFactor);

    expect(PortfolioOverview::canView())->toBeFalse();
});

it('shows nothing until the roles are seeded with the dashboard permission', function () {
    PermissionModel::query()->where('name', Permission::DashboardView->value)->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect(PortfolioOverview::canView())->toBeFalse();
});

it('puts the figures on the dashboard for approvers, and leaves a clerk’s dashboard as it was', function () {
    $this->get('/admin')->assertOk()->assertSeeLivewire(PortfolioOverview::class)->assertSeeLivewire(PortfolioByAgency::class);

    $this->actingAs(dashboardStaff(Role::DataClerk));

    $this->get('/admin')->assertOk()->assertDontSeeLivewire(PortfolioOverview::class)->assertDontSeeLivewire(PortfolioByCycle::class);
});
