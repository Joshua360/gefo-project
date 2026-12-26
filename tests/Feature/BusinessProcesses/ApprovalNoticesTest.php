<?php

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\ApprovalRefused;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Enums\ApprovalStep;
use App\Modules\BusinessProcesses\Enums\DeliveryStatus;
use App\Modules\BusinessProcesses\Enums\NoticeType;
use App\Modules\BusinessProcesses\Events\ApprovalStepTaken;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\BusinessProcesses\Models\NoticeDelivery;
use App\Modules\BusinessProcesses\Notices\NoticeSender;
use App\Modules\BusinessProcesses\Notices\SendNoticeEmail;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Progress\ProgressUpdateApproval;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;

/*
| Notices (step 9d, TOR M09-003, M09-008): approvers hear in the bell when
| something is sent or sent again; the people who sent it hear in the bell
| and by email when it is approved, returned or rejected. Nobody hears about
| a project they can't reach, deactivated accounts hear nothing, and every
| copy is recorded with what happened to it. A notice that fails is
| recorded and logged, and the step it is about stands.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-12-24 09:00:00');
    $this->clerk = noticesStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->otherClerk = noticesStaff(Role::DataClerk, 'Kamau Clerk');
    $this->approver = noticesStaff(Role::OfpApprover, 'Achieng Approver');
    $this->otherApprover = noticesStaff(Role::OfpApprover, 'Otieno Approver');
    $this->project = Project::factory()->published()->create(['gef_project_id' => '9708', 'gef_title' => 'Lake Victoria basin']);
    $this->approvals = app(Approvals::class);
});

function noticesStaff(Role $role, string $name = 'Staff member'): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

function noticesSend(object $test, ?User $user = null, ?string $note = null): ApprovalItem
{
    return app(Approvals::class)->submit($user ?? $test->clerk, ProgressUpdateApproval::KEY, $test->project, $note, [
        'period_start' => '2026-01-01',
        'period_end' => '2026-06-30',
        'status' => 'on_track',
        'summary' => 'Boreholes drilled in three counties.',
        'milestones' => [],
    ]);
}

function noticesReturned(object $test, ApprovalItem $item, string $reason = 'Say which counties.'): ApprovalItem
{
    $test->approvals->take($test->approver, $item);

    return $test->approvals->returnForChanges($test->approver, $item, $reason);
}

/** @return list<string> who got a notice of this type, by name */
function noticesTo(NoticeType $type): array
{
    return NoticeDelivery::query()->with('user')->where('notice', $type->value)->orderBy('id')->get()
        ->map(fn (NoticeDelivery $delivery): string => $delivery->user->name)->all();
}

/** @return array<string, mixed> the bell's copy of the user's latest notice */
function noticesBell(User $user): array
{
    /** @var DatabaseNotification $notification */
    $notification = $user->notifications()->latest()->firstOrFail();

    return $notification->data;
}

function noticesEmail(SentMessage $sent): Email
{
    $email = $sent->getOriginalMessage();
    assert($email instanceof Email);

    return $email;
}

it('tells the active approvers in the bell when something is sent, and nobody else', function () {
    noticesStaff(Role::SuperAdmin, 'Super Admin');
    noticesStaff(Role::ContentEditor, 'Content Editor');
    noticesStaff(Role::OfpApprover, 'Gone Approver')->forceFill(['deactivated_at' => now()])->save();

    $item = noticesSend($this, note: 'For the June board.');

    $deliveries = NoticeDelivery::query()->orderBy('id')->get();
    $bell = noticesBell($this->approver);

    expect(noticesTo(NoticeType::ApprovalSubmitted))->toBe(['Achieng Approver', 'Otieno Approver'])
        ->and($deliveries)->toHaveCount(2)
        ->and($deliveries[0]->approval_item_id)->toBe($item->id)
        ->and($deliveries[0]->subject)->toBe('Sent for approval: Progress update, January to June 2026')
        ->and($deliveries[0]->lines())->toBe([
            "Wanjiru Clerk sent item #{$item->id} for approval, for GEF 9708 · Lake Victoria basin.",
            'Their note: For the June board.',
            'Take it to review in Approvals.',
        ])
        ->and($deliveries[0]->in_app_status)->toBe(DeliveryStatus::Sent)
        // Approvers get their email in the daily digest.
        ->and($deliveries[0]->email_status)->toBeNull()
        ->and($bell['format'])->toBe('filament')
        ->and($bell['title'])->toBe('Sent for approval: Progress update, January to June 2026')
        ->and($bell['actions'][0]['url'])->toBe("/admin/approvals/{$item->id}")
        ->and($bell['actions'][0]['label'])->toBe('Open the item')
        ->and($this->clerk->notifications()->count())->toBe(0)
        ->and(DB::table('notifications')->count())->toBe(2);
});

