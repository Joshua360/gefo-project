<?php

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Models\RiskFlag;
use App\Modules\AnalyticsIntelligence\Models\UpdateRequest;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskDigest;
use App\Modules\AnalyticsIntelligence\UpdateRequests\UpdateRequestRecipients;
use App\Modules\AnalyticsIntelligence\UpdateRequests\UpdateRequestRefused;
use App\Modules\AnalyticsIntelligence\UpdateRequests\UpdateRequests;
use App\Modules\BusinessProcesses\Enums\DeliveryStatus;
use App\Modules\BusinessProcesses\Enums\NoticeType;
use App\Modules\BusinessProcesses\Models\NoticeDelivery;
use App\Modules\IdentityAdministration\Audit\AuditEntry;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\AgencySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;

/*
| Requests for an update (step 10d, S10): an approver asks the agency staff
| who reach a flagged project for an update by a due date, in their bell
| and by email. One of them marks it done, saying what they updated, and
| the approver hears back. One open request per project; the database
| keeps every request as it was sent.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    // 09:00 in Nairobi.
    $this->travelTo('2026-12-26 06:00:00');
    $this->undp = Agency::query()->where('code', 'UNDP')->sole();
    $this->unep = Agency::query()->where('code', 'UNEP')->sole();
    $this->approver = requestStaff(Role::OfpApprover, 'Achieng Approver');
    $this->otherApprover = requestStaff(Role::OfpApprover, 'Otieno Approver');
    $this->clerk = requestStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->wanjiku = requestStaff(Role::AgencyStaff, 'Wanjiku Agency', $this->undp);
    $this->baraka = requestStaff(Role::AgencyStaff, 'Baraka Agency', $this->undp);
    $this->elsewhere = requestStaff(Role::AgencyStaff, 'Njeri Elsewhere', $this->unep);
    $gone = requestStaff(Role::AgencyStaff, 'Gone Agency', $this->undp);
    $gone->forceFill(['deactivated_at' => now()])->save();
    // Past mid-term with nothing disbursed: flagged.
    $this->lake = Project::factory()->implementedBy($this->undp)->create([
        'gef_project_id' => '9708',
        'gef_title' => 'Lake Victoria basin',
        'gef_start_date' => '2023-07-01',
        'gef_end_date' => '2027-07-01',
        'gef_grant_usd' => '4000000.00',
    ]);
    $this->mail = mailServerCaptures();
    $this->requests = app(UpdateRequests::class);
});

function requestStaff(Role $role, string $name, ?Agency $agency = null): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    if ($agency !== null) {
        $user->agencies()->attach($agency);
    }

    return $user;
}

function requestSend(object $test, ?Project $project = null, string $dueOn = '2027-01-09'): UpdateRequest
{
    return $test->requests->send($test->approver, $project ?? $test->lake, 'Please record the latest disbursement.', $dueOn);
}

function requestFlag(Project $project, string $rule, string $reason, bool $cleared = false): void
{
    (new RiskFlag)->forceFill([
        'project_id' => $project->id,
        'rule' => $rule,
        'reason' => $reason,
        'raised_at' => now(),
        'checked_at' => now(),
        'cleared_at' => $cleared ? now() : null,
        'cleared_note' => $cleared ? 'No longer a risk.' : null,
    ])->save();
}

/** @return list<string> who got each notice of this kind, by name */
function requestNoticesTo(NoticeType $type): array
{
    return NoticeDelivery::query()->where('notice', $type->value)->orderBy('id')->get()
        ->map(fn (NoticeDelivery $delivery): string => $delivery->user->name)
        ->sort()->values()->all();
}

/** @return list<Email> */
function requestEmails(object $test, string $subjectStart): array
{
    return collect($test->mail->messages())
        ->map(fn (SentMessage $sent): Email => $sent->getOriginalMessage() instanceof Email ? $sent->getOriginalMessage() : throw new LogicException('Not an email.'))
        ->filter(fn (Email $email): bool => str_starts_with((string) $email->getSubject(), $subjectStart))
        ->values()
        ->all();
}

function requestAudit(AuditEvent $event): Activity
{
    return Activity::query()->where('event', $event->value)->latest('id')->firstOrFail();
}

