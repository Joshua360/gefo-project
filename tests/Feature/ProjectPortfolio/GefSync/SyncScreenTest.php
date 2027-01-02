<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEntry;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\Pages\ListSyncRuns;
use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\SyncRunResource;
use App\Modules\ProjectPortfolio\Filament\Resources\SyncRuns\SyncRunText;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Running\RunGefSync;
use App\Modules\ProjectPortfolio\GefSync\Running\SyncRequests;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\ProjectPortfolio\GefSync\FakeGefHosts;

/*
| The GEF sync screen (step 6, DC1, AP6, SA3): clerks, approvers and the super
| admin see every run and fetch from GEF; only approvers and the super admin
| upload GEF's files; a failed fetch is retried as a new run; every request is
| in the audit log.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    Filament::setCurrentPanel('admin');
    // 09:00 UTC is 12:00 in Nairobi, five days after GEF generated the fixture files.
    $this->travelTo('2026-10-25 09:00:00');
    Notification::fake();
    $this->hosts = FakeGefHosts::install();

    $this->clerk = syncStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->actingAs($this->clerk);
});

function syncStaff(Role $role, string $name = 'Staff member'): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

function syncScreen(): Testable
{
    return Livewire::test(ListSyncRuns::class);
}

/** @param  array<string, mixed>  $attributes */
function pastSyncRun(array $attributes): SyncRun
{
    $run = new SyncRun;
    $run->forceFill(['trigger' => SyncTrigger::Schedule, 'status' => SyncStatus::Queued, ...$attributes])->save();

    return $run;
}

function lastSyncAuditEntry(string $event): Activity
{
    return Activity::query()->where('event', $event)->latest('id')->firstOrFail();
}

it('opens for clerks, OFP approvers and the super admin, and nobody else', function (Role $role, int $status) {
    $this->actingAs(syncStaff($role))->get('/admin/gef-sync')->assertStatus($status);
})->with([
    'data clerk' => [Role::DataClerk, 200],
    'OFP approver' => [Role::OfpApprover, 200],
    'super admin' => [Role::SuperAdmin, 200],
    'agency staff' => [Role::AgencyStaff, 403],
    'content editor' => [Role::ContentEditor, 403],
]);

it('lists each run with who started it and why, the date of GEF’s files, and what it found', function () {
    $loaded = app(SyncRequests::class)->fetchNow($this->clerk, 'First load');

    $this->travel(16)->minutes();
    $this->hosts->allDown();
    $failed = app(SyncRequests::class)->fetchNow($this->clerk);

    $this->travel(16)->minutes();
    $this->hosts->down = [];
    $unchanged = app(SyncRequests::class)->fetchNow($this->clerk);

    expect([$loaded->status, $failed->status, $unchanged->status])->toBe([SyncStatus::Succeeded, SyncStatus::Failed, SyncStatus::UpToDate]);

    $generatedFiles = SyncRunText::gefFiles(
        $loaded->load('files'),
        SyncRunResource::displayTimezone(),
    );

    // The IATI feeds were generated on 20 October; the database export on 25 October.
    // File retrieval order is not guaranteed, so allow either display order.
    expect($generatedFiles)->toBeIn([
        'Generated 20 Oct 2026 and 25 Oct 2026',
        'Generated 25 Oct 2026 and 20 Oct 2026',
    ]);

    syncScreen()
        ->assertCanSeeTableRecords([$unchanged, $failed, $loaded], inOrder: true)
        ->assertSee('Wanjiru Clerk')
        ->assertSee('Fetch latest from GEF')
        ->assertSee('First load')
        ->assertTableColumnStateSet('gefFiles', $generatedFiles, record: $loaded)
        ->assertSee('13 new · 0 applied · 13 to review · 0 conflicts · 2 skipped')
        ->assertSee('Failed')
        ->assertSee('The kenya file could not be downloaded')
        ->assertSee('Already up to date')
        ->assertSee('Unchanged')
        ->assertSee('The portal has GEF’s data from the kenya file generated 20 Oct 2026, the regional file generated 20 Oct 2026 and the project database export generated '.$loaded->finished_at?->setTimezone('Africa/Nairobi')->format('j M Y').'.');
});

