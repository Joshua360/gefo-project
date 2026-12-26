<?php

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\ApprovalInbox;
use App\Modules\BusinessProcesses\Approvals\ApprovalRefused;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Enums\ApprovalStep;
use App\Modules\BusinessProcesses\Models\ApprovalEvent;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Audit\AuditEntry;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Review\FieldDecisions;
use App\Modules\ProjectPortfolio\GefSync\Review\ProjectDecisions;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\EloquentPortfolioSummary;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectCatalog;
use App\Modules\ProjectPortfolio\Publishing\ProjectPublicationApproval;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\ProjectPortfolio\GefSync\FakeGefHosts;

/*
| Approvals (step 9a, F04): a project goes on the public site only once an OFP
| approver approves it. Approvers take an item, then approve, return or reject
| it; nobody approves what they sent (UJ6). What was sent is kept as it was,
| every step is in the item's history and the audit log, and the database
| refuses moves the workflow doesn't allow.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    $this->travelTo('2026-10-25 09:00:00');
    $this->hosts = FakeGefHosts::install();
    $this->clerk = approvalsStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->approver = approvalsStaff(Role::OfpApprover, 'Achieng Approver');
    $this->otherApprover = approvalsStaff(Role::OfpApprover, 'Otieno Approver');
    $this->approvals = app(Approvals::class);

    approvalsSync();
});

function approvalsStaff(Role $role, string $name = 'Staff member'): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

function approvalsSync(): void
{
    app(GefSync::class)->run(SyncTrigger::Console);
}

function approvalsProject(string $gefProjectId): Project
{
    return Project::query()->where('gef_project_id', $gefProjectId)->sole();
}

/** A clerk confirms the new project, so nothing about it waits in the review queue. */
function approvalsConfirmed(User $clerk, string $gefProjectId): Project
{
    $project = approvalsProject($gefProjectId);
    app(ProjectDecisions::class)->confirmNewProject($clerk, $project->openReviewItems()->sole(), $project->cycle, ['Biodiversity'], 'On the master list.');

    return approvalsProject($gefProjectId);
}

function approvalsSend(User $user, Project $project, ?string $note = null): ApprovalItem
{
    return app(Approvals::class)->submit($user, ProjectPublicationApproval::KEY, $project, $note);
}

/** GEF raises project 18's grant, so a change waits in the review queue. */
function approvalsGefRaisesGrant(object $test): SyncChange
{
    $test->hosts->files['kenya'] = str_replace('>725000  </value>', '>800000  </value>', $test->hosts->files['kenya']);
    approvalsSync();

    return approvalsProject('18')->openReviewItems()->sole();
}

/** @return list<string> */
function approvalsSteps(ApprovalItem $item): array
{
    return $item->events()->get()->map(fn (ApprovalEvent $event): string => $event->step->value)->all();
}

function approvalsAudit(AuditEvent $event): Activity
{
    return Activity::query()->where('event', $event->value)->latest('id')->firstOrFail();
}

it('sends a confirmed project for approval, with a copy of what the public would see', function () {
    $lewa = approvalsConfirmed($this->clerk, '18');

    $item = approvalsSend($this->clerk, $lewa, '  Checked against the agreement.  ');
    $revision = $item->latestRevision;
    $entry = approvalsAudit(AuditEvent::ApprovalSubmitted);

    expect($item->status)->toBe(ApprovalStatus::Submitted)
        ->and($item->kind)->toBe('project_publication')
        ->and($item->submitted_by)->toBe($this->clerk->id)
        ->and($item->revision_count)->toBe(1)
        ->and($revision->number)->toBe(1)
        ->and($revision->note)->toBe('Checked against the agreement.')
        ->and($revision->snapshot['gefId'])->toBe('18')
        ->and($revision->snapshot['title'])->toBe('Lewa Wildlife Conservancy')
        ->and($revision->snapshot['cycle'])->toBe('GEF-2')
        ->and($revision->snapshot['gefGrantUsd'])->toBe('725000.00')
        ->and($revision->snapshot)->not->toHaveKey('sourceAsOf')
        ->and(approvalsSteps($item))->toBe(['submitted'])
        ->and(approvalsProject('18')->visibility)->toBe(ProjectVisibility::Draft)
        ->and(app(EloquentPublicProjectCatalog::class)->findPublishedByGefId('18'))->toBeNull()
        ->and(AuditEntry::what($entry))->toBe('Sent something for approval')
        ->and(AuditEntry::by($entry))->toStartWith('Wanjiru Clerk')
        ->and(AuditEntry::about($entry))->toBe('GEF 18 · Lewa Wildlife Conservancy')
        ->and(AuditEntry::details($entry))->toBe("Item: #{$item->id}; Note: Checked against the agreement.; What: Publish a project");
});

