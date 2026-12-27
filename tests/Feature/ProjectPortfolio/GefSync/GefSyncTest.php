<?php

use App\Models\User;
use App\Modules\ProjectPortfolio\Enums\FundingSource;
use App\Modules\ProjectPortfolio\Enums\GefProjectType;
use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\GefSync\Database\GefDatabaseNormaliser;
use App\Modules\ProjectPortfolio\GefSync\Enums\FeedOrigin;
use App\Modules\ProjectPortfolio\GefSync\Enums\ReviewResolution;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Models\SourceSnapshot;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRunFile;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Models\ProjectLocation;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\ProjectPortfolio\GefSync\FakeGefHosts;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class]);

    // What GEF's host, IATI's copy and gef.org serve. Tests edit these between runs.
    $this->hosts = FakeGefHosts::install();
    $this->files = &$this->hosts->files;
    $this->hostsDown = &$this->hosts->down;

    $this->sync = fn (): SyncRun => app(GefSync::class)->run(SyncTrigger::Console);

    $this->edit = function (string $feed, string $search, string $replace): void {
        expect(substr_count($this->files[$feed], $search))->toBe(1);
        $this->files[$feed] = str_replace($search, $replace, $this->files[$feed]);
    };

    $this->remove = function (string $feed, string $gefProjectId): void {
        $pattern = '#<iati-activity[^>]*>\s*<iati-identifier>XI-BRIDGE-6385676864-'.$gefProjectId.'</iati-identifier>.*?</iati-activity>#s';
        $this->files[$feed] = (string) preg_replace($pattern, '', $this->files[$feed], 1, $count);
        expect($count)->toBe(1);
    };

    $this->removeRow = function (string $gefProjectId): void {
        $this->hosts->export = (string) preg_replace('/^".*?",'.$gefProjectId.',.*\R/m', '', $this->hosts->export, -1, $count);
        expect($count)->toBe(1);
    };

    // GEF's database lists two Kenyan projects whose concept GEF hasn't approved yet (G2).
    $this->waiting = [
        'database: GEF project 12384 waits: GEF’s database says “Concept Proposed”, and the portal adds a project once GEF approves its concept.',
        'database: GEF project 5762 waits: GEF’s database says “Received by GEF Secretariat”, and the portal adds a project once GEF approves its concept.',
    ];

    $this->lewaTitle = fn (string $title): string => "<title>\n       <narrative>{$title}</narrative>";
    $this->lewaStatus = '<activity-status code="3"></activity-status><activity-date type="1"  iso-date= "1999-07-19">';
});

