<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEntry;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Enums\Permission;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Review\FieldDecisions;
use App\Modules\ProjectPortfolio\GefSync\Review\ProjectDecisions;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\EloquentPortfolioSummary;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectCatalog;
use App\Modules\ProjectPortfolio\Publishing\ProjectPublishing;
use App\Modules\ProjectPortfolio\Publishing\PublishingRefused;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\ProjectPortfolio\GefSync\FakeGefHosts;

/*
| Publishing (step 6c): OFP approvers and the super admin put a project on
| the public site, or take it off, with a reason, once nothing about it waits
| in the review queue. Refusals change nothing; every change is in the audit
| log.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    $this->hosts = FakeGefHosts::install();
    $this->clerk = publishingStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->approver = publishingStaff(Role::OfpApprover, 'Achieng Approver');
    $this->publishing = app(ProjectPublishing::class);

    publishingSync();
});

function publishingStaff(Role $role, string $name = 'Staff member'): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

function publishingSync(): void
{
    app(GefSync::class)->run(SyncTrigger::Console);
}

function publishingProject(string $gefProjectId): Project
{
    return Project::query()->with('overrides')->where('gef_project_id', $gefProjectId)->sole();
}

/** A clerk confirms the new project, so nothing about it waits. */
function confirmForPublishing(User $clerk, string $gefProjectId): Project
{
    $project = publishingProject($gefProjectId);

    foreach ($project->openReviewItems()->get() as $item) {
        expect($item->kind)->toBe(SyncChangeKind::NewProject);
        app(ProjectDecisions::class)->confirmNewProject($clerk, $item, $project->cycle, ['Biodiversity'], 'Checked against the master list.');
    }

    return publishingProject($gefProjectId);
}

function lastPublishingAudit(AuditEvent $event): Activity
{
    return Activity::query()->where('event', $event->value)->latest('id')->firstOrFail();
}

it('publishes a confirmed project, so the public site lists it and counts it', function () {
    $this->travelTo('2026-10-25 09:00:00');
    $lewa = confirmForPublishing($this->clerk, '18');
    $catalog = app(EloquentPublicProjectCatalog::class);

    expect($catalog->findPublishedByGefId('18'))->toBeNull()
        ->and(app(EloquentPortfolioSummary::class)->getSummary()->projectCount)->toBe(0);

    $this->publishing->publish($this->approver, $lewa, '  Confirmed and checked.  ');

    $lewa = publishingProject('18');
    $entry = lastPublishingAudit(AuditEvent::ProjectPublished);

    expect($lewa->visibility)->toBe(ProjectVisibility::Published)
        ->and($lewa->published_at?->toIso8601String())->toBe('2026-10-25T09:00:00+00:00')
        ->and($catalog->findPublishedByGefId('18')?->title)->toBe('Lewa Wildlife Conservancy')
        ->and(app(EloquentPortfolioSummary::class)->getSummary()->projectCount)->toBe(1)
        ->and(AuditEntry::what($entry))->toBe('Published a project on the public site')
        ->and(AuditEntry::by($entry))->toStartWith('Achieng Approver')
        ->and(AuditEntry::about($entry))->toBe('GEF 18 · Lewa Wildlife Conservancy')
        ->and(AuditEntry::details($entry))->toBe('Reason: Confirmed and checked.');
});

it('refuses to publish a new project nobody has confirmed', function () {
    $lewa = publishingProject('18');

    expect(fn () => $this->publishing->publish($this->approver, $lewa, 'Looks fine.'))
        ->toThrow(PublishingRefused::class, 'GEF 18 has 1 item waiting in the review queue. Decide it first. Nothing was changed.');

    expect(publishingProject('18')->visibility)->toBe(ProjectVisibility::Draft)
        ->and(publishingProject('18')->published_at)->toBeNull()
        ->and(Activity::query()->where('event', AuditEvent::ProjectPublished->value)->exists())->toBeFalse();
});