it('refuses to send a project while the review queue has items about it, or once it is public', function () {
    expect(fn () => approvalsSend($this->clerk, approvalsProject('18')))
        ->toThrow(ApprovalRefused::class, 'GEF 18 has 1 item waiting in the review queue. Decide it first. Nothing was changed.');

    $lewa = approvalsConfirmed($this->clerk, '18');
    $lewa->forceFill(['visibility' => ProjectVisibility::Published, 'published_at' => now()])->save();

    expect(fn () => approvalsSend($this->clerk, $lewa))
        ->toThrow(ApprovalRefused::class, 'GEF 18 is on the public site already. Nothing was changed.')
        ->and(ApprovalItem::query()->count())->toBe(0)
        ->and(Activity::query()->where('event', AuditEvent::ApprovalSubmitted->value)->exists())->toBeFalse();
});

it('keeps one request per project until it is decided', function () {
    $lewa = approvalsConfirmed($this->clerk, '18');
    $item = approvalsSend($this->clerk, $lewa);

    expect(fn () => approvalsSend($this->approver, $lewa))
        ->toThrow(ApprovalRefused::class, "It is in Approvals already, as item #{$item->id}. Nothing was changed.")
        ->and(ApprovalItem::query()->count())->toBe(1);
});

it('lets those who decide the review queue send a project, and nobody else', function (Role $role, bool $allowed) {
    $lewa = approvalsConfirmed($this->clerk, '18');
    $user = approvalsStaff($role);
    $user->assignedProjects()->attach($lewa);

    $send = fn () => approvalsSend($user, $lewa);

    if ($allowed) {
        expect($send()->status)->toBe(ApprovalStatus::Submitted);
    } else {
        expect($send)->toThrow(AuthorizationException::class)
            ->and(ApprovalItem::query()->count())->toBe(0);
    }
})->with([
    'data clerk' => [Role::DataClerk, true],
    'OFP approver' => [Role::OfpApprover, true],
    'super admin' => [Role::SuperAdmin, true],
    'agency staff on the project' => [Role::AgencyStaff, false],
    'content editor' => [Role::ContentEditor, false],
]);

it('refuses a sender whose account was deactivated', function () {
    $lewa = approvalsConfirmed($this->clerk, '18');
    $this->clerk->forceFill(['deactivated_at' => now()])->save();

    expect(fn () => approvalsSend($this->clerk, $lewa))->toThrow(AuthorizationException::class);
});

