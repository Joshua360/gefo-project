<?php

use App\Modules\AnalyticsIntelligence\Figures\DisbursedFigure;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskCheck;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskOutcome;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskRule;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskRules;
use App\Modules\AnalyticsIntelligence\RiskFlags\RiskSubject;
use App\Modules\AnalyticsIntelligence\RiskFlags\Rules\DelayedMilestonesRule;
use App\Modules\AnalyticsIntelligence\RiskFlags\Rules\LowDisbursementRule;
use App\Modules\AnalyticsIntelligence\RiskFlags\Rules\PoorPirRatingsRule;
use App\Modules\MonitoringEvaluation\Enums\MilestoneStatus;
use App\Modules\MonitoringEvaluation\Enums\PerformanceRating;
use App\Modules\MonitoringEvaluation\Enums\RiskRating;
use App\Modules\MonitoringEvaluation\Models\Milestone;
use App\Modules\MonitoringEvaluation\Models\PirRating;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;

/*
| The risk rules (step 10c, the OFP's defaults S5 to S8 until it confirms).
| Each says in plain words why it flags a project, why not, or what the
| project lacks for it to check.
*/

const RISK_TODAY = '2026-12-26';

/**
 * A project under implementation from 1 Jul 2023 to 1 Jul 2027, so halfway
 * is 30 Jun 2025, with a USD 4,000,000 grant of which the agency reports
 * USD 1,000,000 disbursed.
 *
 * @param  array<string, mixed>  $with
 */
function riskSubject(array $with = []): RiskSubject
{
    $with += [
        'projectId' => 1,
        'gefProjectId' => '9708',
        'stage' => ProjectStage::UnderImplementation,
        'startDate' => '2023-07-01',
        'endDate' => '2027-07-01',
        'grantCents' => 400_000_000,
        'disbursed' => DisbursedFigure::choose('1000000.00', '2026-09-30', 0, null, null),
        'milestones' => [],
        'latestPir' => null,
    ];

    return new RiskSubject(...$with);
}

function riskMilestone(string $title, string $plannedOn, MilestoneStatus $status = MilestoneStatus::Planned, ?string $revisedOn = null): Milestone
{
    return (new Milestone)->forceFill(['title' => $title, 'planned_on' => $plannedOn, 'status' => $status, 'revised_on' => $revisedOn]);
}

function riskPir(int $year, PerformanceRating $objective, PerformanceRating $progress): PirRating
{
    return (new PirRating)->forceFill(['pir_year' => $year, 'objective_rating' => $objective, 'progress_rating' => $progress, 'risk_rating' => RiskRating::Moderate]);
}

function riskRules(): RiskRules
{
    return new RiskRules([new LowDisbursementRule, new DelayedMilestonesRule, new PoorPirRatingsRule]);
}

function riskRule(string $key): RiskRule
{
    return new class($key) implements RiskRule
    {
        public function __construct(private string $key) {}

        public function key(): string
        {
            return $this->key;
        }

        public function label(): string
        {
            return 'A rule';
        }

        public function check(RiskSubject $project, string $today): RiskCheck
        {
            return RiskCheck::clear('Fine.');
        }
    };
}

it('flags a project past mid-term that has disbursed less than half its grant, saying why', function () {
    $check = (new LowDisbursementRule)->check(riskSubject(), RISK_TODAY);

    expect($check->outcome)->toBe(RiskOutcome::Flagged)
        ->and($check->text)->toBe('Past mid-term (halfway between 1 Jul 2023 and 1 Jul 2027 is 30 Jun 2025), and the agency reports USD 1,000,000.00 disbursed by 30 Sep 2026: 25.0% of the USD 4,000,000.00 grant, under 50%.');
});

it('says where the disbursed figure comes from: the agency, GEF’s payments, or neither', function () {
    $gef = (new LowDisbursementRule)->check(riskSubject(['disbursed' => DisbursedFigure::choose(null, null, 2, '500000.00', '2026-10-20')]), RISK_TODAY);
    $none = (new LowDisbursementRule)->check(riskSubject(['disbursed' => DisbursedFigure::choose(null, null, 0, null, null)]), RISK_TODAY);

    expect($gef->text)->toContain('and GEF’s payments total USD 500,000.00 in its file of 20 Oct 2026: 12.5% of the USD 4,000,000.00 grant, under 50%.')
        ->and($none->text)->toContain('and neither the agency nor GEF’s files record any disbursement: 0.0% of the USD 4,000,000.00 grant, under 50%.');
});