it('shows a run’s files, counts and error in its details', function () {
    $loaded = app(SyncRequests::class)->fetchNow($this->clerk, 'First load');
    $this->travel(16)->minutes();
    $this->hosts->allDown();
    $failed = app(SyncRequests::class)->fetchNow($this->clerk);

    syncScreen()
        ->mountAction(TestAction::make('view')->table($loaded))
        ->assertMountedActionModalSee([
            'Kenya file',
            "From GEF's host, generated by GEF on 20 Oct 2026, 15:14",
            'New projects (drafts)',
            (string) $loaded->files()->where('feed', 'kenya')->value('sha256'),
            'Project database export',
            'From gef.org, generated by GEF on '.$loaded->files()->where('feed', 'database')->sole()->generated_at?->setTimezone('Africa/Nairobi')->format('j M Y, H:i').', 15 of 23 projects are in Kenya.',
        ]);

    syncScreen()
        ->mountAction(TestAction::make('view')->table($failed))
        ->assertMountedActionModalSee(['Why it failed', (string) $failed->error]);
});

it('fetches from GEF when a clerk asks, and logs who asked and why', function () {
    Queue::fake();

    $screen = syncScreen()
        ->callAction('fetch', data: ['reason' => 'GEF announced a new project'])
        ->assertHasNoActionErrors();

    $run = SyncRun::query()->sole();
    $screen->assertNotified("Fetch queued as run #{$run->id}.");
    expect($run->status)->toBe(SyncStatus::Queued)
        ->and($run->trigger)->toBe(SyncTrigger::Manual)
        ->and($run->started_by)->toBe($this->clerk->id)
        ->and($run->reason)->toBe('GEF announced a new project');
    Queue::assertPushed(RunGefSync::class, fn (RunGefSync $job): bool => $job->syncRunId === $run->id);

    $entry = lastSyncAuditEntry('gef_fetch_requested');
    expect($entry->causer?->is($this->clerk))->toBeTrue()
        ->and($entry->subject?->is($run))->toBeTrue()
        ->and(AuditEntry::what($entry))->toBe('Asked for the latest data from GEF')
        ->and(AuditEntry::about($entry))->toBe("GEF sync run #{$run->id}")
        ->and(AuditEntry::details($entry))->toBe('Reason: GEF announced a new project');
});

it('turns the fetch button off while a run waits or goes, and until the cooldown ends', function () {
    $run = pastSyncRun(['trigger' => SyncTrigger::Schedule, 'status' => SyncStatus::Queued]);
    syncScreen()->assertActionDisabled('fetch')->assertActionHasLabel('fetch', 'Queued at 12:00');

    $this->travel(2)->minutes();
    $run->forceFill(['status' => SyncStatus::Running, 'started_at' => now()])->save();
    syncScreen()->assertActionDisabled('fetch')->assertActionHasLabel('fetch', 'Running since 12:02');

    $run->forceFill(['status' => SyncStatus::Succeeded, 'finished_at' => now()])->save();
    syncScreen()->assertActionDisabled('fetch')->assertActionHasLabel('fetch', 'Next fetch at 12:15');

    $this->travel(13)->minutes();
    syncScreen()->assertActionEnabled('fetch')->assertActionHasLabel('fetch', 'Fetch latest from GEF');
});

it('doesn’t let a run whose worker is gone hold the button off', function () {
    pastSyncRun(['status' => SyncStatus::Queued, 'created_at' => now()->subMinutes(61)]);
    // Past the job's 30-minute timeout.
    pastSyncRun(['status' => SyncStatus::Running, 'created_at' => now()->subMinutes(31), 'started_at' => now()->subMinutes(31)]);

    syncScreen()->assertActionEnabled('fetch')->assertActionHasLabel('fetch', 'Fetch latest from GEF');
});

