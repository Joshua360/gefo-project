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
use App\Modules\ProjectPortfolio\Models\GefDisbursement;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\ProjectPortfolio\GefSync\FakeGefHosts;

/*
| GEF's payments (step 7a): the sync keeps each project's list the same as
| GEF's files, logs a change as applied, and never sends it for review. Files
| an older normaliser read are downloaded and read again once, so projects
| loaded before this step get their payments at the next run.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class]);
    $this->hosts = FakeGefHosts::install();
});

function paymentsSync(): SyncRun
{
    return app(GefSync::class)->run(SyncTrigger::Console);
}

/** @return list<array{0: string, 1: string}> */
function paymentsOf(string $gefProjectId): array
{
    return Project::query()->where('gef_project_id', $gefProjectId)->sole()
        ->gefDisbursements()->get()
        ->map(fn (GefDisbursement $payment): array => [$payment->disbursed_on, $payment->amount_usd])
        ->all();
}

it("stores each project's payments as GEF lists them", function () {
    expect(paymentsSync()->status)->toBe(SyncStatus::Succeeded)
        ->and(paymentsOf('9708'))->toBe([
            ['2021-09-14', '368307.00'],
            ['2022-09-11', '582409.00'],
            ['2023-09-12', '735366.00'],
            ['2024-08-31', '186118.00'],
            ['2025-09-05', '705391.00'],
        ])
        ->and(paymentsOf('3808'))->toBe([
            ['2018-09-15', '4995000.00'],
            ['2020-09-03', '-2339893.00'],
            ['2025-07-11', '2865118.00'],
        ])
        ->and(paymentsOf('18'))->toBe([])
        // A new project's payments come with it: no separate change is logged.
        ->and(SyncChange::query()->where('field', 'gef_disbursements')->count())->toBe(0);
});

it('replaces the list when GEF changes it, logging the change as applied', function () {
    paymentsSync();
    $this->hosts->files['kenya'] = str_replace('>705391  </value>', '>805391  </value>', $this->hosts->files['kenya']);

    $run = paymentsSync();
    $change = SyncChange::query()->where('field', 'gef_disbursements')->sole();

    expect(paymentsOf('9708')[4])->toBe(['2025-09-05', '805391.00'])
        ->and($change->kind)->toBe(SyncChangeKind::FieldChanged)
        ->and($change->status)->toBe(SyncChangeStatus::Applied)
        ->and($change->project->gef_project_id)->toBe('9708')
        ->and(SyncedFieldText::label($change->field))->toBe('GEF’s disbursements')
        ->and(SyncedFieldText::value($change->field, $change->old_value))->toBe('5 payments, USD 2,577,591.00 in all')
        ->and(SyncedFieldText::value($change->field, $change->new_value))->toBe('5 payments, USD 2,677,591.00 in all')
        ->and($run->changes_applied)->toBe(1)
        ->and($run->changes_pending)->toBe(0)
        ->and(SyncChange::query()->open()->where('field', 'gef_disbursements')->exists())->toBeFalse();
});

it('changes nothing when GEF lists the same payments again', function () {
    paymentsSync();
    $before = GefDisbursement::query()->orderBy('id')->pluck('id')->all();
    // Another field changes, so the files are read again in full.
    $this->hosts->files['kenya'] = str_replace('>725000  </value>', '>725001  </value>', $this->hosts->files['kenya']);

    paymentsSync();

    expect(GefDisbursement::query()->orderBy('id')->pluck('id')->all())->toBe($before)
        ->and(SyncChange::query()->where('field', 'gef_disbursements')->exists())->toBeFalse();
});

it('downloads and reads files an older normaliser read, once, so projects get their payments', function () {
    paymentsSync();
    // As the database stood before step 7a: files read without a version, and no payments.
    SyncRunFile::query()->update(['reader_version' => null]);
    GefDisbursement::query()->delete();

    $upgrade = paymentsSync();
    $next = paymentsSync();

    expect($upgrade->status)->toBe(SyncStatus::Succeeded)
        ->and(paymentsOf('9708'))->toHaveCount(5)
        ->and(paymentsOf('3808'))->toHaveCount(3)
        ->and(SyncChange::query()->where('sync_run_id', $upgrade->id)->where('field', 'gef_disbursements')->count())->toBe(4)
        ->and(SyncRunFile::query()->where('sync_run_id', $upgrade->id)->orderBy('id')->pluck('reader_version')->all())
        ->toBe([GefActivityNormaliser::READER_VERSION, GefActivityNormaliser::READER_VERSION, GefDatabaseNormaliser::READER_VERSION])
        ->and($next->status)->toBe(SyncStatus::UpToDate);
});