it('doesn’t tell an approver about what they sent, nor approvers who can’t decide it', function () {
    // Two-factor is required, so an approver without it can't decide anything.
    $withoutTwoFactor = User::factory()->create(['name' => 'New Approver']);
    $withoutTwoFactor->assignRole(Role::OfpApprover->value);

    noticesSend($this, $this->approver);

    expect(noticesTo(NoticeType::ApprovalSubmitted))->toBe(['Otieno Approver']);
});

it('tells the approvers when an item is sent again, the one who returned it included', function () {
    $item = noticesReturned($this, noticesSend($this));
    $this->approvals->resubmit($this->otherClerk, $item, 'Added the counties.');

    expect(noticesTo(NoticeType::ApprovalResubmitted))->toBe(['Achieng Approver', 'Otieno Approver'])
        ->and(NoticeDelivery::query()->where('notice', NoticeType::ApprovalResubmitted->value)->firstOrFail()->lines())->toBe([
            "Kamau Clerk changed item #{$item->id} and sent it again, for GEF 9708 · Lake Victoria basin.",
            'Their note: Added the counties.',
            'Take it to review in Approvals.',
        ]);
});

it('emails and tells in the bell everyone who sent the item when it is returned, with what to change', function () {
    $mail = mailServerCaptures();
    config(['app.url' => 'https://portal.example.org']);
    $item = noticesReturned($this, noticesSend($this), 'Say which counties.');

    $delivery = NoticeDelivery::query()->where('notice', NoticeType::ApprovalReturned->value)->sole();
    $email = noticesEmail($mail->messages()->sole());

    expect($delivery->user->is($this->clerk))->toBeTrue()
        ->and($delivery->subject)->toBe('Changes requested: Progress update, January to June 2026')
        ->and($delivery->in_app_status)->toBe(DeliveryStatus::Sent)
        ->and($delivery->email_status)->toBe(DeliveryStatus::Sent)
        ->and($delivery->email_attempts)->toBe(1)
        ->and($delivery->emailed_at?->toDateTimeString())->toBe('2026-12-24 09:00:00')
        ->and($email->getTo()[0]->getAddress())->toBe($this->clerk->email)
        ->and($email->getSubject())->toBe('Changes requested: Progress update, January to June 2026')
        ->and($email->getTextBody())->toContain('What to change: Say which counties.')
        ->and($email->getHtmlBody())->toContain("https://portal.example.org/admin/approvals/{$item->id}")
        ->and(noticesBell($this->clerk)['title'])->toBe('Changes requested: Progress update, January to June 2026');
});

