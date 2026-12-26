<?php

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEntry;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\FocalAreas\ProjectFocalAreas;
use App\Modules\ProjectPortfolio\GefSync\Enums\ReviewResolution;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeStatus;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncTrigger;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\DecisionRefused;
use App\Modules\ProjectPortfolio\GefSync\GefSync;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncRun;
use App\Modules\ProjectPortfolio\GefSync\Review\AgencyDecisions;
use App\Modules\ProjectPortfolio\GefSync\Review\FieldDecisions;
use App\Modules\ProjectPortfolio\GefSync\Review\ProjectDecisions;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\PublicProjectMapper;
use Database\Seeders\AgencySeeder;
use Database\Seeders\CycleSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\ProjectPortfolio\GefSync\FakeGefHosts;

/*
| The review queue's decisions (step 6b, DC2, DC4): staff accept GEF's value
| or keep the portal's, confirm new projects and their cycle, link or add the
| agencies GEF names, and acknowledge projects that left GEF's feed. Each
| needs sync.resolve and a reason, changes nothing when refused, and is in the
| audit log. The sync closes items it has since replaced.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([CycleSeeder::class, AgencySeeder::class, RolesAndPermissionsSeeder::class]);
    $this->hosts = FakeGefHosts::install();
    $this->clerk = reviewStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->actingAs($this->clerk);

    $this->lewaTitle = fn (string $title): string => "<title>\n       <narrative>{$title}</narrative>";
    $this->lewaStatus = fn (int $code): string => "<activity-status code=\"{$code}\"></activity-status><activity-date type=\"1\"  iso-date= \"1999-07-19\">";
});

function reviewStaff(Role $role, string $name = 'Staff member'): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

function runReviewSync(): SyncRun
{
    return app(GefSync::class)->run(SyncTrigger::Console);
}

/** Changes one place in a file GEF serves. */
function editGefFile(FakeGefHosts $hosts, string $feed, string $search, string $replace): void
{
    expect(substr_count($hosts->files[$feed], $search))->toBe(1);
    $hosts->files[$feed] = str_replace($search, $replace, $hosts->files[$feed]);
}

/** Makes the next run read both files again, without changing any project. */
function touchGefFiles(FakeGefHosts $hosts): void
{
    $hosts->files['regional'] .= '<!-- '.Str::random(8).' -->';
}

function openReviewItem(string $gefProjectId, SyncChangeKind $kind, ?string $field = null): SyncChange
{
    return SyncChange::query()
        ->open()
        ->whereRelation('project', 'gef_project_id', $gefProjectId)
        ->where('kind', $kind->value)
        ->where('field', $field)
        ->sole();
}

function lewa(): Project
{
    return Project::query()->with(['cycle', 'implementingAgencies', 'locations', 'overrides'])->where('gef_project_id', '18')->sole();
}

function lastReviewAudit(AuditEvent $event): Activity
{
    return Activity::query()->where('event', $event->value)->latest('id')->firstOrFail();
}

it("accepts GEF's grant, records who decided and why, and doesn't ask again", function () {
    runReviewSync();
    editGefFile($this->hosts, 'kenya', '>725000  </value>', '>800000  </value>');
    runReviewSync();
    $item = openReviewItem('18', SyncChangeKind::FieldChanged, 'gef_grant_usd');

    app(FieldDecisions::class)->acceptGef($this->clerk, $item, '  Matches the GEF website.  ');

    $item->refresh();
    $entry = lastReviewAudit(AuditEvent::GefValueAccepted);

    expect(lewa()->gef_grant_usd)->toBe('800000.00')
        ->and($item->status)->toBe(SyncChangeStatus::Resolved)
        ->and($item->resolution)->toBe(ReviewResolution::AcceptedGef)
        ->and($item->resolved_by)->toBe($this->clerk->id)
        ->and($item->resolved_at)->not->toBeNull()
        ->and($item->resolution_reason)->toBe('Matches the GEF website.')
        ->and(AuditEntry::by($entry))->toStartWith('Wanjiru Clerk')
        ->and(AuditEntry::about($entry))->toBe('GEF 18 · Lewa Wildlife Conservancy')
        // In the order the database keeps the details.
        ->and(AuditEntry::details($entry))->toBe("Item: #{$item->id}; Field: GEF grant; Reason: Matches the GEF website.; GEF value: USD 800,000.00; Portal showed: USD 725,000.00");

    touchGefFiles($this->hosts);
    $next = runReviewSync();

    expect(SyncChange::query()->where('sync_run_id', $next->id)->count())->toBe(0);
});

