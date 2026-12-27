<?php

use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRunFile;
use App\Modules\ProjectPortfolio\GefSync\Reconciliation\ReconciledProject;
use App\Modules\ProjectPortfolio\GefSync\Reconciliation\ReconciliationReport;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\ProjectPortfolio\GefSync\FakeGefHosts;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class]);
    $this->travelTo('2026-10-25 09:00:00');
    Notification::fake();
    $this->hosts = FakeGefHosts::install();

    $this->sync = fn (): SyncRun => app(GefSync::class)->run(SyncTrigger::Console);
    $this->report = fn () => app(ReconciliationReport::class)->build();
    $this->lines = fn (array $projects): array => array_map(
        fn (ReconciledProject $project): array => [$project->gefProjectId, $project->source, $project->note],
        $projects,
    );

    $this->removeRow = function (string $gefProjectId): void {
        $this->hosts->export = (string) preg_replace('/^".*?",'.$gefProjectId.',.*\R/m', '', $this->hosts->export, -1, $count);
        expect($count)->toBe(1);
    };

    $this->manualProject = fn (string $gefProjectId, string $title): Project => Project::factory()->create([
        'gef_project_id' => $gefProjectId,
        'gef_title' => $title,
        'source' => ProjectSource::Manual,
        'cycle_id' => null,
    ]);
});

it("compares the portal's projects with GEF's feed, both ways", function () {
    // GEF project 10589 can't be read, so the sync skips it, and GEF's database doesn't list it.
    $status = '<activity-status code="2"></activity-status><activity-date type="1"  iso-date= "2023-04-13">';
    expect(substr_count($this->hosts->files['kenya'], $status))->toBe(1);
    $this->hosts->files['kenya'] = str_replace($status, str_replace('code="2"', 'code="9"', $status), $this->hosts->files['kenya']);
    ($this->removeRow)('10589');
    ($this->sync)();

    // A clerk has checked project 18; staff entered 99999 by hand; 9708 then leaves both of GEF's sources.
    SyncChange::query()
        ->where('kind', SyncChangeKind::NewProject->value)
        ->whereRelation('project', 'gef_project_id', '18')
        ->update(['status' => SyncChangeStatus::Applied->value]);
    ($this->manualProject)('99999', 'Community forest restoration');
    $this->hosts->files['kenya'] = (string) preg_replace(
        '#<iati-activity[^>]*>\s*<iati-identifier>XI-BRIDGE-6385676864-9708</iati-identifier>.*?</iati-activity>#s',
        '',
        $this->hosts->files['kenya'],
    );
    ($this->removeRow)('9708');
    expect(($this->sync)()->status)->toBe(SyncStatus::Succeeded);

    $report = ($this->report)();

    $why = "The sync skipped it, or it waits for GEF to approve its concept: the run's warnings say why.";

    expect($report)->not->toBeNull()
        // IATI's 7 and the database export's 13, which share 6.
        ->and($report->inFeed)->toBe(14)
        ->and($report->matched)->toBe(1)
        ->and(($this->lines)($report->notInFeed))->toBe([
            ['9708', 'iati', "Left GEF's feed on 2026-10-25."],
            ['99999', 'manual', "Entered by staff. Not in GEF's public feed."],
        ])
        ->and(array_map(fn (ReconciledProject $project): string => $project->gefProjectId, $report->awaitingClerk))
        ->toBe(['2123', '3371', '3514', '3808', '4549', '9071', '9674', '10201', '11153', '11636'])
        // 5762 and 12384 wait for GEF to approve their concept (G2).
        ->and(($this->lines)($report->notInPortal))->toBe([
            ['5762', null, $why],
            ['10589', null, $why],
            ['12384', null, $why],
        ])
        // GEF's database says less about a project's progress than IATI's files (G6).
        ->and(($this->lines)($report->sourcesDiffer))->toBe([
            ['2123', 'iati', 'The portal shows IATI’s status: IATI says Completed, GEF’s database Project approved.'],
            ['11153', 'iati', 'The portal shows IATI’s status: IATI says Under implementation, GEF’s database Project approved.'],
        ])
        ->and($report->summary())->toBe([
            "Reconciliation: 14 projects in GEF's feed, 1 of them in the portal and checked.",
            "In the portal but not in GEF's feed: 2.",
            "New in GEF's feed, waiting for a clerk to check them against the master list: 10.",
            "In GEF's feed but not in the portal, because the sync skipped them or GEF hasn't approved their concept: 3.",
            "Where GEF's IATI files and its project database differ on the status or grant, and the portal shows IATI's: 2.",
        ]);
});

it('has no report until a run has read all of GEF\'s files', function () {
    expect(($this->report)())->toBeNull();

    $this->artisan('gef:reconciliation')
        ->expectsOutputToContain("No successful run has read all of GEF's files yet.")
        ->assertFailed();
});

it('prints the report as tables, or as CSV that is safe to open in a spreadsheet', function () {
    ($this->sync)();
    ($this->manualProject)('99999', '=HYPERLINK("https://example.org","Open")');

    $this->artisan('gef:reconciliation')
        ->expectsOutputToContain("In the portal but not in GEF's feed")
        ->expectsOutputToContain('New in GEF\'s feed, waiting for a clerk')
        ->assertSuccessful();

    $this->artisan('gef:reconciliation', ['--csv' => true])
        ->expectsOutputToContain('Section,"GEF ID",Title,Source,Visibility,Note')
        ->expectsOutputToContain('not_in_feed,99999,"\'=HYPERLINK(""https://example.org"",""Open"")",manual,draft,"Entered by staff. Not in GEF\'s public feed."')
        ->assertSuccessful();
});

it('downloads the files again once, to record their project IDs, after the upgrade', function () {
    ($this->sync)();
    // Files read before the IDs were recorded.
    SyncRunFile::query()->update(['gef_project_ids' => null]);

    expect(($this->report)())->toBeNull()
        ->and(($this->sync)()->status)->toBe(SyncStatus::Succeeded)
        ->and(($this->report)()?->inFeed)->toBe(15)
        ->and(($this->sync)()->status)->toBe(SyncStatus::UpToDate);
});