it('tells every sender about the decision, but not the approver who made it', function () {
    $mail = mailServerCaptures();
    $item = noticesReturned($this, noticesSend($this));
    $this->approvals->resubmit($this->otherClerk, $item);
    $this->approvals->take($this->approver, $item);
    $this->approvals->approve($this->approver, $item, 'Clear and complete.');

    $approved = NoticeDelivery::query()->where('notice', NoticeType::ApprovalApproved->value)->orderBy('id')->get();

    expect(noticesTo(NoticeType::ApprovalApproved))->toBe(['Wanjiru Clerk', 'Kamau Clerk'])
        ->and($approved[0]->lines())->toBe([
            "Achieng Approver approved item #{$item->id}, for GEF 9708 · Lake Victoria basin.",
            'Their note: Clear and complete.',
        ])
        ->and($approved->pluck('email_status')->all())->toBe([DeliveryStatus::Sent, DeliveryStatus::Sent])
        ->and($this->approver->notifications()->where('data->title', 'like', 'Approved%')->count())->toBe(0)
        ->and(collect($mail->messages())->map(fn (SentMessage $sent): string => noticesEmail($sent)->getSubject() ?? '')->all())
        ->toBe([
            'Changes requested: Progress update, January to June 2026',
            'Approved: Progress update, January to June 2026',
            'Approved: Progress update, January to June 2026',
        ]);
});

it('tells the sender when an item is rejected, with the reason', function () {
    $item = noticesSend($this);
    $this->approvals->take($this->approver, $item);
    $this->approvals->reject($this->approver, $item, 'The project closed in 2025.');

    expect(noticesTo(NoticeType::ApprovalRejected))->toBe(['Wanjiru Clerk'])
        ->and(NoticeDelivery::query()->where('notice', NoticeType::ApprovalRejected->value)->sole()->lines())->toBe([
            "Achieng Approver rejected item #{$item->id}, for GEF 9708 · Lake Victoria basin.",
            'Their reason: The project closed in 2025.',
            'It can be sent again later, as a new item.',
        ]);
});

it('leaves out senders who can no longer see the item, and deactivated accounts', function () {
    $item = noticesReturned($this, noticesSend($this));
    $this->approvals->resubmit($this->otherClerk, $item);
    // The first sender moves to the website team; the second leaves.
    $this->clerk->syncRoles([Role::ContentEditor->value]);
    $this->otherClerk->forceFill(['deactivated_at' => now()])->save();

    $this->approvals->take($this->approver, $item);
    $this->approvals->reject($this->approver, $item, 'Out of date.');

    expect(noticesTo(NoticeType::ApprovalRejected))->toBe([]);
});

it('tells nobody when an item is taken, put back or withdrawn', function () {
    $item = noticesSend($this);
    $before = NoticeDelivery::query()->count();

    $this->approvals->take($this->approver, $item);
    $this->approvals->putBack($this->approver, $item);
    $this->approvals->withdraw($this->clerk, $item);

    expect(NoticeDelivery::query()->count())->toBe($before);
});

it('tells nobody about a step that was refused or undone', function () {
    $item = noticesSend($this);
    $this->approvals->take($this->approver, $item);
    $before = NoticeDelivery::query()->count();

    expect(fn () => $this->approvals->reject($this->approver, $item, '  '))->toThrow(ApprovalRefused::class)
        ->and(fn () => DB::transaction(function () use ($item): void {
            $this->approvals->reject($this->approver, $item, 'Out of date.');

            throw new RuntimeException('Something after it failed.');
        }))->toThrow(RuntimeException::class);

    expect(NoticeDelivery::query()->count())->toBe($before)
        ->and($this->clerk->notifications()->count())->toBe(0)
        ->and($item->fresh()?->status)->toBe(ApprovalStatus::InReview);
});

it('tells the notices about a step only once the step is saved', function () {
    $item = noticesSend($this);
    Event::fake([ApprovalStepTaken::class]);
    // A new copy, which sends through the fake.
    $approvals = app(Approvals::class);

    DB::transaction(function () use ($approvals, $item): void {
        $approvals->take($this->approver, $item);

        Event::assertNotDispatched(ApprovalStepTaken::class);
    });

    Event::assertDispatched(ApprovalStepTaken::class, fn (ApprovalStepTaken $step): bool => $step->itemId === $item->id
        && $step->step === ApprovalStep::Taken
        && $step->userId === $this->approver->id);
});