it('keeps our status as a correction beside GEF’s, then asks again only when GEF changes it', function () {
    runReviewSync();
    editGefFile($this->hosts, 'kenya', ($this->lewaStatus)(3), ($this->lewaStatus)(2));
    runReviewSync();

    app(FieldDecisions::class)->keepOurs($this->clerk, openReviewItem('18', SyncChangeKind::FieldChanged, 'gef_stage'), 'The OFP closed it in 2003.');

    $project = lewa();
    $correction = $project->overrides->sole();

    expect($project->gef_stage)->toBe(ProjectStage::Completed)
        ->and(app(PublicProjectMapper::class)->toData($project)->approvalStage)->toBe(ProjectStage::Completed->label())
        ->and([$correction->field, $correction->value, $correction->gef_value, $correction->reason, $correction->user_id])
        ->toBe(['gef_stage', 'completed', 'under_implementation', 'The OFP closed it in 2003.', $this->clerk->id])
        ->and(AuditEntry::details(lastReviewAudit(AuditEvent::GefValueKept)))->toContain('GEF value: Under implementation; Portal shows: Completed');

    touchGefFiles($this->hosts);
    $quiet = runReviewSync();

    expect(SyncChange::query()->where('sync_run_id', $quiet->id)->count())->toBe(0);

    // GEF now says "completed" too, by another code: the correction no longer matches GEF's value.
    editGefFile($this->hosts, 'kenya', ($this->lewaStatus)(2), ($this->lewaStatus)(4));
    $run = runReviewSync();
    $conflict = openReviewItem('18', SyncChangeKind::FieldChanged, 'gef_stage');

    expect($run->conflicts)->toBe(1)
        ->and($conflict->status)->toBe(SyncChangeStatus::Conflict)
        ->and([$conflict->old_value, $conflict->new_value])->toBe(['under_implementation', 'completed']);

    app(FieldDecisions::class)->acceptGef($this->clerk, $conflict, 'GEF agrees now.');

    expect(lewa()->overrides)->toBeEmpty()
        ->and(lewa()->gef_stage)->toBe(ProjectStage::Completed);
});

it('answers a conflict with "keep ours" by keeping GEF’s newest value with the correction', function () {
    runReviewSync();
    $project = lewa();
    $project->forceFill(['gef_title' => 'Lewa Wildlife Conservancy (Laikipia)'])->save();
    $project->overrides()->create([
        'field' => 'gef_title',
        'value' => 'Lewa Wildlife Conservancy (Laikipia)',
        'gef_value' => 'Lewa Wildlife Conservancy',
        'reason' => 'The OFP list names the county.',
        'user_id' => $this->clerk->id,
    ]);
    editGefFile($this->hosts, 'kenya', ($this->lewaTitle)('Lewa Wildlife Conservancy'), ($this->lewaTitle)('Lewa Conservancy'));
    runReviewSync();

    app(FieldDecisions::class)->keepOurs($this->clerk, openReviewItem('18', SyncChangeKind::FieldChanged, 'gef_title'), 'Still the OFP name.');

    $correction = lewa()->overrides->sole();

    expect(lewa()->gef_title)->toBe('Lewa Wildlife Conservancy (Laikipia)')
        ->and([$correction->value, $correction->gef_value, $correction->reason])
        ->toBe(['Lewa Wildlife Conservancy (Laikipia)', 'Lewa Conservancy', 'Still the OFP name.']);
});

it('accepts GEF’s agencies and locations, which are relations, not columns', function () {
    runReviewSync();
    $project = lewa();
    $project->implementingAgencies()->sync([Agency::query()->where('code', 'UNDP')->value('id')]);
    $project->overrides()->create(['field' => 'implementing_agencies', 'value' => ['UNDP'], 'gef_value' => ['UNDP'], 'reason' => 'OFP list.', 'user_id' => $this->clerk->id]);
    touchGefFiles($this->hosts);
    runReviewSync();

    app(FieldDecisions::class)->acceptGef($this->clerk, openReviewItem('18', SyncChangeKind::FieldChanged, 'implementing_agencies'), 'GEF is right.');

    expect(lewa()->implementingAgencies->pluck('code')->all())->toBe(['WB'])
        ->and(lewa()->overrides)->toBeEmpty();
});

