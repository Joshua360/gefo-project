<?php

namespace App\Modules\BusinessProcesses\Providers;

use App\Modules\BusinessProcesses\Approvals\ApprovalKinds;
use App\Modules\BusinessProcesses\Approvals\OverdueRule;
use App\Modules\BusinessProcesses\Approvals\WorkingDays;
use App\Modules\BusinessProcesses\Console\SendApprovalsDigestCommand;
use App\Modules\BusinessProcesses\Events\ApprovalStepTaken;
use App\Modules\BusinessProcesses\Filament\Proposals\ProposalForms;
use App\Modules\BusinessProcesses\Listeners\SendApprovalNotices;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * F04, business processes: Approvals (step 9). Each module tags its own
 * approval kinds with ApprovalKinds::TAG, and the forms for what staff
 * propose with ProposalForms::TAG; this collects them. It also sets up the
 * notices (9d): one for each step that someone should hear about, and the
 * approvers' digest each working day.
 */
final class BusinessProcessesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(
            ApprovalKinds::class,
            static fn (Application $app): ApprovalKinds => new ApprovalKinds($app->tagged(ApprovalKinds::TAG)),
        );
        $this->app->singleton(
            ProposalForms::class,
            static fn (Application $app): ProposalForms => new ProposalForms($app->tagged(ProposalForms::TAG)),
        );
        // Read from the settings each time, so a changed setting applies at once.
        $this->app->bind(
            WorkingDays::class,
            static fn (Application $app): WorkingDays => WorkingDays::fromConfig($app->make(Repository::class)),
        );
        $this->app->bind(
            OverdueRule::class,
            static fn (Application $app): OverdueRule => OverdueRule::fromConfig($app->make(Repository::class), $app->make(WorkingDays::class)),
        );
    }

    public function boot(): void
    {
        $this->app->make(Dispatcher::class)->listen(ApprovalStepTaken::class, SendApprovalNotices::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SendApprovalsDigestCommand::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $config = $this->app->make(Repository::class);

            // Weekdays here; the command skips the holidays GEF_APPROVALS_HOLIDAYS lists.
            $schedule->command(SendApprovalsDigestCommand::class)
                ->weekdays()
                ->dailyAt((string) $config->get('gef_approvals.digest_at', '07:00'))
                ->timezone((string) $config->get('gef_staff.display_timezone', 'Africa/Nairobi'));
        });
    }
}