it('sends the request to the agency staff who reach the project, in the bell and by email', function () {
    $request = requestSend($this);

    $delivery = NoticeDelivery::query()->where('notice', NoticeType::UpdateRequested->value)->where('user_id', $this->wanjiku->id)->sole();

    expect($request->fresh()?->only(['project_id', 'requested_by', 'message', 'due_on', 'answered_at']))->toBe([
        'project_id' => $this->lake->id,
        'requested_by' => $this->approver->id,
        'message' => 'Please record the latest disbursement.',
        'due_on' => '2027-01-09',
        'answered_at' => null,
    ])
        ->and(requestNoticesTo(NoticeType::UpdateRequested))->toBe(['Baraka Agency', 'Wanjiku Agency'])
        ->and(app(UpdateRequestRecipients::class)->agencyStaff($this->lake)->pluck('name')->all())->toBe(['Baraka Agency', 'Wanjiku Agency'])
        ->and($delivery->subject)->toBe('Update requested: GEF 9708 Lake Victoria basin, due 9 Jan 2027')
        ->and($delivery->lines())->toBe([
            'Achieng Approver asks for an update on GEF 9708 Lake Victoria basin by 9 Jan 2027.',
            'Their message: Please record the latest disbursement.',
            'Bring the project’s data up to date in the portal, then mark the request done on the project’s Update requests tab, saying what you updated.',
        ])
        ->and($delivery->url)->toBe("/admin/projects/{$this->lake->id}")
        ->and($delivery->in_app_status)->toBe(DeliveryStatus::Sent)
        ->and($delivery->email_status)->toBe(DeliveryStatus::Sent)
        ->and($this->wanjiku->notifications()->count())->toBe(1)
        ->and(requestEmails($this, 'Update requested'))->toHaveCount(2)
        ->and(requestAudit(AuditEvent::UpdateRequested)->causer_id)->toBe($this->approver->id)
        ->and(AuditEntry::details(requestAudit(AuditEvent::UpdateRequested)))->toBe("Due: 9 Jan 2027; Request: #{$request->id}");
});

it('drafts the message from the project’s open flags', function () {
    expect($this->requests->suggestedMessage($this->lake))->toBe(
        'Please bring this project’s data up to date in the portal. Open risk flags: Low disbursement at mid-term: Past mid-term (halfway between 1 Jul 2023 and 1 Jul 2027 is 30 Jun 2025), and neither the agency nor GEF’s files record any disbursement: 0.0% of the USD 4,000,000.00 grant, under 50%.',
    );
});

it('drafts from the open flags only, cut to what a message may hold', function () {
    requestFlag($this->lake, 'delayed_milestones', 'A milestone was late.', cleared: true);
    requestFlag($this->lake, 'poor_pir_ratings', str_repeat('Rated poorly. ', 200));

    $draft = $this->requests->suggestedMessage($this->lake);

    expect(mb_strlen($draft))->toBe(2000)
        ->and($draft)->toStartWith('Please bring this project’s data up to date in the portal. Open risk flags: Low disbursement at mid-term: Past mid-term')
        ->and($draft)->toEndWith('…')
        ->and($draft)->not->toContain('A milestone was late.')
        ->and($this->requests->send($this->approver, $this->lake, $draft, '2027-01-09')->message)->toBe($draft);
});

it('asks only about a flagged project, with someone to ask, and once at a time', function () {
    $calm = Project::factory()->implementedBy($this->undp)->create(['gef_start_date' => '2026-01-01', 'gef_end_date' => '2030-01-01']);
    requestFlag($calm, 'delayed_milestones', 'A milestone was late.', cleared: true);
    $unstaffed = Project::factory()->create(['gef_start_date' => '2020-01-01', 'gef_end_date' => '2024-01-01']);
    // Its agency's only staff account is deactivated.
    $forest = Project::factory()->implementedBy($this->unep)->create(['gef_start_date' => '2020-01-01', 'gef_end_date' => '2024-01-01']);
    $this->elsewhere->forceFill(['deactivated_at' => now()])->save();

    expect(fn () => requestSend($this, $calm))->toThrow(UpdateRequestRefused::class, 'The project has no open risk flags, so there is nothing to ask about. Nothing was sent.')
        ->and(fn () => requestSend($this, $unstaffed))->toThrow(UpdateRequestRefused::class, 'Nobody at the project’s agencies has an account yet, so nobody can be asked. Invite its agency staff first. Nothing was sent.')
        ->and(fn () => requestSend($this, $forest))->toThrow(UpdateRequestRefused::class, 'Nobody at the project’s agencies has an account yet')
        ->and($this->requests->whyCannotSend($this->lake))->toBeNull();

    requestSend($this);

    expect(fn () => requestSend($this, dueOn: '2027-02-01'))->toThrow(UpdateRequestRefused::class, 'A request is open already, due 9 Jan 2027. Another can be sent once it is marked done. Nothing was sent.')
        ->and(UpdateRequest::query()->count())->toBe(1)
        ->and(NoticeDelivery::query()->where('notice', NoticeType::UpdateRequested->value)->count())->toBe(2);
});

