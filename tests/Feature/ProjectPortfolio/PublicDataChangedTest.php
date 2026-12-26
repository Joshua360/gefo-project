<?php

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Models\ProgressUpdate;
use App\Modules\MonitoringEvaluation\Progress\ProgressUpdateApproval;
use App\Modules\MonitoringEvaluation\Progress\ProgressUpdates;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFields;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFieldWriter;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Models\ProjectOverride;
use App\Modules\ProjectPortfolio\Publishing\ProjectPublicationApproval;
use App\Modules\ProjectPortfolio\Publishing\ProjectPublishing;
use App\Shared\Events\PublicDataChanged;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/*
| PublicDataChanged (step 9, J3, agreed with Joshua): sent with the GEF ID
| when what the public sees for a project changes, once the change is saved.
| Nothing for drafts, and nothing for a change that was undone.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    $this->travelTo('2026-12-24 09:00:00');
    $this->clerk = changedStaff(Role::DataClerk);
    $this->approver = changedStaff(Role::OfpApprover);
    $this->published = Project::factory()->published()->create(['gef_project_id' => '9708']);
    $this->draft = Project::factory()->create(['gef_project_id' => '4000']);
    Event::fake([PublicDataChanged::class]);
});

function changedStaff(Role $role): User
{
    $user = User::factory()->withTwoFactor()->create();
    $user->assignRole($role->value);

    return $user;
}

/** @return list<string> the GEF IDs PublicDataChanged was sent for, in order */
function changedFor(): array
{
    return Event::dispatched(PublicDataChanged::class)->map(fn (array $args): string => $args[0]->gefId)->values()->all();
}

it('is sent when an approver publishes a project, and not while it waits', function () {
    $approvals = app(Approvals::class);
    $item = $approvals->submit($this->clerk, ProjectPublicationApproval::KEY, $this->draft);
    $approvals->take($this->approver, $item);

    expect(changedFor())->toBe([]);

    $approvals->approve($this->approver, $item);

    expect(changedFor())->toContain('4000')
        ->and(array_unique(changedFor()))->toBe(['4000']);
});

it('is sent when a project is taken off the public site', function () {
    app(ProjectPublishing::class)->unpublish($this->approver, $this->published, 'Under review by the OFP.');

    expect(array_unique(changedFor()))->toBe(['9708']);
});

it('is sent when a published project’s data changes, and not for a draft or a save that changed nothing', function () {
    $this->draft->forceFill(['gef_title' => 'Mau forest, phase 2'])->save();
    $this->published->save();

    expect(changedFor())->toBe([]);

    $this->published->forceFill(['gef_title' => 'Lake Victoria basin, phase 2'])->save();

    expect(changedFor())->toBe(['9708']);
});

it('is sent when a correction of a published project is kept or removed', function () {
    $correction = $this->published->overrides()->create(['field' => 'gef_title', 'value' => 'Ours', 'gef_value' => 'GEF’s', 'reason' => 'Typo', 'user_id' => $this->clerk->id]);
    $this->draft->overrides()->create(['field' => 'gef_title', 'value' => 'Ours', 'gef_value' => 'GEF’s', 'reason' => 'Typo', 'user_id' => $this->clerk->id]);
    ProjectOverride::query()->whereKey($correction->id)->firstOrFail()->delete();

    expect(changedFor())->toBe(['9708', '9708']);
});

it('is sent when the sync changes a published project’s agencies, and not when they stay the same', function () {
    $writer = app(SyncedFieldWriter::class);

    $writer->write($this->published, SyncedFields::IMPLEMENTING_AGENCIES, ['FAO', 'CI']);
    $writer->write($this->published, SyncedFields::IMPLEMENTING_AGENCIES, ['CI', 'FAO']);
    $writer->write($this->draft, SyncedFields::IMPLEMENTING_AGENCIES, ['FAO']);
    $writer->write($this->published, SyncedFields::IMPLEMENTING_AGENCIES, ['FAO']);

    expect(changedFor())->toBe(['9708', '9708']);
});

it('is sent when a progress update of a published project is approved or taken off', function () {
    $approvals = app(Approvals::class);
    $send = fn (Project $project) => $approvals->submit($this->clerk, ProgressUpdateApproval::KEY, $project, null, [
        'period_start' => '2026-01-01',
        'period_end' => '2026-06-30',
        'status' => 'on_track',
        'summary' => 'Work goes on.',
        'milestones' => [],
    ]);

    foreach ([$send($this->published), $send($this->draft)] as $item) {
        $approvals->take($this->approver, $item);
        $approvals->approve($this->approver, $item);
    }

    expect(changedFor())->toBe(['9708']);

    app(ProgressUpdates::class)->takeOff($this->approver, ProgressUpdate::query()->where('project_id', $this->published->id)->sole(), 'Wrong period.');

    expect(changedFor())->toBe(['9708', '9708']);
});

it('is never sent for a change that was undone', function () {
    expect(fn () => DB::transaction(function (): void {
        $this->published->forceFill(['gef_title' => 'Never saved'])->save();
        app(ProjectPublishing::class)->unpublish($this->approver, $this->published, 'Never happened.');

        throw new RuntimeException('Something after it failed.');
    }))->toThrow(RuntimeException::class);

    expect(changedFor())->toBe([]);
});