it('creates a draft for each Kenyan project on the first run', function () {
    $this->freezeSecond();
    $run = ($this->sync)();

    expect($run->status)->toBe(SyncStatus::Succeeded)
        ->and($run->error)->toBeNull()
        ->and($run->activities)->toBe(8)
        // Two of the export's Kenyan projects wait for GEF to approve their concept (G2).
        ->and($run->activities_skipped)->toBe(2)
        ->and($run->warnings)->toBe($this->waiting)
        ->and($run->projects_created)->toBe(13)
        ->and($run->changes_pending)->toBe(13)
        ->and($run->changes_applied)->toBe(0)
        // IATI's projects in their files' order, then the ones only GEF's database lists (D21).
        // The regional file's projects in other countries are left out.
        ->and(Project::query()->orderBy('id')->pluck('gef_project_id')->all())
        ->toBe(['18', '9708', '10589', '11153', '2123', '3808', '9071', '3514', '11636', '10201', '9674', '4549', '3371'])
        ->and(Project::query()->published()->count())->toBe(0);

    $lewa = Project::query()->with(['cycle', 'gefDatabaseCycle', 'implementingAgencies'])->where('gef_project_id', '18')->sole();

    expect($lewa->source)->toBe(ProjectSource::Iati)
        ->and($lewa->visibility)->toBe(ProjectVisibility::Draft)
        ->and($lewa->iati_identifier)->toBe('XI-BRIDGE-6385676864-18')
        ->and($lewa->gef_title)->toBe('Lewa Wildlife Conservancy')
        ->and($lewa->gef_description)->toBeNull()
        ->and($lewa->gef_stage)->toBe(ProjectStage::Completed)
        ->and($lewa->gef_grant_usd)->toBe('725000.00')
        // GEF's database adds what IATI's files don't carry.
        ->and($lewa->gef_co_financing_usd)->toBe('3193000.00')
        ->and($lewa->gef_scope)->toBe(ProjectScope::National)
        ->and($lewa->gef_countries)->toBe(['Kenya'])
        ->and($lewa->gef_project_type)->toBe(GefProjectType::MediumSize)
        ->and($lewa->gef_funding_source)->toBe(FundingSource::GefTrustFund)
        ->and($lewa->gef_approval_date?->toDateString())->toBe('1999-07-19')
        ->and($lewa->gef_start_date?->toDateString())->toBe('2000-03-22')
        ->and($lewa->gef_end_date?->toDateString())->toBe('2003-10-01')
        ->and($lewa->gef_kenya_share_percent)->toBe('100.0000')
        ->and($lewa->gef_sectors)->toBe(['Biodiversity'])
        ->and($lewa->gef_focal_areas)->toBe(['Biodiversity'])
        ->and($lewa->gef_database_focal_areas)->toBe(['Biodiversity'])
        ->and($lewa->gef_executing_partners)->toBe(['Lewa Wildlife Conservancy'])
        ->and($lewa->gef_source_as_of?->toDateString())->toBe('2026-10-20')
        ->and($lewa->cycle?->code)->toBe('GEF-2')
        ->and($lewa->gefDatabaseCycle?->code)->toBe('GEF-2')
        // GEF's, until a clerk confirms it.
        ->and($lewa->cycle_is_derived)->toBeTrue()
        ->and($lewa->implementingAgencies->pluck('code')->all())->toBe(['WB'])
        // Matched by name, so GEF's reference is kept for later runs.
        ->and(Agency::query()->where('code', 'WB')->value('iati_org_ref'))->toBe('44000');

    $change = SyncChange::query()->where('project_id', $lewa->id)->sole();

    expect($change->kind)->toBe(SyncChangeKind::NewProject)
        ->and($change->status)->toBe(SyncChangeStatus::Pending)
        ->and($change->new_value)->toEqual(['title' => 'Lewa Wildlife Conservancy', 'feed' => 'kenya'])
        // IATI's activity and the export's row of each project.
        ->and(SourceSnapshot::query()->count())->toBe(21)
        ->and(SourceSnapshot::query()->where('project_id', $lewa->id)->orderBy('id')->pluck('feed')->all())->toBe(['kenya', 'database'])
        ->and($run->files()->orderBy('id')->get()->map(fn ($file): array => [
            $file->feed, $file->origin, $file->not_modified, $file->activities_total, $file->activities_kept, $file->generated_at?->toDateTimeString(),
        ])->all())->toBe([
            ['kenya', FeedOrigin::Gef, false, 4, 4, '2026-10-20 12:14:12'],
            ['regional', FeedOrigin::Gef, false, 6, 4, '2026-10-20 12:14:23'],
            // gef.org prepares the export as the run asks: 15 of its 23 projects are Kenyan.
            ['database', FeedOrigin::GefWebsite, false, 23, 15, now()->utc()->toDateTimeString()],
        ]);
});