it('shows what people typed as plain text, in the bell and in the email', function () {
    $mail = mailServerCaptures();
    $item = noticesSend($this);
    $this->project->forceFill(['gef_title' => 'Basin <b>bold</b>'])->save();
    noticesReturned($this, $item, '<script>alert(1)</script> See [the guide](https://evil.example) *now*');

    $bell = noticesBell($this->clerk);
    $html = noticesEmail($mail->messages()->sole())->getHtmlBody();

    expect($bell['body'])->toContain('What to change: &lt;script&gt;alert(1)&lt;/script&gt; See [the guide](https://evil.example) *now*')
        ->and($bell['body'])->toContain('GEF 9708 · Basin &lt;b&gt;bold&lt;/b&gt;')
        ->and($bell['body'])->not->toContain('<script>')
        ->and($html)->not->toContain('<script>')
        ->and($html)->not->toContain('href="https://evil.example"')
        ->and($html)->not->toContain('<em>now</em>')
        ->and($html)->toContain('See [the guide](https://evil.example) *now*')
        ->and($html)->toContain('Basin &lt;b&gt;bold&lt;/b&gt;');
});

it('records an email the mail server refuses, logs it, and the decision stands', function () {
    mailServerRefuses();
    Log::spy();
    $item = noticesReturned($this, noticesSend($this));

    $delivery = NoticeDelivery::query()->where('notice', NoticeType::ApprovalReturned->value)->sole();

    expect($item->fresh()?->status)->toBe(ApprovalStatus::Returned)
        ->and($delivery->in_app_status)->toBe(DeliveryStatus::Sent)
        // Without a queue worker it is tried once.
        ->and($delivery->email_status)->toBe(DeliveryStatus::Failed)
        ->and($delivery->email_attempts)->toBe(1)
        ->and($delivery->email_error)->toContain('550 Mailbox unavailable')
        ->and($delivery->emailed_at)->toBeNull();

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, "Notice #{$delivery->id} couldn't be emailed (attempt 1 of 3)"));
});

it('tries a refused email again on a queue worker, then records it as failed after three attempts', function () {
    $item = noticesReturned($this, noticesSend($this));
    $delivery = NoticeDelivery::query()->where('notice', NoticeType::ApprovalReturned->value)->sole();
    // As if email worked when it was sent, and the mail server broke since.
    $delivery->forceFill(['email_status' => DeliveryStatus::Waiting, 'email_error' => null])->save();
    mailServerRefuses();

    foreach ([60, 600] as $wait) {
        $job = (new SendNoticeEmail($delivery->id))->withFakeQueueInteractions();
        app()->call([$job, 'handle']);
        $job->assertReleased($wait);
        expect($delivery->fresh()?->email_status)->toBe(DeliveryStatus::Waiting);
    }

    $job = (new SendNoticeEmail($delivery->id))->withFakeQueueInteractions();
    app()->call([$job, 'handle']);
    $job->assertNotReleased();

    expect($delivery->fresh()?->email_status)->toBe(DeliveryStatus::Failed)
        ->and($delivery->fresh()?->email_attempts)->toBe(3)
        ->and($item->fresh()?->status)->toBe(ApprovalStatus::Returned);
});

it('emails each notice once, however often its job runs', function () {
    $mail = mailServerCaptures();
    noticesReturned($this, noticesSend($this));
    $delivery = NoticeDelivery::query()->where('notice', NoticeType::ApprovalReturned->value)->sole();

    app()->call([new SendNoticeEmail($delivery->id), 'handle']);

    expect($mail->messages())->toHaveCount(1)
        ->and($delivery->fresh()?->email_attempts)->toBe(1);
});

it('records an email as failed when the worker gives up on it', function () {
    noticesReturned($this, noticesSend($this));
    $delivery = NoticeDelivery::query()->where('notice', NoticeType::ApprovalReturned->value)->sole();
    $delivery->forceFill(['email_status' => DeliveryStatus::Waiting, 'email_error' => null])->save();

    (new SendNoticeEmail($delivery->id))->failed(new RuntimeException('Worker timed out'));

    expect($delivery->fresh()?->email_status)->toBe(DeliveryStatus::Failed)
        ->and($delivery->fresh()?->email_error)->toBe('RuntimeException: Worker timed out');
});

