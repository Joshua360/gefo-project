<?php

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\ApprovalRefused;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Enums\FocalArea;
use App\Modules\ProjectPortfolio\FocalAreas\FocalAreasApproval;
use App\Modules\ProjectPortfolio\FocalAreas\FocalAreasRefused;
use App\Modules\ProjectPortfolio\FocalAreas\ProjectFocalAreas;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectCatalog;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectSearch;
use App\Modules\ProjectPortfolio\Publishing\ProjectPublicationApproval;
use App\Modules\ProjectPortfolio\Publishing\ProjectPublishing;
use App\Shared\DTOs\PublicFilterOption;
use App\Shared\Events\PublicDataChanged;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Spatie\Activitylog\Models\Activity;

/*
| Step 10a: GEF's files don't carry focal areas, so staff set them. On a
| draft they change at once; on a published project they go to Approvals,
| as the public sees them. Only GEF's five are accepted, by the app and by
| the database.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    $this->travelTo('2026-12-26 09:00:00');
    $this->clerk = areaStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->approver = areaStaff(Role::OfpApprover, 'Achieng Approver');
    $this->draft = Project::factory()->create(['gef_project_id' => '4000', 'gef_focal_areas' => []]);
    $this->published = Project::factory()->published()->create(['gef_project_id' => '9708', 'gef_focal_areas' => ['Biodiversity']]);
});

function areaStaff(Role $role, string $name = 'Staff member'): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

function areaSet(User $user, Project $project, mixed $areas, ?string $note = null): Project
{
    return app(ProjectFocalAreas::class)->setOnDraft($user, $project, $areas, $note);
}

function areaPropose(User $user, Project $project, mixed $areas, ?string $note = null): ApprovalItem
{
    return app(Approvals::class)->submit($user, FocalAreasApproval::KEY, $project, $note, [FocalAreasApproval::FIELD => $areas]);
}

function areaApprove(User $approver, ApprovalItem $item): ApprovalItem
{
    app(Approvals::class)->take($approver, $item);

    return app(Approvals::class)->approve($approver, $item);
}

/** @return array<string, mixed> the latest audit entry of the event, as stored */
function areaAudit(AuditEvent $event = AuditEvent::ProjectFocalAreasSet): array
{
    $entry = Activity::query()->where('event', $event->value)->latest('id')->firstOrFail();

    return [...$entry->properties->all(), 'causer' => $entry->causer_id];
}

it('sets a draft’s focal areas at once, in the order the portal lists them, and logs what they replaced', function () {
    areaSet($this->clerk, $this->draft, ['Land Degradation', 'Biodiversity', 'Land Degradation'], '  From GEF’s project page.  ');

    expect($this->draft->fresh()?->gef_focal_areas)->toBe(['Biodiversity', 'Land Degradation'])
        ->and(areaAudit())->toMatchArray([
            'was' => 'None',
            'now' => 'Biodiversity, Land Degradation',
            'note' => 'From GEF’s project page.',
            'causer' => $this->clerk->id,
        ]);

    areaSet($this->clerk, $this->draft->fresh(), ['Climate Change']);

    expect(areaAudit())->toMatchArray(['was' => 'Biodiversity, Land Degradation', 'now' => 'Climate Change'])
        ->and(areaAudit())->not->toHaveKey('note');
});

it('refuses focal areas that aren’t GEF’s, none, or no change, and changes nothing', function (mixed $areas, string $message) {
    $this->draft->forceFill(['gef_focal_areas' => ['Biodiversity']])->save();

    expect(fn () => areaSet($this->clerk, $this->draft, $areas))->toThrow(FocalAreasRefused::class, $message)
        ->and($this->draft->fresh()?->gef_focal_areas)->toBe(['Biodiversity'])
        ->and(Activity::query()->where('event', AuditEvent::ProjectFocalAreasSet->value)->exists())->toBeFalse();
})->with([
    'none' => [[], 'Choose at least one focal area: GEF’s page for the project lists them. Nothing was changed.'],
    'one that isn’t GEF’s' => [['Biodiversity', 'Oceans'], 'Choose the focal areas from the list: Biodiversity, Climate Change, International Waters, Land Degradation, Chemicals & Waste.'],
    'the wrong case' => [['biodiversity'], 'Choose the focal areas from the list'],
    'not a list' => ['Biodiversity', 'Choose the focal areas from the list.'],
    'keyed' => [['a' => 'Biodiversity'], 'Choose the focal areas from the list.'],
    'a number' => [[1], 'Choose the focal areas from the list'],
    'the ones it has' => [['Biodiversity'], 'Nothing would change: the project has these focal areas already.'],
]);

