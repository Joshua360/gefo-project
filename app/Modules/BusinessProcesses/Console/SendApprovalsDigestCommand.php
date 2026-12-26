<?php

namespace App\Modules\BusinessProcesses\Console;

use App\Modules\BusinessProcesses\Notices\ApprovalsDigest;
use Illuminate\Console\Command;

/**
 * Emails the approvers' digest (step 9d). The scheduler runs it at 07:00
 * Nairobi time on weekdays; running it again the same day sends nothing new.
 */
final class SendApprovalsDigestCommand extends Command
{
    protected $signature = 'gef:approvals-digest';

    protected $description = 'Email each OFP approver what waits in Approvals, on working days when something does';

    public function handle(ApprovalsDigest $digest): int
    {
        $result = $digest->send();

        if (! $result->workingDay) {
            $this->info('Today isn’t a working day, so no digest was sent.');

            return self::SUCCESS;
        }

        $this->info("Digest sent to {$result->sent} approver(s). Had today's already: {$result->hadItAlready}. Nothing waiting for them: {$result->nothingWaiting}.");

        return self::SUCCESS;
    }
}
