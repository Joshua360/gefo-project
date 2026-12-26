<?php

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Enums\DeliveryStatus;
use App\Modules\BusinessProcesses\Enums\NoticeType;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\BusinessProcesses\Models\NoticeDelivery;
use App\Modules\BusinessProcesses\Notices\ApprovalsDigest;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Progress\ProgressUpdateApproval;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;

/*
| The approvers' digest (step 9d, the OFP's default until it confirms): at
| 07:00 Nairobi time on working days, each OFP approver with something to
| decide gets one email listing what waits, oldest first, with the items
| that waited 5 working days or more marked overdue. Once a day at most.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->clerk = digestStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->approver = digestStaff(Role::OfpApprover, 'Achieng Approver');
    $this->otherApprover = digestStaff(Role::OfpApprover, 'Otieno Approver');
    $this->lake = Project::factory()->published()->create(['gef_project_id' => '9708', 'gef_title' => 'Lake Victoria basin']);
    $this->forest = Project::factory()->create(['gef_project_id' => '4000', 'gef_title' => 'Mau forest']);
    $this->mail = mailServerCaptures();

    // Friday 23 October, 09:00 in Nairobi.
    $this->travelTo('2026-10-23 06:00:00');
    $this->old = digestSend($this->clerk, $this->lake);
    // Friday 30 October.
    $this->travelTo('2026-10-30 06:00:00');
    $this->recent = digestSend($this->clerk, $this->forest);
    // Monday 2 November, 07:00 in Nairobi.
    $this->travelTo('2026-11-02 04:00:00');
});

function digestStaff(Role $role, string $name): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

function digestSend(User $user, Project $project): ApprovalItem
{
    return app(Approvals::class)->submit($user, ProgressUpdateApproval::KEY, $project, null, [
        'period_start' => '2026-01-01',
        'period_end' => '2026-06-30',
        'status' => null,
        'summary' => 'Work goes on.',
        'milestones' => [],
    ]);
}

/** @return list<Email> the digests emailed so far */
function digestEmails(object $test): array
{
    return collect($test->mail->messages())
        ->map(fn (SentMessage $sent): Email => $sent->getOriginalMessage() instanceof Email ? $sent->getOriginalMessage() : throw new LogicException('Not an email.'))
        ->filter(fn (Email $email): bool => str_starts_with((string) $email->getSubject(), 'Approvals:'))
        ->values()
        ->all();
}

it('emails each approver what waits, oldest first, with the overdue items marked', function () {
    app(Approvals::class)->take($this->otherApprover, $this->recent);

    $this->artisan('gef:approvals-digest')
        ->expectsOutput("Digest sent to 2 approver(s). Had today's already: 0. Nothing waiting for them: 0.")
        ->assertSuccessful();

    $deliveries = NoticeDelivery::query()->where('notice', NoticeType::ApprovalsDigest->value)->orderBy('id')->get();
    $emails = digestEmails($this);

    expect($deliveries->map(fn (NoticeDelivery $delivery): string => $delivery->user->name)->all())->toBe(['Achieng Approver', 'Otieno Approver'])
        ->and($deliveries[0]->digest_on?->toDateString())->toBe('2026-11-02')
        ->and($deliveries[0]->in_app_status)->toBeNull()
        ->and($deliveries[0]->email_status)->toBe(DeliveryStatus::Sent)
        ->and($deliveries[0]->subject)->toBe('Approvals: 2 items wait for an approver, 1 overdue')
        ->and($deliveries[0]->lines())->toBe([
            '2 items wait for an approver, oldest first. An item is overdue once it has waited 5 working days.',
            "OVERDUE: item #{$this->old->id} · Progress update, January to June 2026 · GEF 9708 Lake Victoria basin · sent by Wanjiru Clerk · waiting 6 working days",
            "Item #{$this->recent->id} · Progress update, January to June 2026 · GEF 4000 Mau forest · sent by Wanjiru Clerk · waiting 1 working day · in review with Otieno Approver",
        ])
        ->and($deliveries[0]->url)->toBe('/admin/approvals')
        ->and($emails)->toHaveCount(2)
        ->and($emails[0]->getTextBody())->toContain("OVERDUE: item #{$this->old->id}")
        ->and($this->approver->notifications()->where('data->title', 'like', 'Approvals:%')->count())->toBe(0);
});

