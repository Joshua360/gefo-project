<?php

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\ApprovalRefused;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Enums\ApprovalStatus;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Audit\AuditEntry;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Corrections\ProjectCorrectionApproval;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\GefSync\Review\ProjectDecisions;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectCatalog;
use App\Modules\ProjectPortfolio\Publishing\ProjectPublishing;
use App\Shared\DTOs\PublicProjectData;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\ProjectPortfolio\GefSync\FakeGefHosts;

/*
| DC3 (step 9b): staff propose new values for a project's GEF fields, with a
| reason. Nothing changes until an approver approves it in Approvals; then
| the project shows them, marked "Differs from GEF" on the public site, and
| GEF's value is kept, so the sync never overwrites a correction.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    $this->travelTo('2026-10-25 09:00:00');
    $this->hosts = FakeGefHosts::install();
    $this->clerk = fixStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->approver = fixStaff(Role::OfpApprover, 'Achieng Approver');
    $this->otherApprover = fixStaff(Role::OfpApprover, 'Otieno Approver');
    $this->approvals = app(Approvals::class);

    app(GefSync::class)->run(SyncTrigger::Console);
});

function fixStaff(Role $role, string $name = 'Staff member'): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

function fixProject(string $gefProjectId): Project
{
    return Project::query()->where('gef_project_id', $gefProjectId)->sole();
}

/** GEF 18, confirmed by a clerk and on the public site. */
function fixPublished(object $test, string $gefProjectId = '18'): Project
{
    $project = fixProject($gefProjectId);
    app(ProjectDecisions::class)->confirmNewProject($test->clerk, $project->openReviewItems()->sole(), $project->cycle, ['Biodiversity'], 'On the master list.');
    app(ProjectPublishing::class)->publish($test->approver, fixProject($gefProjectId), 'Checked.');

    return fixProject($gefProjectId);
}

/** @param  array<string, mixed>  $values */
function fixPropose(User $user, Project $project, array $values, ?string $reason = 'The grant agreement says so.'): ApprovalItem
{
    return app(Approvals::class)->submit($user, ProjectCorrectionApproval::KEY, $project, $reason, $values);
}

function fixApprove(User $approver, ApprovalItem $item): ApprovalItem
{
    app(Approvals::class)->take($approver, $item);

    return app(Approvals::class)->approve($approver, $item);
}

function fixPublic(string $gefProjectId = '18'): ?PublicProjectData
{
    return app(EloquentPublicProjectCatalog::class)->findPublishedByGefId($gefProjectId);
}

function fixResync(object $test, string $from, string $to): void
{
    $test->hosts->files['kenya'] = str_replace($from, $to, $test->hosts->files['kenya']);
    app(GefSync::class)->run(SyncTrigger::Console);
}

it('changes nothing until an approver approves the correction, then shows it marked as differing from GEF', function () {
    $lewa = fixPublished($this);
    $item = fixPropose($this->clerk, $lewa, ['gef_title' => '  Lewa   Wildlife Conservancy Trust ', 'gef_grant_usd' => '800,000', 'gef_stage' => 'completed']);

    expect($item->kind)->toBe('project_correction')
        ->and($item->latestRevision->note)->toBe('The grant agreement says so.')
        // Equal, not identical: the database keeps the keys in its own order.
        ->and($item->latestRevision->snapshot)->toEqual(['changes' => [
            'gef_title' => ['from' => 'Lewa Wildlife Conservancy', 'to' => 'Lewa Wildlife Conservancy Trust'],
            'gef_grant_usd' => ['from' => '725000.00', 'to' => '800000.00'],
        ]])
        ->and(app(ProjectCorrectionApproval::class)->describe($item->latestRevision->snapshot, $lewa))->toBe('Correct Title, GEF grant')
        ->and(fixPublic()->title)->toBe('Lewa Wildlife Conservancy')
        ->and(fixPublic()->correctedFields)->toBe([]);

    fixApprove($this->approver, $item);
    $lewa = fixProject('18');

    expect(fixPublic()->title)->toBe('Lewa Wildlife Conservancy Trust')
        ->and(fixPublic()->gefGrantUsd)->toBe('800000.00')
        ->and(fixPublic()->correctedFields)->toBe(['title', 'gefGrantUsd'])
        ->and(fixPublic()->inGefFeed)->toBeTrue()
        ->and($lewa->overrides()->orderBy('field')->get()->map(fn ($override) => [$override->field, $override->value, $override->gef_value, $override->reason, $override->user_id])->all())->toBe([
            ['gef_grant_usd', '800000.00', '725000.00', 'The grant agreement says so.', $this->clerk->id],
            ['gef_title', 'Lewa Wildlife Conservancy Trust', 'Lewa Wildlife Conservancy', 'The grant agreement says so.', $this->clerk->id],
        ]);

    $audit = Activity::query()->where('event', AuditEvent::ProjectCorrected->value)->orderBy('id')->get();

    expect($audit)->toHaveCount(2)
        ->and(AuditEntry::by($audit[0]))->toBe('Achieng Approver ('.$this->approver->email.')')
        ->and(AuditEntry::details($audit[1]))->toContain('Field: GEF grant')
        ->and(AuditEntry::details($audit[1]))->toContain('Was: USD 725,000.00')
        ->and(AuditEntry::details($audit[1]))->toContain('Now: USD 800,000.00')
        ->and(AuditEntry::details($audit[1]))->toContain('GEF value: USD 725,000.00')
        ->and(AuditEntry::details($audit[1]))->toContain('Proposed by: Wanjiru Clerk')
        ->and(AuditEntry::details($audit[1]))->toContain('Approved in: item #'.$item->id);
});

