<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEntry;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Models\ReportedDisbursement;
use App\Modules\MonitoringEvaluation\Tracking\ReportedDisbursements;
use App\Modules\MonitoringEvaluation\Tracking\TrackingRefused;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

/*
| What the agency says it has disbursed (step 7a, AS2): one total per date,
| recorded by staff who may change the project's tracking data. Figures
| save at once and the audit log keeps every change (UJ5).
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
    $this->project = Project::factory()->create(['gef_project_id' => '9708', 'gef_grant_usd' => '4200000.00']);
    $this->figures = app(ReportedDisbursements::class);
});

function lastDisbursementAudit(AuditEvent $event): Activity
{
    return Activity::query()->where('event', $event->value)->latest('id')->firstOrFail();
}

it('records the total disbursed by a date, and the audit log says who recorded what', function () {
    $figure = $this->figures->record($this->clerk, $this->project, '2026-09-30', '1,250,000.5', ' UNDP financial report, Q3 2026 ');
    $entry = lastDisbursementAudit(AuditEvent::DisbursementRecorded);

    expect($figure->fresh())
        ->as_of->toBe('2026-09-30')
        ->cumulative_usd->toBe('1250000.50')
        ->note->toBe('UNDP financial report, Q3 2026')
        ->recorded_by->toBe($this->clerk->id)
        ->and($entry->causer_id)->toBe($this->clerk->id)
        ->and($entry->subject_id)->toBe($this->project->id)
        ->and(AuditEntry::details($entry))->toBe('Note: UNDP financial report, Q3 2026; Disbursed by: 2026-09-30; Total disbursed: USD 1,250,000.50');
});

it('reads amounts as staff type them, and refuses the rest', function (string $typed, ?string $stored) {
    if ($stored === null) {
        expect(fn () => $this->figures->record($this->clerk, $this->project, '2026-09-30', $typed))
            ->toThrow(TrackingRefused::class, 'Give the amount in US dollars, such as 1250000 or 1250000.50. Nothing was changed.');

        return;
    }

    expect($this->figures->record($this->clerk, $this->project, '2026-09-30', $typed)->fresh()->cumulative_usd)->toBe($stored);
})->with([
    'whole dollars' => ['2500000', '2500000.00'],
    'with commas and spaces' => [' 2,500,000.75 ', '2500000.75'],
    'nothing yet' => ['0', '0.00'],
    'negative' => ['-5', null],
    'three decimals' => ['1.005', null],
    'words' => ['two million', null],
    'empty' => ['', null],
    'more than the column holds' => ['99999999999999', null],
]);

it('keeps one figure per date, and refuses dates still to come', function () {
    $this->figures->record($this->clerk, $this->project, '2026-09-30', '1000000');

    expect(fn () => $this->figures->record($this->clerk, $this->project, '2026-09-30', '1100000'))
        ->toThrow(TrackingRefused::class, 'There is a figure for 30 Sep 2026 already. Change that one instead. Nothing was changed.')
        ->and(fn () => $this->figures->record($this->clerk, $this->project, '2026-12-25', '1100000'))
        ->toThrow(TrackingRefused::class, 'The date can’t be in the future. Nothing was changed.')
        ->and(ReportedDisbursement::query()->count())->toBe(1);

    // Today counts, in Nairobi.
    expect($this->figures->record($this->clerk, $this->project, '2026-12-24', '1100000')->as_of)->toBe('2026-12-24');
});

it('corrects a figure, logging what it was, and refuses to move it onto another date', function () {
    $september = $this->figures->record($this->clerk, $this->project, '2026-09-30', '1000000');
    $this->figures->record($this->clerk, $this->project, '2026-06-30', '800000');

    $this->figures->change($this->clerk, $september, '2026-09-30', '1050000', 'Corrected from the audited accounts.');

    expect($september->fresh()->cumulative_usd)->toBe('1050000.00')
        ->and(AuditEntry::details(lastDisbursementAudit(AuditEvent::DisbursementChanged)))
        ->toBe('Note: none → Corrected from the audited accounts.; Total disbursed: USD 1,000,000.00 → USD 1,050,000.00')
        ->and(fn () => $this->figures->change($this->clerk, $september, '2026-06-30', '1050000'))
        ->toThrow(TrackingRefused::class, 'There is a figure for 30 Jun 2026 already.');

    $logged = Activity::query()->count();
    $this->figures->change($this->clerk, $september, '2026-09-30', '1,050,000.00', 'Corrected from the audited accounts.');
    expect(Activity::query()->count())->toBe($logged);
});

it('removes a figure entered by mistake, and the audit log keeps what it said', function () {
    $figure = $this->figures->record($this->clerk, $this->project, '2026-09-30', '1000000');
    $stale = ReportedDisbursement::query()->findOrFail($figure->id);

    $this->figures->remove($this->clerk, $figure);

    expect(ReportedDisbursement::query()->count())->toBe(0)
        ->and(AuditEntry::details(lastDisbursementAudit(AuditEvent::DisbursementRemoved)))
        ->toBe('Note: none; Disbursed by: 2026-09-30; Total disbursed: USD 1,000,000.00')
        ->and(fn () => $this->figures->change($this->clerk, $stale, '2026-09-30', '1'))
        ->toThrow(TrackingRefused::class, 'Someone removed this figure meanwhile. Nothing was changed.');
});
