<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Notifications\GefSyncNeedsAttention;
use App\Modules\ProjectPortfolio\GefSync\Notifications\GefSyncRunFinished;
use App\Modules\ProjectPortfolio\GefSync\Running\SyncRequests;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\ProjectPortfolio\GefSync\FakeGefHosts;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    // Five days after GEF generated the fixture files, so they aren't old yet.
    $this->travelTo('2026-10-25 09:00:00');
    $this->hosts = FakeGefHosts::install();

    $this->userWith = function (Role $role, string $name = 'Staff member'): User {
        $user = User::factory()->create(['name' => $name]);
        $user->assignRole($role->value);

        return $user;
    };

    $this->sync = fn (): mixed => app(GefSync::class)->run(SyncTrigger::Console);
    $this->admin = ($this->userWith)(Role::SuperAdmin);
});

it('alerts the super admins and the alert addresses when a run fails', function () {
    Notification::fake();
    config(['gef_sync.alert_emails' => ['ops@example.org']]);
    app()->forgetInstance(GefSyncSettings::class);
    $clerk = ($this->userWith)(Role::DataClerk);
    $this->hosts->allDown();

    $run = ($this->sync)();

    expect($run->status)->toBe(SyncStatus::Failed);

    Notification::assertSentTo($this->admin, GefSyncNeedsAttention::class, fn (GefSyncNeedsAttention $alert): bool => count($alert->problems) === 1
        && str_starts_with($alert->problems[0], 'The run failed: The kenya file could not be downloaded.'));
    Notification::assertSentOnDemand(GefSyncNeedsAttention::class, fn (GefSyncNeedsAttention $alert, array $channels, AnonymousNotifiable $to): bool => $to->routes === ['mail' => 'ops@example.org']);
    Notification::assertNotSentTo($clerk, GefSyncNeedsAttention::class);

    $mail = (new GefSyncNeedsAttention($run, ['The run failed: x']))->toMail($this->admin);

    expect($mail->subject)->toBe("GEF sync run #{$run->id} needs attention")
        ->and($mail->level)->toBe('error')
        ->and($mail->introLines[0])->toBe("GEF sync run #{$run->id} (Server console) ended as \"Failed\".")
        ->and($mail->actionUrl)->toBe(url('/admin/gef-sync'));
});

it('tells the person who started a run how it went, and alerts nobody when all is well', function () {
    Notification::fake();
    $clerk = ($this->userWith)(Role::DataClerk);

    $run = app(SyncRequests::class)->fetchNow($clerk);

    Notification::assertSentTo($clerk, GefSyncRunFinished::class, function (GefSyncRunFinished $message) use ($run, $clerk): bool {
        $mail = $message->toMail($clerk);

        return $message->run->is($run)
            && $message->problems === []
            && $mail->subject === "Your GEF sync (run #{$run->id}) is done"
            && in_array('New projects (drafts): 8. Changes applied: 0. Waiting for review: 8. Conflicts: 0.', $mail->introLines, true)
            && in_array("Reconciliation: 8 projects in GEF's feed, 0 of them in the portal and checked.", $mail->introLines, true)
            && in_array("New in GEF's feed, waiting for a clerk to check them against the master list: 8.", $mail->introLines, true)
            && $mail->actionText === 'Open GEF sync'
            && $mail->actionUrl === url('/admin/gef-sync');
    });
    Notification::assertNotSentTo($this->admin, GefSyncNeedsAttention::class);
});

it("alerts when IATI's copy stood in for GEF's host", function () {
    Notification::fake();
    $this->hosts->down = [FakeGefHosts::GEF_HOST];

    expect(($this->sync)()->status)->toBe(SyncStatus::Succeeded);

    Notification::assertSentTo($this->admin, GefSyncNeedsAttention::class, fn (GefSyncNeedsAttention $alert): bool => $alert->problems === [
        "GEF's host could not be reached, so the kenya file came from IATI's cached copy. Check that GEF still publishes it at the configured address.",
        "GEF's host could not be reached, so the regional file came from IATI's cached copy. Check that GEF still publishes it at the configured address.",
    ]);
});

it("alerts once, not every night, when GEF's data grows old", function () {
    Notification::fake();
    ($this->sync)();
    Notification::assertNothingSentTo($this->admin);

    // GEF generated the files on 20 October at 12:14 UTC; 30 days later they count as old.
    $this->travelTo('2026-11-19 12:00:00');
    expect(($this->sync)()->status)->toBe(SyncStatus::UpToDate);
    Notification::assertNothingSentTo($this->admin);

    $this->travelTo('2026-11-20 10:00:00');
    ($this->sync)();
    $this->travelTo('2026-11-21 10:00:00');
    ($this->sync)();

    Notification::assertSentToTimes($this->admin, GefSyncNeedsAttention::class, 1);
    Notification::assertSentTo($this->admin, GefSyncNeedsAttention::class, fn (GefSyncNeedsAttention $alert): bool => $alert->problems === [
        "GEF's data is 30 days old: GEF generated its kenya file on Oct 20, 2026. GEF regenerates its files from time to time; if this goes on, ask the GEF Secretariat.",
    ]);
});

it('reports a mail failure without failing the run', function () {
    Exceptions::fake();
    config(['mail.default' => 'broken', 'mail.mailers.broken' => ['transport' => 'no-such-transport']]);
    $this->hosts->allDown();

    $run = ($this->sync)();

    expect($run->status)->toBe(SyncStatus::Failed);
    Exceptions::assertReported(InvalidArgumentException::class);
});
