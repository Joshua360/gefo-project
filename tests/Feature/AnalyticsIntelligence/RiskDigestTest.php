<?php

use App\Models\User;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskDigest;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Enums\DeliveryStatus;
use App\Modules\BusinessProcesses\Enums\NoticeType;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\BusinessProcesses\Models\NoticeDelivery;
use App\Modules\BusinessProcesses\Notices\ApprovalsDigest;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Enums\PerformanceRating;
use App\Modules\MonitoringEvaluation\Enums\RiskRating;
use App\Modules\MonitoringEvaluation\Progress\ProgressUpdateApproval;
use App\Modules\MonitoringEvaluation\Tracking\Milestones;
use App\Modules\MonitoringEvaluation\Tracking\PirRatings;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\Email;

/*
| The approvers' weekly email (step 10c): on Mondays at 07:00 Nairobi time,
| each OFP approver who may open the dashboard gets the risk flags raised
| and cleared in the past seven days, what is open, the projects the flags
| can't check, what waits in Approvals, and the week's GEF syncs. Once a
| week at most, and only about projects they may reach.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->clerk = weeklyStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->approver = weeklyStaff(Role::OfpApprover, 'Achieng Approver');
    $this->otherApprover = weeklyStaff(Role::OfpApprover, 'Otieno Approver');
    weeklyStaff(Role::SuperAdmin, 'Kamau Admin');
    $this->mail = mailServerCaptures();

    // Tuesday 1 December, 09:00 in Nairobi: an item sent to Approvals.
    $this->travelTo('2026-12-01 06:00:00');
    // Past mid-term with nothing disbursed: flagged, before the week.
    $this->lake = weeklyProject('9708', 'Lake Victoria basin', '2023-07-01');
    weeklySend($this->clerk, $this->lake);

    // Thursday 10 December: poor PIR ratings, flagged before the week.
    $this->travelTo('2026-12-10 06:00:00');
    $this->tana = weeklyProject('5100', 'Tana river', '2026-01-01');
    $this->tanaRatings = app(PirRatings::class)->record($this->clerk, $this->tana, 2026, PerformanceRating::Unsatisfactory, PerformanceRating::Satisfactory, RiskRating::High);

    // Tuesday 22 December, in the week: one flag raised, one cleared.
    $this->travelTo('2026-12-22 06:00:00');
    $this->forest = weeklyProject('4000', 'Mau forest', '2026-01-01');
    app(Milestones::class)->add($this->clerk, $this->forest, 'Boundary survey', '2026-12-01');
    app(PirRatings::class)->change($this->clerk, $this->tanaRatings, PerformanceRating::Satisfactory, PerformanceRating::ModeratelySatisfactory, RiskRating::Moderate);

    // Thursday 24 December: another item, not yet overdue on Monday.
    $this->travelTo('2026-12-24 06:00:00');
    weeklySend($this->clerk, $this->forest);

    // Two syncs: 02:00 in Nairobi on 24 and 25 December, the second failed.
    weeklySync('2026-12-23 23:00:00', SyncStatus::Succeeded);
    weeklySync('2026-12-24 23:00:00', SyncStatus::Failed);

    // Monday 28 December, 07:00 in Nairobi.
    $this->travelTo('2026-12-28 04:00:00');
});

function weeklyStaff(Role $role, string $name): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

/** Under implementation for four years, with a USD 1,000,000 grant and nothing disbursed. */
function weeklyProject(string $gefId, string $title, string $start): Project
{
    return Project::factory()->create([
        'gef_project_id' => $gefId,
        'gef_title' => $title,
        'gef_start_date' => $start,
        'gef_end_date' => (string) ((int) substr($start, 0, 4) + 4).substr($start, 4),
        'gef_grant_usd' => '1000000.00',
    ]);
}

function weeklySend(User $user, Project $project): void
{
    app(Approvals::class)->submit($user, ProgressUpdateApproval::KEY, $project, null, [
        'period_start' => '2026-01-01',
        'period_end' => '2026-06-30',
        'status' => null,
        'summary' => 'Work goes on.',
        'milestones' => [],
    ]);
}

function weeklySync(string $startedAt, SyncStatus $status): void
{
    (new SyncRun)->forceFill([
        'trigger' => SyncTrigger::Schedule,
        'status' => $status,
        'started_at' => $startedAt,
        'finished_at' => $startedAt,
        'error' => $status === SyncStatus::Failed ? 'The kenya file could not be downloaded.' : null,
    ])->save();
}

/** @return list<Email> the weekly summaries emailed so far */
function weeklyEmails(object $test): array
{
    return collect($test->mail->messages())
        ->map(fn (SentMessage $sent): Email => $sent->getOriginalMessage() instanceof Email ? $sent->getOriginalMessage() : throw new LogicException('Not an email.'))
        ->filter(fn (Email $email): bool => str_starts_with((string) $email->getSubject(), 'Risk flags this week'))
        ->values()
        ->all();
}

