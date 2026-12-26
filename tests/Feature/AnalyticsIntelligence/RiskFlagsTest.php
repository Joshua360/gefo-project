<?php

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Models\RiskFlag;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskCheck;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskFlagUpdater;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskFlagWatcher;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskRule;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskRules;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskSubject;
use App\Modules\AnalyticsIntelligence\RiskFlags\UncheckedProjects;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Enums\MilestoneStatus;
use App\Modules\MonitoringEvaluation\Enums\PerformanceRating;
use App\Modules\MonitoringEvaluation\Enums\RiskRating;
use App\Modules\MonitoringEvaluation\Tracking\Milestones;
use App\Modules\MonitoringEvaluation\Tracking\PirRatings;
use App\Modules\MonitoringEvaluation\Tracking\ReportedDisbursements;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\Events\SyncRunFinished;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\Models\Project;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;

/*
| Risk flags (step 10c, the OFP's defaults S5 to S9 until it confirms): the
| portal raises a flag when a project's data shows a risk, keeps it with
| the latest reason while it does, and clears it, saying why, once it
| doesn't. It checks after every GEF sync, whenever a project's tracking
| data changes, and every night. Nobody dismisses a flag, and the database
| keeps every one.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    // 09:00 in Nairobi.
    $this->travelTo('2026-12-26 06:00:00');
    $this->clerk = riskFlagsStaff(Role::DataClerk);
    // Halfway between 1 Jul 2023 and 1 Jul 2027 is 30 Jun 2025, so it is
    // past mid-term with nothing disbursed: flagged as soon as it is added.
    $this->lake = Project::factory()->create([
        'gef_project_id' => '9708',
        'gef_title' => 'Lake Victoria basin',
        'gef_stage' => ProjectStage::UnderImplementation,
        'gef_start_date' => '2023-07-01',
        'gef_end_date' => '2027-07-01',
        'gef_grant_usd' => '4000000.00',
        'gef_source_as_of' => '2026-10-20',
    ]);
});

function riskFlagsStaff(Role $role): User
{
    $user = User::factory()->withTwoFactor()->create();
    $user->assignRole($role->value);

    return $user;
}

/** @return list<array{rule: string, open: bool, reason: string, note: string|null}> the project's flags, oldest first */
function riskFlagsOf(Project $project): array
{
    return RiskFlag::query()->where('project_id', $project->id)->orderBy('id')->get()
        ->map(fn (RiskFlag $flag): array => ['rule' => $flag->rule, 'open' => $flag->isOpen(), 'reason' => $flag->reason, 'note' => $flag->cleared_note])
        ->all();
}

function riskFlagsThrowingRule(): RiskRule
{
    return new class implements RiskRule
    {
        public function key(): string
        {
            return 'always_fails';
        }

        public function label(): string
        {
            return 'Always fails';
        }

        public function check(RiskSubject $project, string $today): RiskCheck
        {
            throw new RuntimeException('The check broke.');
        }
    };
}

it('raises a flag, with its reason, as soon as a project’s data shows a risk', function () {
    $flag = RiskFlag::query()->sole();

    expect(riskFlagsOf($this->lake))->toBe([[
        'rule' => 'low_disbursement',
        'open' => true,
        'reason' => 'Past mid-term (halfway between 1 Jul 2023 and 1 Jul 2027 is 30 Jun 2025), and neither the agency nor GEF’s files record any disbursement: 0.0% of the USD 4,000,000.00 grant, under 50%.',
        'note' => null,
    ]])
        ->and($flag->raised_at->toIso8601String())->toBe('2026-12-26T06:00:00+00:00')
        ->and($flag->checked_at->toIso8601String())->toBe('2026-12-26T06:00:00+00:00');
});