it('publishes the project once an approver approves it, so the public site lists it and counts it', function () {
    $item = approvalsSend($this->clerk, approvalsConfirmed($this->clerk, '18'));

    $this->approvals->take($this->approver, $item);
    $this->travelTo('2026-10-26 10:30:00');
    $item = $this->approvals->approve($this->approver, $item, 'Matches the agreement.');

    $lewa = approvalsProject('18');

    expect($item->status)->toBe(ApprovalStatus::Approved)
        ->and($item->decided_by)->toBe($this->approver->id)
        ->and($item->decided_at?->toIso8601String())->toBe('2026-10-26T10:30:00+00:00')
        ->and($item->self_approved)->toBeFalse()
        ->and($lewa->visibility)->toBe(ProjectVisibility::Published)
        ->and($lewa->published_at?->toIso8601String())->toBe('2026-10-26T10:30:00+00:00')
        ->and(app(EloquentPublicProjectCatalog::class)->findPublishedByGefId('18')?->title)->toBe('Lewa Wildlife Conservancy')
        ->and(app(EloquentPortfolioSummary::class)->getSummary()->projectCount)->toBe(1)
        ->and(approvalsSteps($item))->toBe(['submitted', 'taken', 'approved'])
        ->and($item->events()->get()->last()?->text)->toBe('Matches the agreement.')
        ->and(AuditEntry::details(approvalsAudit(AuditEvent::ProjectPublished)))->toBe("Reason: Approved in Approvals, item #{$item->id}.")
        ->and(AuditEntry::by(approvalsAudit(AuditEvent::ApprovalApproved)))->toStartWith('Achieng Approver');
});

it('asks an approver to take an item before deciding it, and keeps it with one approver at a time', function () {
    $item = approvalsSend($this->clerk, approvalsConfirmed($this->clerk, '18'));

    expect(fn () => $this->approvals->approve($this->approver, $item))
        ->toThrow(ApprovalRefused::class, "Take item #{$item->id} to review first, so nobody else works on it at the same time. Nothing was changed.");

    $this->approvals->take($this->approver, $item);

    expect(fn () => $this->approvals->take($this->otherApprover, $item))
        ->toThrow(ApprovalRefused::class, "Item #{$item->id} is in review with Achieng Approver. Nothing was changed.")
        ->and(fn () => $this->approvals->approve($this->otherApprover, $item))
        ->toThrow(ApprovalRefused::class, "Item #{$item->id} is with Achieng Approver. Nothing was changed.")
        ->and(fn () => $this->approvals->putBack($this->otherApprover, $item))
        ->toThrow(ApprovalRefused::class, "Item #{$item->id} is with Achieng Approver. Nothing was changed.")
        ->and(fn () => $this->approvals->take($this->approver, $item))
        ->toThrow(ApprovalRefused::class, "You have item #{$item->id} already. Nothing was changed.");

    $item = $this->approvals->putBack($this->approver, $item);

    expect($item->status)->toBe(ApprovalStatus::Submitted)
        ->and($item->reviewer_id)->toBeNull();

    $item = $this->approvals->take($this->otherApprover, $item);
    $item = $this->approvals->approve($this->otherApprover, $item);

    expect($item->status)->toBe(ApprovalStatus::Approved)
        ->and(approvalsSteps($item))->toBe(['submitted', 'taken', 'put_back', 'taken', 'approved']);
});

it('lets nobody approve what they sent (four-eyes rule)', function () {
    $item = approvalsSend($this->approver, approvalsConfirmed($this->clerk, '18'));

    expect(fn () => $this->approvals->take($this->approver, $item))
        ->toThrow(ApprovalRefused::class, "You sent item #{$item->id}, so another approver decides it (four-eyes rule). Nothing was changed.")
        ->and($this->approvals->blockedByFourEyes($this->approver, $item))->toBeTrue()
        ->and($this->approvals->blockedByFourEyes($this->otherApprover, $item))->toBeFalse();

    // Sending it again after a return counts too.
    $this->approvals->take($this->otherApprover, $item);
    $this->approvals->returnForChanges($this->otherApprover, $item, 'Add the co-financing.');
    $this->approvals->resubmit($this->clerk, $item);

    expect(fn () => $this->approvals->take($this->approver, $item))->toThrow(ApprovalRefused::class, 'four-eyes rule');

    $this->approvals->take($this->otherApprover, $item);

    expect($this->approvals->approve($this->otherApprover, $item)->status)->toBe(ApprovalStatus::Approved);
});

