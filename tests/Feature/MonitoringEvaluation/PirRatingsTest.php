<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEntry;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Enums\PerformanceRating;
use App\Modules\MonitoringEvaluation\Enums\RiskRating;
use App\Modules\MonitoringEvaluation\Models\PirRating;
use App\Modules\MonitoringEvaluation\Tracking\PirRatings;
use App\Modules\MonitoringEvaluation\Tracking\TrackingRefused;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

/*
| PIR ratings (step 7a, AS3): one set per project and PIR year, on GEF's
| scales, for years that have ended. They save at once and the audit log
| keeps every change (UJ5).
|
| The audit details are in the order PostgreSQL keeps jsonb keys: shorter
| keys first.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-12-24 09:00:00');
    $this->approver = User::factory()->withTwoFactor()->create(['name' => 'Achieng Approver']);
    $this->approver->assignRole(Role::OfpApprover->value);
    $this->project = Project::factory()->create(['gef_project_id' => '9708']);
    $this->ratings = app(PirRatings::class);
});

function lastRatingsAudit(AuditEvent $event): Activity
{
    return Activity::query()->where('event', $event->value)->latest('id')->firstOrFail();
}

it("records a year's ratings, and the audit log says who recorded what", function () {
    $ratings = $this->ratings->record($this->approver, $this->project, 2026, PerformanceRating::Satisfactory, PerformanceRating::ModeratelyUnsatisfactory, RiskRating::Substantial, 'Procurement delays.');

    expect($ratings->fresh())
        ->pir_year->toBe(2026)
        ->objective_rating->toBe(PerformanceRating::Satisfactory)
        ->progress_rating->toBe(PerformanceRating::ModeratelyUnsatisfactory)
        ->risk_rating->toBe(RiskRating::Substantial)
        ->and(AuditEntry::details(lastRatingsAudit(AuditEvent::PirRatingsRecorded)))
        ->toBe('Note: Procurement delays.; Risk: Substantial; Year: PIR 2026 (July 2025 to June 2026); Development objective: Satisfactory (S); Implementation progress: Moderately unsatisfactory (MU)');
});

it('rates only PIR years that have ended, once each', function (int $year, string $message) {
    if ($year === 2025) {
        $this->ratings->record($this->approver, $this->project, 2025, PerformanceRating::Satisfactory, PerformanceRating::Satisfactory, RiskRating::Low);
    }

    expect(fn () => $this->ratings->record($this->approver, $this->project, $year, PerformanceRating::Satisfactory, PerformanceRating::Satisfactory, RiskRating::Low))
        ->toThrow(TrackingRefused::class, $message);
})->with([
    'a year still running' => [2027, 'Ratings are for a PIR year that has ended: 1992 to 2026. Nothing was changed.'],
    'a year before the GEF' => [1991, 'Ratings are for a PIR year that has ended: 1992 to 2026. Nothing was changed.'],
    'a year rated already' => [2025, 'GEF 9708 has ratings for PIR 2025 (July 2024 to June 2025) already. Change those instead. Nothing was changed.'],
]);

it('corrects ratings, logging what they were, and logs nothing when nothing changed', function () {
    $ratings = $this->ratings->record($this->approver, $this->project, 2026, PerformanceRating::Satisfactory, PerformanceRating::Satisfactory, RiskRating::Low);

    $this->ratings->change($this->approver, $ratings, PerformanceRating::Satisfactory, PerformanceRating::ModeratelySatisfactory, RiskRating::Moderate);

    expect($ratings->fresh()->progress_rating)->toBe(PerformanceRating::ModeratelySatisfactory)
        ->and(AuditEntry::details(lastRatingsAudit(AuditEvent::PirRatingsChanged)))
        ->toBe('Risk: Low → Moderate; Implementation progress: Satisfactory (S) → Moderately satisfactory (MS); Year: PIR 2026 (July 2025 to June 2026)');

    $logged = Activity::query()->count();
    $this->ratings->change($this->approver, $ratings, PerformanceRating::Satisfactory, PerformanceRating::ModeratelySatisfactory, RiskRating::Moderate, ' ');
    expect(Activity::query()->count())->toBe($logged);
});

it('removes ratings entered by mistake, and the audit log keeps what they said', function () {
    $ratings = $this->ratings->record($this->approver, $this->project, 2026, PerformanceRating::Satisfactory, PerformanceRating::Satisfactory, RiskRating::Low);
    $stale = PirRating::query()->findOrFail($ratings->id);

    $this->ratings->remove($this->approver, $ratings);

    expect(PirRating::query()->count())->toBe(0)
        ->and(AuditEntry::details(lastRatingsAudit(AuditEvent::PirRatingsRemoved)))->toContain('Year: PIR 2026 (July 2025 to June 2026)')
        ->and(fn () => $this->ratings->change($this->approver, $stale, PerformanceRating::Satisfactory, PerformanceRating::Satisfactory, RiskRating::Low))
        ->toThrow(TrackingRefused::class, 'Someone removed these ratings meanwhile. Nothing was changed.');
});

it('marks ratings of moderately unsatisfactory or worse as a concern', function () {
    expect(array_map(fn (PerformanceRating $rating): bool => $rating->isOfConcern(), PerformanceRating::cases()))
        ->toBe([false, false, false, true, true, true]);
});
