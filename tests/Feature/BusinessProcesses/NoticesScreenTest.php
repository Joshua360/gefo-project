<?php

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Enums\DeliveryStatus;
use App\Modules\BusinessProcesses\Enums\NoticeType;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\ApprovalResource;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\Pages\ListApprovals;
use App\Modules\BusinessProcesses\Filament\Resources\Approvals\Pages\ViewApproval;
use App\Modules\BusinessProcesses\Filament\Resources\NoticeDeliveries\Pages\ListNoticeDeliveries;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\BusinessProcesses\Models\NoticeDelivery;
use App\Modules\IdentityAdministration\Enums\Role;
use App\Modules\MonitoringEvaluation\Progress\ProgressUpdateApproval;
use App\Modules\ProjectPortfolio\Models\Project;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Filament\Livewire\DatabaseNotifications;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Once;
use Livewire\Livewire;

/*
| The screens for notices (step 9d): the bell in the admin panel, with each
| person's own notices (J2); "Notices sent", the record of every notice,
| for approvers and the super admin, with a test notice to oneself; and
| the overdue marks in Approvals.
*/

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Filament::setCurrentPanel('admin');
    $this->clerk = noticeScreenStaff(Role::DataClerk, 'Wanjiru Clerk');
    $this->approver = noticeScreenStaff(Role::OfpApprover, 'Achieng Approver');
    $this->otherApprover = noticeScreenStaff(Role::OfpApprover, 'Otieno Approver');
    $this->project = Project::factory()->published()->create(['gef_project_id' => '9708', 'gef_title' => 'Lake Victoria basin']);
    // Friday 23 October, 09:00 in Nairobi.
    $this->travelTo('2026-10-23 06:00:00');
    $this->item = noticeScreenSend($this, $this->project);
    // Monday 2 November: the item has waited 6 working days.
    $this->travelTo('2026-11-02 06:00:00');
    $this->actingAs($this->approver);
});

function noticeScreenStaff(Role $role, string $name = 'Staff member'): User
{
    $user = User::factory()->withTwoFactor()->create(['name' => $name]);
    $user->assignRole($role->value);

    return $user;
}

function noticeScreenSend(object $test, Project $project): ApprovalItem
{
    return app(Approvals::class)->submit($test->clerk, ProgressUpdateApproval::KEY, $project, null, [
        'period_start' => '2026-01-01',
        'period_end' => '2026-06-30',
        'status' => null,
        'summary' => 'Work goes on.',
        'milestones' => [],
    ]);
}

it('opens Notices sent for approvers and the super admin only', function (Role $role, int $status) {
    $this->actingAs(noticeScreenStaff($role));

    $this->get('/admin/notices-sent')->assertStatus($status);
})->with([
    'OFP approver' => [Role::OfpApprover, 200],
    'super admin' => [Role::SuperAdmin, 200],
    'data clerk' => [Role::DataClerk, 403],
    'agency staff' => [Role::AgencyStaff, 403],
    'content editor' => [Role::ContentEditor, 403],
]);

it('lists every notice with what happened to it, failures with their error', function () {
    mailServerRefuses();
    app(Approvals::class)->take($this->approver, $this->item);
    app(Approvals::class)->returnForChanges($this->approver, $this->item, 'Say which counties.');

    $returned = NoticeDelivery::query()->where('notice', NoticeType::ApprovalReturned->value)->sole();

    Livewire::test(ListNoticeDeliveries::class)
        ->assertCanSeeTableRecords(NoticeDelivery::query()->get())
        ->assertSee('Changes requested: Progress update, January to June 2026')
        ->assertSee('Wanjiru Clerk')
        ->assertSee('550 Mailbox unavailable')
        ->filterTable('email_status', DeliveryStatus::Failed->value)
        ->assertCanSeeTableRecords([$returned])
        ->assertCountTableRecords(1);
});