it('never lets the sync overwrite an approved correction: GEF’s change waits as a conflict', function () {
    fixApprove($this->approver, fixPropose($this->clerk, fixPublished($this), ['gef_grant_usd' => '800000']));

    fixResync($this, '>725000  </value>', '>900000  </value>');
    $lewa = fixProject('18');
    $conflict = $lewa->openReviewItems()->sole();

    expect($lewa->gef_grant_usd)->toBe('800000.00')
        ->and(fixPublic()->gefGrantUsd)->toBe('800000.00')
        ->and($conflict->status)->toBe(SyncChangeStatus::Conflict)
        ->and($conflict->new_value)->toBe('900000.00')
        ->and($conflict->old_value)->toBe('725000.00');
});

it('removes the correction when GEF’s value is proposed back', function () {
    $lewa = fixPublished($this);
    fixApprove($this->approver, fixPropose($this->clerk, $lewa, ['gef_grant_usd' => '800000']));
    $back = fixPropose($this->clerk, fixProject('18'), ['gef_grant_usd' => '725000'], 'The 800,000 was a typo.');

    expect(app(ProjectCorrectionApproval::class)->compare($back->latestRevision->snapshot, fixProject('18'), null)[0]->proposed)
        ->toBe('USD 725,000.00 (GEF’s value: the correction is removed)');

    fixApprove($this->approver, $back);

    expect(fixProject('18')->overrides()->exists())->toBeFalse()
        ->and(fixPublic()->gefGrantUsd)->toBe('725000.00')
        ->and(fixPublic()->correctedFields)->toBe([]);
});

it('checks every value, and changes nothing when one is wrong', function (array $values, string $message) {
    $lewa = fixPublished($this);

    expect(fn () => fixPropose($this->clerk, $lewa, $values))->toThrow(ApprovalRefused::class, $message);
    expect(ApprovalItem::query()->exists())->toBeFalse();
})->with([
    'no title' => [['gef_title' => '   '], 'Give the title.'],
    'a title too long' => [['gef_title' => str_repeat('a', 501)], 'The title is longer than 500 characters.'],
    'a grant in words' => [['gef_grant_usd' => 'about a million'], 'Give the GEF grant in US dollars'],
    'a negative grant' => [['gef_grant_usd' => '-5'], 'Give the GEF grant in US dollars'],
    'three decimals' => [['gef_grant_usd' => '1.005'], 'Give the GEF grant in US dollars'],
    'no such date' => [['gef_start_date' => '2026-02-30'], 'The start date isn’t a date between 1990 and 2100.'],
    'ending before it starts' => [['gef_end_date' => '1999-01-01'], 'The end date is before the start date.'],
    'no such status' => [['gef_stage' => 'abandoned'], 'Choose one of the statuses listed.'],
    'no agency' => [['implementing_agencies' => []], 'Choose at least one implementing agency.'],
    'an agency the portal doesn’t know' => [['implementing_agencies' => ['WB', 'ACME']], 'Choose the implementing agencies from the list of GEF agencies.'],
    'GEF’s identifier' => [['iati_identifier' => 'XI-BRIDGE-1'], 'IATI identifier can’t be corrected here.'],
    'the cycle' => [['cycle' => 'GEF-8'], 'Cycle can’t be corrected here.'],
    'nothing different' => [['gef_title' => 'Lewa Wildlife Conservancy', 'gef_grant_usd' => '725000.00'], 'Nothing would change'],
]);

it('needs a reason', function () {
    expect(fn () => fixPropose($this->clerk, fixPublished($this), ['gef_grant_usd' => '800000'], '  '))
        ->toThrow(ApprovalRefused::class, 'Give a reason, so the approver knows why.');
});

it('keeps one correction per project waiting, and none while the review queue has items about it', function () {
    $lewa = fixPublished($this);
    $item = fixPropose($this->clerk, $lewa, ['gef_grant_usd' => '800000']);

    expect(fn () => fixPropose($this->clerk, fixProject('18'), ['gef_title' => 'Lewa']))
        ->toThrow(ApprovalRefused::class, "It is in Approvals already, as item #{$item->id}.");

    // GEF 10589 is new, and waits in the review queue for a clerk.
    expect(fn () => fixPropose($this->clerk, fixProject('10589'), ['gef_title' => 'Naivasha']))
        ->toThrow(ApprovalRefused::class, 'GEF 10589 has 1 item waiting in the review queue. Decide it first.');
});

