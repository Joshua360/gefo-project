<?php

namespace App\Modules\AnalyticsIntelligence\Console;

use App\Modules\AnalyticsIntelligence\RiskFlags\RiskDigest;
use Illuminate\Console\Command;

/**
 * Emails the approvers' weekly risk summary (step 10c). The scheduler runs it
 * at 07:00 Nairobi time on Mondays; running it again the same week sends
 * nothing new.
 */
final class SendRiskDigestCommand extends Command
{
    protected $signature = 'gef:risk-digest';

    protected $description = 'Email each OFP approver the week’s risk flags, what waits in Approvals and the GEF syncs';

    public function handle(RiskDigest $digest): int
    {
        $result = $digest->send();

        $this->info("Weekly summary sent to {$result->sent} approver(s). Had this week's already: {$result->hadItAlready}. Can't open the dashboard yet: {$result->cannotSeeDashboard}.");

        return self::SUCCESS;
    }
}
