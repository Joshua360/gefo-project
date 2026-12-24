<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEntry;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Enums\MilestoneStatus;
use App\Modules\MonitoringEvaluation\Models\Milestone;
use App\Modules\MonitoringEvaluation\Tracking\Milestones;
use App\Modules\MonitoringEvaluation\Tracking\TrackingRefused;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

/*
| Milestones (step 7a, AS2): staff who may change a project's tracking data
| add milestones and mark them done, delayed or cancelled. Changes save at
| once and the audit log keeps every one, with what it was before (UJ5). A
| delay keeps the planned date.
|
| The audit details are in the order PostgreSQL keeps jsonb keys: shorter
| keys first.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    // 12:00 in Nairobi.
    $this->travelTo('2026-12-24 09:00:00');
    $this->clerk = milestoneStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->project = Project::factory()->create(['gef_project_id' => '9708']);
    $this->milestones = app(Milestones::class);
});

function milestoneStaff(Role $role, string $name = 'Staff member'): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

function lastMilestoneAudit(AuditEvent $event): Activity
{
    return Activity::query()->where('event', $event->value)->latest('id')->firstOrFail();
}

it('adds a milestone, and the audit log says who added what', function () {
    $milestone = $this->milestones->add($this->clerk, $this->project, '  Inception   workshop held ', '2026-03-31');
    $entry = lastMilestoneAudit(AuditEvent::MilestoneAdded);

    expect($milestone->fresh())
        ->title->toBe('Inception workshop held')
        ->planned_on->toBe('2026-03-31')
        ->status->toBe(MilestoneStatus::Planned)
        ->created_by->toBe($this->clerk->id)
        ->updated_by->toBe($this->clerk->id)
        ->and($entry->causer_id)->toBe($this->clerk->id)
        ->and($entry->subject_id)->toBe($this->project->id)
        ->and(AuditEntry::details($entry))->toBe('Planned: 2026-03-31; Milestone: Inception workshop held');
});

it('marks a milestone delayed, then done, keeping the planned date and logging each step', function () {
    $milestone = $this->milestones->add($this->clerk, $this->project, 'Baseline survey', '2026-06-30');

    $this->milestones->updateStatus($this->clerk, $milestone, MilestoneStatus::Delayed, '2026-09-30', 'The rains closed the roads.');
    $delayed = $milestone->fresh();
    $delay = lastMilestoneAudit(AuditEvent::MilestoneStatusChanged);

    $this->milestones->updateStatus($this->clerk, $milestone, MilestoneStatus::Done, '2026-10-15', 'Report filed.');
    $done = $milestone->fresh();

    expect($delayed)
        ->status->toBe(MilestoneStatus::Delayed)
        ->planned_on->toBe('2026-06-30')
        ->revised_on->toBe('2026-09-30')
        ->status_note->toBe('The rains closed the roads.')
        ->and(AuditEntry::details($delay))->toBe('Reason: none → The rains closed the roads.; Status: Planned → Delayed; New date: none → 2026-09-30; Milestone: Baseline survey')
        ->and($done)
        ->status->toBe(MilestoneStatus::Done)
        ->planned_on->toBe('2026-06-30')
        ->completed_on->toBe('2026-10-15')
        ->revised_on->toBeNull()
        ->status_note->toBe('Report filed.')
        ->and(Activity::query()->where('event', AuditEvent::MilestoneStatusChanged->value)->count())->toBe(2);
});

it('cancels a milestone with a reason, and plans it again', function () {
    $milestone = $this->milestones->add($this->clerk, $this->project, 'Second tranche of grants', '2027-03-31');

    $this->milestones->updateStatus($this->clerk, $milestone, MilestoneStatus::Cancelled, null, 'Merged into the first tranche.');
    expect($milestone->fresh())->status->toBe(MilestoneStatus::Cancelled)->status_note->toBe('Merged into the first tranche.');

    $this->milestones->updateStatus($this->clerk, $milestone, MilestoneStatus::Planned);
    expect($milestone->fresh())->status->toBe(MilestoneStatus::Planned)->status_note->toBeNull()->planned_on->toBe('2027-03-31');
});

it('refuses a status the facts do not support, and changes nothing', function (MilestoneStatus $status, ?string $date, ?string $reason, string $message) {
    $milestone = $this->milestones->add($this->clerk, $this->project, 'Baseline survey', '2026-06-30');
    $logged = Activity::query()->count();

    expect(fn () => $this->milestones->updateStatus($this->clerk, $milestone, $status, $date, $reason))
        ->toThrow(TrackingRefused::class, $message)
        ->and($milestone->fresh()->status)->toBe(MilestoneStatus::Planned)
        ->and(Activity::query()->count())->toBe($logged);
})->with([
    'done in the future' => [MilestoneStatus::Done, '2026-12-25', null, 'The date it was done can’t be in the future. Nothing was changed.'],
    'done with no date' => [MilestoneStatus::Done, null, null, 'Give the date it was done as a date. Nothing was changed.'],
    'delayed with no reason' => [MilestoneStatus::Delayed, '2026-09-30', '  ', 'Give the reason for the delay. Nothing was changed.'],
    'delayed to the planned date' => [MilestoneStatus::Delayed, '2026-06-30', 'Rains.', 'The new date must be after the planned date, 30 Jun 2026. Nothing was changed.'],
    'delayed to an earlier date' => [MilestoneStatus::Delayed, '2026-05-01', 'Rains.', 'The new date must be after the planned date, 30 Jun 2026. Nothing was changed.'],
    'delayed with no date' => [MilestoneStatus::Delayed, '', 'Rains.', 'Give the new date as a date. Nothing was changed.'],
    'cancelled with no reason' => [MilestoneStatus::Cancelled, null, null, 'Give the reason for cancelling it. Nothing was changed.'],
    'a reason too long' => [MilestoneStatus::Cancelled, null, str_repeat('a', 1001), 'The reason for cancelling it is longer than 1000 characters. Nothing was changed.'],
]);

it('corrects the name at any time, but the planned date only while the milestone is planned', function () {
    $milestone = $this->milestones->add($this->clerk, $this->project, 'Baseline survy', '2026-06-30');

    $this->milestones->edit($this->clerk, $milestone, 'Baseline survey', '2026-07-31');
    expect(AuditEntry::details(lastMilestoneAudit(AuditEvent::MilestoneChanged)))
        ->toBe('Name: Baseline survy → Baseline survey; Planned: 2026-06-30 → 2026-07-31; Milestone: Baseline survey');

    $this->milestones->updateStatus($this->clerk, $milestone, MilestoneStatus::Delayed, '2026-09-30', 'Rains.');

    expect(fn () => $this->milestones->edit($this->clerk, $milestone, 'Baseline survey', '2026-08-31'))
        ->toThrow(TrackingRefused::class, 'The planned date of a milestone marked delayed stays as it was. To give it a new date, mark it delayed. Nothing was changed.')
        ->and($milestone->fresh()->planned_on)->toBe('2026-07-31');

    $this->milestones->edit($this->clerk, $milestone, 'Household baseline survey', '2026-07-31');
    expect($milestone->fresh()->title)->toBe('Household baseline survey');
});

it('logs nothing when a correction changes nothing', function () {
    $milestone = $this->milestones->add($this->clerk, $this->project, 'Baseline survey', '2026-06-30');
    $logged = Activity::query()->count();

    $this->milestones->edit($this->clerk, $milestone, 'Baseline survey ', '2026-06-30');
    $this->milestones->updateStatus($this->clerk, $milestone, MilestoneStatus::Planned);

    expect(Activity::query()->count())->toBe($logged);
});

it('removes a milestone entered by mistake, and the audit log keeps what it said', function () {
    $milestone = $this->milestones->add($this->clerk, $this->project, 'Duplicate entry', '2026-06-30');

    $this->milestones->remove($this->clerk, $milestone);

    expect(Milestone::query()->count())->toBe(0)
        ->and(AuditEntry::details(lastMilestoneAudit(AuditEvent::MilestoneRemoved)))
        ->toBe('Name: Duplicate entry; Reason: none; Status: Planned; Done on: none; Planned: 2026-06-30; New date: none');
});

it('refuses names and dates it would have to guess', function (string $title, string $planned, string $message) {
    expect(fn () => $this->milestones->add($this->clerk, $this->project, $title, $planned))
        ->toThrow(TrackingRefused::class, $message)
        ->and(Milestone::query()->count())->toBe(0);
})->with([
    'no name' => [' ', '2026-06-30', 'Give the milestone a name. Nothing was changed.'],
    'a name too long' => [str_repeat('a', 201), '2026-06-30', 'The name is longer than 200 characters. Nothing was changed.'],
    'a date that does not exist' => ['Survey', '2026-02-30', 'Give the planned date as a date. Nothing was changed.'],
    'words for a date' => ['Survey', 'next June', 'Give the planned date as a date. Nothing was changed.'],
    'a date before the GEF' => ['Survey', '1990-12-31', 'The planned date must be between 1 Jan 1991 and 31 Dec 2100. Nothing was changed.'],
    'a date too far ahead' => ['Survey', '2101-01-01', 'The planned date must be between 1 Jan 1991 and 31 Dec 2100. Nothing was changed.'],
]);

it('refuses to change a milestone someone removed meanwhile', function () {
    $milestone = $this->milestones->add($this->clerk, $this->project, 'Baseline survey', '2026-06-30');
    $stale = Milestone::query()->findOrFail($milestone->id);
    $this->milestones->remove($this->clerk, $milestone);

    expect(fn () => $this->milestones->updateStatus($this->clerk, $stale, MilestoneStatus::Done, '2026-07-01'))
        ->toThrow(TrackingRefused::class, 'Someone removed this milestone meanwhile. Nothing was changed.')
        ->and(fn () => $this->milestones->edit($this->clerk, $stale, 'Baseline survey', '2026-06-30'))
        ->toThrow(TrackingRefused::class, 'Someone removed this milestone meanwhile.');
});

it('counts a planned or delayed milestone as late once its date has passed', function () {
    $planned = $this->milestones->add($this->clerk, $this->project, 'Planned', '2026-12-23');
    $dueToday = $this->milestones->add($this->clerk, $this->project, 'Due today', '2026-12-24');
    $delayed = $this->milestones->updateStatus($this->clerk, $this->milestones->add($this->clerk, $this->project, 'Delayed', '2026-06-30'), MilestoneStatus::Delayed, '2027-01-31', 'Rains.');
    $done = $this->milestones->updateStatus($this->clerk, $this->milestones->add($this->clerk, $this->project, 'Done', '2026-06-30'), MilestoneStatus::Done, '2026-07-01');

    expect($planned->fresh()->isLate('2026-12-24'))->toBeTrue()
        ->and($dueToday->fresh()->isLate('2026-12-24'))->toBeFalse()
        ->and($delayed->fresh()->isLate('2026-12-24'))->toBeFalse()
        ->and($delayed->fresh()->isLate('2027-02-01'))->toBeTrue()
        ->and($done->fresh()->isLate('2026-12-24'))->toBeFalse();
});