it('checks the message and the due date, in Nairobi', function (?string $message, string $dueOn, string $why) {
    // 01:00 on 27 December in Nairobi, still the 26th in UTC.
    $this->travelTo('2026-12-26 22:00:00');

    expect(fn () => $this->requests->send($this->approver, $this->lake, $message, $dueOn))->toThrow(UpdateRequestRefused::class, $why)
        ->and(UpdateRequest::query()->count())->toBe(0);
})->with([
    'no message' => ['  ', '2027-01-09', 'Give the message. Nothing was changed.'],
    'too long' => [str_repeat('a', 2001), '2027-01-09', 'The message is longer than 2000 characters. Nothing was changed.'],
    'not a date' => ['Please update.', 'soon', 'Give the due date as a date. Nothing was changed.'],
    'today in Nairobi' => ['Please update.', '2026-12-27', 'The due date must be after today and no later than 27 Dec 2027. Nothing was changed.'],
    'more than a year ahead' => ['Please update.', '2027-12-28', 'The due date must be after today and no later than 27 Dec 2027.'],
]);

it('accepts a due date from tomorrow to a year ahead', function () {
    $tana = Project::factory()->implementedBy($this->undp)->create(['gef_start_date' => '2020-01-01', 'gef_end_date' => '2024-01-01']);

    expect(requestSend($this, dueOn: '2026-12-27')->due_on)->toBe('2026-12-27')
        ->and(requestSend($this, $tana, '2027-12-26')->due_on)->toBe('2027-12-26');
});

