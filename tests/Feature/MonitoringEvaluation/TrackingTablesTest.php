<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Enums\PerformanceRating;
use App\Modules\MonitoringEvaluation\Enums\RiskRating;
use App\Modules\MonitoringEvaluation\Tracking\Milestones;
use App\Modules\MonitoringEvaluation\Tracking\PirRatings;
use App\Modules\MonitoringEvaluation\Tracking\ReportedDisbursements;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

/*
| The tracking tables (step 7a) hold their own rules, whatever writes to
| them, and refuse to be rolled back while they hold what staff entered.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-12-24 09:00:00');
    $this->user = User::factory()->withTwoFactor()->create();
    $this->user->assignRole(Role::DataClerk->value);
    $this->project = Project::factory()->create();
});

it('refuses milestones that contradict themselves', function (array $row, string $constraint) {
    $insert = fn () => DB::transaction(fn () => DB::table('milestones')->insert([
        'project_id' => $this->project->id,
        'title' => 'Survey',
        'planned_on' => '2026-06-30',
        'status' => 'planned',
        'created_by' => $this->user->id,
        'updated_by' => $this->user->id,
        'created_at' => now(),
        'updated_at' => now(),
        ...$row,
    ]));

    expect($insert)->toThrow(QueryException::class, $constraint);
})->with([
    'an unknown status' => [['status' => 'late'], 'milestones_status_valid'],
    'a blank name' => [['title' => '  '], 'milestones_title_present'],
    'done with no date' => [['status' => 'done'], 'milestones_done_has_date'],
    'a done date on a planned milestone' => [['completed_on' => '2026-07-01'], 'milestones_done_has_date'],
    'delayed with no new date' => [['status' => 'delayed', 'status_note' => 'Rains.'], 'milestones_delay_has_date'],
    'delayed to an earlier date' => [['status' => 'delayed', 'revised_on' => '2026-06-01', 'status_note' => 'Rains.'], 'milestones_delay_is_later'],
    'delayed with no reason' => [['status' => 'delayed', 'revised_on' => '2026-09-30'], 'milestones_reason_given'],
    'cancelled with no reason' => [['status' => 'cancelled', 'status_note' => ' '], 'milestones_reason_given'],
]);

it('refuses a negative total, two figures for one date, and ratings off GEF’s scales', function () {
    $figure = fn (string $date, string $amount) => fn () => DB::transaction(fn () => DB::table('reported_disbursements')->insert([
        'project_id' => $this->project->id, 'as_of' => $date, 'cumulative_usd' => $amount,
        'recorded_by' => $this->user->id, 'updated_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]));
    $ratings = fn (array $row) => fn () => DB::transaction(fn () => DB::table('pir_ratings')->insert([
        'project_id' => $this->project->id, 'pir_year' => 2026, 'objective_rating' => 'S', 'progress_rating' => 'S', 'risk_rating' => 'L',
        'recorded_by' => $this->user->id, 'updated_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(), ...$row,
    ]));

    $figure('2026-06-30', '100')();
    $ratings([])();

    expect($figure('2026-09-30', '-1'))->toThrow(QueryException::class, 'reported_disbursements_not_negative')
        ->and($figure('2026-06-30', '200'))->toThrow(QueryException::class, 'reported_disbursements_project_id_as_of_unique')
        ->and($ratings(['pir_year' => 2025, 'objective_rating' => 'X']))->toThrow(QueryException::class, 'pir_ratings_objective_valid')
        ->and($ratings(['pir_year' => 2025, 'progress_rating' => 'HSS']))->toThrow(QueryException::class, 'value too long')
        ->and($ratings(['pir_year' => 2025, 'risk_rating' => 'X']))->toThrow(QueryException::class, 'pir_ratings_risk_valid')
        ->and($ratings(['pir_year' => 1990]))->toThrow(QueryException::class, 'pir_ratings_year_valid')
        ->and($ratings([]))->toThrow(QueryException::class, 'pir_ratings_project_id_pir_year_unique');
});

it('refuses a payment of 0 from GEF, which says nothing', function () {
    expect(fn () => DB::table('gef_disbursements')->insert(['project_id' => $this->project->id, 'disbursed_on' => '2026-06-30', 'amount_usd' => '0', 'created_at' => now()]))
        ->toThrow(QueryException::class, 'gef_disbursements_amount_not_zero');
});

it('refuses to roll back while staff have entered tracking data', function (string $file, Closure $enter, string $message) {
    $migration = require database_path("migrations/{$file}.php");
    $enter($this->user, $this->project);

    expect(fn () => $migration->down())->toThrow(RuntimeException::class, $message);
})->with([
    'milestones' => ['2026_12_24_130200_create_milestones_table', fn (User $user, Project $project) => app(Milestones::class)->add($user, $project, 'Survey', '2026-06-30'), 'Projects have milestones'],
    'disbursement figures' => ['2026_12_24_130300_create_reported_disbursements_table', fn (User $user, Project $project) => app(ReportedDisbursements::class)->record($user, $project, '2026-06-30', '1'), 'Projects have disbursement figures'],
    'PIR ratings' => ['2026_12_24_130400_create_pir_ratings_table', fn (User $user, Project $project) => app(PirRatings::class)->record($user, $project, 2026, PerformanceRating::Satisfactory, PerformanceRating::Satisfactory, RiskRating::Low), 'Projects have PIR ratings'],
]);