it('keeps the open flag, with the latest reason, while the risk is still there', function () {
    $flag = RiskFlag::query()->sole();
    $this->travel(2)->hours();

    app(ReportedDisbursements::class)->record($this->clerk, $this->lake, '2026-09-30', '1000000');

    $kept = RiskFlag::query()->sole();

    expect($kept->id)->toBe($flag->id)
        ->and($kept->reason)->toContain('and the agency reports USD 1,000,000.00 disbursed by 30 Sep 2026: 25.0% of the USD 4,000,000.00 grant, under 50%.')
        ->and($kept->raised_at->equalTo($flag->raised_at))->toBeTrue()
        ->and($kept->checked_at->toIso8601String())->toBe('2026-12-26T08:00:00+00:00');
});

it('clears a flag once the risk is gone, saying why, and raises a new one if it comes back', function () {
    $figure = app(ReportedDisbursements::class)->record($this->clerk, $this->lake, '2026-09-30', '2500000');
    $this->travel(1)->day();
    app(ReportedDisbursements::class)->change($this->clerk, $figure, '2026-09-30', '1500000');

    $flags = RiskFlag::query()->orderBy('id')->get();

    expect(riskFlagsOf($this->lake))->toHaveCount(2)
        ->and($flags[0]->isOpen())->toBeFalse()
        ->and($flags[0]->cleared_note)->toBe('The agency reports USD 2,500,000.00 disbursed by 30 Sep 2026: 62.5% of the USD 4,000,000.00 grant, past mid-term.')
        ->and($flags[0]->cleared_at?->toIso8601String())->toBe('2026-12-26T06:00:00+00:00')
        ->and($flags[1]->isOpen())->toBeTrue()
        ->and($flags[1]->raised_at->toIso8601String())->toBe('2026-12-27T06:00:00+00:00')
        ->and($flags[1]->reason)->toContain('USD 1,500,000.00');
});

it('flags delayed milestones, and clears the flag when they are done', function () {
    $milestones = app(Milestones::class);
    $survey = $milestones->add($this->clerk, $this->lake, 'Baseline survey', '2026-06-30');
    $milestones->add($this->clerk, $this->lake, 'Final evaluation', '2027-05-31');

    expect(RiskFlag::query()->open()->where('rule', 'delayed_milestones')->sole()->reason)
        ->toBe('1 milestone is behind: “Baseline survey”, planned for 30 Jun 2026 and not marked done.');

    $milestones->updateStatus($this->clerk, $survey, MilestoneStatus::Delayed, '2027-01-31', 'The rains came early.');

    expect(RiskFlag::query()->open()->where('rule', 'delayed_milestones')->sole()->reason)
        ->toBe('1 milestone is behind: “Baseline survey”, planned for 30 Jun 2026, delayed to 31 Jan 2027.');

    $milestones->updateStatus($this->clerk, $survey->fresh(), MilestoneStatus::Done, '2026-12-20');

    expect(RiskFlag::query()->where('rule', 'delayed_milestones')->sole()->cleared_note)->toBe('No milestone is delayed or past its date.');
});

it('rechecks when tracking data is removed', function () {
    $figure = app(ReportedDisbursements::class)->record($this->clerk, $this->lake, '2026-09-30', '2500000');

    expect(RiskFlag::query()->open()->count())->toBe(0);

    app(ReportedDisbursements::class)->remove($this->clerk, $figure);

    expect(RiskFlag::query()->open()->sole()->reason)->toContain('neither the agency nor GEF’s files record any disbursement');
});

it('reads only the latest PIR year’s ratings', function () {
    $ratings = app(PirRatings::class);
    $ratings->record($this->clerk, $this->lake, 2025, PerformanceRating::HighlyUnsatisfactory, PerformanceRating::Unsatisfactory, RiskRating::High);
    $ratings->record($this->clerk, $this->lake, 2026, PerformanceRating::Satisfactory, PerformanceRating::Satisfactory, RiskRating::Low);

    expect(RiskFlag::query()->where('rule', 'poor_pir_ratings')->sole()->cleared_note)->toStartWith('PIR 2026 (July 2025 to June 2026)');
});