it("reads the regional projects with Kenya's share", function () {
    ($this->sync)();

    $projects = Project::query()->with(['cycle', 'implementingAgencies', 'locations'])->get()->keyBy('gef_project_id');

    expect($projects['3808']->gef_grant_usd)->toBe('5517618.00')
        ->and($projects['2123']->gef_kenya_share_percent)->toBe('5.7370')
        ->and($projects['2123']->gef_title)->toBe('Conservation Management of Pollinators for Sustainable Agriculture through an Ecosystem Approach')
        ->and($projects['2123']->cycle?->code)->toBe('GEF-4')
        ->and($projects['9071']->gef_stage)->toBe(ProjectStage::ConceptApproved)
        ->and($projects['9071']->gef_grant_usd)->toBeNull()
        ->and($projects['9071']->implementingAgencies->pluck('code')->sort()->values()->all())
        ->toBe(['ADB', 'IUCN', 'UNDP', 'UNEP', 'WB', 'WWF-US'])
        ->and($projects['9708']->locations->sortBy('id')->map(fn (ProjectLocation $location): array => [
            $location->source, $location->name, $location->latitude, $location->longitude,
        ])->values()->all())->toBe([
            [ProjectSource::Iati, 'Vihiga', '0.535990', '34.792580'],
            [ProjectSource::Iati, 'Migori', '-0.573610', '34.642280'],
            [ProjectSource::Iati, 'Kakamega', '0.334000', '34.797000'],
        ]);
});

it("stops early when GEF's files haven't changed", function () {
    ($this->sync)();
    $second = ($this->sync)();

    expect($second->status)->toBe(SyncStatus::UpToDate)
        // gef.org can't say "not modified", so the run downloads the export and compares it.
        ->and($second->files()->orderBy('id')->pluck('not_modified')->all())->toBe([true, true, true])
        ->and(SyncChange::query()->count())->toBe(13)
        ->and(SourceSnapshot::query()->count())->toBe(21);

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('If-None-Match'));
});

it('applies an ordinary change from GEF and logs it', function () {
    ($this->sync)();
    ($this->edit)('kenya', ($this->lewaTitle)('Lewa Wildlife Conservancy'), ($this->lewaTitle)('Lewa Wildlife Conservancy Trust'));

    $run = ($this->sync)();
    $lewa = Project::query()->where('gef_project_id', '18')->sole();
    $change = SyncChange::query()->where('sync_run_id', $run->id)->sole();

    expect($run->status)->toBe(SyncStatus::Succeeded)
        ->and($run->changes_applied)->toBe(1)
        ->and($run->changes_pending)->toBe(0)
        ->and($lewa->gef_title)->toBe('Lewa Wildlife Conservancy Trust')
        ->and($change->kind)->toBe(SyncChangeKind::FieldChanged)
        ->and($change->status)->toBe(SyncChangeStatus::Applied)
        ->and($change->field)->toBe('gef_title')
        ->and($change->old_value)->toBe('Lewa Wildlife Conservancy')
        ->and($change->new_value)->toBe('Lewa Wildlife Conservancy Trust')
        // IATI's activity again; the export's row hasn't changed.
        ->and(SourceSnapshot::query()->where('project_id', $lewa->id)->orderBy('id')->pluck('feed')->all())->toBe(['kenya', 'database', 'kenya']);
});

it('holds grant and status changes for review, without queueing them again each night', function () {
    ($this->sync)();
    ($this->edit)('kenya', '>725000  </value>', '>800000  </value>');
    ($this->edit)('kenya', $this->lewaStatus, str_replace('code="3"', 'code="2"', $this->lewaStatus));

    $run = ($this->sync)();
    // A change in the other file makes the next run read everything again.
    ($this->edit)('regional', '<narrative>Conservation  Management', '<narrative>Conservation and Management');
    $again = ($this->sync)();

    $lewa = Project::query()->where('gef_project_id', '18')->sole();
    $waiting = SyncChange::query()->where('project_id', $lewa->id)->where('kind', SyncChangeKind::FieldChanged->value)->orderBy('field')->get();

    expect($run->changes_pending)->toBe(2)
        ->and($again->changes_pending)->toBe(0)
        ->and($lewa->gef_grant_usd)->toBe('725000.00')
        ->and($lewa->gef_stage)->toBe(ProjectStage::Completed)
        ->and($waiting->map(fn (SyncChange $change): array => [$change->field, $change->status, $change->old_value, $change->new_value])->all())->toBe([
            ['gef_grant_usd', SyncChangeStatus::Pending, '725000.00', '800000.00'],
            ['gef_stage', SyncChangeStatus::Pending, 'completed', 'under_implementation'],
        ]);
});