it('lets a single approver approve what they sent only when the rule is switched off, and labels it', function () {
    config(['gef_approvals.four_eyes' => false]);
    $item = approvalsSend($this->approver, approvalsConfirmed($this->clerk, '18'));

    // Two approvers are active, so the rule still applies.
    expect(fn () => $this->approvals->take($this->approver, $item))->toThrow(ApprovalRefused::class, 'four-eyes rule');

    $this->otherApprover->forceFill(['deactivated_at' => now()])->save();

    $this->approvals->take($this->approver, $item);
    $item = $this->approvals->approve($this->approver, $item);

    expect($item->status)->toBe(ApprovalStatus::Approved)
        ->and($item->self_approved)->toBeTrue()
        ->and(approvalsProject('18')->visibility)->toBe(ProjectVisibility::Published)
        ->and(AuditEntry::details(approvalsAudit(AuditEvent::ApprovalApproved)))
        ->toBe("Item: #{$item->id}; What: Publish a project; Self approved: yes, the four-eyes rule was off");
});

it('keeps the rule on when the setting is on, even with a single approver', function () {
    $this->otherApprover->forceFill(['deactivated_at' => now()])->save();
    $item = approvalsSend($this->approver, approvalsConfirmed($this->clerk, '18'));

    expect(fn () => $this->approvals->take($this->approver, $item))->toThrow(ApprovalRefused::class, 'four-eyes rule');
});

it('returns an item with a reason, and publishes the fixed version once it is sent again', function () {
    $item = approvalsSend($this->clerk, approvalsConfirmed($this->clerk, '18'));
    $this->approvals->take($this->approver, $item);

    expect(fn () => $this->approvals->returnForChanges($this->approver, $item, '   '))
        ->toThrow(ApprovalRefused::class, 'Give a reason, so the people who sent it know what to change. Nothing was changed.');

    $item = $this->approvals->returnForChanges($this->approver, $item, 'GEF says the grant is 800,000. Check the review queue.');

    expect($item->status)->toBe(ApprovalStatus::Returned)
        ->and($item->decided_by)->toBe($this->approver->id)
        ->and(approvalsProject('18')->visibility)->toBe(ProjectVisibility::Draft)
        ->and(fn () => $this->approvals->approve($this->approver, $item))
        ->toThrow(ApprovalRefused::class, "Item #{$item->id} was returned for changes. Nothing was changed.");

    $change = approvalsGefRaisesGrant($this);

    expect(fn () => $this->approvals->resubmit($this->clerk, $item))
        ->toThrow(ApprovalRefused::class, 'GEF 18 has 1 item waiting in the review queue. Decide it first. Nothing was changed.');

    app(FieldDecisions::class)->acceptGef($this->clerk, $change, 'Matches the GEF website.');
    $item = $this->approvals->resubmit($this->clerk, $item, 'Took GEF’s new grant.');

    expect($item->status)->toBe(ApprovalStatus::Submitted)
        ->and($item->revision_count)->toBe(2)
        ->and($item->reviewer_id)->toBeNull()
        ->and($item->decided_by)->toBeNull()
        ->and($item->revisions()->pluck('snapshot')->map(fn (array $snapshot): string => $snapshot['gefGrantUsd'])->all())->toBe(['725000.00', '800000.00']);

    $this->approvals->take($this->approver, $item);
    $this->approvals->approve($this->approver, $item);

    expect(app(EloquentPublicProjectCatalog::class)->findPublishedByGefId('18')?->gefGrantUsd)->toBe('800000.00')
        ->and(approvalsSteps($item))->toBe(['submitted', 'taken', 'returned', 'resubmitted', 'taken', 'approved']);
});