it('refuses a note longer than 1000 characters', function () {
    expect(fn () => areaSet($this->clerk, $this->draft, ['Biodiversity'], str_repeat('a', 1001)))
        ->toThrow(FocalAreasRefused::class, 'The note is longer than 1000 characters.');
});

it('sends a published project’s focal areas to Approvals instead of changing them at once', function () {
    expect(fn () => areaSet($this->clerk, $this->published, ['Climate Change']))
        ->toThrow(FocalAreasRefused::class, 'GEF 9708 is on the public site, so a change to its focal areas goes to Approvals.')
        // And a draft's never go there.
        ->and(fn () => areaPropose($this->clerk, $this->draft, ['Climate Change']))
        ->toThrow(ApprovalRefused::class, 'GEF 4000 is a draft, so its focal areas change on its page');
});

it('holds a draft’s focal areas while it waits with an approver to be published, and frees them once returned', function () {
    $approvals = app(Approvals::class);
    $item = $approvals->submit($this->clerk, ProjectPublicationApproval::KEY, $this->draft);

    expect(fn () => areaSet($this->clerk, $this->draft, ['Biodiversity']))
        ->toThrow(FocalAreasRefused::class, 'GEF 4000 waits in Approvals to be published as it was sent.');

    $approvals->take($this->approver, $item);

    expect(fn () => areaSet($this->clerk, $this->draft, ['Biodiversity']))->toThrow(FocalAreasRefused::class, 'waits in Approvals');

    $approvals->returnForChanges($this->approver, $item, 'Add its focal areas.');
    areaSet($this->clerk, $this->draft, ['Biodiversity']);

    expect($this->draft->fresh()?->gef_focal_areas)->toBe(['Biodiversity']);
});

it('holds a draft’s focal areas while a change to them waits in Approvals', function () {
    $item = areaPropose($this->clerk, $this->published, ['Climate Change']);
    app(ProjectPublishing::class)->unpublish($this->approver, $this->published, 'Under review by the OFP.');

    expect(fn () => areaSet($this->clerk, $this->published->fresh(), ['Land Degradation']))
        ->toThrow(FocalAreasRefused::class, "A change to GEF 9708’s focal areas is in Approvals already, as item #{$item->id}.");
});

it('lets clerks, approvers, the super admin and the project’s agency staff set them, and nobody else', function (Role $role, bool $assigned, bool $allowed) {
    $user = areaStaff($role);

    if ($assigned) {
        $this->draft->assignedUsers()->attach($user);
    }

    $set = fn () => areaSet($user, $this->draft, ['International Waters']);

    $allowed ? expect($set()->gef_focal_areas)->toBe(['International Waters']) : expect($set)->toThrow(AuthorizationException::class);
})->with([
    'data clerk' => [Role::DataClerk, false, true],
    'OFP approver' => [Role::OfpApprover, false, true],
    'super admin' => [Role::SuperAdmin, false, true],
    'agency staff on the project' => [Role::AgencyStaff, true, true],
    'agency staff on another project' => [Role::AgencyStaff, false, false],
    'content editor' => [Role::ContentEditor, false, false],
]);

it('shows a published project’s new focal areas only once an approver approves them, and logs who did what', function () {
    Event::fake([PublicDataChanged::class]);
    $item = areaPropose($this->clerk, $this->published, ['Climate Change', 'Biodiversity'], 'GEF’s page lists both.');
    $catalog = app(EloquentPublicProjectCatalog::class);

    expect($item->kind)->toBe('project_focal_areas')
        ->and($item->latestRevision->snapshot)->toBe(['from' => ['Biodiversity'], 'to' => ['Biodiversity', 'Climate Change']])
        ->and(app(FocalAreasApproval::class)->describe($item->latestRevision->snapshot, $this->published))->toBe('Focal areas: Biodiversity, Climate Change')
        ->and($catalog->findPublishedByGefId('9708')?->focalAreas)->toBe(['Biodiversity']);

    Event::assertNotDispatched(PublicDataChanged::class);

    expect(areaApprove($this->approver, $item)->status)->toBe(ApprovalStatus::Approved)
        ->and($catalog->findPublishedByGefId('9708')?->focalAreas)->toBe(['Biodiversity', 'Climate Change'])
        ->and(areaAudit())->toMatchArray([
            'was' => 'Biodiversity',
            'now' => 'Biodiversity, Climate Change',
            'note' => 'GEF’s page lists both.',
            'proposed_by' => 'Wanjiru Clerk',
            'approved_in' => "item #{$item->id}",
            'causer' => $this->approver->id,
        ]);

    Event::assertDispatched(PublicDataChanged::class, fn (PublicDataChanged $event): bool => $event->gefId === '9708');
});