it('lets only those who may ask send a request, about projects they reach', function (string $who) {
    $user = match ($who) {
        'clerk' => $this->clerk,
        'agency staff' => $this->wanjiku,
        'approver without the permission' => $this->approver,
        'approver who can’t reach it' => $this->approver,
    };

    if ($who === 'approver without the permission') {
        PermissionModel::query()->where('name', Permission::UpdatesRequest->value)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    if ($who === 'approver who can’t reach it') {
        Spatie\Permission\Models\Role::findByName(Role::OfpApprover->value)->revokePermissionTo(Permission::ProjectsAccessAll->value);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    expect(fn () => $this->requests->send($user, $this->lake, 'Please update.', '2027-01-09'))->toThrow(AuthorizationException::class)
        ->and(UpdateRequest::query()->count())->toBe(0);
})->with(['clerk', 'agency staff', 'approver without the permission', 'approver who can’t reach it']);

it('lets the super admin send one too', function () {
    $admin = requestStaff(Role::SuperAdmin, 'Kamau Admin');

    expect($this->requests->send($admin, $this->lake, 'Please update.', '2027-01-09')->requested_by)->toBe($admin->id);
});

it('marks a request done with what was updated, and tells the approver who asked', function () {
    $request = requestSend($this);
    $this->travelTo('2027-01-04 07:30:00');

    $this->requests->markDone($this->wanjiku, $request, 'Recorded the disbursement to 30 September.');

    $done = $request->fresh();
    $delivery = NoticeDelivery::query()->where('notice', NoticeType::UpdateRequestDone->value)->sole();

    expect($done?->answered_by)->toBe($this->wanjiku->id)
        ->and($done?->answer)->toBe('Recorded the disbursement to 30 September.')
        ->and($done?->answered_at?->toIso8601String())->toBe('2027-01-04T07:30:00+00:00')
        ->and($delivery->user_id)->toBe($this->approver->id)
        ->and($delivery->subject)->toBe('Update done: GEF 9708 Lake Victoria basin')
        ->and($delivery->lines())->toBe([
            'Wanjiku Agency marked done the request for an update on GEF 9708 Lake Victoria basin that Achieng Approver sent on 26 Dec 2026, due 9 Jan 2027.',
            'What they updated: Recorded the disbursement to 30 September.',
            'The request: Please record the latest disbursement.',
        ])
        ->and($delivery->url)->toBe("/admin/projects/{$this->lake->id}")
        ->and(requestEmails($this, 'Update done'))->toHaveCount(1)
        ->and(requestAudit(AuditEvent::UpdateRequestDone)->causer_id)->toBe($this->wanjiku->id)
        ->and($this->requests->whyCannotSend($this->lake))->toBeNull();
});

it('tells the other approvers when the one who asked can no longer act on it', function () {
    $request = requestSend($this);
    $this->approver->forceFill(['deactivated_at' => now()])->save();

    $this->requests->markDone($this->baraka, $request, 'Added the milestones.');

    expect(requestNoticesTo(NoticeType::UpdateRequestDone))->toBe(['Otieno Approver']);
});

it('tells only the approvers who reach the project when the one who asked no longer does', function () {
    $request = requestSend($this);
    requestStaff(Role::OfpApprover, 'Kamau Approver');
    // Approvers lose access to every project; Otieno is assigned this one.
    Spatie\Permission\Models\Role::findByName(Role::OfpApprover->value)->revokePermissionTo(Permission::ProjectsAccessAll->value);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->lake->assignedUsers()->attach($this->otherApprover);

    $this->requests->markDone($this->baraka, $request, 'Added the milestones.');

    expect(requestNoticesTo(NoticeType::UpdateRequestDone))->toBe(['Otieno Approver']);
});

it('shows a request to those who may ask or answer on its project, and to nobody else', function () {
    $request = requestSend($this);
    $readers = ['approver' => $this->approver, 'agency staff' => $this->wanjiku, 'staff of another agency' => $this->elsewhere, 'clerk' => $this->clerk];

    expect(array_map(fn (User $user): bool => Gate::forUser($user)->allows('view', $request), $readers))
        ->toBe(['approver' => true, 'agency staff' => true, 'staff of another agency' => false, 'clerk' => false]);
});

it('lets only the agency staff who reach the project mark it done', function (string $who) {
    $request = requestSend($this);
    $user = match ($who) {
        'staff of another agency' => $this->elsewhere,
        'clerk' => $this->clerk,
        'approver' => $this->approver,
    };

    expect(fn () => $this->requests->markDone($user, $request, 'Done.'))->toThrow(AuthorizationException::class)
        ->and($request->fresh()?->isOpen())->toBeTrue();
})->with(['staff of another agency', 'clerk', 'approver']);

it('marks a request done once, and needs a note', function () {
    $request = requestSend($this);
    // The request as another page showed it, before it was marked done.
    $shown = UpdateRequest::query()->findOrFail($request->id);

    expect(fn () => $this->requests->markDone($this->wanjiku, $request, ' '))->toThrow(UpdateRequestRefused::class, 'Give the note on what you updated. Nothing was changed.');

    $this->requests->markDone($this->wanjiku, $request, 'Updated the ratings.');

    expect(fn () => $this->requests->markDone($this->baraka, $shown, 'Me too.'))
        ->toThrow(UpdateRequestRefused::class, 'This request was marked done already, by Wanjiku Agency on 26 Dec 2026. Nothing was changed.')
        ->and($request->fresh()?->answer)->toBe('Updated the ratings.')
        ->and(NoticeDelivery::query()->where('notice', NoticeType::UpdateRequestDone->value)->count())->toBe(1);
});

it('sends the notices once the request is committed, and none when it is rolled back', function () {
    DB::transaction(function () {
        requestSend($this);

        expect(NoticeDelivery::query()->count())->toBe(0);
    });

    expect(NoticeDelivery::query()->count())->toBe(2);

    $request = UpdateRequest::query()->sole();

    try {
        DB::transaction(function () use ($request) {
            $this->requests->markDone($this->wanjiku, $request, 'Done.');

            throw new RuntimeException('Something else went wrong.');
        });
    } catch (RuntimeException) {
        // Rolled back, answer and all.
    }

    expect($request->fresh()?->isOpen())->toBeTrue()
        ->and(NoticeDelivery::query()->where('notice', NoticeType::UpdateRequestDone->value)->count())->toBe(0);
});

it('keeps every request as it was sent', function () {
    $request = requestSend($this);
    $update = fn (array $values) => fn () => DB::transaction(fn () => DB::table('update_requests')->where('id', $request->id)->update($values));

    expect($update(['message' => 'Something else.']))->toThrow(QueryException::class, "Request {$request->id} keeps what it asked, of whom and by when")
        ->and($update(['due_on' => '2027-02-01']))->toThrow(QueryException::class, 'keeps what it asked')
        ->and($update(['requested_by' => $this->otherApprover->id]))->toThrow(QueryException::class, 'keeps what it asked')
        ->and($update(['answered_at' => now()]))->toThrow(QueryException::class, 'update_requests_answered_together')
        ->and(fn () => DB::transaction(fn () => DB::table('update_requests')->where('id', $request->id)->delete()))
        ->toThrow(QueryException::class, 'Requests for an update are kept: DELETE on update_requests is not allowed')
        ->and(fn () => DB::transaction(fn () => DB::statement('truncate update_requests')))
        ->toThrow(QueryException::class, 'Requests for an update are kept: TRUNCATE')
        ->and(fn () => DB::transaction(fn () => DB::table('update_requests')->insert([
            'project_id' => $this->lake->id, 'requested_by' => $this->approver->id, 'message' => 'Again.', 'due_on' => '2027-01-09', 'created_at' => now(), 'updated_at' => now(),
        ])))->toThrow(UniqueConstraintViolationException::class, 'update_requests_one_open')
        ->and(fn () => DB::transaction(fn () => DB::table('update_requests')->insert([
            'project_id' => Project::factory()->create()->id, 'requested_by' => $this->approver->id, 'message' => '   ', 'due_on' => '2027-01-09', 'created_at' => now(), 'updated_at' => now(),
        ])))->toThrow(QueryException::class, 'update_requests_message_present')
        ->and($update(['answered_at' => now(), 'answered_by' => $this->wanjiku->id, 'answer' => '   ']))->toThrow(QueryException::class, 'update_requests_answer_present')
        ->and($update(['answered_at' => now()->subDay(), 'answered_by' => $this->wanjiku->id, 'answer' => 'Done.']))->toThrow(QueryException::class, 'update_requests_answered_after_sent');

    $this->requests->markDone($this->wanjiku, $request, 'Done.');

    expect($update(['answer' => 'Something else.']))->toThrow(QueryException::class, "Request {$request->id} was marked done, so it can't change");
});

function requestSummaryLine(User $approver): ?string
{
    return collect(NoticeDelivery::query()->where('notice', NoticeType::RiskDigest->value)->where('user_id', $approver->id)->sole()->lines())
        ->first(fn (string $line): bool => str_starts_with($line, 'Update requests:'));
}

it('counts the open and overdue requests in the approvers’ weekly summary', function () {
    $flagged = ['gef_start_date' => '2020-01-01', 'gef_end_date' => '2024-01-01'];
    $tana = Project::factory()->implementedBy($this->undp)->create($flagged);
    $forest = Project::factory()->implementedBy($this->unep)->create($flagged);
    requestSend($this);
    $this->requests->markDone($this->wanjiku, requestSend($this, $tana), 'Added the milestones.');
    requestSend($this, $forest, '2027-01-20');
    // Achieng now reaches only the Lake and Tana projects; Otieno none.
    Spatie\Permission\Models\Role::findByName(Role::OfpApprover->value)->revokePermissionTo(Permission::ProjectsAccessAll->value);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->approver->assignedProjects()->attach([$this->lake->id, $tana->id]);
    // Monday 11 January 2027, 07:00 in Nairobi: two days past due.
    $this->travelTo('2027-01-11 04:00:00');

    app(RiskDigest::class)->send();

    expect(requestSummaryLine($this->approver))->toBe('Update requests: 1 open, 1 of them overdue.')
        ->and(requestSummaryLine($this->otherApprover))->toBe('Update requests: none open.');
});

it('tells overdue from due by the date in Nairobi', function () {
    $tana = Project::factory()->implementedBy($this->undp)->create(['gef_start_date' => '2020-01-01', 'gef_end_date' => '2024-01-01']);
    requestSend($this);
    requestSend($this, $tana, '2027-01-10');
    // 01:00 on Sunday 10 January in Nairobi, still the 9th in UTC: the Lake request is a day late, the Tana one due today.
    $this->travelTo('2027-01-09 22:00:00');

    app(RiskDigest::class)->send();

    expect(requestSummaryLine($this->approver))->toBe('Update requests: 2 open, 1 of them overdue.');
});

it('names the request notices in the record of notices sent', function () {
    expect(NoticeType::UpdateRequested->label())->toBe('Update requested')
        ->and(NoticeType::UpdateRequestDone->label())->toBe('Update done')
        ->and(NoticeType::UpdateRequested->actionLabel())->toBe('Open the project')
        ->and(NoticeType::UpdateRequestDone->isForApprovers())->toBeTrue()
        ->and(NoticeType::UpdateRequested->isForApprovers())->toBeFalse()
        ->and(AuditEvent::UpdateRequested->description())->toBe('Asked the agency staff who reach a project for an update');
});

it('refuses to roll back while there are requests, and rolls back otherwise', function () {
    $requests = require database_path('migrations/2026_12_26_120000_create_update_requests_table.php');
    $notices = require database_path('migrations/2026_12_26_120100_add_update_request_notices_to_notice_deliveries_table.php');

    $notices->down();
    $notices->up();
    $requests->down();
    $requests->up();
    requestSend($this);

    expect(fn () => $notices->down())->toThrow(RuntimeException::class, 'Notices about requests for an update have been sent, and the record of them would no longer fit. Nothing was changed.')
        ->and(fn () => $requests->down())->toThrow(RuntimeException::class, 'Approvers have asked for updates, and rolling back would erase the record. Nothing was changed.');
});