it('won’t approve a project that changed after it was sent, and lets the approver return it', function () {
    $item = approvalsSend($this->clerk, approvalsConfirmed($this->clerk, '18'));
    $this->approvals->take($this->approver, $item);
    $change = approvalsGefRaisesGrant($this);

    expect(fn () => $this->approvals->approve($this->approver, $item))
        ->toThrow(ApprovalRefused::class, 'GEF 18 has 1 item waiting in the review queue. Decide it first. Nothing was changed.');

    app(FieldDecisions::class)->acceptGef($this->clerk, $change, 'Matches the GEF website.');

    expect($this->approvals->whyNotApprovable($item->fresh()))->toContain('(GEF grant)')
        ->and(fn () => $this->approvals->approve($this->approver, $item))
        ->toThrow(ApprovalRefused::class, 'GEF 18 changed after it was sent (GEF grant), so the public would see something nobody approved. Return it, so it can be sent again as it is now. Nothing was changed.')
        ->and(approvalsProject('18')->visibility)->toBe(ProjectVisibility::Draft);

    expect($this->approvals->returnForChanges($this->approver, $item, 'GEF changed the grant. Send it again.')->status)->toBe(ApprovalStatus::Returned);
});

it('rejects an item for good, and the project can be sent again as a new item', function () {
    $lewa = approvalsConfirmed($this->clerk, '18');
    $item = approvalsSend($this->clerk, $lewa);
    $this->approvals->take($this->approver, $item);

    expect(fn () => $this->approvals->reject($this->approver, $item, ''))->toThrow(ApprovalRefused::class, 'Give a reason');

    $item = $this->approvals->reject($this->approver, $item, 'The OFP asked to wait for the new agreement.');

    expect($item->status)->toBe(ApprovalStatus::Rejected)
        ->and(approvalsProject('18')->visibility)->toBe(ProjectVisibility::Draft)
        ->and(fn () => $this->approvals->resubmit($this->clerk, $item))
        ->toThrow(ApprovalRefused::class, "Item #{$item->id} was rejected. Nothing was changed.")
        ->and(fn () => $this->approvals->withdraw($this->clerk, $item))
        ->toThrow(ApprovalRefused::class, "Item #{$item->id} was rejected. Nothing was changed.")
        ->and(fn () => $this->approvals->take($this->approver, $item))
        ->toThrow(ApprovalRefused::class, "Item #{$item->id} was rejected. Nothing was changed.")
        ->and(AuditEntry::details(approvalsAudit(AuditEvent::ApprovalRejected)))
        ->toBe("Item: #{$item->id}; What: Publish a project; Reason: The OFP asked to wait for the new agreement.");

    $again = approvalsSend($this->clerk, $lewa);

    expect($again->id)->not->toBe($item->id)
        ->and($again->status)->toBe(ApprovalStatus::Submitted);
});

it('lets those who sent an item withdraw it before review or after a return, and nobody else', function () {
    $lewa = approvalsConfirmed($this->clerk, '18');
    $otherClerk = approvalsStaff(Role::DataClerk, 'Kamau Clerk');
    $item = approvalsSend($this->clerk, $lewa);

    expect(fn () => $this->approvals->withdraw($otherClerk, $item))
        ->toThrow(ApprovalRefused::class, "Only someone who sent item #{$item->id} can withdraw it. Nothing was changed.")
        ->and(fn () => $this->approvals->withdraw($this->approver, $item))
        ->toThrow(ApprovalRefused::class, 'Only someone who sent');

    $this->approvals->take($this->approver, $item);

    expect(fn () => $this->approvals->withdraw($this->clerk, $item))
        ->toThrow(ApprovalRefused::class, "Item #{$item->id} is in review with Achieng Approver. Nothing was changed.");

    $this->approvals->returnForChanges($this->approver, $item, 'Not yet.');
    $item = $this->approvals->withdraw($this->clerk, $item, 'The OFP will send it later.');

    expect($item->status)->toBe(ApprovalStatus::Withdrawn)
        ->and($item->decided_by)->toBeNull()
        ->and(approvalsSteps($item))->toBe(['submitted', 'taken', 'returned', 'withdrawn'])
        ->and(approvalsSend($otherClerk, $lewa)->status)->toBe(ApprovalStatus::Submitted);
});