it('retries a failed fetch as a new run, leaving the failed one as it was, and logs it', function () {
    Queue::fake();
    $failed = pastSyncRun(['status' => SyncStatus::Failed, 'error' => 'GEF’s server didn’t respond.', 'created_at' => now()->subMinutes(20), 'finished_at' => now()->subMinutes(19)]);

    syncScreen()->callAction(TestAction::make('retry')->table($failed))->assertHasNoActionErrors();

    $retry = SyncRun::query()->whereKeyNot($failed->id)->sole();
    expect($retry->status)->toBe(SyncStatus::Queued)
        ->and($retry->reason)->toBe("Retry of run #{$failed->id}")
        ->and($retry->started_by)->toBe($this->clerk->id)
        ->and($failed->fresh()?->status)->toBe(SyncStatus::Failed)
        ->and($failed->fresh()?->error)->toBe('GEF’s server didn’t respond.')
        ->and(AuditEntry::details(lastSyncAuditEntry('gef_fetch_requested')))->toBe("Retry of: run #{$failed->id}");
    Queue::assertPushed(RunGefSync::class, fn (RunGefSync $job): bool => $job->syncRunId === $retry->id);
});

it('offers a retry only for a failed fetch, and keeps to the cooldown', function () {
    Queue::fake();
    $done = pastSyncRun(['status' => SyncStatus::Succeeded, 'started_at' => now()->subHour(), 'created_at' => now()->subHour()]);
    $upload = pastSyncRun(['trigger' => SyncTrigger::Upload, 'status' => SyncStatus::Failed, 'reason' => 'GEF down', 'created_at' => now()->subHour()]);
    $failed = pastSyncRun(['status' => SyncStatus::Failed, 'created_at' => now()->subMinutes(5)]);

    syncScreen()
        ->assertActionHidden(TestAction::make('retry')->table($done))
        ->assertActionHidden(TestAction::make('retry')->table($upload))
        ->callAction(TestAction::make('retry')->table($failed))
        ->assertNotified("GEF's files were fetched a few minutes ago. To spare GEF's server, you can fetch again at 12:10.");

    expect(SyncRun::query()->count())->toBe(3);
    Queue::assertNothingPushed();

    $this->travel(15)->minutes();
    expect(fn () => app(SyncRequests::class)->retry($this->clerk, $done))->toThrow(InvalidArgumentException::class, "Sync run #{$done->id} can't be retried: only a failed fetch can.")
        ->and(fn () => app(SyncRequests::class)->retry($this->clerk, $upload))->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(SyncRequests::class)->retry(syncStaff(Role::AgencyStaff), $failed))->toThrow(AuthorizationException::class);
});

it('lets OFP approvers and the super admin upload GEF’s files, and logs the files', function () {
    Queue::fake();
    syncScreen()->assertActionHidden('upload');

    $approver = syncStaff(Role::OfpApprover, 'Otieno Approver');
    $this->actingAs($approver);
    $fixtures = FakeGefHosts::fixtures();

    $screen = syncScreen()
        ->assertActionVisible('upload')
        ->callAction('upload', data: [
            'files' => [
                'kenya' => UploadedFile::fake()->createWithContent('KE.xml', $fixtures['kenya']),
                'regional' => UploadedFile::fake()->createWithContent('GEF Regional.xml', $fixtures['regional']),
                'database' => UploadedFile::fake()->createWithContent('projects.csv', FakeGefHosts::exportFixture()),
            ],
            'reason' => 'GEF and IATI down since Monday',
        ])
        ->assertHasNoActionErrors();

    $run = SyncRun::query()->sole();
    $screen->assertNotified("Upload queued as run #{$run->id}.");
    expect($run->trigger)->toBe(SyncTrigger::Upload)
        ->and($run->started_by)->toBe($approver->id)
        ->and($run->reason)->toBe('GEF and IATI down since Monday')
        ->and($run->uploads()->orderBy('feed')->pluck('file_name')->all())->toBe(['projects.csv', 'KE.xml', 'GEF Regional.xml']);
    Queue::assertPushed(RunGefSync::class, fn (RunGefSync $job): bool => $job->syncRunId === $run->id);

    $entry = lastSyncAuditEntry('gef_files_uploaded');
    expect($entry->causer?->is($approver))->toBeTrue()
        ->and(AuditEntry::what($entry))->toBe('Uploaded GEF\'s files by hand')
        ->and(AuditEntry::details($entry))->toBe(sprintf(
            // In the order PostgreSQL keeps jsonb keys: shorter first.
            'Files: kenya: KE.xml (%d bytes, SHA-256 %s), regional: GEF Regional.xml (%d bytes, SHA-256 %s), database: projects.csv (%d bytes, SHA-256 %s); Reason: GEF and IATI down since Monday',
            strlen($fixtures['kenya']), hash('sha256', $fixtures['kenya']),
            strlen($fixtures['regional']), hash('sha256', $fixtures['regional']),
            strlen(FakeGefHosts::exportFixture()), hash('sha256', FakeGefHosts::exportFixture()),
        ));

    syncScreen()
        ->mountAction(TestAction::make('view')->table($run))
        ->assertMountedActionModalSee(['Uploaded files', 'GEF Regional.xml']);
});

