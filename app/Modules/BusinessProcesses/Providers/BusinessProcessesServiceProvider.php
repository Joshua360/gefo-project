<?php

namespace App\Modules\BusinessProcesses\Providers;

use App\Modules\BusinessProcesses\Approvals\ApprovalKinds;
use App\Modules\BusinessProcesses\Filament\Proposals\ProposalForms;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * F04, business processes: Approvals (step 9). Each module tags its own
 * approval kinds with ApprovalKinds::TAG, and the forms for what staff
 * propose with ProposalForms::TAG; this collects them.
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
    }
}