it('refuses to publish while a change from GEF waits, and publishes once it is decided', function () {
    confirmForPublishing($this->clerk, '18');
    $this->hosts->files['kenya'] = str_replace('>725000  </value>', '>800000  </value>', $this->hosts->files['kenya']);
    publishingSync();
    $this->hosts->files['kenya'] = str_replace('<activity-status code="3">', '<activity-status code="2">', $this->hosts->files['kenya']);
    publishingSync();
    $waiting = publishingProject('18')->openReviewItems()->get();

    expect($waiting->pluck('field')->sort()->values()->all())->toBe(['gef_grant_usd', 'gef_stage']);

    expect(fn () => $this->publishing->publish($this->approver, publishingProject('18'), 'Ready.'))
        ->toThrow(PublishingRefused::class, 'GEF 18 has 2 items waiting in the review queue. Decide them first. Nothing was changed.');

    $waiting->each(fn (SyncChange $item) => app(FieldDecisions::class)->acceptGef($this->clerk, $item, 'Matches the GEF website.'));
    $this->publishing->publish($this->approver, publishingProject('18'), 'Ready.');

    expect(publishingProject('18')->visibility)->toBe(ProjectVisibility::Published);
});

it('requires a reason, and keeps it under 1000 characters', function (string $reason, string $message) {
    $lewa = confirmForPublishing($this->clerk, '18');

    expect(fn () => $this->publishing->publish($this->approver, $lewa, $reason))->toThrow(PublishingRefused::class, $message);

    $this->publishing->publish($this->approver, $lewa, 'Ready.');

    expect(fn () => $this->publishing->unpublish($this->approver, $lewa, $reason))->toThrow(PublishingRefused::class, $message);
    expect(publishingProject('18')->visibility)->toBe(ProjectVisibility::Published);
})->with([
    'empty' => ['', 'Give a reason. Nothing was changed.'],
    'only spaces' => ["  \n ", 'Give a reason. Nothing was changed.'],
    'too long' => [str_repeat('a', 1001), 'The reason is longer than 1000 characters. Nothing was changed.'],
]);

it('refuses to publish a project twice, or to unpublish a draft', function () {
    $lewa = confirmForPublishing($this->clerk, '18');

    expect(fn () => $this->publishing->unpublish($this->approver, $lewa, 'Not ready.'))
        ->toThrow(PublishingRefused::class, 'GEF 18 isn’t on the public site. Nothing was changed.');

    // A second screen loaded the project while it was a draft.
    $stale = publishingProject('18');
    $this->publishing->publish($this->approver, $lewa, 'Ready.');
    $publishedAt = publishingProject('18')->published_at;
    $this->travel(1)->hour();

    // That copy still says "draft": the check reads the database.
    expect($stale->visibility)->toBe(ProjectVisibility::Draft);
    expect(fn () => $this->publishing->publish($this->approver, $stale, 'Ready again.'))
        ->toThrow(PublishingRefused::class, 'GEF 18 is on the public site already. Nothing was changed.');

    expect(publishingProject('18')->published_at?->equalTo($publishedAt))->toBeTrue()
        ->and(Activity::query()->where('event', AuditEvent::ProjectPublished->value)->count())->toBe(1);
});