it('compares the change for the approver, and says what approving does', function () {
    $item = areaPropose($this->clerk, $this->published, ['International Waters']);
    $kind = app(FocalAreasApproval::class);
    $snapshot = $item->latestRevision->snapshot;
    $field = $kind->compare($snapshot, $this->published, null)[0];

    expect([$field->label, $field->publicNow, $field->proposed])->toBe(['Focal areas', 'Biodiversity', 'International Waters'])
        ->and($kind->whatApprovingDoes($snapshot, $this->published))->toBe('GEF 9708 shows International Waters as its focal areas on the public site at once.');
});

it('keeps one change waiting per project, refuses one that changes nothing, and only returns one gone stale', function () {
    $item = areaPropose($this->clerk, $this->published, ['Climate Change']);

    expect(fn () => areaPropose($this->clerk, $this->published, ['Land Degradation']))->toThrow(ApprovalRefused::class, 'It is in Approvals already')
        ->and(fn () => areaPropose($this->clerk, Project::factory()->published()->create(['gef_focal_areas' => ['Biodiversity']]), ['Biodiversity']))
        ->toThrow(ApprovalRefused::class, 'Nothing would change');

    // Something changed the focal areas after it was sent.
    $this->published->forceFill(['gef_focal_areas' => ['Land Degradation']])->save();
    app(Approvals::class)->take($this->approver, $item);

    expect(fn () => app(Approvals::class)->approve($this->approver, $item))->toThrow(ApprovalRefused::class, 'GEF 9708’s focal areas changed since this was sent')
        ->and($this->published->fresh()?->gef_focal_areas)->toBe(['Land Degradation']);
});

it('sends a returned change again with other focal areas', function () {
    $approvals = app(Approvals::class);
    $item = areaPropose($this->clerk, $this->published, ['Climate Change']);
    $approvals->take($this->approver, $item);
    $approvals->returnForChanges($this->approver, $item, 'GEF’s page says Land Degradation.');

    $approvals->resubmit($this->clerk, $item, 'Changed.', [FocalAreasApproval::FIELD => ['Land Degradation']]);
    areaApprove($this->approver, $item->fresh());

    expect($this->published->fresh()?->gef_focal_areas)->toBe(['Land Degradation']);
});

it('doesn’t let the sender approve their own change', function () {
    $item = areaPropose($this->approver, $this->published, ['Climate Change']);

    expect(fn () => app(Approvals::class)->take($this->approver, $item))->toThrow(ApprovalRefused::class);
});

it('lets the public filter on them once published, and only then', function () {
    areaSet($this->clerk, $this->draft, ['Chemicals & Waste']);
    $option = fn (PublicFilterOption $o): string => $o->value;

    expect(array_map($option, app(EloquentPublicProjectSearch::class)->filterOptions()->focalAreas))->toBe(['Biodiversity']);
});

it('accepts only a list of GEF’s five in the database', function (string $json, bool $accepted) {
    $store = fn () => DB::table('projects')->where('gef_project_id', '4000')->update(['gef_focal_areas' => DB::raw("'{$json}'::jsonb")]);

    $accepted ? expect($store())->toBe(1) : expect($store)->toThrow(QueryException::class, 'projects_focal_areas_valid');
})->with([
    'none' => ['[]', true],
    'all five' => ['["Biodiversity", "Climate Change", "International Waters", "Land Degradation", "Chemicals & Waste"]', true],
    'one that isn’t GEF’s' => ['["Biodiversity", "Oceans"]', false],
    'the wrong case' => ['["biodiversity"]', false],
    'a list in a list' => ['[["Biodiversity"]]', false],
    'an object' => ['[{"name": "Biodiversity"}]', false],
    'a name, not a list' => ['"Biodiversity"', false],
    'a number' => ['[1]', false],
]);

it('has the same five in the database rule as in the app', function () {
    $rule = (string) DB::scalar("select pg_get_constraintdef(oid) from pg_constraint where conname = 'projects_focal_areas_valid'");
    preg_match('/\'(\[.*\])\'::jsonb/', $rule, $list);

    expect(json_decode($list[1] ?? 'null', true))->toBe(array_values(FocalArea::options()));
});

it('won’t add the rule over focal areas that aren’t GEF’s, and rolls back', function () {
    $migration = require database_path('migrations/2026_12_26_100000_add_focal_areas_check_to_projects_table.php');
    $migration->down();
    DB::table('projects')->where('gef_project_id', '4000')->update(['gef_focal_areas' => '["Oceans"]']);

    expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'These projects have focal areas that aren’t GEF’s: GEF 4000. Set them to GEF’s names first. Nothing was changed.');

    DB::table('projects')->where('gef_project_id', '4000')->update(['gef_focal_areas' => '[]']);
    $migration->up();

    expect(fn () => DB::table('projects')->where('gef_project_id', '4000')->update(['gef_focal_areas' => '["Oceans"]']))
        ->toThrow(QueryException::class, 'projects_focal_areas_valid');
});
