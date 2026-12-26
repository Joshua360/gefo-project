<?php

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\ApprovalRefused;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Audit\AuditEntry;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Corrections\ProjectCorrectionApproval;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Review\FieldDecisions;
use App\Modules\ProjectPortfolio\ManualProjects\ManualProjects;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\EloquentPortfolioSummary;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectCatalog;
use App\Modules\ProjectPortfolio\Publishing\ProjectPublicationApproval;
use App\Shared\DTOs\PublicProjectData;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\ProjectPortfolio\GefSync\FakeGefHosts;

/*
| DC4 (step 9b): a project GEF's public feed doesn't list yet, entered by
| hand. It is saved as a draft and sent for approval at once; once approved
| the public sees it, as not in GEF's public feed, until the feed lists the
| same GEF ID and the review queue merges the two.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    $this->travelTo('2026-10-25 09:00:00');
    $this->hosts = FakeGefHosts::install();
    $this->clerk = byHandStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->approver = byHandStaff(Role::OfpApprover, 'Achieng Approver');
});

function byHandStaff(Role $role, string $name = 'Staff member'): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

/**
 * GEF 18 as staff know it before GEF's feed lists it: GEF's values, but the
 * grant the agreement gives.
 *
 * @return array<string, mixed>
 */
function byHandLewa(array $changes = []): array
{
    return array_replace([
        'gef_project_id' => '18',
        'cycle' => 'GEF-2',
        'focal_areas' => ['Biodiversity'],
        'gef_title' => 'Lewa Wildlife Conservancy',
        'implementing_agencies' => ['WB'],
        'gef_stage' => ProjectStage::Completed->value,
        'gef_grant_usd' => '700000',
        'gef_start_date' => '2000-03-22',
        'gef_end_date' => '2003-10-01',
        'gef_description' => '',
    ], $changes);
}

function byHandAdd(User $user, array $input, ?string $note = 'From the project document.'): ApprovalItem
{
    return app(ManualProjects::class)->add($user, $input, $note);
}

function byHandApprove(User $approver, ApprovalItem $item): void
{
    app(Approvals::class)->take($approver, $item);
    app(Approvals::class)->approve($approver, $item);
}

function byHandPublic(string $gefProjectId = '18'): ?PublicProjectData
{
    return app(EloquentPublicProjectCatalog::class)->findPublishedByGefId($gefProjectId);
}

it('saves a draft and sends it for approval, and the public sees it once approved, as not in GEF’s feed', function () {
    $item = byHandAdd($this->clerk, byHandLewa());
    $lewa = $item->project;

    expect($lewa->source)->toBe(ProjectSource::Manual)
        ->and($lewa->visibility)->toBe(ProjectVisibility::Draft)
        ->and($lewa->iati_identifier)->toBeNull()
        ->and($lewa->cycle->code)->toBe('GEF-2')
        ->and($lewa->cycle_is_derived)->toBeFalse()
        ->and($lewa->gef_grant_usd)->toBe('700000.00')
        ->and($lewa->gef_description)->toBeNull()
        ->and($lewa->implementingAgencies->pluck('code')->all())->toBe(['WB'])
        ->and($item->kind)->toBe(ProjectPublicationApproval::KEY)
        ->and($item->submitted_by)->toBe($this->clerk->id)
        ->and($item->latestRevision->note)->toBe('From the project document.')
        ->and($item->latestRevision->snapshot['inGefFeed'])->toBeFalse()
        ->and(app(ProjectPublicationApproval::class)->describe($item->latestRevision->snapshot, $lewa))->toBe('Publish a project added by hand')
        ->and(byHandPublic())->toBeNull();

    $audit = Activity::query()->where('event', AuditEvent::ProjectAddedByHand->value)->sole();
    expect(AuditEntry::details($audit))->toBe('Cycle: GEF-2; Title: Lewa Wildlife Conservancy; GEF ID: 18; Focal areas: Biodiversity');

    byHandApprove($this->approver, $item);

    expect(byHandPublic())
        ->title->toBe('Lewa Wildlife Conservancy')
        ->gefGrantUsd->toBe('700000.00')
        ->inGefFeed->toBeFalse()
        ->correctedFields->toBe([])
        ->and(app(EloquentPortfolioSummary::class)->getSummary()->projectCount)->toBe(1);
});

