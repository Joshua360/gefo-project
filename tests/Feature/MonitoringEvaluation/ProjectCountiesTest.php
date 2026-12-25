<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEntry;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Tracking\ProjectCounties;
use App\Modules\MonitoringEvaluation\Tracking\TrackingRefused;
use App\Modules\ProjectPortfolio\Models\County;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

/*
| The counties a project works in (step 7b). The migration adds Kenya's 47
| counties; staff choose a project's, since GEF's files give only places.
| Every change is in the audit log; choosing the same ones logs nothing.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->clerk = User::factory()->withTwoFactor()->create();
    $this->clerk->assignRole(Role::DataClerk->value);
    $this->project = Project::factory()->create(['gef_project_id' => '10209']);
    $this->counties = app(ProjectCounties::class);
});

function countyId(string $name): int
{
    return County::query()->where('name', $name)->sole()->id;
}

/** @return list<string> */
function countiesOf(Project $project): array
{
    return $project->counties()->orderBy('name')->pluck('name')->all();
}

it('has all 47 counties, numbered as in the Constitution', function () {
    expect(County::query()->count())->toBe(47)
        ->and(County::query()->orderBy('code')->pluck('code')->all())->toBe(range(1, 47))
        ->and(County::query()->where('code', 1)->value('name'))->toBe('Mombasa')
        ->and(County::query()->where('code', 28)->value('name'))->toBe('Elgeyo-Marakwet')
        ->and(County::query()->where('code', 47)->value('name'))->toBe('Nairobi')
        ->and(array_values(County::choices()))->toContain('Baringo', "Murang'a", 'Tharaka-Nithi');
});

it('sets the counties a project works in, and the audit log says what changed', function () {
    $this->counties->choose($this->clerk, $this->project, [countyId('Elgeyo-Marakwet'), (string) countyId('Baringo')]);
    $this->counties->choose($this->clerk, $this->project, [countyId('Elgeyo-Marakwet'), countyId('Uasin Gishu')]);

    $entry = Activity::query()->where('event', AuditEvent::CountiesChanged->value)->latest('id')->firstOrFail();

    expect(countiesOf($this->project))->toBe(['Elgeyo-Marakwet', 'Uasin Gishu'])
        ->and($entry->causer_id)->toBe($this->clerk->id)
        ->and($entry->subject_id)->toBe($this->project->id)
        ->and(AuditEntry::details($entry))->toBe('Counties: Baringo, Elgeyo-Marakwet → Elgeyo-Marakwet, Uasin Gishu');
});

it('clears them, and logs nothing when the counties are the same', function () {
    $this->counties->choose($this->clerk, $this->project, [countyId('Nakuru'), countyId('Nakuru')]);
    $this->counties->choose($this->clerk, $this->project, [(string) countyId('Nakuru')]);
    $this->counties->choose($this->clerk, $this->project, []);

    expect(countiesOf($this->project))->toBe([])
        ->and(Activity::query()->where('event', AuditEvent::CountiesChanged->value)->count())->toBe(2)
        ->and(AuditEntry::details(Activity::query()->where('event', AuditEvent::CountiesChanged->value)->latest('id')->firstOrFail()))
        ->toBe('Counties: Nakuru → None');
});

it('refuses anything not on the list', function (array $ids) {
    $this->counties->choose($this->clerk, $this->project, [countyId('Nakuru')]);

    expect(fn () => $this->counties->choose($this->clerk, $this->project, $ids))
        ->toThrow(TrackingRefused::class, 'Choose the counties from the list. Nothing was changed.')
        ->and(countiesOf($this->project))->toBe(['Nakuru']);
})->with([
    'a county that does not exist' => [[999]],
    'a name instead of an id' => [['Nakuru']],
    'a negative id' => [[-1]],
    'something else' => [[['id' => 1]]],
]);
