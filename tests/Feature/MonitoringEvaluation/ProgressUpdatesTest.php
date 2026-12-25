<?php

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\ApprovalRefused;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Audit\AuditEntry;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Enums\MilestoneStatus;
use App\Modules\MonitoringEvaluation\Models\Milestone;
use App\Modules\MonitoringEvaluation\Models\ProgressUpdate;
use App\Modules\MonitoringEvaluation\Progress\ProgressSnapshot;
use App\Modules\MonitoringEvaluation\Progress\ProgressUpdateApproval;
use App\Modules\MonitoringEvaluation\Progress\ProgressUpdates;
use App\Modules\MonitoringEvaluation\Tracking\Milestones;
use App\Modules\MonitoringEvaluation\Tracking\TrackingRefused;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectCatalog;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectProgress;
use App\Modules\ProjectPortfolio\Publishing\ProjectPublishing;
use App\Shared\DTOs\PublicProjectProgressData;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/*
| Public progress updates (step 9c): staff who track a project write the
| period, a summary, the milestones reached and, if they choose, a status.
| Nothing is public until an approver approves it in Approvals; then the
| project page shows the update with the latest period, and its status as
| the project's implementation status. Milestones are kept as plain text,
| as they were when sent. An approver can take an update off at once.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    // 12:00 in Nairobi.
    $this->travelTo('2026-12-24 09:00:00');
    $this->clerk = progressStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->approver = progressStaff(Role::OfpApprover, 'Achieng Approver');
    $this->project = Project::factory()->published()->create(['gef_project_id' => '9708']);
    $this->approvals = app(Approvals::class);
});

function progressStaff(Role $role, string $name = 'Staff member'): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

/** A milestone of the project, marked done on $doneOn unless that is null. */
function progressMilestone(object $test, string $title, ?string $doneOn = '2026-05-15', ?Project $project = null): Milestone
{
    $milestones = app(Milestones::class);
    $milestone = $milestones->add($test->clerk, $project ?? $test->project, $title, '2026-03-31');

    return $doneOn === null ? $milestone : $milestones->updateStatus($test->clerk, $milestone, MilestoneStatus::Done, $doneOn);
}

/**
 * An update for January to June 2026, with $changes.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function progressProposal(array $changes = []): array
{
    return [
        'period_start' => '2026-01-01',
        'period_end' => '2026-06-30',
        'status' => 'on_track',
        'summary' => 'Boreholes drilled in three counties.',
        'milestones' => [],
        ...$changes,
    ];
}

/** @param  array<string, mixed>  $changes */
function progressSend(object $test, array $changes = [], ?User $user = null, ?Project $project = null, ?string $note = null): ApprovalItem
{
    return app(Approvals::class)->submit($user ?? $test->clerk, ProgressUpdateApproval::KEY, $project ?? $test->project, $note, progressProposal($changes));
}

function progressApprove(object $test, ApprovalItem $item): ApprovalItem
{
    app(Approvals::class)->take($test->approver, $item);

    return app(Approvals::class)->approve($test->approver, $item);
}

function progressPublic(string $gefId = '9708'): ?PublicProjectProgressData
{
    return app(EloquentPublicProjectProgress::class)->latestForProject($gefId);
}

function progressStatusShown(string $gefId = '9708'): ?string
{
    return app(EloquentPublicProjectCatalog::class)->findPublishedByGefId($gefId)?->implementationStatus;
}

