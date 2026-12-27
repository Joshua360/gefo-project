<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\SyncCoolingDown;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Notifications\GefSyncNeedsAttention;
use App\Modules\ProjectPortfolio\GefSync\Running\NightlySync;
use App\Modules\ProjectPortfolio\GefSync\Running\RunGefSync;
use App\Modules\ProjectPortfolio\GefSync\Running\SyncRequests;
use App\Modules\ProjectPortfolio\GefSync\Running\SyncRuns;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\Feature\ProjectPortfolio\GefSync\FakeGefHosts;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    // Five days after GEF generated the fixture files, so they aren't old yet.
    $this->travelTo('2026-10-25 09:00:00');
    Notification::fake();
    $this->hosts = FakeGefHosts::install();

    $this->userWith = function (Role $role): User {
        $user = User::factory()->create();
        $user->assignRole($role->value);

        return $user;
    };

    $this->requests = fn (): SyncRequests => app(SyncRequests::class);

    $this->recordRun = function (array $attributes): SyncRun {
        $run = new SyncRun;
        $run->forceFill(['trigger' => SyncTrigger::Schedule, ...$attributes])->save();

        return $run;
    };

    // Another process holding the sync lock, on its own database connection.
    $this->holdLock = function (): void {
        config(['database.connections.lock_holder' => config('database.connections.pgsql')]);
        DB::connection('lock_holder')->select('select pg_advisory_lock(2026001, 1)');
    };
});

afterEach(function () {
    DB::purge('lock_holder');
});

it('records a fetch request as queued and leaves the work to a queue worker', function () {
    Queue::fake();
    $clerk = ($this->userWith)(Role::DataClerk);

    $run = ($this->requests)()->fetchNow($clerk, 'Checking a new project');

    expect($run->status)->toBe(SyncStatus::Queued)
        ->and($run->trigger)->toBe(SyncTrigger::Manual)
        ->and($run->started_by)->toBe($clerk->id)
        ->and($run->reason)->toBe('Checking a new project')
        ->and($run->started_at)->toBeNull();
    Http::assertNothingSent();
    Queue::assertPushed(RunGefSync::class, fn (RunGefSync $job): bool => $job->syncRunId === $run->id
        && $job->timeout === 1800
        && $job->tries === 1);

    // What the worker does with it.
    (new RunGefSync($run->id, 900))->handle(app(GefSync::class));

    expect($run->refresh()->status)->toBe(SyncStatus::Succeeded)
        ->and($run->started_at?->toDateTimeString())->toBe('2026-10-25 09:00:00')
        ->and($run->projects_created)->toBe(13);
});

it('refuses a fetch from someone without the permission', function () {
    $agencyStaff = ($this->userWith)(Role::AgencyStaff);

    expect(fn () => ($this->requests)()->fetchNow($agencyStaff))->toThrow(AuthorizationException::class)
        ->and(SyncRun::query()->count())->toBe(0);
});

it('makes staff wait between fetches (O7)', function () {
    $clerk = ($this->userWith)(Role::DataClerk);

    // The test queue runs the job at once.
    expect(($this->requests)()->fetchNow($clerk)->status)->toBe(SyncStatus::Succeeded);

    $this->travel(14)->minutes();

    // 09:15 UTC is 12:15 in Nairobi.
    expect(fn () => ($this->requests)()->fetchNow($clerk))
        ->toThrow(SyncCoolingDown::class, 'you can fetch again at 12:15')
        ->and(SyncRun::query()->count())->toBe(1);

    $this->travel(1)->minutes();

    expect(($this->requests)()->fetchNow($clerk)->status)->toBe(SyncStatus::UpToDate);
});

it('counts runs from the command line and the schedule towards the cooldown', function () {
    $clerk = ($this->userWith)(Role::DataClerk);
    app(GefSync::class)->run(SyncTrigger::Console);

    expect(fn () => ($this->requests)()->fetchNow($clerk))->toThrow(SyncCoolingDown::class);
});