function weeklyDelivery(User $approver): NoticeDelivery
{
    return NoticeDelivery::query()->where('user_id', $approver->id)->where('notice', NoticeType::RiskDigest->value)->sole();
}

function weeklyRevoke(Permission $permission): void
{
    RoleModel::findByName(Role::OfpApprover->value)->revokePermissionTo($permission->value);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
}

it('emails each OFP approver the week’s flags, what waits in Approvals and the GEF syncs', function () {
    $this->artisan('gef:risk-digest')
        ->expectsOutput("Weekly summary sent to 2 approver(s). Had this week's already: 0. Can't open the dashboard yet: 0.")
        ->assertSuccessful();

    $deliveries = NoticeDelivery::query()->where('notice', NoticeType::RiskDigest->value)->orderBy('id')->get();
    $emails = weeklyEmails($this);

    expect($deliveries->map(fn (NoticeDelivery $delivery): string => $delivery->user->name)->all())->toBe(['Achieng Approver', 'Otieno Approver'])
        ->and($deliveries[0]->digest_on?->toDateString())->toBe('2026-12-28')
        ->and($deliveries[0]->in_app_status)->toBeNull()
        ->and($deliveries[0]->email_status)->toBe(DeliveryStatus::Sent)
        ->and($deliveries[0]->subject)->toBe('Risk flags this week: 1 new, 1 cleared, 2 open')
        ->and($deliveries[0]->lines())->toBe([
            'The week to 28 Dec 2026. The portal checks every project under implementation after each GEF sync, whenever its tracking data changes, and every night.',
            'New flags (1):',
            'GEF 4000 Mau forest · Delayed milestones · 1 milestone is behind: “Boundary survey”, planned for 1 Dec 2026 and not marked done.',
            'Cleared flags (1):',
            'GEF 5100 Tana river · PIR ratings of MU or worse · cleared on 22 Dec 2026: PIR 2026 (July 2025 to June 2026): development objective Satisfactory (S), implementation progress Moderately satisfactory (MS).',
            'Open now: 2 flags on 2 projects.',
            'Can’t check fully: 3 projects under implementation lack what a check needs, such as milestones or PIR ratings. The dashboard lists them.',
            'Update requests: none open.',
            'Approvals: 2 items wait for an approver, 1 of them overdue.',
            'GEF sync: 2 runs this week, 1 failed. The last finished on 25 Dec 2026: Failed.',
        ])
        ->and($deliveries[0]->url)->toBe('/admin')
        ->and($emails)->toHaveCount(2)
        ->and($emails[0]->getTextBody())->toContain('GEF 4000 Mau forest · Delayed milestones')
        // Email only: the bell holds just the notices from the two items sent to Approvals.
        ->and(DB::table('notifications')->where('data->title', 'like', 'Risk flags%')->count())->toBe(0)
        ->and(DB::table('notifications')->count())->toBe(4);
});

it('sends each approver one summary a week, however often it runs', function () {
    app(RiskDigest::class)->send();
    $again = app(RiskDigest::class)->send();

    $this->travelTo('2026-12-30 04:00:00');
    $wednesday = app(RiskDigest::class)->send();

    $this->travelTo('2027-01-04 04:00:00');
    $nextWeek = app(RiskDigest::class)->send();

    expect([$again->sent, $again->hadItAlready, $wednesday->sent, $wednesday->hadItAlready, $nextWeek->sent])->toBe([0, 2, 0, 2, 2])
        ->and(NoticeDelivery::query()->where('notice', NoticeType::RiskDigest->value)->count())->toBe(4)
        ->and(weeklyEmails($this))->toHaveCount(4);
});

it('sends the Approvals digest on the same Monday, whichever goes first', function () {
    $daily = app(ApprovalsDigest::class)->send();
    $weekly = app(RiskDigest::class)->send();

    $this->travelTo('2027-01-04 04:00:00');
    $nextWeekly = app(RiskDigest::class)->send();
    $nextDaily = app(ApprovalsDigest::class)->send();

    expect([$daily->sent, $weekly->sent, $nextWeekly->sent, $nextDaily->sent])->toBe([2, 2, 2, 2])
        ->and(NoticeDelivery::query()->where('user_id', $this->approver->id)->whereDate('digest_on', '2027-01-04')->get()->map(fn (NoticeDelivery $delivery): string => $delivery->notice->value)->sort()->values()->all())
        ->toBe(['approvals_digest', 'risk_digest']);
});