it('leaves a project that has disbursed half its grant, or is not yet past mid-term', function () {
    $half = (new LowDisbursementRule)->check(riskSubject(['disbursed' => DisbursedFigure::choose('2000000.00', '2026-09-30', 0, null, null)]), RISK_TODAY);
    $onTheDay = (new LowDisbursementRule)->check(riskSubject(), '2025-06-30');
    $dayAfter = (new LowDisbursementRule)->check(riskSubject(), '2025-07-01');

    expect($half->outcome)->toBe(RiskOutcome::Clear)
        ->and($half->text)->toBe('The agency reports USD 2,000,000.00 disbursed by 30 Sep 2026: 50.0% of the USD 4,000,000.00 grant, past mid-term.')
        ->and($onTheDay->outcome)->toBe(RiskOutcome::Clear)
        ->and($onTheDay->text)->toBe('Not yet past mid-term: halfway between 1 Jul 2023 and 1 Jul 2027 is 30 Jun 2025.')
        ->and($dayAfter->isFlagged())->toBeTrue();
});

it('can’t check disbursement without both dates, in order, and a grant', function (array $with, string $missing) {
    $check = (new LowDisbursementRule)->check(riskSubject($with), RISK_TODAY);

    expect($check->outcome)->toBe(RiskOutcome::CannotCheck)
        ->and($check->text)->toBe($missing);
})->with([
    'no start date' => [['startDate' => null], 'no start or end date'],
    'no end date' => [['endDate' => null], 'no start or end date'],
    'ending as it starts' => [['endDate' => '2023-07-01'], 'an end date that isn’t after its start date'],
    'no grant' => [['grantCents' => null], 'no grant figure'],
    'a grant of nothing' => [['grantCents' => 0], 'no grant figure'],
]);

it('flags milestones marked delayed, and those still planned after their date, naming them', function () {
    $check = (new DelayedMilestonesRule)->check(riskSubject(['milestones' => [
        riskMilestone('Inception workshop', '2024-01-15', MilestoneStatus::Done),
        riskMilestone('Baseline survey', '2025-06-30', MilestoneStatus::Delayed, '2027-03-31'),
        riskMilestone('Tree nurseries set up', '2026-12-25'),
        riskMilestone('County plans adopted', '2026-12-26'),
        riskMilestone('Dropped study', '2025-01-01', MilestoneStatus::Cancelled),
    ]]), RISK_TODAY);

    expect($check->outcome)->toBe(RiskOutcome::Flagged)
        ->and($check->text)->toBe('2 milestones are behind: “Baseline survey”, planned for 30 Jun 2025, delayed to 31 Mar 2027; “Tree nurseries set up”, planned for 25 Dec 2026 and not marked done.');
});

it('names at most five milestones, and counts the rest', function () {
    $milestones = array_map(fn (int $n): Milestone => riskMilestone("Step {$n}", "2026-0{$n}-01"), range(1, 7));

    $check = (new DelayedMilestonesRule)->check(riskSubject(['milestones' => $milestones]), RISK_TODAY);

    expect($check->text)->toStartWith('7 milestones are behind: “Step 1”, planned for 1 Jan 2026 and not marked done; ')
        ->and($check->text)->toEndWith('“Step 5”, planned for 1 May 2026 and not marked done; and 2 more.')
        ->and($check->text)->not->toContain('Step 6');
});

it('leaves milestones that are done, cancelled, or not yet due, and can’t check a project with none', function () {
    $clear = (new DelayedMilestonesRule)->check(riskSubject(['milestones' => [
        riskMilestone('Done', '2024-01-15', MilestoneStatus::Done),
        riskMilestone('Due today', '2026-12-26'),
    ]]), RISK_TODAY);
    $none = (new DelayedMilestonesRule)->check(riskSubject(), RISK_TODAY);
    $one = (new DelayedMilestonesRule)->check(riskSubject(['milestones' => [riskMilestone('Due yesterday', '2026-12-25')]]), RISK_TODAY);

    expect($clear->outcome)->toBe(RiskOutcome::Clear)
        ->and($clear->text)->toBe('No milestone is delayed or past its date.')
        ->and($none->outcome)->toBe(RiskOutcome::CannotCheck)
        ->and($none->text)->toBe('no milestones')
        ->and($one->text)->toStartWith('1 milestone is behind: “Due yesterday”');
});