it('won’t approve a correction once the project shows something else, and sends it again as the project is now', function () {
    $lewa = fixPublished($this);
    $item = fixPropose($this->clerk, $lewa, ['gef_end_date' => '2004-06-30', 'gef_title' => 'Lewa Wildlife Conservancy Trust']);

    // GEF moves the end date, which the sync applies.
    fixResync($this, '2003-10-01', '2003-12-31');
    $this->approvals->take($this->approver, $item);

    expect($this->approvals->whyNotApprovable($item->fresh()))
        ->toBe('GEF 18 shows a different End date than when the correction was sent, so it may no longer be right. Return it, so it can be sent again as the project is now.')
        ->and(fn () => $this->approvals->approve($this->approver, $item->fresh()))->toThrow(ApprovalRefused::class, 'shows a different End date');

    $this->approvals->returnForChanges($this->approver, $item->fresh(), 'GEF moved the end date. Check it again.');
    $item = $this->approvals->resubmit($this->clerk, $item->fresh(), 'Still 30 June 2004, as in the agreement.');

    expect($item->latestRevision->number)->toBe(2)
        ->and($item->latestRevision->snapshot['changes']['gef_end_date'])->toEqual(['from' => '2003-12-31', 'to' => '2004-06-30']);

    fixApprove($this->otherApprover, $item);

    expect(fixPublic()->endDate)->toBe('2004-06-30')
        ->and(fixPublic()->title)->toBe('Lewa Wildlife Conservancy Trust')
        ->and(fixProject('18')->overrides()->where('field', 'gef_end_date')->value('gef_value'))->toBe('2003-12-31');
});

it('sends a returned correction again with what the sender changed', function () {
    $item = fixPropose($this->clerk, fixPublished($this), ['gef_grant_usd' => '800000', 'gef_title' => 'Lewa Trust']);
    $this->approvals->take($this->approver, $item);
    $this->approvals->returnForChanges($this->approver, $item, 'Keep GEF’s title.');

    $item = $this->approvals->resubmit($this->clerk, $item->fresh(), 'Title left as GEF has it.', ['gef_grant_usd' => '800000', 'gef_title' => 'Lewa Wildlife Conservancy']);

    expect($item->revisions()->count())->toBe(2)
        ->and(array_keys($item->latestRevision->snapshot['changes']))->toBe(['gef_grant_usd'])
        ->and($item->revisions()->first()->snapshot['changes'])->toHaveKey('gef_title');

    fixApprove($this->approver, $item);

    expect(fixPublic()->title)->toBe('Lewa Wildlife Conservancy')
        ->and(fixPublic()->correctedFields)->toBe(['gefGrantUsd']);
});

it('corrects a draft, which the public sees once it is published', function () {
    $lewa = fixProject('18');
    app(ProjectDecisions::class)->confirmNewProject($this->clerk, $lewa->openReviewItems()->sole(), $lewa->cycle, ['Biodiversity'], 'On the master list.');
    $item = fixPropose($this->clerk, fixProject('18'), ['implementing_agencies' => ['UNDP', 'WB']]);

    expect(app(ProjectCorrectionApproval::class)->compare($item->latestRevision->snapshot, fixProject('18'), null)[0])
        ->publicNow->toBeNull()
        ->proposed->toBe('UNDP, WB (the draft shows WB)')
        ->and(app(ProjectCorrectionApproval::class)->whatApprovingDoes($item->latestRevision->snapshot, fixProject('18')))
        ->toBe('GEF 18 shows the new values. It is a draft, so the public sees them once it is published, marked “Differs from GEF” where they differ from GEF’s.');

    fixApprove($this->approver, $item);
    app(ProjectPublishing::class)->publish($this->approver, fixProject('18'), 'Checked.');

    expect(fixPublic()->implementingAgencies)->toBe(['United Nations Development Programme', 'World Bank'])
        ->and(fixPublic()->correctedFields)->toBe(['implementingAgencies']);
});

it('lets agency staff correct their own projects, and nobody without the permission', function () {
    $agency = fixStaff(Role::AgencyStaff);
    $agency->assignedProjects()->attach(fixProject('18'));
    $lewa = fixPublished($this);

    $item = fixPropose($agency, $lewa, ['gef_grant_usd' => '800000']);
    fixApprove($this->approver, $item);

    expect(fixPublic()->gefGrantUsd)->toBe('800000.00')
        ->and(fn () => fixPropose($agency, fixPublished($this, '10589'), ['gef_title' => 'Elsewhere']))->toThrow(AuthorizationException::class)
        ->and(fn () => fixPropose(fixStaff(Role::ContentEditor), fixProject('18'), ['gef_title' => 'Anything']))->toThrow(AuthorizationException::class);
});

it('lets nobody approve a correction they sent (four-eyes rule)', function () {
    $item = fixPropose($this->approver, fixPublished($this), ['gef_grant_usd' => '800000']);

    expect(fn () => $this->approvals->take($this->approver, $item))->toThrow(ApprovalRefused::class, 'another approver decides it');

    fixApprove($this->otherApprover, $item);

    expect($item->fresh()->status)->toBe(ApprovalStatus::Approved);
});