it('closes an item GEF has replaced, so only its latest value waits', function () {
    runReviewSync();
    editGefFile($this->hosts, 'kenya', '>725000  </value>', '>800000  </value>');
    $first = runReviewSync();
    $older = openReviewItem('18', SyncChangeKind::FieldChanged, 'gef_grant_usd');

    editGefFile($this->hosts, 'kenya', '>800000  </value>', '>900000  </value>');
    $second = runReviewSync();
    $newer = openReviewItem('18', SyncChangeKind::FieldChanged, 'gef_grant_usd');

    expect($older->fresh()?->resolution)->toBe(ReviewResolution::Superseded)
        ->and($older->fresh()?->resolution_reason)->toBe("GEF changed this field again, in run #{$second->id}.")
        ->and([$newer->old_value, $newer->new_value])->toBe(['725000.00', '900000.00'])
        ->and($first->id)->toBeLessThan($second->id);

    // GEF goes back to the value the portal has: nothing is left to decide.
    editGefFile($this->hosts, 'kenya', '>900000  </value>', '>725000  </value>');
    $third = runReviewSync();

    expect($newer->fresh()?->resolution)->toBe(ReviewResolution::Superseded)
        ->and($newer->fresh()?->resolution_reason)->toBe("GEF's files no longer change this field (run #{$third->id}).")
        ->and(SyncChange::query()->open()->where('kind', SyncChangeKind::FieldChanged->value)->count())->toBe(0);
});

it('refuses a decision without a reason, or with one too long, and changes nothing', function (string $reason, string $message) {
    runReviewSync();
    editGefFile($this->hosts, 'kenya', '>725000  </value>', '>800000  </value>');
    runReviewSync();
    $item = openReviewItem('18', SyncChangeKind::FieldChanged, 'gef_grant_usd');

    expect(fn () => app(FieldDecisions::class)->acceptGef($this->clerk, $item, $reason))->toThrow(DecisionRefused::class, $message)
        ->and($item->fresh()?->isOpen())->toBeTrue()
        ->and(lewa()->gef_grant_usd)->toBe('725000.00');
})->with([
    'empty' => ['   ', 'Give a reason for the decision.'],
    'too long' => [str_repeat('x', 1001), 'The reason is longer than 1000 characters.'],
]);

it('refuses to decide an item twice, or with the wrong kind of decision', function () {
    runReviewSync();
    $new = openReviewItem('18', SyncChangeKind::NewProject);
    editGefFile($this->hosts, 'kenya', '>725000  </value>', '>800000  </value>');
    runReviewSync();
    $grant = openReviewItem('18', SyncChangeKind::FieldChanged, 'gef_grant_usd');

    app(FieldDecisions::class)->acceptGef($this->clerk, $grant, 'Checked.');

    expect(fn () => app(FieldDecisions::class)->keepOurs($this->clerk, $grant, 'Changed my mind.'))
        ->toThrow(DecisionRefused::class, "Item #{$grant->id} was decided already: Accepted GEF’s value.")
        ->and(fn () => app(FieldDecisions::class)->acceptGef($this->clerk, $new, 'Wrong button.'))
        ->toThrow(DecisionRefused::class, "Item #{$new->id} is about something else (New project).")
        ->and(lewa()->overrides)->toBeEmpty()
        ->and($new->fresh()?->isOpen())->toBeTrue();
});

it('refuses "keep ours" for the identifier and the cycle, which only GEF sets', function () {
    $manual = Project::factory()->create(['gef_project_id' => '18', 'source' => ProjectSource::Manual]);
    $manual->forceFill(['cycle_id' => null])->save();
    runReviewSync();

    foreach (['iati_identifier' => 'IATI identifier', 'cycle' => 'Cycle'] as $field => $label) {
        expect(fn () => app(FieldDecisions::class)->keepOurs($this->clerk, openReviewItem('18', SyncChangeKind::FieldChanged, $field), 'Ours.'))
            ->toThrow(DecisionRefused::class, "{$label} always comes from GEF, so the portal can’t keep its own.");
    }

    expect($manual->overrides()->count())->toBe(0);
});