it('sends each approver one digest a day, however often it runs', function () {
    app(ApprovalsDigest::class)->send();
    $result = app(ApprovalsDigest::class)->send();

    expect($result->sent)->toBe(0)
        ->and($result->hadItAlready)->toBe(2)
        ->and(NoticeDelivery::query()->where('notice', NoticeType::ApprovalsDigest->value)->count())->toBe(2)
        ->and(digestEmails($this))->toHaveCount(2);

    $this->travelTo('2026-11-03 04:00:00');
    expect(app(ApprovalsDigest::class)->send()->sent)->toBe(2);
});

it('sends nothing on weekends and listed holidays', function () {
    $this->travelTo('2026-10-31 04:00:00');
    $this->artisan('gef:approvals-digest')->expectsOutput('Today isn’t a working day, so no digest was sent.')->assertSuccessful();

    config(['gef_approvals.holidays' => '2027-01-01, 11-02']);
    $this->travelTo('2026-11-02 04:00:00');
    $this->artisan('gef:approvals-digest')->expectsOutput('Today isn’t a working day, so no digest was sent.')->assertSuccessful();

    expect(NoticeDelivery::query()->where('notice', NoticeType::ApprovalsDigest->value)->count())->toBe(0);
});

it('sends nothing to an approver with nothing to decide', function () {
    app(Approvals::class)->withdraw($this->clerk, $this->old);
    app(Approvals::class)->withdraw($this->clerk, $this->recent);
    // The only item left is the approver's own, which the four-eyes rule keeps from them.
    $own = digestSend($this->approver, $this->lake);

    $result = app(ApprovalsDigest::class)->send();

    expect($result->sent)->toBe(1)
        ->and($result->nothingWaiting)->toBe(1)
        ->and(NoticeDelivery::query()->where('notice', NoticeType::ApprovalsDigest->value)->sole()->user->is($this->otherApprover))->toBeTrue()
        ->and(NoticeDelivery::query()->where('notice', NoticeType::ApprovalsDigest->value)->sole()->lines()[1])->toStartWith("Item #{$own->id} ");
});

it('leaves out deactivated approvers, those who can’t approve yet, the super admin and everyone else', function () {
    $this->otherApprover->forceFill(['deactivated_at' => now()])->save();
    digestStaff(Role::SuperAdmin, 'Super Admin');
    // Two-factor is required, so an approver without it can't approve anything.
    User::factory()->create()->assignRole(Role::OfpApprover->value);

    app(ApprovalsDigest::class)->send();

    expect(NoticeDelivery::query()->where('notice', NoticeType::ApprovalsDigest->value)->pluck('user_id')->all())->toBe([$this->approver->id]);
});

it('lists the first 50 items and says how many more wait', function () {
    foreach (range(1, 51) as $n) {
        digestSend($this->clerk, Project::factory()->published()->create(['gef_project_id' => (string) (5000 + $n)]));
    }

    app(ApprovalsDigest::class)->send();
    $lines = NoticeDelivery::query()->where('notice', NoticeType::ApprovalsDigest->value)->firstOrFail()->lines();

    expect($lines)->toHaveCount(52)
        ->and($lines[0])->toStartWith('53 items wait for an approver')
        ->and($lines[51])->toBe('And 3 more in Approvals.');
});

it('is scheduled at 07:00 Nairobi time on weekdays', function () {
    $digest = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'gef:approvals-digest'));

    expect($digest)->not->toBeNull()
        ->and($digest?->expression)->toBe('0 7 * * 1-5')
        ->and($digest?->timezone)->toBe('Africa/Nairobi');
});