it('shows nothing until an approver approves the update, then shows it with its status as the implementation status', function () {
    $workshop = progressMilestone($this, 'Inception workshop held', '2026-02-10');
    $boreholes = progressMilestone($this, 'First boreholes drilled', '2026-05-20');
    progressMilestone($this, 'Water committees trained', null);

    $item = progressSend($this, [
        'status' => 'some_delays',
        'summary' => "  Boreholes drilled in three counties.\r\n\r\n\r\n\r\nTraining starts in July.\x07 ",
        // Out of order: the update lists them in the order they were done.
        'milestones' => [(string) $boreholes->id, $workshop->id],
    ], note: 'From the agency’s half-year report.');

    expect($item->kind)->toBe('progress_update')
        ->and($item->latestRevision->note)->toBe('From the agency’s half-year report.')
        // Equal, not identical: the database keeps the keys in its own order.
        ->and($item->latestRevision->snapshot)->toEqual([
            'period_start' => '2026-01-01',
            'period_end' => '2026-06-30',
            'status' => 'some_delays',
            'summary' => "Boreholes drilled in three counties.\n\nTraining starts in July.",
            'milestones' => [
                ['id' => $workshop->id, 'title' => 'Inception workshop held', 'done_on' => '2026-02-10'],
                ['id' => $boreholes->id, 'title' => 'First boreholes drilled', 'done_on' => '2026-05-20'],
            ],
        ])
        ->and(app(ProgressUpdateApproval::class)->describe($item->latestRevision->snapshot, $this->project))->toBe('Progress update, January to June 2026')
        ->and(progressPublic())->toBeNull()
        ->and(progressStatusShown())->toBeNull();

    progressApprove($this, $item);

    expect(progressPublic())->toEqual(new PublicProjectProgressData(
        gefId: '9708',
        reportingPeriod: 'January to June 2026',
        implementationStatus: 'Some delays',
        summary: "Boreholes drilled in three counties.\n\nTraining starts in July.",
        milestones: ['Inception workshop held', 'First boreholes drilled'],
        publishedAt: '2026-12-24T09:00:00+00:00',
    ))
        ->and(progressStatusShown())->toBe('Some delays')
        ->and(ProgressUpdate::query()->sole())
        ->approval_item_id->toBe($item->id)
        ->written_by->toBe($this->clerk->id)
        ->approved_by->toBe($this->approver->id);

    $audit = Activity::query()->where('event', AuditEvent::ProgressUpdatePublished->value)->sole();

    expect($audit->causer_id)->toBe($this->approver->id)
        ->and($audit->subject_id)->toBe($this->project->id)
        ->and(AuditEntry::details($audit))->toContain('Period: January to June 2026')
        ->and(AuditEntry::details($audit))->toContain('Status: Some delays')
        ->and(AuditEntry::details($audit))->toContain('Milestones: Inception workshop held; First boreholes drilled')
        ->and(AuditEntry::details($audit))->toContain('Written by: Wanjiru Clerk')
        ->and(AuditEntry::details($audit))->toContain("Approved in: item #{$item->id}");

    // The public record is what was approved: renaming a milestone later doesn't change it.
    app(Milestones::class)->edit($this->clerk, $workshop->fresh(), 'Inception workshop (renamed)', '2026-03-31');

    expect(progressPublic()->milestones)->toBe(['Inception workshop held', 'First boreholes drilled']);
});

it('shows the update with the latest period, and refuses one that would never show', function () {
    progressApprove($this, progressSend($this));
    $later = progressSend($this, ['period_start' => '2026-07-01', 'period_end' => '2026-11-30', 'status' => '', 'summary' => 'Water committees trained.']);

    expect(app(ProgressUpdateApproval::class)->whatApprovingDoes($later->latestRevision->snapshot, $this->project))
        ->toBe('GEF 9708’s public page shows this update under Progress at once, in place of the one for January to June 2026, and the project shows no implementation status, as the update gives none.');

    progressApprove($this, $later);

    expect(progressPublic())
        ->reportingPeriod->toBe('July to November 2026')
        ->implementationStatus->toBeNull()
        ->summary->toBe('Water committees trained.')
        ->and(progressStatusShown())->toBeNull();

    expect(fn () => progressSend($this, ['period_start' => '2026-04-01', 'period_end' => '2026-09-30']))
        ->toThrow(ApprovalRefused::class, 'GEF 9708’s public page shows the update for July to November 2026, which ends later. A new update must end on 30 Nov 2026 or later, or it would never show. Nothing was changed.');

    // The same period again replaces it.
    progressApprove($this, progressSend($this, ['period_start' => '2026-07-01', 'period_end' => '2026-11-30', 'status' => 'off_track', 'summary' => 'Committees trained; one borehole failed.']));

    expect(progressPublic())
        ->summary->toBe('Committees trained; one borehole failed.')
        ->implementationStatus->toBe('Off track')
        ->and(ProgressUpdate::query()->count())->toBe(3);
});