it('refuses uploaded files that aren’t GEF’s and starts nothing, keeping them so one can be replaced', function () {
    Queue::fake();
    $this->actingAs(syncStaff(Role::SuperAdmin));
    $fixtures = FakeGefHosts::fixtures();
    $temporaryFiles = fn (): int => count(array_filter(
        Storage::disk(FileUploadConfiguration::disk())->allFiles(FileUploadConfiguration::directory()),
        fn (string $path): bool => ! str_ends_with($path, '.json'),
    ));

    syncScreen()
        ->callAction('upload', data: ['files' => ['kenya' => UploadedFile::fake()->createWithContent('KE.xml', $fixtures['kenya'])], 'reason' => ''])
        ->assertHasActionErrors(['reason' => 'required']);

    // Any of the files will do, since the run downloads the others, but not none.
    syncScreen()
        ->callAction('upload', data: ['files' => [], 'reason' => 'GEF down'])
        ->assertNotified('Upload at least one file: kenya, regional, database.');

    $screen = syncScreen()
        ->callAction('upload', data: [
            'files' => [
                'kenya' => UploadedFile::fake()->createWithContent('KE.xml', $fixtures['kenya']),
                'regional' => UploadedFile::fake()->createWithContent('copy of KE.xml', $fixtures['kenya']),
            ],
            'reason' => 'GEF down',
        ])
        ->assertNotified('The kenya and regional files are the same file.')
        ->assertActionMounted('upload');

    expect(SyncRun::query()->exists())->toBeFalse()
        ->and(Activity::query()->where('event', 'gef_files_uploaded')->exists())->toBeFalse();
    Queue::assertNothingPushed();

    // The approver replaces only the wrong file, in its place; the right one is still there.
    $screen->fillForm(['files.regional.0' => UploadedFile::fake()->createWithContent('GEF Regional.xml', $fixtures['regional'])]);
    $waiting = $temporaryFiles();
    $screen
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $run = SyncRun::query()->sole();
    expect($run->uploads()->orderBy('feed')->pluck('sha256')->all())->toBe([hash('sha256', $fixtures['kenya']), hash('sha256', $fixtures['regional'])]);
    $screen->assertNotified("Upload queued as run #{$run->id}.");

    // The run keeps its own copy, so the two files it was given are gone.
    // Abandoned and replaced ones are Livewire's to clear after a day.
    expect($temporaryFiles())->toBe($waiting - 2);
});

it('queues a run only once the request’s changes are saved', function () {
    expect(new RunGefSync(1, 900))->toBeInstanceOf(ShouldQueueAfterCommit::class);

    $statusInside = null;
    $run = DB::transaction(function () use (&$statusInside): SyncRun {
        $run = app(SyncRequests::class)->fetchNow($this->clerk);
        $statusInside = $run->fresh()?->status;

        return $run;
    });

    expect($statusInside)->toBe(SyncStatus::Queued)
        ->and($run->fresh()?->status)->toBe(SyncStatus::Succeeded);
});

it('lets nobody change or delete a run', function () {
    $run = pastSyncRun(['status' => SyncStatus::Failed]);
    $admin = syncStaff(Role::SuperAdmin);

    foreach (['update', 'delete', 'forceDelete', 'restore', 'replicate'] as $ability) {
        expect(Gate::forUser($admin)->allows($ability, $run))->toBeFalse();
    }

    foreach (['create', 'deleteAny', 'forceDeleteAny', 'restoreAny', 'reorder'] as $ability) {
        expect(Gate::forUser($admin)->allows($ability, SyncRun::class))->toBeFalse();
    }
});