it('lets only active staff with sync.resolve decide', function (Closure $who) {
    runReviewSync();
    $item = openReviewItem('18', SyncChangeKind::NewProject);

    expect(fn () => app(ProjectDecisions::class)->confirmNewProject($who(), $item, null, ['Biodiversity'], 'Checked.'))->toThrow(AuthorizationException::class)
        ->and($item->fresh()?->isOpen())->toBeTrue();
})->with([
    'agency staff' => [fn (): User => reviewStaff(Role::AgencyStaff)],
    'content editor' => [fn (): User => reviewStaff(Role::ContentEditor)],
    'a deactivated clerk' => [function (): User {
        $clerk = reviewStaff(Role::DataClerk);
        $clerk->forceFill(['deactivated_at' => now()])->save();

        return $clerk;
    }],
    'a clerk without two-factor' => [function (): User {
        $clerk = User::factory()->create();
        $clerk->assignRole(Role::DataClerk->value);

        return $clerk;
    }],
]);

it('keeps items on projects a user can’t reach out of their hands', function () {
    runReviewSync();
    // Agency staff given sync.resolve by hand reach only their assigned projects.
    $officer = reviewStaff(Role::AgencyStaff);
    $officer->givePermissionTo('sync.resolve');
    Project::query()->where('gef_project_id', '9708')->sole()->assignedUsers()->attach($officer);

    expect(fn () => app(ProjectDecisions::class)->confirmNewProject($officer, openReviewItem('18', SyncChangeKind::NewProject), null, ['Biodiversity'], 'Checked.'))
        ->toThrow(AuthorizationException::class);

    app(ProjectDecisions::class)->confirmNewProject($officer, openReviewItem('9708', SyncChangeKind::NewProject), null, ['Biodiversity'], 'Checked.');

    expect(SyncChange::query()->where('resolution', ReviewResolution::Confirmed->value)->pluck('project_id')->all())
        ->toBe([Project::query()->where('gef_project_id', '9708')->value('id')]);
});

it('lets OFP approvers and the super admin decide too', function (Role $role) {
    runReviewSync();

    app(ProjectDecisions::class)->confirmNewProject(reviewStaff($role), openReviewItem('18', SyncChangeKind::NewProject), null, ['Biodiversity'], 'Checked.');

    expect(SyncChange::query()->where('resolution', ReviewResolution::Confirmed->value)->count())->toBe(1);
})->with([Role::OfpApprover, Role::SuperAdmin]);

it('confirms a new project with the cycle the clerk checked, which later syncs keep', function () {
    runReviewSync();
    $item = openReviewItem('18', SyncChangeKind::NewProject);
    $gef3 = Cycle::query()->where('code', 'GEF-3')->sole();

    app(ProjectDecisions::class)->confirmNewProject($this->clerk, $item, $gef3, ['Biodiversity'], 'GEF website lists it under GEF-3.');

    expect(lewa()->cycle?->code)->toBe('GEF-3')
        ->and(lewa()->cycle_is_derived)->toBeFalse()
        ->and(lewa()->visibility->value)->toBe('draft')
        ->and($item->fresh()?->resolution)->toBe(ReviewResolution::Confirmed)
        ->and(AuditEntry::details(lastReviewAudit(AuditEvent::GefProjectConfirmed)))
        ->toBe("Item: #{$item->id}; Cycle: GEF-3; Reason: GEF website lists it under GEF-3.; Focal areas: Biodiversity; Derived cycle: GEF-2");

    editGefFile($this->hosts, 'kenya', 'iso-date= "1999-07-19"', 'iso-date= "2019-07-19"');
    runReviewSync();

    expect(lewa()->cycle?->code)->toBe('GEF-3');
});

