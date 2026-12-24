<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\IdentityAdministration\Filament\Resources\AuditLog\Pages\ListAuditLog;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

/*
| The Audit log screen (step 5b): OFP approvers and the super admin search it and
| download it as CSV. Nobody changes it.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel('admin');

    $this->reader = User::factory()->withTwoFactor()->create(['name' => 'Oduya Approver', 'email' => 'oduya@example.test']);
    $this->reader->assignRole(Role::OfpApprover->value);
    $this->actingAs($this->reader);
});

/** Records an entry at a given moment (UTC), as someone, about something. */
function auditEntryAt(string $utc, AuditEvent $event, ?User $by = null, mixed $about = null, array $details = []): Activity
{
    Carbon::setTestNow(Carbon::parse($utc, 'UTC'));
    app(AuditTrail::class)->record($event, $about, $details, $by);
    Carbon::setTestNow();

    return Activity::query()->latest('id')->firstOrFail();
}

it('opens for OFP approvers and the super admin, and nobody else', function (Role $role, int $status) {
    $user = User::factory()->withTwoFactor()->create();
    $user->assignRole($role->value);

    $this->actingAs($user)->get('/admin/audit-log')->assertStatus($status);
})->with([
    [Role::OfpApprover, 200],
    [Role::SuperAdmin, 200],
    [Role::DataClerk, 403],
    [Role::AgencyStaff, 403],
    [Role::ContentEditor, 403],
]);

it('says who did what to whom, and when, in Nairobi time', function () {
    $admin = User::factory()->create(['name' => 'Ada Admin', 'email' => 'ada@example.test']);
    $clerk = User::factory()->create(['name' => 'Otieno Clerk', 'email' => 'otieno@example.test']);
    auditEntryAt('2026-12-20 21:30:00', AuditEvent::AccessChanged, $admin, $clerk, [
        'before' => ['role' => 'data_clerk', 'agencies' => [], 'projects' => []],
        'after' => ['role' => 'agency_staff', 'agencies' => ['UNDP'], 'projects' => []],
    ]);

    Livewire::test(ListAuditLog::class)
        ->assertSee([
            '21 Dec 2026, 00:30:00',
            'Changed the role or project access',
            'Ada Admin (ada@example.test)',
            'Otieno Clerk (otieno@example.test)',
            'Role: Data clerk → Agency staff; Agencies: none → UNDP',
        ]);
});

it('filters by person, project, event and Nairobi dates', function () {
    $clerk = User::factory()->create();
    $other = User::factory()->create();
    $project = Project::factory()->create();

    $byClerk = auditEntryAt('2026-12-19 08:00:00', AuditEvent::SignedIn, $clerk, $clerk);
    $aboutClerk = auditEntryAt('2026-12-20 22:30:00', AuditEvent::Deactivated, $other, $clerk);
    $aboutProject = auditEntryAt('2026-12-21 09:00:00', AuditEvent::AccessChanged, $other, $project);
    $unrelated = auditEntryAt('2026-12-22 09:00:00', AuditEvent::SignedIn, $other, $other);

    Livewire::test(ListAuditLog::class)
        ->filterTable('person', $clerk->id)
        ->assertCanSeeTableRecords([$byClerk, $aboutClerk])
        ->assertCanNotSeeTableRecords([$aboutProject, $unrelated]);

    Livewire::test(ListAuditLog::class)
        ->filterTable('project', $project->id)
        ->assertCanSeeTableRecords([$aboutProject])
        ->assertCanNotSeeTableRecords([$byClerk, $aboutClerk, $unrelated]);

    Livewire::test(ListAuditLog::class)
        ->filterTable('event', AuditEvent::SignedIn->value)
        ->assertCanSeeTableRecords([$byClerk, $unrelated])
        ->assertCanNotSeeTableRecords([$aboutClerk, $aboutProject]);

    // 22:30 UTC on 20 Dec is 01:30 on 21 Dec in Nairobi.
    Livewire::test(ListAuditLog::class)
        ->filterTable('dates', ['from' => '2026-12-21', 'until' => '2026-12-21'])
        ->assertCanSeeTableRecords([$aboutClerk, $aboutProject])
        ->assertCanNotSeeTableRecords([$byClerk, $unrelated]);
});

it('downloads what the filters show as spreadsheet-safe CSV, and logs the download', function () {
    $sneaky = User::factory()->create(['name' => '=HYPERLINK("http://evil.example")', 'email' => 'sneaky@example.test']);
    auditEntryAt('2026-12-20 08:00:00', AuditEvent::SignedIn, $sneaky, $sneaky);
    auditEntryAt('2026-12-21 08:00:00', AuditEvent::SignedOut, $this->reader, $this->reader);

    $screen = Livewire::test(ListAuditLog::class)
        ->filterTable('event', AuditEvent::SignedIn->value)
        ->callAction('download');

    $download = $screen->effects['download'] ?? null;
    expect($download)->not->toBeNull()
        ->and($download['name'])->toMatch('/^gef-audit-log-\d{4}-\d{2}-\d{2}\.csv$/');

    $csv = base64_decode((string) $download['content']);
    $lines = explode("\r\n", trim($csv));

    expect($lines)->toHaveCount(2)
        ->and($lines[0])->toStartWith("\u{FEFF}When (Nairobi time),Event,What,By,About,Details,IP address,Browser,Via")
        ->and($lines[1])->toContain('signed_in')
        ->and($lines[1])->toContain('"\'=HYPERLINK(""http://evil.example"") (sneaky@example.test)"')
        ->and($csv)->not->toContain('signed_out');

    $logged = Activity::query()->where('event', 'audit_log_exported')->sole();
    expect($logged->causer?->is($this->reader))->toBeTrue()
        ->and($logged->getProperty('entries'))->toBe(1)
        ->and($logged->getProperty('filters'))->toBe(['event' => ['value' => 'signed_in']]);
});

it('refuses a download bigger than the limit, and says how to narrow it', function () {
    config(['gef_staff.audit_export_max_rows' => 2]);
    foreach (range(1, 3) as $day) {
        auditEntryAt("2026-12-1{$day} 08:00:00", AuditEvent::SignedIn, $this->reader, $this->reader);
    }

    Livewire::test(ListAuditLog::class)
        ->callAction('download')
        ->assertNotified('More than 2 entries match. Narrow the dates, then download again.')
        ->assertNoFileDownloaded();

    expect(Activity::query()->where('event', 'audit_log_exported')->exists())->toBeFalse();
});

it('offers no way to change or delete an entry', function () {
    $entry = auditEntryAt('2026-12-20 08:00:00', AuditEvent::SignedIn, $this->reader, $this->reader);

    expect($this->reader->can('update', $entry))->toBeFalse()
        ->and($this->reader->can('delete', $entry))->toBeFalse()
        ->and($this->reader->can('create', Activity::class))->toBeFalse();

    Livewire::test(ListAuditLog::class)
        ->assertTableActionDoesNotExist('edit')
        ->assertTableActionDoesNotExist('delete');
});