it('applies a grant change within the threshold set in config', function () {
    config(['gef_sync.review_grant_change_percent' => 5]);
    app()->forgetInstance(GefSyncSettings::class);
    ($this->sync)();
    ($this->edit)('kenya', '>725000  </value>', '>750000  </value>');

    $run = ($this->sync)();

    expect($run->changes_applied)->toBe(1)
        ->and(Project::query()->where('gef_project_id', '18')->value('gef_grant_usd'))->toBe('750000.00');
});

it('compares a corrected field with the GEF value kept with the correction, and records a conflict when GEF changes it', function () {
    ($this->sync)();
    $lewa = Project::query()->where('gef_project_id', '18')->sole();
    // The project shows the correction; GEF's value is kept with it.
    $lewa->forceFill(['gef_title' => 'Lewa Wildlife Conservancy (Laikipia)'])->save();
    $lewa->overrides()->create([
        'field' => 'gef_title',
        'value' => 'Lewa Wildlife Conservancy (Laikipia)',
        'gef_value' => 'Lewa Wildlife Conservancy',
        'reason' => 'The OFP list names the county.',
        'user_id' => User::factory()->create()->id,
    ]);
    // A change elsewhere makes the next run read everything again.
    ($this->edit)('regional', '<narrative>Conservation  Management', '<narrative>Conservation and Management');

    $quiet = ($this->sync)();

    expect(SyncChange::query()->where('sync_run_id', $quiet->id)->where('project_id', $lewa->id)->exists())->toBeFalse();

    ($this->edit)('kenya', ($this->lewaTitle)('Lewa Wildlife Conservancy'), ($this->lewaTitle)('Lewa Conservancy'));

    $run = ($this->sync)();
    $change = SyncChange::query()->where('sync_run_id', $run->id)->sole();

    expect($run->conflicts)->toBe(1)
        ->and($change->status)->toBe(SyncChangeStatus::Conflict)
        ->and($change->old_value)->toBe('Lewa Wildlife Conservancy')
        ->and($change->new_value)->toBe('Lewa Conservancy')
        ->and($lewa->fresh()?->gef_title)->toBe('Lewa Wildlife Conservancy (Laikipia)');
});

it("flags a project that leaves GEF's feed, keeps it, and clears the flag when it returns", function () {
    ($this->sync)();
    $original = $this->files['kenya'];
    $export = $this->hosts->export;
    ($this->remove)('kenya', '9708');
    // Still Kenya's while either of GEF's sources lists it (G1).
    expect(($this->sync)()->changes_pending)->toBe(0)
        ->and(Project::query()->whereNotNull('gef_left_feed_at')->count())->toBe(0);
    ($this->removeRow)('9708');

    $left = ($this->sync)();
    $mercury = Project::query()->where('gef_project_id', '9708')->sole();

    $flag = SyncChange::query()->where('sync_run_id', $left->id)->sole();

    expect($left->status)->toBe(SyncStatus::Succeeded)
        ->and($left->changes_pending)->toBe(1)
        ->and($mercury->gef_left_feed_at)->not->toBeNull()
        // A clerk acknowledges it in the review queue (DC2).
        ->and($flag->kind)->toBe(SyncChangeKind::LeftFeed)
        ->and($flag->status)->toBe(SyncChangeStatus::Pending);

    $this->files['kenya'] = $original;
    $this->hosts->export = $export;
    $returned = ($this->sync)();

    expect($mercury->fresh()?->gef_left_feed_at)->toBeNull()
        ->and(SyncChange::query()->where('sync_run_id', $returned->id)->sole()->kind)->toBe(SyncChangeKind::ReturnedToFeed)
        // Nothing is left to acknowledge.
        ->and($flag->fresh()?->status)->toBe(SyncChangeStatus::Resolved)
        ->and($flag->fresh()?->resolution)->toBe(ReviewResolution::Superseded)
        ->and($flag->fresh()?->resolved_by)->toBeNull()
        ->and($flag->fresh()?->resolution_reason)->toBe("Back in GEF's feed in run #{$returned->id}.");
});

