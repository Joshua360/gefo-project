<?php

namespace App\Modules\MonitoringEvaluation\Filament;

use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\ProjectPortfolio\Models\GefDisbursement;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Support\Usd;

/** How the project's page sums up its disbursement, from GEF's payments and the agency's figures. */
final class DisbursementText
{
    /** The GEF grant, as the portal shows it, in cents; null when GEF gives none. */
    public static function grantCents(Project $project): ?int
    {
        return $project->gef_grant_usd === null ? null : Usd::cents((string) $project->gef_grant_usd);
    }

    /** "GEF’s payments so far: USD 2,577,591.00 in 5 payments, 61.4% of the USD 4,200,000.00 grant; the latest on 5 Sep 2025." */
    public static function gefPayments(Project $project): string
    {
        $payments = $project->gefDisbursements()->get(['disbursed_on', 'amount_usd']);

        if ($payments->isEmpty()) {
            return 'GEF’s files list no payments for this project yet.'.self::regionalNote($project);
        }

        $total = (int) $payments->sum(static fn (GefDisbursement $payment): int => Usd::cents((string) $payment->amount_usd));
        $grant = self::grantCents($project);
        $share = Usd::share($total, $grant);
        $latest = $payments->last();

        return sprintf(
            'GEF’s payments so far: %s in %d %s%s; the latest on %s.%s',
            Usd::format($total),
            $payments->count(),
            $payments->count() === 1 ? 'payment' : 'payments',
            $share === null || $grant === null ? '' : ", {$share} of the ".Usd::format($grant).' grant',
            TrackingInput::show($latest->disbursed_on),
            self::regionalNote($project),
        );
    }

    /** For a project in several countries: GEF's figures cover all of them. */
    public static function regionalNote(Project $project): string
    {
        $share = $project->gef_kenya_share_percent;

        if ($share === null || (float) $share >= 100.0) {
            return '';
        }

        return ' GEF’s figures are for the whole project, every country included; Kenya’s share is '.rtrim(rtrim((string) $share, '0'), '.').'%.';
    }
}