it('lets an approver take over an item held by an approver whose account was deactivated', function () {
    $item = approvalsSend($this->clerk, approvalsConfirmed($this->clerk, '18'));
    $this->approvals->take($this->approver, $item);

    expect(fn () => $this->approvals->take($this->otherApprover, $item))->toThrow(ApprovalRefused::class, 'is in review with');

    $this->approver->forceFill(['deactivated_at' => now()])->save();
    $item = $this->approvals->take($this->otherApprover, $item);

    expect($item->reviewer_id)->toBe($this->otherApprover->id)
        ->and($this->approvals->approve($this->otherApprover, $item)->status)->toBe(ApprovalStatus::Approved);
});

it('refuses deciders who may not approve, or don’t reach the project', function () {
    $item = approvalsSend($this->clerk, approvalsConfirmed($this->clerk, '18'));
    $agency = approvalsStaff(Role::AgencyStaff);

    expect(fn () => $this->approvals->take($this->clerk, $item))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->approvals->take($agency, $item))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->approvals->withdraw($agency, $item))->toThrow(AuthorizationException::class)
        ->and($item->fresh()?->status)->toBe(ApprovalStatus::Submitted);
});

it('keeps notes and reasons under 1000 characters', function (string $step) {
    $item = approvalsSend($this->clerk, approvalsConfirmed($this->clerk, '18'));
    $this->approvals->take($this->approver, $item);
    $long = str_repeat('a', 1001);

    expect(fn () => match ($step) {
        'approve' => $this->approvals->approve($this->approver, $item, $long),
        'return' => $this->approvals->returnForChanges($this->approver, $item, $long),
        'reject' => $this->approvals->reject($this->approver, $item, $long),
        'send' => approvalsSend($this->clerk, approvalsConfirmed($this->clerk, '10589'), $long),
    })->toThrow(ApprovalRefused::class, 'The text is longer than 1000 characters. Nothing was changed.');

    expect($item->fresh()?->status)->toBe(ApprovalStatus::InReview);
})->with(['approve', 'return', 'reject', 'send']);

it('refuses, in the database too, moves the workflow doesn’t allow and changes to what was sent', function () {
    $item = approvalsSend($this->clerk, approvalsConfirmed($this->clerk, '18'));
    // Each statement must fail for the reason given, not for any other.
    $refused = fn (string $because, Closure $statement) => expect(fn () => DB::transaction($statement))->toThrow(QueryException::class, $because);
    $row = fn () => DB::table('approval_items')->where('id', $item->id);

    // Straight from waiting to approved, without a reviewer.
    $refused("can't move from submitted to approved", fn () => $row()->update(['status' => 'approved']));
    // What it is about.
    $refused("is about can't change", fn () => $row()->update(['project_id' => approvalsProject('10589')->id]));
    // A second request for the same project.
    $refused('approval_items_one_active', fn () => DB::table('approval_items')->insert([
        'kind' => 'project_publication', 'project_id' => $item->project_id, 'status' => 'submitted', 'revision_count' => 1,
        'submitted_by' => $this->clerk->id, 'submitted_at' => now(),
    ]));
    // What was sent, and the history.
    $refused('UPDATE on approval_revisions is not allowed', fn () => DB::table('approval_revisions')->where('approval_item_id', $item->id)->update(['snapshot' => '{"title": "Something else"}']));
    $refused('DELETE on approval_revisions is not allowed', fn () => DB::table('approval_revisions')->where('approval_item_id', $item->id)->delete());
    $refused('DELETE on approval_events is not allowed', fn () => DB::table('approval_events')->where('approval_item_id', $item->id)->delete());
    $refused('approval_events_reason_given', fn () => DB::table('approval_events')->insert([
        'approval_item_id' => $item->id, 'step' => 'returned', 'user_id' => $this->approver->id, 'revision' => 1, 'created_at' => now(),
    ]));

    $this->approvals->take($this->approver, $item);

    // Withdrawn while an approver has it.
    $refused("can't move from in_review to withdrawn", fn () => $row()->update(['status' => 'withdrawn']));

    $this->approvals->approve($this->approver, $item);

    // A decided item stays as it is, and is never deleted.
    $refused('was decided (approved)', fn () => $row()->update(['status' => 'in_review']));
    $refused('was decided (approved)', fn () => $row()->update(['self_approved' => true]));
    $refused('was decided (approved)', fn () => $row()->update(['decided_at' => now()->subYear()]));
    $refused('DELETE on approval_items is not allowed', fn () => $row()->delete());

    expect($item->fresh()?->status)->toBe(ApprovalStatus::Approved)
        ->and($item->revisions()->sole()->snapshot['title'])->toBe('Lewa Wildlife Conservancy')
        ->and(approvalsSteps($item))->toBe(['submitted', 'taken', 'approved']);
});