it('changes nothing when many projects would leave at once', function () {
    ($this->sync)();
    config(['gef_sync.max_projects_leaving_per_run' => 1]);
    app()->forgetInstance(GefSyncSettings::class);
    ($this->remove)('kenya', '9708');
    ($this->remove)('kenya', '10589');
    ($this->removeRow)('9708');
    ($this->removeRow)('10589');
    ($this->edit)('kenya', ($this->lewaTitle)('Lewa Wildlife Conservancy'), ($this->lewaTitle)('Lewa Wildlife Conservancy Trust'));

    $run = ($this->sync)();

    expect($run->status)->toBe(SyncStatus::Failed)
        ->and($run->error)->toStartWith('2 projects would be marked as gone from GEF\'s feed at once')
        ->and($run->changes_applied)->toBe(0)
        ->and(SyncChange::query()->where('sync_run_id', $run->id)->count())->toBe(0)
        ->and(Project::query()->whereNotNull('gef_left_feed_at')->count())->toBe(0)
        ->and(Project::query()->where('gef_project_id', '18')->value('gef_title'))->toBe('Lewa Wildlife Conservancy');
});

it('skips an activity it cannot read, says why, and still counts it as in the feed', function () {
    ($this->sync)();
    ($this->edit)('kenya', $this->lewaStatus, str_replace('code="3"', 'code="6"', $this->lewaStatus));

    $run = ($this->sync)();

    expect($run->status)->toBe(SyncStatus::Succeeded)
        ->and($run->activities)->toBe(7)
        ->and($run->activities_skipped)->toBe(3)
        ->and($run->warnings)->toBe(['kenya: Activity XI-BRIDGE-6385676864-18 was skipped: its status code "6" has no matching GEF stage.', ...$this->waiting])
        ->and(Project::query()->where('gef_project_id', '18')->value('gef_left_feed_at'))->toBeNull()
        // GEF's database lists it too, but IATI's values stand while its activity is skipped (G6).
        ->and($run->changes_applied + $run->changes_pending)->toBe(0)
        ->and(Project::query()->where('gef_project_id', '18')->sole()->gef_source_as_of?->toDateString())->toBe('2026-10-20');
});

it('refuses a file with a DOCTYPE and changes nothing', function () {
    $this->files['kenya'] = '<?xml version="1.0"?><!DOCTYPE iati-activities [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'
        .'<iati-activities version="2.03"><iati-activity><iati-identifier>&xxe;</iati-identifier></iati-activity></iati-activities>';

    $run = ($this->sync)();

    expect($run->status)->toBe(SyncStatus::Failed)
        ->and($run->error)->toBe('The kenya file was refused. The file declares a DOCTYPE, which IATI files never do, so it was refused.')
        ->and(Project::query()->count())->toBe(0);
});

it("uses IATI's copy when GEF's host is down", function () {
    $this->hostsDown = ['d2mxkr7359ifh6.cloudfront.net'];

    $run = ($this->sync)();

    expect($run->status)->toBe(SyncStatus::Succeeded)
        ->and($run->projects_created)->toBe(13)
        ->and($run->files()->orderBy('id')->pluck('origin')->all())->toBe([FeedOrigin::IatiCopy, FeedOrigin::IatiCopy, FeedOrigin::GefWebsite]);
});

it('fails clearly when neither GEF nor IATI has the files', function () {
    $this->hostsDown = ['d2mxkr7359ifh6.cloudfront.net', 'bulk-data.iatistandard.org'];

    $run = ($this->sync)();

    expect($run->status)->toBe(SyncStatus::Failed)
        ->and($run->error)->toBe("The kenya file could not be downloaded. GEF's host answered with HTTP 503. IATI's cached copy answered with HTTP 503.")
        ->and($run->finished_at)->not->toBeNull();
});