it('flags poor PIR ratings, and clears the flag when better ones are recorded', function () {
    $ratings = app(PirRatings::class)->record($this->clerk, $this->lake, 2026, PerformanceRating::Satisfactory, PerformanceRating::Unsatisfactory, RiskRating::Substantial);

    expect(RiskFlag::query()->open()->where('rule', 'poor_pir_ratings')->sole()->reason)
        ->toBe('PIR 2026 (July 2025 to June 2026): development objective Satisfactory (S), implementation progress Unsatisfactory (U).');

    app(PirRatings::class)->change($this->clerk, $ratings, PerformanceRating::Satisfactory, PerformanceRating::ModeratelySatisfactory, RiskRating::Moderate);

    expect(RiskFlag::query()->where('rule', 'poor_pir_ratings')->sole()->cleared_note)
        ->toBe('PIR 2026 (July 2025 to June 2026): development objective Satisfactory (S), implementation progress Moderately satisfactory (MS).');
});

it('clears every flag once a project is no longer under implementation', function () {
    $this->lake->forceFill(['gef_stage' => ProjectStage::Completed])->save();

    expect(riskFlagsOf($this->lake))->toBe([[
        'rule' => 'low_disbursement',
        'open' => false,
        'reason' => RiskFlag::query()->sole()->reason,
        'note' => 'Not under implementation (Completed), so the portal no longer checks it.',
    ]]);
});

it('clears a flag a rule can no longer check, and lists the project as one it can’t check', function () {
    $this->lake->forceFill(['gef_end_date' => null])->save();

    expect(RiskFlag::query()->sole()->cleared_note)->toBe('Can’t be checked any more: no start or end date.')
        ->and(app(UncheckedProjects::class)->missingFor($this->lake))->toBe('no start or end date; no milestones; no PIR ratings');
});

it('rechecks a project when its stage, dates or grant change, and not for other changes', function () {
    DB::table('risk_flags')->update(['reason' => 'Stale.']);

    $this->lake->forceFill(['gef_title' => 'Lake Victoria basin, phase 2'])->save();
    expect(RiskFlag::query()->sole()->reason)->toBe('Stale.');

    $this->lake->forceFill(['gef_grant_usd' => '3000000.00'])->save();
    expect(RiskFlag::query()->sole()->reason)->toContain('of the USD 3,000,000.00 grant');
});

it('rechecks once the change is committed, and not at all when it is rolled back', function () {
    DB::transaction(function () {
        app(ReportedDisbursements::class)->record($this->clerk, $this->lake, '2026-09-30', '2500000');

        expect(RiskFlag::query()->sole()->isOpen())->toBeTrue();
    });

    expect(RiskFlag::query()->sole()->isOpen())->toBeFalse();

    $forest = Project::factory()->create(['gef_start_date' => '2026-01-01', 'gef_end_date' => '2030-01-01']);

    try {
        DB::transaction(function () use ($forest) {
            app(Milestones::class)->add($this->clerk, $forest, 'Inception workshop', '2026-03-31');

            throw new RuntimeException('Something else went wrong.');
        });
    } catch (RuntimeException) {
        // Rolled back, milestone and all.
    }

    expect(riskFlagsOf($forest))->toBe([]);
});

it('checks every project after a GEF sync, which writes GEF’s payments without model events', function () {
    DB::table('gef_disbursements')->insert(['project_id' => $this->lake->id, 'disbursed_on' => '2025-03-01', 'amount_usd' => '2000000.00', 'created_at' => now()]);

    expect(RiskFlag::query()->sole()->isOpen())->toBeTrue();

    $run = (new SyncRun)->forceFill(['trigger' => SyncTrigger::Schedule, 'status' => SyncStatus::Succeeded, 'started_at' => now(), 'finished_at' => now()]);
    $run->save();
    event(new SyncRunFinished($run));

    expect(RiskFlag::query()->sole()->cleared_note)->toBe('GEF’s payments total USD 2,000,000.00 in its file of 20 Oct 2026: 50.0% of the USD 4,000,000.00 grant, past mid-term.');
});