it('shows the approver what the public page shows now beside the update', function () {
    $workshop = progressMilestone($this, 'Inception workshop held', '2026-02-10');
    progressApprove($this, progressSend($this, ['milestones' => [$workshop->id]]));
    $item = progressSend($this, ['period_start' => '2026-07-01', 'period_end' => '2026-11-30', 'status' => 'off_track', 'summary' => 'Drought delayed the drilling.']);

    $rows = array_map(
        fn ($field) => [$field->label, $field->publicNow, $field->proposed],
        app(ProgressUpdateApproval::class)->compare($item->latestRevision->snapshot, $this->project, null),
    );

    expect($rows)->toBe([
        ['Period', 'January to June 2026', 'July to November 2026'],
        ['Implementation status', 'On track', 'Off track'],
        ['Summary', 'Boreholes drilled in three counties.', 'Drought delayed the drilling.'],
        ['Milestones reached', 'Inception workshop held', 'None'],
    ]);
});

it('waits for a draft project to be published', function () {
    $draft = Project::factory()->create(['gef_project_id' => '9709']);
    progressApprove($this, progressSend($this, project: $draft));
    $item = progressSend($this, ['period_start' => '2026-07-01', 'period_end' => '2026-11-30', 'summary' => 'Committees trained.'], project: $draft);

    expect(app(ProgressUpdateApproval::class)->whatApprovingDoes($item->latestRevision->snapshot, $draft))
        ->toBe('GEF 9709 is a draft, so the public sees this update once the project is published.')
        // The public sees nothing of a draft, not even its earlier update.
        ->and(collect(app(ProgressUpdateApproval::class)->compare($item->latestRevision->snapshot, $draft, null))->pluck('publicNow')->filter()->all())->toBe([]);

    progressApprove($this, $item);

    expect(progressPublic('9709'))->toBeNull();

    app(ProjectPublishing::class)->publish($this->approver, $draft->fresh(), 'Checked.');

    expect(progressPublic('9709')?->summary)->toBe('Committees trained.')
        ->and(progressStatusShown('9709'))->toBe('On track');
});

it('can’t be approved once a milestone it reports is no longer done, until it is sent again', function () {
    $workshop = progressMilestone($this, 'Inception workshop held', '2026-02-10');
    $boreholes = progressMilestone($this, 'First boreholes drilled', '2026-05-20');
    $item = progressSend($this, ['milestones' => [$workshop->id, $boreholes->id]]);
    app(Milestones::class)->updateStatus($this->clerk, $boreholes->fresh(), MilestoneStatus::Planned);
    $this->approvals->take($this->approver, $item);

    expect($this->approvals->whyNotApprovable($item->fresh()))
        ->toBe('GEF 9708’s milestones changed since the update was sent: “First boreholes drilled” is no longer marked done. Return it, so it can be sent again as they are now.')
        ->and(fn () => $this->approvals->approve($this->approver, $item))->toThrow(ApprovalRefused::class, 'no longer marked done')
        ->and(ProgressUpdate::query()->exists())->toBeFalse();

    $this->approvals->returnForChanges($this->approver, $item, 'The drilling isn’t finished.');

    expect(fn () => $this->approvals->resubmit($this->clerk, $item->fresh()))
        ->toThrow(ApprovalRefused::class, '“First boreholes drilled” isn’t marked done. Mark it done in the Milestones tab first, or leave it out. Nothing was changed.');

    $this->approvals->resubmit($this->clerk, $item->fresh(), 'Left the boreholes out.', progressProposal(['milestones' => [$workshop->id]]));
    progressApprove($this, $item->fresh());

    expect(progressPublic()->milestones)->toBe(['Inception workshop held']);
});

it('sends a returned update again as it was, with the milestones’ names as they are now', function () {
    $workshop = progressMilestone($this, 'Inception workshop held', '2026-02-10');
    $item = progressSend($this, ['milestones' => [$workshop->id]]);
    $this->approvals->take($this->approver, $item);
    $this->approvals->returnForChanges($this->approver, $item, 'Name the county.');
    app(Milestones::class)->edit($this->clerk, $workshop->fresh(), 'Inception workshop held in Kitui', '2026-03-31');

    expect(app(ProgressUpdateApproval::class)->proposal($item->fresh()->latestRevision->snapshot))->toEqual(progressProposal(['milestones' => [$workshop->id]]));

    $this->approvals->resubmit($this->clerk, $item->fresh());

    expect(ProgressSnapshot::fromArray($item->fresh()->latestRevision->snapshot)->milestoneTitles())->toBe(['Inception workshop held in Kitui']);
});