it('fails, changing nothing, when gef.org can’t give its export', function () {
    $this->hostsDown = [FakeGefHosts::GEF_WEBSITE_HOST];

    $run = ($this->sync)();

    expect($run->status)->toBe(SyncStatus::Failed)
        ->and($run->error)->toBe('GEF’s project database export could not be fetched from gef.org. gef.org answered with HTTP 503. If this keeps happening, download it from gef.org’s project database in a browser (Download CSV) and upload it on the GEF sync screen.')
        ->and($run->files()->count())->toBe(0)
        ->and(Project::query()->count())->toBe(0);
});

it('refuses an export with no project in Kenya and changes nothing', function () {
    $this->hosts->export = (string) preg_replace('/^.*\bKenya\b.*\R/m', '', $this->hosts->export);

    $run = ($this->sync)();

    expect($run->status)->toBe(SyncStatus::Failed)
        ->and($run->error)->toBe('GEF’s project database export was refused. It lists no projects in the configured country, so it is probably broken.')
        ->and(Project::query()->count())->toBe(0);
});

it('lists the export’s skipped rows with the IATI files’', function () {
    $lewa = '"Lewa Wildlife Conservancy",18,Kenya,Biodiversity,"Medium-size Project"';
    expect(substr_count($this->hosts->export, $lewa))->toBe(1);
    $this->hosts->export = str_replace($lewa, str_replace('Medium-size Project', 'Small Grant', $lewa), $this->hosts->export);

    $run = ($this->sync)();

    expect($run->status)->toBe(SyncStatus::Succeeded)
        ->and($run->activities_skipped)->toBe(3)
        ->and($run->warnings)->toBe(['database: GEF project 18 (row 24) was skipped: its type "Small Grant" is not one the portal knows.', ...$this->waiting])
        // IATI's files still list it.
        ->and(Project::query()->where('gef_project_id', '18')->value('gef_project_type'))->toBeNull()
        ->and($run->files()->where('feed', 'database')->value('activities_kept'))->toBe(14);
});

it('reads every file again when only the export changed', function () {
    ($this->sync)();
    $this->hosts->export = str_replace('"Lewa Wildlife Conservancy"', '"Lewa Wildlife Conservancy Trust"', $this->hosts->export);

    $second = ($this->sync)();

    expect($second->status)->toBe(SyncStatus::Succeeded)
        ->and($second->files()->orderBy('id')->pluck('not_modified')->all())->toBe([false, false, false])
        // IATI's files win for the title (G6), so nothing changes, and the export's new row is kept.
        ->and($second->changes_applied)->toBe(0)
        ->and(SyncChange::query()->count())->toBe(13)
        ->and(SourceSnapshot::query()->where('feed', 'database')->count())->toBe(14);
});

it('reads the export again when the portal reads exports differently', function () {
    ($this->sync)();
    SyncRunFile::query()->where('feed', 'database')->update(['reader_version' => GefDatabaseNormaliser::READER_VERSION - 1]);

    expect(($this->sync)()->status)->toBe(SyncStatus::Succeeded);
});

it('queues an implementing agency the portal does not know, once', function () {
    ($this->edit)('kenya', 'ref="44000"', 'ref="XM-EXAMPLE-1"');
    ($this->edit)('kenya', '<narrative>World Bank </narrative>', '<narrative>Example Agency</narrative>');

    $run = ($this->sync)();
    $lewa = Project::query()->with('implementingAgencies')->where('gef_project_id', '18')->sole();
    $change = SyncChange::query()->where('project_id', $lewa->id)->where('kind', SyncChangeKind::UnknownAgency->value)->sole();

    expect($run->changes_pending)->toBe(14)
        ->and($lewa->implementingAgencies)->toBeEmpty()
        ->and($change->status)->toBe(SyncChangeStatus::Pending)
        ->and($change->new_value)->toEqual(['ref' => 'XM-EXAMPLE-1', 'name' => 'Example Agency']);

    ($this->edit)('regional', '<narrative>Conservation  Management', '<narrative>Conservation and Management');

    expect(($this->sync)()->changes_pending)->toBe(0);
});