it('records the email as not sent where email isn’t set up, and still fills the bell', function () {
    noticesReturned($this, noticesSend($this));

    $delivery = NoticeDelivery::query()->where('notice', NoticeType::ApprovalReturned->value)->sole();

    expect($delivery->in_app_status)->toBe(DeliveryStatus::Sent)
        ->and($delivery->email_status)->toBe(DeliveryStatus::NotSent)
        ->and($delivery->email_error)->toBe(NoticeSender::NO_EMAIL)
        ->and($this->clerk->notifications()->count())->toBe(1);
});

it('doesn’t email an account deactivated before the email went', function () {
    $mail = mailServerCaptures();
    noticesReturned($this, noticesSend($this));
    $delivery = NoticeDelivery::query()->where('notice', NoticeType::ApprovalReturned->value)->sole();
    $delivery->forceFill(['email_status' => DeliveryStatus::Waiting, 'emailed_at' => null, 'email_attempts' => 0])->save();
    $this->clerk->forceFill(['deactivated_at' => now()])->save();

    app()->call([new SendNoticeEmail($delivery->id), 'handle']);

    expect($delivery->fresh()?->email_status)->toBe(DeliveryStatus::NotSent)
        ->and($delivery->fresh()?->email_error)->toBe('The account was deactivated before the email went.')
        ->and($mail->messages())->toHaveCount(1);
});

it('records a bell that couldn’t be filled, and the step stands', function () {
    DB::statement('alter table notifications rename to notifications_elsewhere');

    $item = noticesSend($this);

    expect($item->fresh()?->status)->toBe(ApprovalStatus::Submitted)
        ->and(NoticeDelivery::query()->pluck('in_app_status')->all())->toBe([DeliveryStatus::Failed, DeliveryStatus::Failed]);
});

it('lets the step stand when the notices can’t be recorded at all', function () {
    DB::statement('alter table notice_deliveries rename to notice_deliveries_elsewhere');

    $item = noticesSend($this);
    $this->approvals->take($this->approver, $item);
    $this->approvals->returnForChanges($this->approver, $item, 'Say which counties.');

    expect($item->fresh()?->status)->toBe(ApprovalStatus::Returned);
});

it('keeps every notice, and what it said, in the database', function () {
    noticesSend($this);
    $delivery = NoticeDelivery::query()->firstOrFail();

    expect(fn () => DB::transaction(fn () => DB::table('notice_deliveries')->where('id', $delivery->id)->delete()))
        ->toThrow(QueryException::class, 'The record of notices sent is kept')
        ->and(fn () => DB::transaction(fn () => DB::table('notice_deliveries')->where('id', $delivery->id)->update(['subject' => 'Something else'])))
        ->toThrow(QueryException::class, "What notice {$delivery->id} said, to whom and when, can't change")
        ->and(fn () => DB::transaction(fn () => DB::table('notice_deliveries')->where('id', $delivery->id)->update(['user_id' => $this->otherClerk->id])))
        ->toThrow(QueryException::class, "can't change")
        ->and(fn () => DB::transaction(fn () => DB::statement('truncate notice_deliveries')))
        ->toThrow(QueryException::class, 'The record of notices sent is kept')
        ->and(fn () => DB::transaction(fn () => DB::table('notice_deliveries')->where('id', $delivery->id)->update(['email_status' => 'sent'])))
        ->toThrow(QueryException::class, 'notice_deliveries_emailed_valid');

    DB::table('notice_deliveries')->where('id', $delivery->id)->update(['in_app_status' => 'failed']);

    expect($delivery->fresh()?->in_app_status)->toBe(DeliveryStatus::Failed);
});