it('reports a check that fails, without spoiling the sync or the change that set it off', function () {
    Exceptions::fake();
    app()->instance(RiskRules::class, new RiskRules([riskFlagsThrowingRule()]));
    app()->forgetInstance(RiskFlagWatcher::class);

    $run = (new SyncRun)->forceFill(['trigger' => SyncTrigger::Schedule, 'status' => SyncStatus::Succeeded, 'started_at' => now(), 'finished_at' => now()]);
    $run->save();
    event(new SyncRunFinished($run));
    $figure = app(ReportedDisbursements::class)->record($this->clerk, $this->lake, '2026-09-30', '2500000');

    expect($figure->exists)->toBeTrue()
        ->and(RiskFlag::query()->sole()->isOpen())->toBeTrue();
    Exceptions::assertReportedCount(2);
    Exceptions::assertReported(fn (RuntimeException $failure): bool => $failure->getMessage() === 'The check broke.');
});

it('catches what time alone brings in the nightly check, and changes nothing when run again', function () {
    // Halfway between 1 Jan 2025 and 1 Jan 2029 is 1 Jan 2027.
    $forest = Project::factory()->create(['gef_project_id' => '4000', 'gef_start_date' => '2025-01-01', 'gef_end_date' => '2029-01-01', 'gef_grant_usd' => '1000000.00']);

    expect(riskFlagsOf($forest))->toBe([]);

    $this->travelTo('2027-01-02 00:30:00');

    $this->artisan('gef:risk-flags')
        ->expectsOutput('Checked 2 project(s): 1 flag(s) raised, 0 cleared, 1 still open.')
        ->assertSuccessful();
    $this->artisan('gef:risk-flags')
        ->expectsOutput('Checked 2 project(s): 0 flag(s) raised, 0 cleared, 2 still open.')
        ->assertSuccessful();

    expect(RiskFlag::query()->open()->count())->toBe(2);
});

it('works out today’s date in Nairobi', function () {
    $forest = Project::factory()->create(['gef_start_date' => '2025-01-01', 'gef_end_date' => '2029-01-01']);

    // Halfway is 1 Jan 2027. 21:30 that day in UTC is 00:30 on 2 Jan in Nairobi: past mid-term.
    $before = app(RiskFlagUpdater::class)->recalculate([$forest->id], CarbonImmutable::parse('2027-01-01 20:59:59', 'UTC'));
    $after = app(RiskFlagUpdater::class)->recalculate([$forest->id], CarbonImmutable::parse('2027-01-01 21:30:00', 'UTC'));

    // Only the project asked for is checked.
    expect([$before->projects, $before->raised, $after->projects, $after->raised])->toBe([1, 0, 1, 1]);
});

it('never has two open flags for the same project and rule', function () {
    app(RiskFlagUpdater::class)->recalculate();
    app(RiskFlagUpdater::class)->recalculate([$this->lake->id, $this->lake->id]);

    expect(RiskFlag::query()->count())->toBe(1)
        ->and(fn () => DB::transaction(fn () => DB::table('risk_flags')->insert([
            'project_id' => $this->lake->id, 'rule' => 'low_disbursement', 'reason' => 'Again.', 'raised_at' => now(), 'checked_at' => now(),
        ])))->toThrow(UniqueConstraintViolationException::class, 'risk_flags_one_open');
});

it('takes turns: each recalculation holds a lock until it commits', function () {
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries) {
        $queries[] = $query->sql;
    });

    app(RiskFlagUpdater::class)->recalculate();

    expect($queries[0])->toBe("select pg_advisory_xact_lock(hashtext('gef_risk_flags'))");
});