it('can’t be approved if an update with a later period went public meanwhile', function () {
    $item = progressSend($this);

    // Not possible through Approvals, which holds one update per project at
    // a time; the check stands for any other way an update gets published.
    $approved = new ApprovalItem;
    $approved->forceFill([
        'kind' => ProgressUpdateApproval::KEY, 'project_id' => $this->project->id, 'subject_id' => 1, 'status' => ApprovalStatus::Approved,
        'revision_count' => 1, 'submitted_by' => $this->clerk->id, 'submitted_at' => now(),
        'reviewer_id' => $this->approver->id, 'taken_at' => now(), 'decided_by' => $this->approver->id, 'decided_at' => now(),
    ])->save();
    (new ProgressUpdate)->forceFill([
        'project_id' => $this->project->id, 'approval_item_id' => $approved->id, 'period_start' => '2026-07-01', 'period_end' => '2026-11-30',
        'summary' => 'Later.', 'milestones' => [], 'written_by' => $this->clerk->id, 'approved_by' => $this->approver->id, 'approved_at' => now(),
    ])->save();

    expect($this->approvals->whyNotApprovable($item))
        ->toBe('GEF 9708’s public page shows a later update now, for July to November 2026, so this one would never show. Return or reject it.');
});

it('refuses an update that isn’t valid, and changes nothing', function (array $changes, string $because) {
    $planned = progressMilestone($this, 'Water committees trained', null);
    $elsewhere = progressMilestone($this, 'Another project’s milestone', '2026-02-10', Project::factory()->create());
    $changes = array_map(fn (mixed $value) => match ($value) {
        'PLANNED' => [$planned->id],
        'ELSEWHERE' => [$elsewhere->id],
        default => $value,
    }, $changes);

    expect(fn () => progressSend($this, $changes))->toThrow(ApprovalRefused::class, $because)
        ->and(ApprovalItem::query()->exists())->toBeFalse();
})->with([
    'no start' => [['period_start' => null], 'Give the start of the period as a date. Nothing was changed.'],
    'not a date' => [['period_end' => '2026-02-30'], 'Give the end of the period as a date. Nothing was changed.'],
    'before the GEF' => [['period_start' => '1989-01-01'], 'The start of the period must be between 1 Jan 1991 and 31 Dec 2100. Nothing was changed.'],
    'not ended yet' => [['period_end' => '2026-12-31'], 'The end of the period can’t be in the future. Nothing was changed.'],
    'ends before it starts' => [['period_start' => '2026-06-01', 'period_end' => '2026-05-31'], 'The period must end on or after the day it starts. Nothing was changed.'],
    'a status not on the list' => [['status' => 'great'], 'Choose the status from the list, or leave it empty. Nothing was changed.'],
    'no summary' => [['summary' => " \n \x07 "], 'Write the summary: what the project did in the period. Nothing was changed.'],
    'a summary too long' => [['summary' => str_repeat('a', 5001)], 'The summary is longer than 5000 characters. Nothing was changed.'],
    'milestones that aren’t a list' => [['milestones' => 'all'], 'Choose the milestones from the list. Nothing was changed.'],
    'a milestone that isn’t an id' => [['milestones' => ['0']], 'Choose the milestones from the list. Nothing was changed.'],
    'too many milestones' => [['milestones' => range(1, 31)], 'Choose at most 30 milestones. Nothing was changed.'],
    'a milestone not done' => [['milestones' => 'PLANNED'], '“Water committees trained” isn’t marked done.'],
    'another project’s milestone' => [['milestones' => 'ELSEWHERE'], 'A milestone you chose isn’t on this project’s list any more. Choose them again. Nothing was changed.'],
]);

it('lets only staff who track the project send updates, and only approvers publish them', function () {
    $editor = progressStaff(Role::ContentEditor);
    $agencyStaff = progressStaff(Role::AgencyStaff, 'Juma Agency');

    expect(fn () => progressSend($this, user: $editor))->toThrow(AuthorizationException::class)
        ->and(fn () => progressSend($this, user: $agencyStaff))->toThrow(AuthorizationException::class);

    $this->project->assignedUsers()->attach($agencyStaff);
    $item = progressSend($this, user: $agencyStaff);

    expect($item->submitted_by)->toBe($agencyStaff->id)
        ->and(fn () => $this->approvals->take($this->clerk, $item))->toThrow(AuthorizationException::class);

    // The service checks too, whoever calls it.
    expect(fn () => app(ProgressUpdates::class)->publish($this->clerk, $this->project, $item, ProgressSnapshot::fromArray($item->latestRevision->snapshot)))
        ->toThrow(AuthorizationException::class)
        ->and(ProgressUpdate::query()->exists())->toBeFalse();
});