it('shows approvers every item on the projects they reach, and senders the items they may send', function () {
    $lewa = approvalsSend($this->clerk, approvalsConfirmed($this->clerk, '18'));
    $naivasha = approvalsSend($this->clerk, approvalsConfirmed($this->clerk, '10589'));
    $this->approvals->take($this->approver, $naivasha);
    $this->approvals->returnForChanges($this->approver, $naivasha, 'Check the dates.');
    $inbox = app(ApprovalInbox::class);
    $agency = approvalsStaff(Role::AgencyStaff);
    $agency->assignedProjects()->attach($lewa->project_id);

    expect($inbox->itemsFor($this->approver)->pluck('id')->sort()->values()->all())->toBe([$lewa->id, $naivasha->id])
        ->and($inbox->itemsFor($this->clerk)->count())->toBe(2)
        ->and($inbox->itemsFor($agency)->count())->toBe(0)
        ->and($inbox->itemsFor(approvalsStaff(Role::ContentEditor))->count())->toBe(0)
        // Approvers: what nobody has taken. Senders: what came back to them.
        ->and($inbox->waitingFor($this->approver))->toBe(1)
        ->and($inbox->waitingFor($this->clerk))->toBe(1)
        ->and($inbox->waitingFor(approvalsStaff(Role::DataClerk)))->toBe(0)
        ->and($this->approver->can('view', $lewa))->toBeTrue()
        ->and($agency->can('view', $lewa))->toBeFalse()
        ->and($this->clerk->can('decide', $lewa))->toBeFalse();

    // A sender who reaches only some projects sees only the items on those
    // (agency staff send progress updates from step 9c).
    $agency->givePermissionTo(Permission::SyncResolve->value);
    $agency = $agency->fresh();

    expect($inbox->itemsFor($agency)->pluck('id')->all())->toBe([$lewa->id])
        ->and($inbox->waitingFor($agency))->toBe(0)
        ->and($agency->can('view', $lewa))->toBeTrue()
        ->and($agency->can('view', $naivasha))->toBeFalse();
});

it('records each step in the history and the audit log with the reason or note', function () {
    $item = approvalsSend($this->clerk, approvalsConfirmed($this->clerk, '18'), 'Ready.');
    $this->approvals->take($this->approver, $item);
    $this->approvals->returnForChanges($this->approver, $item, 'Check the dates.');
    $this->approvals->resubmit($this->clerk, $item, 'Dates checked.');

    $events = $item->events()->get();

    expect($events->map(fn (ApprovalEvent $event): array => [$event->step, $event->user_id, $event->revision, $event->text])->all())->toBe([
        [ApprovalStep::Submitted, $this->clerk->id, 1, 'Ready.'],
        [ApprovalStep::Taken, $this->approver->id, 1, null],
        [ApprovalStep::Returned, $this->approver->id, 1, 'Check the dates.'],
        [ApprovalStep::Resubmitted, $this->clerk->id, 2, 'Dates checked.'],
    ])
        ->and(Activity::query()->whereIn('event', [
            AuditEvent::ApprovalSubmitted->value, AuditEvent::ApprovalTaken->value,
            AuditEvent::ApprovalReturned->value, AuditEvent::ApprovalResubmitted->value,
        ])->count())->toBe(4)
        ->and(AuditEntry::details(approvalsAudit(AuditEvent::ApprovalReturned)))->toBe("Item: #{$item->id}; What: Publish a project; Reason: Check the dates.");
});
