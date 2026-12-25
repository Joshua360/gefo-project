<?php

namespace App\Modules\MonitoringEvaluation\Providers;

use App\Modules\BusinessProcesses\Approvals\ApprovalKinds;
use App\Modules\BusinessProcesses\Filament\Proposals\ProposalForms;
use App\Modules\MonitoringEvaluation\Filament\ProgressUpdateForm;
use App\Modules\MonitoringEvaluation\Progress\ProgressUpdateApproval;
use Illuminate\Support\ServiceProvider;

/**
 * F02 monitoring and evaluation. Its tracking data needs no set-up; public
 * progress updates (step 9c) go through Approvals (F04), so their kind and
 * form are registered here.
 */
final class MonitoringEvaluationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([ProgressUpdateApproval::class], ApprovalKinds::TAG);
        $this->app->tag([ProgressUpdateForm::class], ProposalForms::TAG);
    }
}