it('confirms a new project with its focal areas, which the sync never changes, and refuses it without', function () {
    runReviewSync();
    $item = openReviewItem('18', SyncChangeKind::NewProject);
    // Set on the draft's page before anyone confirmed it.
    app(ProjectFocalAreas::class)->setOnDraft($this->clerk, lewa(), ['Climate Change']);

    expect(fn () => app(ProjectDecisions::class)->confirmNewProject($this->clerk, $item, null, [], 'Checked.'))
        ->toThrow(DecisionRefused::class, 'Choose at least one focal area: GEF’s page for the project lists them. Nothing was changed.')
        ->and($item->fresh()?->isOpen())->toBeTrue();

    app(ProjectDecisions::class)->confirmNewProject($this->clerk, $item, null, ['Land Degradation', 'Biodiversity'], 'Checked.');

    expect(lewa()->gef_focal_areas)->toBe(['Biodiversity', 'Land Degradation'])
        ->and(AuditEntry::details(lastReviewAudit(AuditEvent::GefProjectConfirmed)))
        ->toContain('Focal areas: Biodiversity, Land Degradation;', 'Focal areas were: Climate Change');

    touchGefFiles($this->hosts);
    runReviewSync();

    expect(lewa()->gef_focal_areas)->toBe(['Biodiversity', 'Land Degradation']);
});

it('confirms a new project without a cycle, which the sync goes on deriving', function () {
    runReviewSync();

    app(ProjectDecisions::class)->confirmNewProject($this->clerk, openReviewItem('18', SyncChangeKind::NewProject), null, ['Biodiversity'], 'No cycle on the GEF website.');

    expect(lewa()->cycle)->toBeNull()
        ->and(lewa()->cycle_is_derived)->toBeFalse();

    touchGefFiles($this->hosts);
    runReviewSync();

    expect(lewa()->cycle?->code)->toBe('GEF-2')
        ->and(lewa()->cycle_is_derived)->toBeTrue();
});

it('answers a derived cycle waiting for review when the clerk confirms the project', function () {
    runReviewSync();
    $project = lewa();
    $waiting = new SyncChange;
    $waiting->forceFill([
        'sync_run_id' => SyncRun::query()->value('id'), 'project_id' => $project->id, 'kind' => SyncChangeKind::FieldChanged,
        'field' => 'cycle', 'old_value' => 'GEF-2', 'new_value' => 'GEF-3', 'status' => SyncChangeStatus::Pending,
    ])->save();

    app(ProjectDecisions::class)->confirmNewProject($this->clerk, openReviewItem('18', SyncChangeKind::NewProject), Cycle::query()->where('code', 'GEF-2')->sole(), ['Biodiversity'], 'Checked.');

    expect($waiting->fresh()?->resolution)->toBe(ReviewResolution::Superseded)
        ->and($waiting->fresh()?->resolved_by)->toBeNull();
});

it('acknowledges a project that left GEF’s feed, which stays flagged', function () {
    runReviewSync();
    $hosts = $this->hosts;
    $hosts->files['kenya'] = (string) preg_replace('#<iati-activity[^>]*>\s*<iati-identifier>XI-BRIDGE-6385676864-9708</iati-identifier>.*?</iati-activity>#s', '', $hosts->files['kenya'], 1);
    runReviewSync();
    $item = openReviewItem('9708', SyncChangeKind::LeftFeed);

    app(ProjectDecisions::class)->acknowledgeLeftFeed($this->clerk, $item, 'GEF cancelled it.');

    expect($item->fresh()?->resolution)->toBe(ReviewResolution::Acknowledged)
        ->and(Project::query()->where('gef_project_id', '9708')->value('gef_left_feed_at'))->not->toBeNull()
        ->and(lastReviewAudit(AuditEvent::GefLeftFeedAcknowledged)->subject_id)->toBe($item->project_id);
});