it('runs only one sync at a time, and gives up after waiting for the other', function () {
    config(['gef_sync.lock_wait_seconds' => 10]);
    app()->forgetInstance(GefSyncSettings::class);
    Sleep::fake();
    ($this->holdLock)();

    $run = app(GefSync::class)->run(SyncTrigger::Console);

    expect($run->status)->toBe(SyncStatus::Failed)
        ->and($run->error)->toBe('Another GEF sync was still running, so this one did not start.')
        ->and($run->started_at)->toBeNull()
        ->and($run->files()->count())->toBe(0);
    // It looked three times, five seconds apart.
    Sleep::assertSleptTimes(2);
    Http::assertNothingSent();

    DB::connection('lock_holder')->select('select pg_advisory_unlock_all()');

    expect(app(GefSync::class)->run(SyncTrigger::Console)->status)->toBe(SyncStatus::Succeeded);
});

it('closes runs whose process ended without finishing, and alerts about them', function () {
    $admin = ($this->userWith)(Role::SuperAdmin);
    $crashed = ($this->recordRun)(['status' => SyncStatus::Running, 'started_at' => now()->subDay()]);
    $neverStarted = ($this->recordRun)(['status' => SyncStatus::Queued, 'created_at' => now()->subHours(2)]);
    $waiting = ($this->recordRun)(['status' => SyncStatus::Queued, 'created_at' => now()->subMinutes(10)]);

    expect(app(GefSync::class)->run(SyncTrigger::Console)->status)->toBe(SyncStatus::Succeeded)
        ->and($crashed->refresh()->status)->toBe(SyncStatus::Failed)
        ->and($crashed->error)->toStartWith('The run stopped before it finished')
        ->and($crashed->finished_at)->not->toBeNull()
        ->and($neverStarted->refresh()->status)->toBe(SyncStatus::Failed)
        ->and($neverStarted->error)->toBe('The run was queued but never started. Check that the queue worker is running.')
        ->and($waiting->refresh()->status)->toBe(SyncStatus::Queued);

    Notification::assertSentTo($admin, GefSyncNeedsAttention::class, fn (GefSyncNeedsAttention $alert): bool => $alert->run->is($crashed));
    Notification::assertSentTo($admin, GefSyncNeedsAttention::class, fn (GefSyncNeedsAttention $alert): bool => $alert->run->is($neverStarted));
});

it('lets a worker skip a run that was closed while it waited in the queue', function () {
    $run = app(SyncRuns::class)->queue(SyncTrigger::Manual);
    $run->forceFill(['status' => SyncStatus::Failed, 'finished_at' => now()])->save();

    (new RunGefSync($run->id, 900))->handle(app(GefSync::class));

    expect($run->refresh()->status)->toBe(SyncStatus::Failed);
    Http::assertNothingSent();
});

it('queues the sync every night at 02:00 Nairobi time', function () {
    Queue::fake();

    $nightly = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => $event->description === 'gef-sync-nightly');

    expect($nightly)->not->toBeNull()
        ->and($nightly->expression)->toBe('0 2 * * *')
        ->and($nightly->timezone)->toBe('Africa/Nairobi');

    $nightly->run(app());

    $run = SyncRun::query()->sole();

    expect($run->trigger)->toBe(SyncTrigger::Schedule)
        ->and($run->status)->toBe(SyncStatus::Queued)
        ->and($run->reason)->toBe('Nightly run');
    Queue::assertPushed(RunGefSync::class, fn (RunGefSync $job): bool => $job->syncRunId === $run->id);
    Http::assertNothingSent();
});

it('alerts at night when a stopped queue worker left the last run waiting', function () {
    Queue::fake();
    $admin = ($this->userWith)(Role::SuperAdmin);
    $lastNight = ($this->recordRun)(['status' => SyncStatus::Queued, 'created_at' => now()->subDay()]);

    app(NightlySync::class)();

    expect($lastNight->refresh()->status)->toBe(SyncStatus::Failed)
        ->and(SyncRun::query()->where('status', SyncStatus::Queued->value)->count())->toBe(1);
    Notification::assertSentTo($admin, GefSyncNeedsAttention::class, fn (GefSyncNeedsAttention $alert): bool => $alert->run->is($lastNight)
        && str_contains($alert->problems[0], 'Check that the queue worker is running.'));
});
