<?php

namespace App\Modules\ProjectPortfolio\GefSync\Sync;

use App\Modules\ProjectPortfolio\GefSync\Parsing\FeedDisbursement;
use App\Modules\ProjectPortfolio\Models\GefDisbursement;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Support\Usd;

/**
 * Keeps a project's GEF payments the same as GEF's files list them. They are
 * GEF's own figures, shown beside what the agency reports: nobody corrects
 * them, so a change is applied at once and logged, never sent for review.
 */
final class GefDisbursementWriter
{
    /** The name the sync log gives these changes. */
    public const string FIELD = 'gef_disbursements';

    /**
     * @param  list<FeedDisbursement>  $payments  oldest first, as the normaliser gives them
     * @return array{0: list<array{0: string, 1: string}>, 1: list<array{0: string, 1: string}>}|null
     *                                                                                                the payments before and after, or null when nothing changed
     */
    public function write(Project $project, array $payments): ?array
    {
        $old = $project->gefDisbursements()->get()
            ->map(static fn (GefDisbursement $payment): array => [$payment->disbursed_on, $payment->amount_usd])
            ->values()
            ->all();
        $new = array_map(static fn (FeedDisbursement $payment): array => [$payment->date, $payment->amountUsd], $payments);

        if ($old === $new) {
            return null;
        }

        $project->gefDisbursements()->delete();
        $now = now();

        foreach ($payments as $payment) {
            $row = new GefDisbursement;
            $row->forceFill([
                'project_id' => $project->id,
                'disbursed_on' => $payment->date,
                'amount_usd' => $payment->amountUsd,
                'created_at' => $now,
            ])->save();
        }

        return [$old, $new];
    }

    /**
     * Payments as the sync log and review screens show them: "5 payments,
     * USD 2,577,591.00 in all".
     *
     * @param  array<mixed>  $payments  pairs of date and amount
     */
    public static function describe(array $payments): string
    {
        $cents = 0;

        foreach ($payments as $payment) {
            $cents += is_array($payment) && is_string($payment[1] ?? null) ? Usd::cents($payment[1]) : 0;
        }

        $count = count($payments);

        return sprintf('%d %s, %s in all', $count, $count === 1 ? 'payment' : 'payments', Usd::format($cents));
    }
}