describe('an agency GEF names that the portal does not know', function () {
    beforeEach(function () {
        // GEF renames the World Bank everywhere, under a reference the portal hasn't seen.
        foreach (['kenya', 'regional'] as $feed) {
            $this->hosts->files[$feed] = str_replace(
                ['ref="44000"', '<narrative>World Bank </narrative>'],
                ['ref="XM-EXAMPLE-1"', '<narrative>Example Agency</narrative>'],
                $this->hosts->files[$feed],
            );
        }

        runReviewSync();
        $this->waiting = SyncChange::query()->open()->where('kind', SyncChangeKind::UnknownAgency->value)->orderBy('project_id')->get();
    });

    it('is linked to an agency the portal has, on every project that names it', function () {
        $wb = Agency::query()->where('code', 'WB')->sole();

        expect($this->waiting)->toHaveCount(2);

        app(AgencyDecisions::class)->link($this->clerk, $this->waiting->first(), $wb, 'The World Bank, renamed.');

        $projects = Project::query()->with('implementingAgencies')->whereKey($this->waiting->pluck('project_id'))->get();
        $entries = Activity::query()->where('event', AuditEvent::GefAgencyLinked->value)->get()->keyBy('subject_id');

        expect($wb->fresh()?->iati_org_ref)->toBe('XM-EXAMPLE-1')
            ->and($projects->every(fn (Project $project): bool => $project->implementingAgencies->contains('code', 'WB')))->toBeTrue()
            ->and(SyncChange::query()->whereKey($this->waiting->pluck('id'))->pluck('resolution')->unique()->all())->toBe([ReviewResolution::AgencyLinked])
            ->and($entries)->toHaveCount(2)
            ->and(AuditEntry::details($entries[$this->waiting[0]->project_id]))->toContain('Other projects: GEF ')
            ->and(AuditEntry::details($entries[$this->waiting[0]->project_id]))->toContain('IATI reference: XM-EXAMPLE-1')
            ->and(AuditEntry::details($entries[$this->waiting[1]->project_id]))->toContain("Answered with: item #{$this->waiting[0]->id}");

        touchGefFiles($this->hosts);
        $next = runReviewSync();

        expect(SyncChange::query()->where('sync_run_id', $next->id)->count())->toBe(0);
    });

    it('is added as a new agency, recognised by later syncs', function () {
        app(AgencyDecisions::class)->add($this->clerk, $this->waiting->first(), ' exa ', 'Example Agency', 'A new GEF agency.');

        $agency = Agency::query()->where('code', 'EXA')->sole();

        expect([$agency->name, $agency->iati_org_ref, $agency->is_gef_agency])->toBe(['Example Agency', 'XM-EXAMPLE-1', true])
            ->and(lewa()->implementingAgencies->pluck('code')->all())->toBe(['EXA'])
            ->and(SyncChange::query()->open()->where('kind', SyncChangeKind::UnknownAgency->value)->count())->toBe(0);

        touchGefFiles($this->hosts);
        $next = runReviewSync();

        expect(SyncChange::query()->where('sync_run_id', $next->id)->count())->toBe(0);
    });

    it('refuses a link the portal could not remember, or that clashes with another reference', function () {
        $wb = Agency::query()->where('code', 'WB')->sole();
        $undp = Agency::query()->where('code', 'UNDP')->sole();
        $undp->forceFill(['iati_org_ref' => 'XM-DAC-41114'])->save();
        $item = $this->waiting->first();

        expect(fn () => app(AgencyDecisions::class)->link($this->clerk, $item, $undp, 'Wrong.'))
            ->toThrow(DecisionRefused::class, 'UNDP already has the IATI reference XM-DAC-41114, so it can’t take GEF’s XM-EXAMPLE-1 as well.');

        $wb->forceFill(['iati_org_ref' => 'XM-EXAMPLE-1'])->save();

        expect(fn () => app(AgencyDecisions::class)->link($this->clerk, $item, Agency::query()->where('code', 'CI')->sole(), 'Wrong.'))
            ->toThrow(DecisionRefused::class, 'WB already has GEF’s reference XM-EXAMPLE-1. Link it to WB instead.');

        $item->forceFill(['new_value' => ['ref' => null, 'name' => 'Example Agency']])->save();

        expect(fn () => app(AgencyDecisions::class)->link($this->clerk, $item, $wb, 'No ref.'))
            ->toThrow(DecisionRefused::class, 'GEF gives “Example Agency” no IATI reference')
            ->and(fn () => app(AgencyDecisions::class)->add($this->clerk, $item, 'EXA', 'Another name', 'No ref.'))
            ->toThrow(DecisionRefused::class, 'keep GEF’s name, “Example Agency”')
            ->and($item->fresh()?->isOpen())->toBeTrue()
            ->and(Agency::query()->where('code', 'EXA')->exists())->toBeFalse();
    });

    it('is closed by the sync when GEF stops naming it', function () {
        $this->hosts->files = FakeGefHosts::fixtures();
        $run = runReviewSync();

        expect(SyncChange::query()->whereKey($this->waiting->pluck('id'))->pluck('resolution')->unique()->all())->toBe([ReviewResolution::Superseded])
            ->and($this->waiting->first()->fresh()?->resolution_reason)->toBe("GEF no longer names this agency for the project, or the portal now knows it (run #{$run->id}).");
    });

    it('refuses a new agency with a bad or taken code', function (string $code, string $message) {
        expect(fn () => app(AgencyDecisions::class)->add($this->clerk, $this->waiting->first(), $code, 'Example Agency', 'New.'))
            ->toThrow(DecisionRefused::class, $message);
    })->with([
        'taken' => ['wb', 'The portal already has an agency with the code WB.'],
        'spaces' => ['EX A', 'An agency code is 1 to 32 capital letters, digits and hyphens'],
        'empty' => ['  ', 'An agency code is 1 to 32 capital letters, digits and hyphens'],
    ]);
});