it('keeps every flag: none is deleted, and a cleared one never changes', function () {
    $open = RiskFlag::query()->sole();
    app(ReportedDisbursements::class)->record($this->clerk, $this->lake, '2026-09-30', '2500000');
    $cleared = $open->fresh();

    expect(fn () => DB::transaction(fn () => DB::table('risk_flags')->where('id', $cleared->id)->delete()))
        ->toThrow(QueryException::class, 'Risk flags are kept: DELETE on risk_flags is not allowed')
        ->and(fn () => DB::transaction(fn () => DB::statement('truncate risk_flags')))
        ->toThrow(QueryException::class, 'Risk flags are kept: TRUNCATE on risk_flags is not allowed')
        ->and(fn () => DB::transaction(fn () => DB::table('risk_flags')->where('id', $cleared->id)->update(['cleared_note' => 'Something else.'])))
        ->toThrow(QueryException::class, "Risk flag {$cleared->id} was cleared, so it can't change");

    app(ReportedDisbursements::class)->record($this->clerk, $this->lake, '2026-10-31', '1000000');
    $reopened = RiskFlag::query()->open()->sole();

    expect(fn () => DB::transaction(fn () => DB::table('risk_flags')->where('id', $reopened->id)->update(['rule' => 'delayed_milestones'])))
        ->toThrow(QueryException::class, "Risk flag {$reopened->id} keeps its project, rule and when it was raised")
        ->and(fn () => DB::transaction(fn () => DB::table('risk_flags')->where('id', $reopened->id)->update(['raised_at' => now()->subDay()])))
        ->toThrow(QueryException::class, 'keeps its project, rule and when it was raised')
        ->and(fn () => DB::transaction(fn () => DB::table('risk_flags')->where('id', $reopened->id)->update(['reason' => ' '])))
        ->toThrow(QueryException::class, 'risk_flags_reason_present')
        ->and(fn () => DB::transaction(fn () => DB::table('risk_flags')->where('id', $reopened->id)->update(['cleared_at' => now()])))
        ->toThrow(QueryException::class, 'risk_flags_cleared_says_why')
        ->and(fn () => DB::transaction(fn () => DB::table('risk_flags')->where('id', $reopened->id)->update(['checked_at' => now()->subYear()])))
        ->toThrow(QueryException::class, 'risk_flags_checked_after_raised')
        ->and(fn () => DB::transaction(fn () => DB::table('risk_flags')->where('id', $reopened->id)->update(['cleared_at' => now()->subYear(), 'cleared_note' => 'Gone.'])))
        ->toThrow(QueryException::class, 'risk_flags_cleared_after_raised')
        ->and(fn () => DB::transaction(fn () => DB::table('risk_flags')->insert([
            'project_id' => $this->lake->id, 'rule' => 'Not a rule', 'reason' => 'Why.', 'raised_at' => now(), 'checked_at' => now(),
        ])))->toThrow(QueryException::class, 'risk_flags_rule_valid')
        ->and(fn () => DB::transaction(fn () => DB::table('projects')->where('id', $this->lake->id)->delete()))
        ->toThrow(QueryException::class);
});

it('runs the check every night at 03:00 and the summary on Mondays at 07:00, Nairobi time', function () {
    $events = collect(app(Schedule::class)->events());
    $nightly = $events->first(fn (Event $event): bool => str_contains((string) $event->command, 'gef:risk-flags'));
    $weekly = $events->first(fn (Event $event): bool => str_contains((string) $event->command, 'gef:risk-digest'));

    expect($nightly?->expression)->toBe('0 3 * * *')
        ->and($nightly?->timezone)->toBe('Africa/Nairobi')
        ->and($weekly?->expression)->toBe('0 7 * * 1')
        ->and($weekly?->timezone)->toBe('Africa/Nairobi');
});

it('refuses to roll back the flags table while there are flags', function () {
    $migration = require database_path('migrations/2026_12_26_110000_create_risk_flags_table.php');

    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'The portal has raised risk flags, and rolling back would erase their history. Nothing was changed.');
});

it('rolls back the flags table when there are none, and back up again', function () {
    DB::statement('alter table risk_flags disable trigger risk_flags_guard');
    DB::table('risk_flags')->delete();
    DB::statement('alter table risk_flags enable trigger risk_flags_guard');
    $migration = require database_path('migrations/2026_12_26_110000_create_risk_flags_table.php');

    $migration->down();

    expect(DB::scalar("select to_regclass('risk_flags')"))->toBeNull()
        ->and(DB::scalar("select count(*) from pg_proc where proname = 'gef_risk_flags_guard'"))->toBe(0);

    $migration->up();

    expect(DB::scalar("select to_regclass('risk_flags')::text"))->toBe('risk_flags');
});
