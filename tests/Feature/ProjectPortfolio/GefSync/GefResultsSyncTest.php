<?php

use App\Modules\ProjectPortfolio\GefSync\Database\GefDatabaseNormaliser;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRunFile;
use App\Modules\ProjectPortfolio\GefSync\Parsing\GefActivityNormaliser;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFieldText;
use App\Modules\ProjectPortfolio\Models\GefResult;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\ProjectPortfolio\GefSync\FakeGefHosts;

/*
| GEF's results (step 7b): the sync keeps each project's list the same as
| GEF's files, logs a change as applied, and never sends it for review. A
| value GEF leaves out stays unknown. Files an older normaliser read are
| downloaded and read again once, so projects get their results.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class]);
    $this->hosts = FakeGefHosts::install();
});

function resultsSync(): SyncRun
{
    return app(GefSync::class)->run(SyncTrigger::Console);
}

/** @return list<list<string|null>> */
function resultsOf(string $gefProjectId): array
{
    return Project::query()->where('gef_project_id', $gefProjectId)->sole()
        ->gefResults()->get()
        ->map(fn (GefResult $result): array => $result->values())
        ->all();
}

it("stores each project's results as GEF lists them", function () {
    expect(resultsSync()->status)->toBe(SyncStatus::Succeeded)
        ->and(resultsOf('10589'))->toBe([
            ['Area of land and ecosystems under restoration', 'Hectares', '2023-07-01', '2027-12-31', '1600.0000', '0.0000'],
            ['Area of landscapes under improved practices (excluding protected areas)', 'Hectares', '2023-07-01', '2027-12-31', '37086.0000', '0.0000'],
            ['Greenhouse gas emission mitigated in the AFOLU sector', 'Metric Tons of CO₂e', '2023-07-01', '2027-12-31', '1413610.0000', '0.0000'],
            ['People benefiting from GEF-financed investments', 'Number', '2023-07-01', '2027-12-31', '3200.0000', '0.0000'],
        ])
        ->and(resultsOf('9708'))->toBe([])
        // A new project's results come with it: no separate change is logged.
        ->and(SyncChange::query()->where('field', 'gef_results')->count())->toBe(0);
});

it('replaces the list when GEF changes it, logging the change as applied', function () {
    resultsSync();
    $this->hosts->files['kenya'] = str_replace('<actual value="0"/>
</period>
</indicator>
</result></iati-activity>', '<actual value="1250"/>
</period>
</indicator>
</result></iati-activity>', $this->hosts->files['kenya']);

    $run = resultsSync();
    $change = SyncChange::query()->where('field', 'gef_results')->sole();

    expect(resultsOf('10589')[3][5])->toBe('1250.0000')
        ->and($change->kind)->toBe(SyncChangeKind::FieldChanged)
        ->and($change->status)->toBe(SyncChangeStatus::Applied)
        ->and($change->project->gef_project_id)->toBe('10589')
        ->and(SyncedFieldText::label($change->field))->toBe('GEF’s results')
        ->and(SyncedFieldText::value($change->field, $change->new_value))->toBe(
            'Area of land and ecosystems under restoration: target 1,600 Hectares, actual 0; '
            .'Area of landscapes under improved practices (excluding protected areas): target 37,086 Hectares, actual 0; '
            .'Greenhouse gas emission mitigated in the AFOLU sector: target 1,413,610 Metric Tons of CO₂e, actual 0; '
            .'People benefiting from GEF-financed investments: target 3,200 Number, actual 1,250')
        ->and($run->changes_applied)->toBe(1)
        ->and($run->changes_pending)->toBe(0)
        ->and(SyncChange::query()->open()->where('field', 'gef_results')->exists())->toBeFalse();
});

it('changes nothing when GEF lists the same results again', function () {
    resultsSync();
    $before = GefResult::query()->orderBy('id')->pluck('id')->all();
    // Another field changes, so the files are read again in full.
    $this->hosts->files['kenya'] = str_replace('>725000  </value>', '>725001  </value>', $this->hosts->files['kenya']);

    resultsSync();

    expect(GefResult::query()->orderBy('id')->pluck('id')->all())->toBe($before)
        ->and(SyncChange::query()->where('field', 'gef_results')->exists())->toBeFalse();
});

it('downloads and reads files an older normaliser read, once, so projects get their results', function () {
    resultsSync();
    // As the database stood before step 7b: files read by version 2, and no results.
    SyncRunFile::query()->update(['reader_version' => 2]);
    GefResult::query()->delete();

    $upgrade = resultsSync();
    $next = resultsSync();

    expect($upgrade->status)->toBe(SyncStatus::Succeeded)
        ->and(resultsOf('10589'))->toHaveCount(4)
        ->and(SyncChange::query()->where('sync_run_id', $upgrade->id)->where('field', 'gef_results')->count())->toBe(1)
        ->and(SyncedFieldText::value('gef_results', SyncChange::query()->where('field', 'gef_results')->sole()->old_value))->toBe('empty')
        ->and(SyncRunFile::query()->where('sync_run_id', $upgrade->id)->orderBy('id')->pluck('reader_version')->all())
        ->toBe([GefActivityNormaliser::READER_VERSION, GefActivityNormaliser::READER_VERSION, GefDatabaseNormaliser::READER_VERSION])
        ->and($next->status)->toBe(SyncStatus::UpToDate);
});