it('merges a project entered by hand once every differing field is decided', function () {
    $manual = Project::factory()->create([
        'gef_project_id' => '18',
        'source' => ProjectSource::Manual,
        'gef_title' => 'Lewa Conservancy (OFP list)',
        'gef_source_as_of' => '2026-01-01',
    ]);
    runReviewSync();
    $items = SyncChange::query()->open()->where('project_id', $manual->id)->orderBy('id')->get();

    expect($items->pluck('field'))->toContain('iati_identifier', 'gef_title');

    foreach ($items as $item) {
        expect($manual->fresh()?->source)->toBe(ProjectSource::Manual);

        $item->field === 'gef_title'
            ? app(FieldDecisions::class)->keepOurs($this->clerk, $item, 'The OFP list title.')
            : app(FieldDecisions::class)->acceptGef($this->clerk, $item, 'GEF is right.');
    }

    $project = lewa();
    $entry = lastReviewAudit(AuditEvent::GefProjectMerged);

    expect($project->source)->toBe(ProjectSource::Iati)
        ->and($project->gef_source_as_of?->toDateString())->toBe('2026-10-20')
        ->and($project->iati_identifier)->toBe('XI-BRIDGE-6385676864-18')
        ->and($project->gef_title)->toBe('Lewa Conservancy (OFP list)')
        ->and($project->gef_grant_usd)->toBe('725000.00')
        ->and($project->overrides->sole()->gef_value)->toBe('Lewa Wildlife Conservancy')
        ->and(AuditEntry::by($entry))->toStartWith('Wanjiru Clerk')
        ->and(AuditEntry::details($entry))->toBe('GEF data as of: 2026-10-20');

    touchGefFiles($this->hosts);
    $next = runReviewSync();

    expect(SyncChange::query()->where('sync_run_id', $next->id)->count())->toBe(0);
});

it('lets the database hold one open item per field, and decisions only with a decider and reason', function () {
    runReviewSync();
    $project = lewa();
    $run = SyncRun::query()->value('id');
    $insert = fn (array $attributes) => DB::table('sync_changes')->insert([
        'sync_run_id' => $run, 'project_id' => $project->id, 'kind' => 'field_changed', 'field' => 'gef_title',
        'status' => 'pending', 'created_at' => now(), 'updated_at' => now(), ...$attributes,
    ]);

    $insert([]);

    expect(fn () => DB::transaction(fn () => $insert([])))->toThrow(QueryException::class, 'sync_changes_one_open_per_field')
        ->and(fn () => DB::transaction(fn () => $insert(['status' => 'resolved'])))->toThrow(QueryException::class, 'sync_changes_resolved_has_decision')
        ->and(fn () => DB::transaction(fn () => $insert(['status' => 'resolved', 'resolution' => 'kept_ours', 'resolved_at' => now()])))->toThrow(QueryException::class, 'sync_changes_decided_by_someone')
        ->and(fn () => DB::transaction(fn () => $insert(['status' => 'resolved', 'resolution' => 'superseded', 'resolved_at' => now()])))->not->toThrow(QueryException::class);
});

it('refuses to roll back once decisions exist', function () {
    runReviewSync();
    app(ProjectDecisions::class)->confirmNewProject($this->clerk, openReviewItem('18', SyncChangeKind::NewProject), null, ['Biodiversity'], 'Checked.');
    $migration = require database_path('migrations/2026_12_24_120000_add_review_columns_to_sync_changes_table.php');

    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'The review queue holds decisions');
});