it('joins GEF’s record once the feed lists it: staff decide each difference, and kept values become corrections', function () {
    byHandApprove($this->approver, byHandAdd($this->clerk, byHandLewa()));

    app(GefSync::class)->run(SyncTrigger::Console);
    $lewa = Project::query()->where('gef_project_id', '18')->sole();
    $items = $lewa->openReviewItems()->get();

    expect($items->pluck('field')->all())->toContain('iati_identifier', 'gef_grant_usd')
        ->and(byHandPublic()->inGefFeed)->toBeFalse();

    $items->each(fn (SyncChange $item) => $item->field === 'gef_grant_usd'
        ? app(FieldDecisions::class)->keepOurs($this->clerk, $item, 'The agreement says 700,000.')
        : app(FieldDecisions::class)->acceptGef($this->clerk, $item, 'GEF has it right.'));

    expect($lewa->fresh()?->source)->toBe(ProjectSource::Iati)
        ->and(byHandPublic())
        ->inGefFeed->toBeTrue()
        ->gefGrantUsd->toBe('700000.00')
        ->correctedFields->toBe(['gefGrantUsd']);
});

it('refuses a GEF ID the portal has, or that isn’t one, and adds nothing', function (array $changes, string $message) {
    byHandAdd($this->clerk, byHandLewa(['gef_project_id' => '10589']));

    expect(fn () => byHandAdd($this->clerk, byHandLewa($changes)))->toThrow(ApprovalRefused::class, $message)
        ->and(Project::query()->count())->toBe(1);
})->with([
    'one the portal has' => [['gef_project_id' => '10589'], 'GEF 10589 is in the portal already.'],
    'none' => [['gef_project_id' => ' '], 'Give the GEF ID as a number'],
    'letters' => [['gef_project_id' => 'GEF-18'], 'Give the GEF ID as a number'],
    'a leading zero' => [['gef_project_id' => '018'], 'Give the GEF ID as a number'],
    'no cycle' => [['cycle' => ''], 'Choose the GEF cycle from the list.'],
    'a cycle the portal doesn’t know' => [['cycle' => 'GEF-99'], 'Choose the GEF cycle from the list.'],
    'no focal areas' => [['focal_areas' => []], 'Choose at least one focal area'],
    'a focal area that isn’t GEF’s' => [['focal_areas' => ['Biodiversity', 'Oceans']], 'Choose the focal areas from the list'],
    'focal areas that aren’t a list' => [['focal_areas' => 'Biodiversity'], 'Choose the focal areas from the list.'],
    'no title' => [['gef_title' => ''], 'Give the title.'],
    'no status' => [['gef_stage' => null], 'Choose one of the statuses listed.'],
    'no agency' => [['implementing_agencies' => []], 'Choose at least one implementing agency.'],
    'ending before it starts' => [['gef_end_date' => '1999-12-31'], 'The end date is before the start date.'],
]);

it('keeps nothing when it can’t be sent for approval', function () {
    expect(fn () => byHandAdd($this->clerk, byHandLewa(), str_repeat('a', 1001)))
        ->toThrow(ApprovalRefused::class, 'The text is longer than 1000 characters.')
        ->and(Project::query()->exists())->toBeFalse()
        ->and(Activity::query()->where('event', AuditEvent::ProjectAddedByHand->value)->exists())->toBeFalse();
});

it('lets clerks, approvers and the super admin add one, and nobody else', function (Role $role, bool $allowed) {
    $add = fn () => byHandAdd(byHandStaff($role), byHandLewa());

    $allowed ? expect($add()->project->gef_project_id)->toBe('18') : expect($add)->toThrow(AuthorizationException::class);
})->with([
    'data clerk' => [Role::DataClerk, true],
    'OFP approver' => [Role::OfpApprover, true],
    'super admin' => [Role::SuperAdmin, true],
    'agency staff' => [Role::AgencyStaff, false],
    'content editor' => [Role::ContentEditor, false],
]);

it('refuses those who may not add one before it checks anything, so they learn nothing about the GEF IDs the portal has', function () {
    byHandAdd($this->clerk, byHandLewa());
    $agency = byHandStaff(Role::AgencyStaff);
    $agency->givePermissionTo('sync.resolve');

    expect(fn () => byHandAdd($agency->fresh(), byHandLewa()))->toThrow(AuthorizationException::class);
});

it('changes a project added by hand without marking it as differing from GEF', function () {
    $item = byHandAdd($this->clerk, byHandLewa());
    byHandApprove($this->approver, $item);

    $change = app(Approvals::class)->submit($this->clerk, ProjectCorrectionApproval::KEY, $item->project->fresh(), 'Typo.', ['gef_title' => 'Lewa Wildlife Conservancy Trust']);
    byHandApprove($this->approver, $change);

    expect(byHandPublic())
        ->title->toBe('Lewa Wildlife Conservancy Trust')
        ->correctedFields->toBe([])
        ->and($item->project->overrides()->exists())->toBeFalse();
});