it('leaves out approvers who can’t open the dashboard, deactivated ones and the super admin', function () {
    $this->otherApprover->forceFill(['deactivated_at' => now()])->save();

    expect(app(RiskDigest::class)->send()->sent)->toBe(1);

    $this->travelTo('2027-01-04 04:00:00');
    weeklyRevoke(Permission::DashboardView);
    $result = app(RiskDigest::class)->send();

    expect($result->sent)->toBe(0)
        ->and($result->cannotSeeDashboard)->toBe(1)
        ->and(NoticeDelivery::query()->where('notice', NoticeType::RiskDigest->value)->pluck('user_id')->all())->toBe([$this->approver->id]);
});

it('tells an approver only about the projects they may reach', function () {
    weeklyRevoke(Permission::ProjectsAccessAll);
    $this->forest->assignedUsers()->attach($this->approver);

    app(RiskDigest::class)->send();
    $lines = weeklyDelivery($this->approver)->lines();

    expect(implode("\n", $lines))->not->toContain('Tana river')
        ->not->toContain('Lake Victoria')
        ->and($lines)->toContain('GEF 4000 Mau forest · Delayed milestones · 1 milestone is behind: “Boundary survey”, planned for 1 Dec 2026 and not marked done.')
        ->toContain('Cleared flags: none.')
        ->toContain('Open now: 1 flag on 1 project.')
        ->toContain('Can’t check fully: 1 project under implementation lacks what a check needs, such as milestones or PIR ratings. The dashboard lists them.');
});

it('lists at most 20 flags of each kind, and points to the dashboard for the rest', function () {
    $this->travelTo('2026-12-23 06:00:00');

    foreach (range(1, 21) as $n) {
        weeklyProject((string) (6000 + $n), "Project {$n}", '2020-01-01');
    }

    $this->travelTo('2026-12-28 04:00:00');
    app(RiskDigest::class)->send();
    $lines = weeklyDelivery($this->approver)->lines();

    expect($lines[1])->toBe('New flags (22):')
        ->and($lines[21])->toStartWith('GEF 6019 Project 19 · Low disbursement at mid-term · ')
        ->and($lines[22])->toBe('And 2 more on the dashboard.')
        ->and($lines[23])->toBe('Cleared flags (1):');
});

it('says so when a quiet week brings no flags, no syncs and nothing to approve', function () {
    foreach (ApprovalItem::query()->get() as $item) {
        app(Approvals::class)->withdraw($this->clerk, $item);
    }

    $this->travelTo('2027-01-11 04:00:00');

    app(RiskDigest::class)->send();
    $delivery = weeklyDelivery($this->approver);

    expect($delivery->subject)->toBe('Risk flags this week: 0 new, 0 cleared, 2 open')
        ->and($delivery->lines())->toContain('New flags: none.')
        ->toContain('Cleared flags: none.')
        ->toContain('Approvals: nothing waits for an approver.')
        ->toContain('GEF sync: no runs this week. Check the scheduler and the queue worker.');
});

it('shows what staff typed as text in the email, never as HTML', function () {
    $river = weeklyProject('7000', '<b>River</b> & co', '2026-01-01');
    app(Milestones::class)->add($this->clerk, $river, '<script>alert(1)</script>', '2026-12-01');

    app(RiskDigest::class)->send();
    $html = (string) weeklyEmails($this)[0]->getHtmlBody();

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->not->toContain('<b>River</b>')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->toContain('&lt;b&gt;River&lt;/b&gt; &amp; co');
});

it('names the weekly summary in the record of notices sent', function () {
    expect(NoticeType::RiskDigest->label())->toBe('Weekly risk summary')
        ->and(NoticeType::RiskDigest->isForApprovers())->toBeTrue()
        ->and(NoticeType::RiskDigest->actionLabel())->toBe('Open the dashboard');
});

it('refuses to roll back the notices table once a weekly summary has been sent, and rolls back otherwise', function () {
    /** @var Migration $migration */
    $migration = require database_path('migrations/2026_12_26_110100_add_risk_digest_to_notice_deliveries_table.php');
    $index = fn (): string => (string) DB::scalar("select indexdef from pg_indexes where indexname = 'notice_deliveries_one_digest_a_day'");
    $rule = fn (string $name): string => (string) DB::scalar('select pg_get_constraintdef(oid) from pg_constraint where conname = ?', [$name]);

    expect($index())->toContain('(user_id, notice, digest_on)');

    $migration->down();

    expect($index())->toContain('(user_id, digest_on)')
        ->and($rule('notice_deliveries_digest_valid'))->not->toContain('risk_digest')
        ->and($rule('notice_deliveries_notice_valid'))->not->toContain('risk_digest');

    $migration->up();
    app(RiskDigest::class)->send();

    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'Weekly risk summaries have been sent, and the record of them would no longer fit. Nothing was changed.')
        ->and($index())->toContain('(user_id, notice, digest_on)');
});
