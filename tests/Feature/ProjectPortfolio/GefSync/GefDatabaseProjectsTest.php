<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEntry;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Enums\FundingSource;
use App\Modules\ProjectPortfolio\Enums\GefProjectType;
use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\Filament\Resources\Projects\ProjectText;
use App\Modules\ProjectPortfolio\Filament\Resources\ReviewItems\Pages\ListReviewItems;
use App\Modules\ProjectPortfolio\FocalAreas\ProjectFocalAreas;
use App\Modules\ProjectPortfolio\GefSync\Database\GefDatabaseNormaliser;
use App\Modules\ProjectPortfolio\GefSync\Enums\ReviewResolution;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\GefSync\Models\SourceSnapshot;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRunFile;
use App\Modules\ProjectPortfolio\GefSync\Reconciliation\ReconciledProject;
use App\Modules\ProjectPortfolio\GefSync\Reconciliation\ReconciliationReport;
use App\Modules\ProjectPortfolio\GefSync\Review\AgencyDecisions;
use App\Modules\ProjectPortfolio\GefSync\Review\FieldDecisions;
use App\Modules\ProjectPortfolio\GefSync\Review\ProjectDecisions;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\ProjectPortfolio\GefSync\FakeGefHosts;

/*
| Kenya's projects from both of GEF's sources (step 3d, D21): a project is
| Kenya's when either lists it, matched on the GEF ID. IATI's files win for the
| title, status, grant and agencies (G6); GEF's project database export adds
| the scope, countries, type, funding source, co-financing, focal areas and
| cycle, and brings in the projects IATI doesn't list. Focal areas and the
| cycle staff set too, so GEF's values are kept beside theirs.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    $this->travelTo('2026-10-25 09:00:00');
    $this->hosts = FakeGefHosts::install();

    $this->clerk = User::factory()->withTwoFactor()->create(['name' => 'Wanjiru Clerk']);
    $this->clerk->assignRole(Role::DataClerk->value);
    $this->actingAs($this->clerk);

    $this->sync = fn (): SyncRun => app(GefSync::class)->run(SyncTrigger::Console);
    $this->project = fn (string $gefProjectId): Project => Project::query()
        ->with(['cycle', 'gefDatabaseCycle', 'implementingAgencies', 'locations', 'overrides'])
        ->where('gef_project_id', $gefProjectId)
        ->sole();

    // Changes one place in the export, and makes sure it was there once.
    $this->editExport = function (string $search, string $replace): void {
        expect(substr_count($this->hosts->export, $search))->toBe(1);
        $this->hosts->export = str_replace($search, $replace, $this->hosts->export);
    };

    // Makes the next run read every file again without changing a project.
    $this->touch = function (): void {
        $this->hosts->files['regional'] .= '<!-- '.Str::random(8).' -->';
    };

    $this->lewaRow = '"Lewa Wildlife Conservancy",18,Kenya,Biodiversity,"Medium-size Project","The World Bank","725,000","3,193,000",Completed,1999,"GEF Trust Fund",No,No,"GEF - 2"';
});

it('creates a draft for each project only GEF’s database lists, with what its export gives', function () {
    $run = ($this->sync)();
    $inspire = ($this->project)('11636');
    $item = SyncChange::query()->where('project_id', $inspire->id)->sole();

    expect($run->status)->toBe(SyncStatus::Succeeded)
        ->and(Project::query()->whereNull('iati_identifier')->orderBy('id')->pluck('gef_project_id')->all())
        ->toBe(['11636', '10201', '9674', '4549', '3371'])
        // Synced from GEF, as IATI's projects are.
        ->and($inspire->source)->toBe(ProjectSource::Iati)
        ->and($inspire->visibility->value)->toBe('draft')
        ->and($inspire->gef_title)->toBe('Investing in Nature-Based Solutions: Partnerships, Innovation, Restoration and Enterprise (INSPIRE)')
        ->and($inspire->gef_stage)->toBe(ProjectStage::ConceptApproved)
        ->and($inspire->gef_grant_usd)->toBe('3558676.00')
        ->and($inspire->gef_co_financing_usd)->toBe('222200000.00')
        ->and($inspire->gef_scope)->toBe(ProjectScope::National)
        ->and($inspire->gef_countries)->toBe(['Kenya'])
        ->and($inspire->gef_project_type)->toBe(GefProjectType::Gbff)
        ->and($inspire->gef_funding_source)->toBe(FundingSource::Gbff)
        ->and($inspire->gef_focal_areas)->toBe(['Biodiversity'])
        ->and($inspire->cycle?->code)->toBe('GEF-8')
        ->and($inspire->cycle_is_derived)->toBeTrue()
        ->and($inspire->gefDatabaseCycle?->code)->toBe('GEF-8')
        // GEF's database names the World Bank as "The World Bank".
        ->and($inspire->implementingAgencies->pluck('code')->all())->toBe(['WB'])
        // GEF prepared the export as the run asked.
        ->and($inspire->gef_source_as_of?->toDateString())->toBe('2026-10-25')
        // Only IATI's files give these.
        ->and($inspire->gef_description)->toBeNull()
        ->and($inspire->gef_approval_date)->toBeNull()
        ->and($inspire->gef_kenya_share_percent)->toBeNull()
        ->and($inspire->gef_sectors)->toBe([])
        ->and($inspire->locations)->toBeEmpty()
        ->and($item->kind)->toBe(SyncChangeKind::NewProject)
        ->and($item->new_value)->toEqual(['title' => $inspire->gef_title, 'feed' => 'database'])
        ->and($item->note)->toStartWith('New in GEF\'s project database and created as a draft.')
        ->and(SourceSnapshot::query()->where('project_id', $inspire->id)->pluck('feed')->all())->toBe(['database'])
        ->and(ProjectText::source($inspire))->toBe('GEF’s project database')
        ->and(ProjectText::cycle($inspire))->toBe('GEF-8 (from GEF’s project database)');

    $folur = ($this->project)('10201');

    expect($folur->gef_project_type)->toBe(GefProjectType::Programme)
        ->and($folur->gef_focal_areas)->toBe(['Biodiversity', 'Climate Change', 'Land Degradation'])
        ->and($folur->gef_countries)->toContain('Kenya', 'Uganda')
        // FAO and WWF-US by the names GEF's database gives them.
        ->and($folur->implementingAgencies->pluck('code')->sort()->values()->all())->toBe(['CI', 'FAO', 'IFAD', 'UNDP', 'UNEP', 'UNIDO', 'WB', 'WWF-US'])
        ->and(($this->project)('3371')->gef_stage)->toBe(ProjectStage::Cancelled)
        ->and(SyncChange::query()->where('kind', SyncChangeKind::UnknownAgency->value)->count())->toBe(0);
});

it('applies GEF’s database on the first run after the upgrade, though GEF changed nothing', function () {
    ($this->sync)();
    // As step 3c left the portal: the export recorded, nothing taken from it.
    SyncRunFile::query()->where('feed', 'database')->update(['reader_version' => 1]);
    Project::query()->update(['gef_scope' => null, 'gef_countries' => [], 'gef_database_focal_areas' => null]);

    $run = ($this->sync)();

    expect($run->status)->toBe(SyncStatus::Succeeded)
        ->and($run->files()->orderBy('id')->pluck('not_modified')->all())->toBe([false, false, false])
        ->and($run->files()->where('feed', 'database')->value('reader_version'))->toBe(GefDatabaseNormaliser::READER_VERSION)
        ->and(($this->project)('18')->gef_scope)->toBe(ProjectScope::National)
        ->and(($this->project)('18')->gef_database_focal_areas)->toBe(['Biodiversity']);
});

it('holds a project back until GEF approves its concept, then creates it', function () {
    $first = ($this->sync)();

    expect(Project::query()->where('gef_project_id', '12384')->exists())->toBeFalse()
        ->and($first->warnings)->toContain('database: GEF project 12384 waits: GEF’s database says “Concept Proposed”, and the portal adds a project once GEF approves its concept.');

    ($this->editExport)('"73,762,500",,"Concept Proposed"', '"73,762,500",,"Concept Approved"');
    $second = ($this->sync)();
    $umbrella = ($this->project)('12384');

    expect($second->projects_created)->toBe(1)
        ->and($umbrella->gef_stage)->toBe(ProjectStage::ConceptApproved)
        ->and($umbrella->gef_project_type)->toBe(GefProjectType::EnablingActivity)
        ->and($second->warnings)->toBe(['database: GEF project 5762 waits: GEF’s database says “Received by GEF Secretariat”, and the portal adds a project once GEF approves its concept.']);

    // Once in the portal, it stays, and nothing says it waits.
    ($this->editExport)('"73,762,500",,"Concept Approved"', '"73,762,500",,"Concept Proposed"');
    $third = ($this->sync)();

    expect($third->warnings)->toBe($second->warnings)
        ->and(($this->project)('12384')->gef_stage)->toBe(ProjectStage::ConceptApproved);
});

it('queues an agency GEF’s database names that the portal doesn’t know, which staff add by its name', function () {
    ($this->editExport)('GBFF,"The World Bank"', 'GBFF,"International Finance Corporation"');
    ($this->sync)();
    $inspire = ($this->project)('11636');
    $item = SyncChange::query()->open()->where('kind', SyncChangeKind::UnknownAgency->value)->sole();

    expect($item->project_id)->toBe($inspire->id)
        ->and($item->new_value)->toEqual(['ref' => null, 'name' => 'International Finance Corporation'])
        ->and($inspire->implementingAgencies)->toBeEmpty();

    app(AgencyDecisions::class)->add($this->clerk, $item, 'IFC', 'International Finance Corporation', 'A GEF agency since 2015.');

    expect(($this->project)('11636')->implementingAgencies->pluck('code')->all())->toBe(['IFC'])
        ->and(Agency::query()->where('code', 'IFC')->value('iati_org_ref'))->toBeNull();

    ($this->touch)();
    $next = ($this->sync)();

    // Recognised by its name from now on.
    expect(SyncChange::query()->where('sync_run_id', $next->id)->count())->toBe(0);
});

it('takes IATI’s values once IATI’s files list a project only GEF’s database listed', function () {
    ($this->sync)();
    expect(substr_count($this->hosts->files['kenya'], '<iati-identifier>XI-BRIDGE-6385676864-18</iati-identifier>'))->toBe(1);
    preg_match('#<iati-activity[^>]*>\s*<iati-identifier>XI-BRIDGE-6385676864-18</iati-identifier>.*?</iati-activity>#s', $this->hosts->files['kenya'], $lewa);
    $inspire = str_replace(
        ['XI-BRIDGE-6385676864-18<', '<narrative>Lewa Wildlife Conservancy</narrative>'],
        ['XI-BRIDGE-6385676864-11636<', '<narrative>INSPIRE, as IATI names it</narrative>'],
        $lewa[0],
    );
    $this->hosts->files['kenya'] = str_replace('</iati-activities>', $inspire.'</iati-activities>', $this->hosts->files['kenya']);

    $run = ($this->sync)();
    $project = ($this->project)('11636');
    $changes = SyncChange::query()->where('sync_run_id', $run->id)->where('project_id', $project->id)->get()->keyBy('field');

    expect($run->projects_created)->toBe(0)
        ->and($project->iati_identifier)->toBe('XI-BRIDGE-6385676864-11636')
        ->and($project->gef_title)->toBe('INSPIRE, as IATI names it')
        ->and($project->gef_approval_date?->toDateString())->toBe('1999-07-19')
        ->and($project->gef_source_as_of?->toDateString())->toBe('2026-10-20')
        // Status and grant changes wait for review, as from IATI alone.
        ->and($changes['gef_stage']->status)->toBe(SyncChangeStatus::Pending)
        ->and($changes['gef_stage']->new_value)->toBe('completed')
        ->and($changes['gef_grant_usd']->status)->toBe(SyncChangeStatus::Pending)
        // GEF's database still gives the cycle.
        ->and($changes->has('cycle'))->toBeFalse()
        ->and($project->cycle?->code)->toBe('GEF-8')
        ->and(SourceSnapshot::query()->where('project_id', $project->id)->orderBy('id')->pluck('feed')->all())->toBe(['database', 'kenya']);
});

it('keeps IATI’s values while IATI skips a project GEF’s database lists too', function () {
    $editPollinators = function (string $search, string $replace): void {
        preg_match('#<iati-activity[^>]*>\s*<iati-identifier>XI-BRIDGE-6385676864-2123</iati-identifier>.*?</iati-activity>#s', $this->hosts->files['regional'], $match);
        expect(substr_count($match[0], $search))->toBe(1);
        $this->hosts->files['regional'] = str_replace($match[0], str_replace($search, $replace, $match[0]), $this->hosts->files['regional']);
    };
    // IATI names an agency the portal doesn't know, where GEF's database names UNEP.
    $editPollinators('ref="41116" type="40" role="3" activity-id="">'."\n       <narrative>UNEP </narrative>", 'ref="XM-EXAMPLE-2" type="40" role="3" activity-id="">'."\n       <narrative>Example Agency</narrative>");
    ($this->sync)();
    $agencyItem = SyncChange::query()->open()->where('kind', SyncChangeKind::UnknownAgency->value)->sole();

    // Then the sync can't read IATI's activity.
    $editPollinators('<activity-status code="3">', '<activity-status code="6">');
    $run = ($this->sync)();
    $pollinators = ($this->project)('2123');

    expect($run->warnings)->toContain('regional: Activity XI-BRIDGE-6385676864-2123 was skipped: its status code "6" has no matching GEF stage.')
        // GEF's database gives another title and status and names UNEP; IATI's values stand.
        ->and(SyncChange::query()->where('sync_run_id', $run->id)->count())->toBe(0)
        ->and($pollinators->gef_title)->toBe('Conservation Management of Pollinators for Sustainable Agriculture through an Ecosystem Approach')
        ->and($pollinators->gef_stage)->toBe(ProjectStage::Completed)
        ->and($pollinators->implementingAgencies)->toBeEmpty()
        ->and($agencyItem->fresh()?->isOpen())->toBeTrue()
        ->and($pollinators->gef_source_as_of?->toDateString())->toBe('2026-10-20');
});

it('flags a project only GEF’s database listed when its export no longer does', function () {
    ($this->sync)();
    $this->hosts->export = (string) preg_replace('/^".*?",11636,.*\R/m', '', $this->hosts->export, 1);

    $run = ($this->sync)();
    $flag = SyncChange::query()->where('sync_run_id', $run->id)->sole();

    expect($flag->kind)->toBe(SyncChangeKind::LeftFeed)
        ->and($flag->project_id)->toBe(($this->project)('11636')->id)
        ->and(($this->project)('11636')->gef_left_feed_at)->not->toBeNull();
});

describe('focal areas and the cycle, which staff set too', function () {
    beforeEach(function () {
        ($this->sync)();
        $this->changes = fn (SyncRun $run, string $field) => SyncChange::query()->where('sync_run_id', $run->id)->where('field', $field)->get();
    });

    it('follows GEF’s focal areas while the portal shows GEF’s', function () {
        ($this->editExport)('18,Kenya,Biodiversity,', '18,Kenya,"Climate Change, Biodiversity",');

        $run = ($this->sync)();
        $change = ($this->changes)($run, 'gef_focal_areas')->sole();

        expect(($this->project)('18')->gef_focal_areas)->toBe(['Biodiversity', 'Climate Change'])
            ->and(($this->project)('18')->gef_database_focal_areas)->toBe(['Biodiversity', 'Climate Change'])
            ->and($change->status)->toBe(SyncChangeStatus::Applied)
            ->and($change->old_value)->toBe(['Biodiversity'])
            ->and($change->new_value)->toBe(['Biodiversity', 'Climate Change']);
    });

    it('asks once each time GEF’s focal areas change where staff chose others, and keeps theirs without a correction', function () {
        app(ProjectFocalAreas::class)->setOnDraft($this->clerk, ($this->project)('18'), ['Land Degradation']);
        ($this->touch)();

        // GEF's haven't changed, so staff's stand and nothing is asked.
        expect(($this->changes)(($this->sync)(), 'gef_focal_areas'))->toBeEmpty();

        ($this->editExport)('18,Kenya,Biodiversity,', '18,Kenya,"Climate Change, Biodiversity",');
        $item = ($this->changes)(($this->sync)(), 'gef_focal_areas')->sole();

        expect($item->status)->toBe(SyncChangeStatus::Pending)
            ->and($item->old_value)->toBe(['Land Degradation'])
            ->and($item->new_value)->toBe(['Biodiversity', 'Climate Change'])
            ->and($item->note)->toStartWith('Staff chose another value, and GEF’s project database gives this one.')
            ->and(($this->project)('18')->gef_focal_areas)->toBe(['Land Degradation']);

        ($this->touch)();
        expect(($this->changes)(($this->sync)(), 'gef_focal_areas'))->toBeEmpty();

        app(FieldDecisions::class)->keepOurs($this->clerk, $item, 'GEF’s page lists land degradation only.');
        ($this->touch)();

        // GEF's value is kept beside the portal's already, so no correction is needed.
        expect(($this->project)('18')->overrides)->toBeEmpty()
            ->and(($this->project)('18')->gef_focal_areas)->toBe(['Land Degradation'])
            ->and(($this->changes)(($this->sync)(), 'gef_focal_areas'))->toBeEmpty();

        ($this->editExport)('18,Kenya,"Climate Change, Biodiversity",', '18,Kenya,"Climate Change",');
        $again = ($this->changes)(($this->sync)(), 'gef_focal_areas')->sole();

        app(FieldDecisions::class)->acceptGef($this->clerk, $again, 'GEF’s page changed.');

        expect(($this->project)('18')->gef_focal_areas)->toBe(['Climate Change']);
    });

    it('asks about GEF’s cycle where staff confirmed another, and keeps theirs without a correction', function () {
        app(ProjectDecisions::class)->confirmNewProject($this->clerk, SyncChange::query()->open()->whereRelation('project', 'gef_project_id', '18')->sole(), Cycle::query()->where('code', 'GEF-3')->sole(), ['Biodiversity'], 'The master list says GEF-3.');
        ($this->editExport)($this->lewaRow, str_replace('"GEF - 2"', '"GEF - 1"', $this->lewaRow));

        $item = ($this->changes)(($this->sync)(), 'cycle')->sole();

        expect($item->status)->toBe(SyncChangeStatus::Pending)
            ->and([$item->old_value, $item->new_value])->toBe(['GEF-3', 'GEF-1'])
            ->and(($this->project)('18')->cycle?->code)->toBe('GEF-3');

        app(FieldDecisions::class)->keepOurs($this->clerk, $item, 'The master list says GEF-3.');
        ($this->touch)();

        expect(($this->project)('18')->overrides)->toBeEmpty()
            ->and(($this->project)('18')->cycle?->code)->toBe('GEF-3')
            ->and(($this->project)('18')->gefDatabaseCycle?->code)->toBe('GEF-1')
            ->and(($this->changes)(($this->sync)(), 'cycle'))->toBeEmpty();
    });

    it('replaces a cycle derived from dates with the one GEF’s database gives', function () {
        $mercury = '2018,"GEF Trust Fund",No,No,"GEF - 6"';
        ($this->editExport)($mercury, '2018,"GEF Trust Fund",No,No,""');
        ($this->sync)();

        expect(($this->project)('9708')->gefDatabaseCycle)->toBeNull()
            ->and(ProjectText::cycle(($this->project)('9708')))->toBe('GEF-6 (derived from the approval date)');

        ($this->editExport)('2018,"GEF Trust Fund",No,No,""', str_replace('GEF - 6', 'GEF - 7', $mercury));
        $change = ($this->changes)(($this->sync)(), 'cycle')->sole();

        expect($change->status)->toBe(SyncChangeStatus::Applied)
            ->and([$change->old_value, $change->new_value])->toBe(['GEF-6', 'GEF-7'])
            ->and(ProjectText::cycle(($this->project)('9708')))->toBe('GEF-7 (from GEF’s project database)');
    });
});

describe('confirming together the new projects GEF filled in (G7)', function () {
    beforeEach(function () {
        ($this->sync)();
        // GEF's database gives no cycle for 10589, and staff chose other focal areas for 9708, so each is confirmed on its own.
        ($this->editExport)('2023,"GEF Trust Fund",No,No,"GEF - 7"', '2023,"GEF Trust Fund",No,No,""');
        ($this->sync)();
        app(ProjectFocalAreas::class)->setOnDraft($this->clerk, ($this->project)('9708'), ['Biodiversity']);
    });

    it('confirms each with the reason, and leaves the others', function () {
        $confirmed = app(ProjectDecisions::class)->confirmFilledFromGef($this->clerk, 'Checked against the master list of 25 October.');
        $entries = Activity::query()->where('event', AuditEvent::GefProjectConfirmed->value)->get();
        $inspire = ($this->project)('11636');

        expect($confirmed)->toBe(11)
            ->and(SyncChange::query()->where('resolution', ReviewResolution::Confirmed->value)->where('resolution_reason', 'Checked against the master list of 25 October.')->count())->toBe(11)
            ->and(SyncChange::query()->open()->orderBy('project_id')->pluck('project_id')->all())->toBe([($this->project)('9708')->id, ($this->project)('10589')->id])
            ->and($inspire->cycle_is_derived)->toBeFalse()
            ->and($inspire->cycle?->code)->toBe('GEF-8')
            ->and($inspire->gef_focal_areas)->toBe(['Biodiversity'])
            ->and($inspire->visibility->value)->toBe('draft')
            ->and($entries)->toHaveCount(11)
            ->and(AuditEntry::details($entries->firstWhere('subject_id', $inspire->id)))
            ->toContain('Cycle: GEF-8', 'Focal areas: Biodiversity', 'Derived cycle: GEF-8, from GEF’s project database', 'Confirmed: with the others GEF filled in');
    });

    it('leaves projects the user can’t reach', function () {
        $officer = User::factory()->withTwoFactor()->create();
        $officer->assignRole(Role::AgencyStaff->value);
        $officer->givePermissionTo('sync.resolve');
        ($this->project)('11636')->assignedUsers()->attach($officer);

        expect(app(ProjectDecisions::class)->confirmFilledFromGef($officer, 'Checked.'))->toBe(1)
            ->and(SyncChange::query()->where('resolution', ReviewResolution::Confirmed->value)->sole()->project_id)->toBe(($this->project)('11636')->id);
    });

    it('offers it on the review queue, with a reason', function () {
        Filament::setCurrentPanel('admin');

        Livewire::test(ListReviewItems::class)
            ->assertActionVisible('confirmFilledFromGef')
            ->assertActionHasLabel('confirmFilledFromGef', 'Confirm 11 filled in by GEF')
            ->mountAction('confirmFilledFromGef')
            ->assertMountedActionModalSee('11 new projects have the cycle and focal areas GEF’s project database gives.')
            ->setActionData(['reason' => ''])
            ->callMountedAction()
            ->assertHasFormErrors(['reason' => 'required'])
            ->setActionData(['reason' => 'Checked against the master list.'])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('11 projects confirmed. They wait for an approver to publish them.')
            ->assertActionHidden('confirmFilledFromGef');
    });
});

it('merges a project staff entered by hand that only GEF’s database lists, once every field is decided', function () {
    $manual = Project::factory()->create([
        'gef_project_id' => '11636',
        'source' => ProjectSource::Manual,
        'gef_title' => 'INSPIRE (OFP list)',
        'gef_focal_areas' => [],
        'gef_source_as_of' => '2026-01-01',
    ]);

    ($this->sync)();
    $items = SyncChange::query()->open()->where('project_id', $manual->id)->orderBy('id')->get();

    expect($items->pluck('field')->all())->toContain('gef_title', 'gef_scope', 'gef_countries', 'gef_project_type', 'gef_funding_source', 'gef_co_financing_usd', 'gef_focal_areas', 'cycle');

    // A later run asks nothing again while the items wait.
    ($this->touch)();
    expect(SyncChange::query()->where('sync_run_id', ($this->sync)()->id)->count())->toBe(0);

    foreach ($items as $item) {
        expect($manual->fresh()?->source)->toBe(ProjectSource::Manual);

        in_array($item->field, ['gef_title', 'gef_scope'], true)
            ? app(FieldDecisions::class)->keepOurs($this->clerk, $item, 'The OFP list.')
            : app(FieldDecisions::class)->acceptGef($this->clerk, $item, 'GEF is right.');
    }

    $project = ($this->project)('11636');

    expect($project->source)->toBe(ProjectSource::Iati)
        // The export's date: IATI's files don't list it.
        ->and($project->gef_source_as_of?->toDateString())->toBe('2026-10-25')
        ->and($project->gef_title)->toBe('INSPIRE (OFP list)')
        ->and($project->gef_scope)->toBeNull()
        ->and($project->gef_funding_source)->toBe(FundingSource::Gbff)
        ->and($project->overrides->pluck('field')->sort()->values()->all())->toBe(['gef_scope', 'gef_title']);

    ($this->touch)();

    expect(SyncChange::query()->where('sync_run_id', ($this->sync)()->id)->count())->toBe(0);
});

it('reports where GEF’s two sources differ on the status or grant, comparing GEF’s values, not staff’s', function () {
    ($this->sync)();
    // The row GEF's database gives now is the one compared.
    ($this->editExport)($this->lewaRow, str_replace('"725,000"', '"800,000"', $this->lewaRow));
    ($this->sync)();
    $project = ($this->project)('2123');
    $project->overrides()->create(['field' => 'gef_stage', 'value' => 'cancelled', 'gef_value' => 'completed', 'reason' => 'GEF cancelled it in 2012.', 'user_id' => $this->clerk->id]);
    $project->forceFill(['gef_stage' => ProjectStage::Cancelled])->save();

    $lines = array_map(
        fn (ReconciledProject $line): array => [$line->gefProjectId, $line->note],
        app(ReconciliationReport::class)->build()?->sourcesDiffer ?? [],
    );

    expect($lines)->toBe([
        ['18', 'The portal shows IATI’s grant: IATI says USD 725,000.00, GEF’s database USD 800,000.00.'],
        ['2123', 'The portal shows IATI’s status: IATI says Completed, GEF’s database Project approved.'],
        ['9708', 'The portal shows IATI’s status: IATI says Under implementation, GEF’s database Project approved.'],
        ['10589', 'The portal shows IATI’s status: IATI says Under implementation, GEF’s database Project approved.'],
        ['11153', 'The portal shows IATI’s status: IATI says Under implementation, GEF’s database Project approved.'],
    ]);
});

it('lets the database hold only GEF’s values in the columns from its export', function (string $column, string $value, string $constraint) {
    ($this->sync)();
    $lewa = ($this->project)('18');

    expect(fn () => DB::transaction(fn () => DB::table('projects')->where('id', $lewa->id)->update([$column => $value])))
        ->toThrow(QueryException::class, $constraint);
})->with([
    'a scope' => ['gef_scope', 'continental', 'projects_scope_valid'],
    'countries not a list' => ['gef_countries', '{"Kenya": true}', 'projects_countries_valid'],
    'a type' => ['gef_project_type', 'small_grant', 'projects_project_type_valid'],
    'a funding source' => ['gef_funding_source', 'adaptation_fund', 'projects_funding_source_valid'],
    'no focal areas' => ['gef_database_focal_areas', '[]', 'projects_database_focal_areas_valid'],
    'another focal area' => ['gef_database_focal_areas', '["Oceans"]', 'projects_database_focal_areas_valid'],
]);

it('refuses to roll back once projects come from GEF’s database only, and rolls back otherwise', function () {
    $migration = require database_path('migrations/2026_12_26_150000_add_gef_database_columns_to_projects_table.php');

    $migration->down();
    $migration->up();
    ($this->sync)();

    expect(fn () => $migration->down())->toThrow(RuntimeException::class, '5 projects come from GEF’s project database only. The sync before step 3d would take them for gone from GEF’s feed and stop every run. Nothing was changed.')
        ->and(Project::query()->whereNotNull('gef_scope')->count())->toBe(13);
});