it('keeps a cycle staff confirmed, and derives one from dates where GEF’s database gives none', function () {
    $mercuryRow = '"GEF Trust Fund",No,No,"GEF - 6"';
    expect(substr_count($this->hosts->export, "4,200,000\",\"17,819,711\",\"Project Approved\",2018,{$mercuryRow}"))->toBe(1);
    $this->hosts->export = str_replace("2018,{$mercuryRow}", '2018,"GEF Trust Fund",No,No,""', $this->hosts->export);
    ($this->sync)();
    $lewa = Project::query()->where('gef_project_id', '18')->sole();
    $lewa->forceFill(['cycle_id' => Cycle::query()->where('code', 'GEF-3')->value('id'), 'cycle_is_derived' => false])->save();
    ($this->edit)('kenya', 'iso-date= "1999-07-19"', 'iso-date= "2019-07-19"');
    ($this->edit)('kenya', 'iso-date= "2018-06-11"', 'iso-date= "2019-07-19"');

    $run = ($this->sync)();
    $mercury = Project::query()->with('cycle')->where('gef_project_id', '9708')->sole();

    expect($lewa->fresh()?->cycle?->code)->toBe('GEF-3')
        ->and($lewa->fresh()?->gef_approval_date?->toDateString())->toBe('2019-07-19')
        ->and($mercury->cycle?->code)->toBe('GEF-7')
        ->and($mercury->cycle_is_derived)->toBeTrue()
        ->and(SyncChange::query()->where('sync_run_id', $run->id)->where('field', 'cycle')->count())->toBe(1);
});

it('leaves a project staff entered by hand for a clerk to merge', function () {
    $manual = Project::factory()->create([
        'gef_project_id' => '18',
        'source' => ProjectSource::Manual,
        'gef_title' => 'Lewa Conservancy (OFP list)',
        'gef_source_as_of' => '2026-01-01',
    ]);

    $run = ($this->sync)();
    $changes = SyncChange::query()->where('project_id', $manual->id)->get();

    expect($run->projects_created)->toBe(12)
        ->and($manual->fresh()?->gef_title)->toBe('Lewa Conservancy (OFP list)')
        ->and($manual->fresh()?->gef_source_as_of?->toDateString())->toBe('2026-01-01')
        ->and($changes)->not->toBeEmpty()
        ->and($changes->every(fn (SyncChange $change): bool => $change->status === SyncChangeStatus::Pending))->toBeTrue()
        ->and($changes->pluck('field')->all())->toContain('gef_title', 'iati_identifier');
});

it('runs from the command line and records why', function () {
    $this->artisan('gef:sync', ['--reason' => 'First load for the demo'])
        ->expectsOutputToContain('Done.')
        ->assertSuccessful();

    expect(SyncRun::query()->sole())
        ->reason->toBe('First load for the demo')
        ->trigger->toBe(SyncTrigger::Console);

    $this->artisan('gef:sync')->expectsOutputToContain('Already up to date')->assertSuccessful();
});

it('exits with a failure when the run fails', function () {
    $this->files['kenya'] = '<html>Maintenance</html>';

    $this->artisan('gef:sync')
        ->expectsOutputToContain('The kenya file was refused.')
        ->assertFailed();
});

it('refuses an overlong reason before running', function () {
    $this->artisan('gef:sync', ['--reason' => str_repeat('x', 501)])->assertExitCode(2);

    expect(SyncRun::query()->count())->toBe(0);
});

it('refuses to roll back once a run has recorded an export from gef.org, and rolls back otherwise', function () {
    $migration = require database_path('migrations/2026_12_26_140000_add_gef_website_origin_to_sync_run_files_table.php');

    $migration->down();
    $migration->up();
    ($this->sync)();

    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Runs have recorded GEF’s project database export from gef.org, and rolling back would refuse those records. Nothing was changed.')
        ->and(SyncRun::query()->where('status', SyncStatus::Succeeded)->count())->toBe(1);
});
