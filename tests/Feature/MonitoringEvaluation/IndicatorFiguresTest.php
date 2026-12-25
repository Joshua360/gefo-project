<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEntry;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Models\IndicatorFigure;
use App\Modules\MonitoringEvaluation\Tracking\IndicatorFigures;
use App\Modules\MonitoringEvaluation\Tracking\Indicators;
use App\Modules\MonitoringEvaluation\Tracking\TrackingRefused;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

/*
| An indicator's actual on a date (step 7b, M07-005, M07-011), with where it
| comes from: one figure per indicator and date, never in the future. The
| latest one shows how far the indicator has come. The audit log keeps every
| change (UJ5).
|
| The audit details are in the order PostgreSQL keeps jsonb keys: shorter
| keys first.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->travelTo('2026-12-24 09:00:00');
    $this->clerk = User::factory()->withTwoFactor()->create(['name' => 'Wanjiru Clerk']);
    $this->clerk->assignRole(Role::DataClerk->value);
    $this->project = Project::factory()->create(['gef_project_id' => '10209']);
    $this->indicator = app(Indicators::class)->add($this->clerk, $this->project, 'Area of land and ecosystems under restoration', 'Hectares', null, '19000', '2027-03-30');
    $this->figures = app(IndicatorFigures::class);
});

function lastFigureAudit(AuditEvent $event): Activity
{
    return Activity::query()->where('event', $event->value)->latest('id')->firstOrFail();
}

it('records a figure with where it comes from, and the audit log says who recorded what', function () {
    $figure = $this->figures->record($this->clerk, $this->indicator, '2026-06-30', ' 58,704 ', ' PIR 2026, page 12 ');
    $entry = lastFigureAudit(AuditEvent::IndicatorFigureRecorded);

    // "value" is the column; an expectation's own ->value is what it holds.
    expect($figure->fresh()->getAttribute('value'))->toBe('58704.0000')
        ->and($figure->fresh())
        ->project_id->toBe($this->project->id)
        ->as_of->toBe('2026-06-30')
        ->note->toBe('PIR 2026, page 12')
        ->recorded_by->toBe($this->clerk->id)
        ->and($entry->subject_id)->toBe($this->project->id)
        ->and(AuditEntry::details($entry))->toBe('Note: PIR 2026, page 12; As of: 2026-06-30; Figure: 58,704 Hectares; Indicator: Area of land and ecosystems under restoration');
});

it('shows the latest figure, how far it has come, and what is missing', function () {
    expect($this->indicator->fresh()->gaps(null))->toBe(['No figure yet']);

    $this->figures->record($this->clerk, $this->indicator, '2026-06-30', '9500');
    $this->figures->record($this->clerk, $this->indicator, '2025-06-30', '4000');
    $indicator = $this->indicator->fresh(['latestFigure']);

    expect($indicator->latestFigure->as_of)->toBe('2026-06-30')
        ->and($indicator->progress($indicator->latestFigure->value))->toBe('50.0%')
        ->and($indicator->gaps($indicator->latestFigure))->toBe([]);
});

it('keeps one figure per indicator and date, and refuses dates still to come', function () {
    $this->figures->record($this->clerk, $this->indicator, '2026-06-30', '1000');
    $other = app(Indicators::class)->add($this->clerk, $this->project, 'People benefiting', 'People');

    expect(fn () => $this->figures->record($this->clerk, $this->indicator, '2026-06-30', '2000'))
        ->toThrow(TrackingRefused::class, '“Area of land and ecosystems under restoration” has a figure for 30 Jun 2026 already. Change that one instead. Nothing was changed.')
        ->and(fn () => $this->figures->record($this->clerk, $this->indicator, '2026-12-25', '2000'))
        ->toThrow(TrackingRefused::class, 'The date can’t be in the future. Nothing was changed.')
        ->and($this->figures->record($this->clerk, $other, '2026-06-30', '3')->exists)->toBeTrue();
});

it('needs the figure itself, as a number', function (string $typed, string $message) {
    expect(fn () => $this->figures->record($this->clerk, $this->indicator, '2026-06-30', $typed))
        ->toThrow(TrackingRefused::class, $message)
        ->and(IndicatorFigure::query()->count())->toBe(0);
})->with([
    'nothing' => ['  ', 'Give the figure. Nothing was changed.'],
    'words' => ['most of it', 'Give the figure as a number'],
]);

it('corrects a figure, logging what it was, and refuses to move it onto a taken date', function () {
    $june = $this->figures->record($this->clerk, $this->indicator, '2026-06-30', '1000');
    $this->figures->record($this->clerk, $this->indicator, '2026-09-30', '2000');

    $this->figures->change($this->clerk, $june, '2026-06-30', '1500', 'Corrected by the agency');
    $this->figures->change($this->clerk, $june, '2026-06-30', '1,500.00', 'Corrected by the agency');

    expect($june->fresh()->getAttribute('value'))->toBe('1500.0000')
        ->and(Activity::query()->where('event', AuditEvent::IndicatorFigureChanged->value)->count())->toBe(1)
        ->and(AuditEntry::details(lastFigureAudit(AuditEvent::IndicatorFigureChanged)))
        ->toBe('Note: none → Corrected by the agency; Figure: 1,000 Hectares → 1,500 Hectares')
        ->and(fn () => $this->figures->change($this->clerk, $june, '2026-09-30', '1500'))
        ->toThrow(TrackingRefused::class, 'has a figure for 30 Sep 2026 already');
});

it('removes a figure entered by mistake, and refuses one someone removed meanwhile', function () {
    $figure = $this->figures->record($this->clerk, $this->indicator, '2026-06-30', '1000');
    $stale = IndicatorFigure::query()->findOrFail($figure->id);

    $this->figures->remove($this->clerk, $figure);

    expect(IndicatorFigure::query()->count())->toBe(0)
        ->and(AuditEntry::details(lastFigureAudit(AuditEvent::IndicatorFigureRemoved)))
        ->toBe('Note: none; As of: 2026-06-30; Figure: 1,000 Hectares; Indicator: Area of land and ecosystems under restoration')
        ->and(fn () => $this->figures->change($this->clerk, $stale, '2026-06-30', '5'))
        ->toThrow(TrackingRefused::class, 'Someone removed this figure meanwhile. Nothing was changed.');
});