it('takes an update off the public site at once, with a reason, and shows the latest one left', function () {
    progressApprove($this, progressSend($this));
    progressApprove($this, progressSend($this, ['period_start' => '2026-07-01', 'period_end' => '2026-11-30', 'status' => 'off_track', 'summary' => 'Names a private landowner.']));
    [$first, $second] = ProgressUpdate::query()->orderBy('id')->get()->all();

    expect(fn () => app(ProgressUpdates::class)->takeOff($this->clerk, $second, 'Wrong.'))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ProgressUpdates::class)->takeOff($this->approver, $second, '  '))->toThrow(TrackingRefused::class, 'Give the reason. Nothing was changed.')
        ->and(progressPublic()->summary)->toBe('Names a private landowner.');

    app(ProgressUpdates::class)->takeOff($this->approver, $second, 'It names a private landowner.');

    expect(progressPublic()->summary)->toBe('Boreholes drilled in three counties.')
        ->and(progressStatusShown())->toBe('On track')
        ->and($second->fresh())
        ->taken_off_by->toBe($this->approver->id)
        ->taken_off_reason->toBe('It names a private landowner.')
        ->and(fn () => app(ProgressUpdates::class)->takeOff($this->approver, $second, 'Again.'))
        ->toThrow(TrackingRefused::class, 'Someone took this update off the public site already. Nothing was changed.');

    $audit = Activity::query()->where('event', AuditEvent::ProgressUpdateTakenOff->value)->sole();

    expect($audit->causer_id)->toBe($this->approver->id)
        ->and(AuditEntry::details($audit))->toBe('Period: July to November 2026; Reason: It names a private landowner.');

    app(ProgressUpdates::class)->takeOff($this->approver, $first, 'Out of date.');

    expect(progressPublic())->toBeNull()
        ->and(progressStatusShown())->toBeNull();
});

it('keeps what an update says in the database, and every update', function () {
    progressApprove($this, progressSend($this));
    $update = ProgressUpdate::query()->sole();
    $refused = fn (string $because, Closure $statement) => expect(fn () => DB::transaction($statement))->toThrow(QueryException::class, $because);
    $row = fn () => DB::table('progress_updates')->where('id', $update->id);

    $refused("What progress update {$update->id} says can't change", fn () => $row()->update(['summary' => 'Something else.']));
    $refused("What progress update {$update->id} says can't change", fn () => $row()->update(['approved_by' => $this->clerk->id]));
    $refused('Published progress updates are kept: DELETE', fn () => $row()->delete());
    $refused('Published progress updates are kept: TRUNCATE', fn () => DB::statement('truncate progress_updates cascade'));
    $refused('progress_updates_taken_off_valid', fn () => $row()->update(['taken_off_at' => now()]));
    $refused('progress_updates_period_valid', fn () => (new ProgressUpdate)->forceFill([
        ...$update->only(['project_id', 'summary', 'written_by', 'approved_by', 'approved_at']),
        'approval_item_id' => $update->approval_item_id, 'period_start' => '2026-06-30', 'period_end' => '2026-06-01', 'milestones' => [],
    ])->save());

    app(ProgressUpdates::class)->takeOff($this->approver, $update, 'Out of date.');

    $refused("Progress update {$update->id} was taken off the public site, so it can't change", fn () => $row()->update(['taken_off_reason' => 'Changed my mind.']));

    expect($update->fresh()->summary)->toBe('Boreholes drilled in three counties.');
});

it('refuses to roll back while updates exist', function () {
    progressApprove($this, progressSend($this));
    $migration = require database_path('migrations/2026_12_25_120000_create_progress_updates_table.php');

    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Projects have published progress updates, and rolling back would erase them. Nothing was changed.')
        ->and(ProgressUpdate::query()->count())->toBe(1);
});