it('takes a project off the public site and keeps everything else, corrections included', function () {
    confirmForPublishing($this->clerk, '18');
    $this->hosts->files['kenya'] = str_replace('>725000  </value>', '>800000  </value>', $this->hosts->files['kenya']);
    publishingSync();
    $grant = publishingProject('18')->openReviewItems()->sole();
    app(FieldDecisions::class)->keepOurs($this->clerk, $grant, 'The agreement says 725,000.');
    $this->publishing->publish($this->approver, publishingProject('18'), 'Ready.');

    $this->publishing->unpublish($this->approver, publishingProject('18'), 'The OFP asked to check the grant again.');

    $lewa = publishingProject('18');
    $entry = lastPublishingAudit(AuditEvent::ProjectUnpublished);

    expect($lewa->visibility)->toBe(ProjectVisibility::Draft)
        ->and($lewa->published_at)->toBeNull()
        ->and($lewa->gef_grant_usd)->toBe('725000.00')
        ->and($lewa->overrides->sole()->gef_value)->toBe('800000.00')
        ->and($lewa->cycle_is_derived)->toBeFalse()
        ->and(app(EloquentPublicProjectCatalog::class)->findPublishedByGefId('18'))->toBeNull()
        ->and(AuditEntry::what($entry))->toBe('Took a project off the public site')
        ->and(AuditEntry::details($entry))->toBe('Reason: The OFP asked to check the grant again.');

    // It can go back on later.
    $this->publishing->publish($this->approver, $lewa, 'Checked again.');

    expect(publishingProject('18')->visibility)->toBe(ProjectVisibility::Published);
});

it('lets only OFP approvers and the super admin publish or unpublish', function (Role $role, bool $allowed) {
    $user = publishingStaff($role);
    $lewa = confirmForPublishing($this->clerk, '18');
    $lewa->assignedUsers()->attach($user);

    $publish = fn () => $this->publishing->publish($user, $lewa, 'Ready.');

    if (! $allowed) {
        expect($publish)->toThrow(AuthorizationException::class);
        $this->publishing->publish($this->approver, $lewa, 'Ready.');

        expect(fn () => $this->publishing->unpublish($user, $lewa, 'Not ready.'))->toThrow(AuthorizationException::class)
            ->and(publishingProject('18')->visibility)->toBe(ProjectVisibility::Published);

        return;
    }

    $publish();
    $this->publishing->unpublish($user, $lewa, 'Not ready.');

    expect(publishingProject('18')->visibility)->toBe(ProjectVisibility::Draft);
})->with([
    'data clerk' => [Role::DataClerk, false],
    'agency staff on their own project' => [Role::AgencyStaff, false],
    'content editor' => [Role::ContentEditor, false],
    'OFP approver' => [Role::OfpApprover, true],
    'super admin' => [Role::SuperAdmin, true],
]);

it('refuses a publisher whose account was deactivated', function () {
    $lewa = confirmForPublishing($this->clerk, '18');
    $this->approver->forceFill(['deactivated_at' => now()])->save();

    expect(fn () => $this->publishing->publish($this->approver, $lewa, 'Ready.'))->toThrow(AuthorizationException::class)
        ->and(publishingProject('18')->visibility)->toBe(ProjectVisibility::Draft);
});

it('lets someone with projects.publish publish only the projects they reach', function () {
    $officer = publishingStaff(Role::AgencyStaff);
    $officer->givePermissionTo(Permission::ProjectsPublish->value);
    $lewa = confirmForPublishing($this->clerk, '18');
    $naivasha = confirmForPublishing($this->clerk, '10589');
    $naivasha->assignedUsers()->attach($officer);

    expect(fn () => $this->publishing->publish($officer, $lewa, 'Ready.'))->toThrow(AuthorizationException::class);

    $this->publishing->publish($officer, $naivasha, 'Ready.');

    expect(publishingProject('10589')->visibility)->toBe(ProjectVisibility::Published)
        ->and(publishingProject('18')->visibility)->toBe(ProjectVisibility::Draft);
});

it('keeps a published project published when GEF changes it, and its change waits for a clerk', function () {
    $lewa = confirmForPublishing($this->clerk, '18');
    $this->publishing->publish($this->approver, $lewa, 'Ready.');
    $this->hosts->files['kenya'] = str_replace('>725000  </value>', '>800000  </value>', $this->hosts->files['kenya']);

    publishingSync();

    $lewa = publishingProject('18');

    expect($lewa->visibility)->toBe(ProjectVisibility::Published)
        ->and($lewa->gef_grant_usd)->toBe('725000.00')
        ->and($lewa->openReviewItems()->sole()->field)->toBe('gef_grant_usd');
});