it('sends a test notice to the person who asks, and no one else, a few times an hour', function () {
    $list = Livewire::test(ListNoticeDeliveries::class);

    $list->callAction('sendTestNotice')->assertNotified();

    $test = NoticeDelivery::query()->where('notice', NoticeType::Test->value)->sole();

    expect($test->user->is($this->approver))->toBeTrue()
        ->and($test->in_app_status)->toBe(DeliveryStatus::Sent)
        // The test suite's mailer keeps messages instead of sending them.
        ->and($test->email_status)->toBe(DeliveryStatus::NotSent)
        ->and($test->lines()[0])->toBe('Achieng Approver asked for this test notice, to check the portal’s notices reach them.')
        // The other is the notice that the item was sent.
        ->and($this->approver->notifications()->count())->toBe(2);

    foreach (range(2, 5) as $ignored) {
        $list->callAction('sendTestNotice');
    }
    $list->callAction('sendTestNotice')->assertNotified('You sent 5 test notices in the last hour. Try again later.');

    expect(NoticeDelivery::query()->where('notice', NoticeType::Test->value)->count())->toBe(5);
});

it('doesn’t offer the test notice to staff who can’t open the list', function () {
    $this->actingAs($this->clerk);

    Livewire::test(ListNoticeDeliveries::class)->assertForbidden();
});

it('shows each person only their own notices in the bell', function () {
    expect(Filament::getPanel('admin')->hasDatabaseNotifications())->toBeTrue();

    Livewire::test(DatabaseNotifications::class)
        ->set('isOpen', true)
        ->assertSee('Sent for approval: Progress update, January to June 2026')
        ->assertSee('Open the item');

    $this->actingAs($this->clerk);

    Livewire::test(DatabaseNotifications::class)
        ->set('isOpen', true)
        ->assertDontSee('Sent for approval');
});

it('marks items waiting 5 working days or more as overdue, in the list and on the item', function () {
    $recent = noticeScreenSend($this, Project::factory()->published()->create(['gef_project_id' => '4000']));

    Livewire::test(ListApprovals::class)
        ->assertSee('Overdue: 6 working days')
        ->assertSee('Less than a working day')
        ->filterTable('state', 'overdue')
        ->assertCanSeeTableRecords([$this->item])
        ->assertCanNotSeeTableRecords([$recent]);

    Livewire::test(ViewApproval::class, ['record' => $this->item->getRouteKey()])
        ->assertSee('Overdue: 6 working days')
        ->assertSee('Overdue after 5 working days.');

    expect(ApprovalResource::getNavigationBadgeColor())->toBe('danger');
});

it('marks an item overdue on its fifth working day, not before, and not once decided', function () {
    // Thursday 29 October: 4 working days.
    $this->travelTo('2026-10-29 06:00:00');

    expect(ApprovalResource::getNavigationBadgeColor())->toBeNull();

    // Friday 30 October: 5. The badge is worked out once per request.
    Once::flush();
    $this->travelTo('2026-10-30 06:00:00');

    expect(ApprovalResource::getNavigationBadgeColor())->toBe('danger');

    Once::flush();
    $this->travelTo('2026-11-02 06:00:00');
    app(Approvals::class)->take($this->approver, $this->item);
    app(Approvals::class)->reject($this->approver, $this->item, 'Out of date.');

    expect(ApprovalResource::getNavigationBadgeColor())->toBeNull();
});

it('shows approvers who was told about an item, and not the people who sent it', function () {
    Livewire::test(ViewApproval::class, ['record' => $this->item->getRouteKey()])
        ->assertSee('Notices')
        ->assertSee('Otieno Approver')
        ->assertSee('In the bell only; approvers get the daily digest');

    $this->actingAs($this->clerk);

    Livewire::test(ViewApproval::class, ['record' => $this->item->getRouteKey()])
        ->assertDontSee('In the bell only; approvers get the daily digest');
});
