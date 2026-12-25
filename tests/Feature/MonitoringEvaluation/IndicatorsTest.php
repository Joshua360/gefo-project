<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEntry;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Models\Indicator;
use App\Modules\MonitoringEvaluation\Models\IndicatorFigure;
use App\Modules\MonitoringEvaluation\Tracking\IndicatorFigures;
use App\Modules\MonitoringEvaluation\Tracking\Indicators;
use App\Modules\MonitoringEvaluation\Tracking\TrackingRefused;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

/*
| What a project measures (step 7b, M07-005): staff add an indicator with
| its unit, and its baseline and target where known. A value left out stays
| unknown and is flagged, never read as zero. Changes save at once and the
| audit log keeps every one (UJ5).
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
    $this->project = Project::factory()->create(['gef_project_id' => '10589']);
    $this->indicators = app(Indicators::class);
});

function lastIndicatorAudit(AuditEvent $event): Activity
{
    return Activity::query()->where('event', $event->value)->latest('id')->firstOrFail();
}

it('adds an indicator, and the audit log says who added what', function () {
    $indicator = $this->indicators->add($this->clerk, $this->project, '  Area of land   under restoration ', ' Hectares ', null, '19,000', '2027-03-30');
    $entry = lastIndicatorAudit(AuditEvent::IndicatorAdded);

    expect($indicator->fresh())
        ->name->toBe('Area of land under restoration')
        ->unit->toBe('Hectares')
        ->baseline->toBeNull()
        ->target->toBe('19000.0000')
        ->target_date->toBe('2027-03-30')
        ->created_by->toBe($this->clerk->id)
        ->and($entry->causer_id)->toBe($this->clerk->id)
        ->and($entry->subject_id)->toBe($this->project->id)
        ->and(AuditEntry::details($entry))->toBe('Name: Area of land under restoration; Unit: Hectares; Target: 19,000; Baseline: none; Target date: 2027-03-30');
});

it('keeps a target that isn’t agreed yet unknown, and flags it', function () {
    $indicator = $this->indicators->add($this->clerk, $this->project, 'People benefiting', 'People');

    expect($indicator->fresh())
        ->target->toBeNull()
        ->baseline->toBeNull()
        ->and($indicator->gaps(null))->toBe(['No target', 'No figure yet'])
        ->and($indicator->progress('100.0000'))->toBeNull();
});

it('refuses what it can’t store or would have to guess', function (array $values, string $message) {
    $add = fn () => $this->indicators->add($this->clerk, $this->project, ...[
        'name' => 'Hectares restored', 'unit' => 'Hectares', 'baseline' => null, 'target' => '1600', 'targetDate' => null, ...$values,
    ]);

    expect($add)->toThrow(TrackingRefused::class, $message)
        ->and(Indicator::query()->count())->toBe(0);
})->with([
    'no name' => [['name' => '  '], 'Give the indicator’s name. Nothing was changed.'],
    'a name too long' => [['name' => str_repeat('a', 301)], 'The indicator’s name is longer than 300 characters. Nothing was changed.'],
    'no unit' => [['unit' => null], 'Give the unit. Nothing was changed.'],
    'a target in words' => [['target' => 'sixteen hundred'], 'Give the target as a number, such as 1600 or 12.5, with at most 4 decimals. Nothing was changed.'],
    'five decimals' => [['baseline' => '1.00001'], 'Give the baseline as a number'],
    'a target equal to the baseline' => [['baseline' => '1,600'], 'The target is the same as the baseline.'],
    'a target date without a target' => [['target' => null, 'targetDate' => '2027-12-31'], 'Give the target as well as its date. Nothing was changed.'],
    'an impossible date' => [['targetDate' => '2027-02-30'], 'Give the target date as a date. Nothing was changed.'],
]);

it('keeps names unique within a project, whatever their case', function () {
    $this->indicators->add($this->clerk, $this->project, 'Hectares restored', 'Hectares');
    $other = Project::factory()->create();

    expect(fn () => $this->indicators->add($this->clerk, $this->project, 'HECTARES RESTORED', 'ha'))
        ->toThrow(TrackingRefused::class, 'GEF 10589 has an indicator called “HECTARES RESTORED” already. Nothing was changed.')
        ->and($this->indicators->add($this->clerk, $other, 'Hectares restored', 'Hectares')->exists)->toBeTrue();
});

it('corrects an indicator, logging what changed, and logs nothing when nothing did', function () {
    $indicator = $this->indicators->add($this->clerk, $this->project, 'Hectares restored', 'Hectares', null, '1600');
    $approver = User::factory()->withTwoFactor()->create();
    $approver->assignRole(Role::OfpApprover->value);

    $this->indicators->edit($approver, $indicator, 'Hectares restored', 'hectares', '100', '1,600', '2027-12-31');
    $this->indicators->edit($approver, $indicator, 'Hectares restored', 'hectares', '100', '1600.00', '2027-12-31');

    expect($indicator->fresh())
        ->unit->toBe('hectares')
        ->baseline->toBe('100.0000')
        ->updated_by->toBe($approver->id)
        ->and(Activity::query()->where('event', AuditEvent::IndicatorChanged->value)->count())->toBe(1)
        ->and(AuditEntry::details(lastIndicatorAudit(AuditEvent::IndicatorChanged)))
        ->toBe('Unit: Hectares → hectares; Baseline: none → 100; Target date: none → 2027-12-31');
});

it('lets an indicator keep its own name, in another case, but not take another’s', function () {
    $indicator = $this->indicators->add($this->clerk, $this->project, 'Hectares restored', 'Hectares');
    $this->indicators->add($this->clerk, $this->project, 'People benefiting', 'People');

    expect($this->indicators->edit($this->clerk, $indicator, 'Hectares Restored', 'Hectares')->name)->toBe('Hectares Restored')
        ->and(fn () => $this->indicators->edit($this->clerk, $indicator, 'people benefiting', 'Hectares'))
        ->toThrow(TrackingRefused::class, 'has an indicator called “people benefiting” already');
});

it('removes an indicator with its figures, and the audit log keeps what they said', function () {
    $indicator = $this->indicators->add($this->clerk, $this->project, 'Hectares restored', 'Hectares', null, '1600');
    $figures = app(IndicatorFigures::class);
    $figures->record($this->clerk, $indicator, '2025-06-30', '400');
    $figures->record($this->clerk, $indicator, '2026-06-30', '1,200.5');

    $this->indicators->remove($this->clerk, $indicator);

    expect(Indicator::query()->count())->toBe(0)
        ->and(IndicatorFigure::query()->count())->toBe(0)
        ->and(AuditEntry::details(lastIndicatorAudit(AuditEvent::IndicatorRemoved)))
        ->toBe('Name: Hectares restored; Unit: Hectares; Target: 1,600; Figures: 400 on 2025-06-30; 1,200.5 on 2026-06-30; Baseline: none; Target date: none');
});

it('refuses to change an indicator someone removed meanwhile', function () {
    $indicator = $this->indicators->add($this->clerk, $this->project, 'Hectares restored', 'Hectares');
    $stale = Indicator::query()->findOrFail($indicator->id);
    $this->indicators->remove($this->clerk, $indicator);

    expect(fn () => $this->indicators->edit($this->clerk, $stale, 'Renamed', 'Hectares'))
        ->toThrow(TrackingRefused::class, 'Someone removed this indicator meanwhile. Nothing was changed.')
        ->and(fn () => app(IndicatorFigures::class)->record($this->clerk, $stale, '2026-06-30', '5'))
        ->toThrow(TrackingRefused::class, 'Someone removed this indicator meanwhile. Nothing was changed.');
});