it('flags the latest PIR when either rating is moderately unsatisfactory or worse', function (PerformanceRating $objective, PerformanceRating $progress, bool $flagged) {
    $check = (new PoorPirRatingsRule)->check(riskSubject(['latestPir' => riskPir(2026, $objective, $progress)]), RISK_TODAY);

    expect($check->isFlagged())->toBe($flagged)
        ->and($check->text)->toBe("PIR 2026 (July 2025 to June 2026): development objective {$objective->label()}, implementation progress {$progress->label()}.");
})->with([
    'both satisfactory' => [PerformanceRating::Satisfactory, PerformanceRating::ModeratelySatisfactory, false],
    'progress MU' => [PerformanceRating::Satisfactory, PerformanceRating::ModeratelyUnsatisfactory, true],
    'objective U' => [PerformanceRating::Unsatisfactory, PerformanceRating::HighlySatisfactory, true],
    'objective HU' => [PerformanceRating::HighlyUnsatisfactory, PerformanceRating::Satisfactory, true],
]);

it('can’t check the PIR ratings of a project that has none', function () {
    $check = (new PoorPirRatingsRule)->check(riskSubject(), RISK_TODAY);

    expect($check->outcome)->toBe(RiskOutcome::CannotCheck)
        ->and($check->text)->toBe('no PIR ratings');
});

it('checks only projects under implementation (S8)', function (?ProjectStage $stage, string $why) {
    $checks = riskRules()->check(riskSubject(['stage' => $stage, 'latestPir' => riskPir(2026, PerformanceRating::Unsatisfactory, PerformanceRating::Unsatisfactory)]), RISK_TODAY);

    expect(array_keys($checks))->toBe(['low_disbursement', 'delayed_milestones', 'poor_pir_ratings'])
        ->and(array_map(fn (RiskCheck $check): RiskOutcome => $check->outcome, array_values($checks)))->each->toBe(RiskOutcome::NotApplicable)
        ->and($checks['poor_pir_ratings']->text)->toBe($why);
})->with([
    'completed' => [ProjectStage::Completed, 'Not under implementation (Completed), so the portal no longer checks it.'],
    'approved, not started' => [ProjectStage::ProjectApproved, 'Not under implementation (Project approved), so the portal no longer checks it.'],
    'no stage' => [null, 'Not under implementation, so the portal no longer checks it.'],
]);

it('checks a project under implementation against every rule, and says what stops them', function () {
    $checks = riskRules()->check(riskSubject(), RISK_TODAY);

    expect($checks['low_disbursement']->isFlagged())->toBeTrue()
        ->and(RiskRules::missing($checks))->toBe('no milestones; no PIR ratings')
        ->and(RiskRules::missing(riskRules()->check(riskSubject(['stage' => ProjectStage::Completed]), RISK_TODAY)))->toBeNull()
        ->and(RiskRules::missing([RiskCheck::cannotCheck('no milestones'), RiskCheck::cannotCheck('no milestones')]))->toBe('no milestones');
});

it('names each flag, including one from a rule no longer checked', function () {
    expect(riskRules()->options())->toBe([
        'low_disbursement' => 'Low disbursement at mid-term',
        'delayed_milestones' => 'Delayed milestones',
        'poor_pir_ratings' => 'PIR ratings of MU or worse',
    ])
        ->and(riskRules()->label('overdue_reports'))->toBe('Overdue reports');
});

it('refuses rules whose keys aren’t valid or are used twice', function (array $keys) {
    expect(fn () => new RiskRules(array_map(riskRule(...), $keys)))->toThrow(LogicException::class);
})->with([
    'used twice' => [['low_disbursement', 'low_disbursement']],
    'capitals' => [['Low_disbursement']],
    'one letter' => [['x']],
    'too long' => [[str_repeat('a', 41)]],
    'punctuation' => [['low-disbursement']],
]);

it('refuses a check that doesn’t say why', function () {
    expect(fn () => RiskCheck::flagged('  '))->toThrow(InvalidArgumentException::class);
});
