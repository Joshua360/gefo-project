<?php

namespace App\Modules\MonitoringEvaluation\Tracking;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\MonitoringEvaluation\Models\ReportedDisbursement;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Support\Usd;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * What the agency says it has disbursed (AS2): the total by a date, entered
 * by staff who may change the project's tracking data, and shown beside GEF's
 * own payments. One figure per date. Internal tracking data saves at once and
 * every change is in the audit log with what it was before (UJ5).
 */
final readonly class ReportedDisbursements
{
    public function __construct(
        private TrackedProject $projects,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    public function record(User $user, Project $project, mixed $asOf, string $cumulativeUsd, ?string $note = null): ReportedDisbursement
    {
        $asOf = TrackingInput::pastDate($asOf, 'date');
        $amount = TrackingInput::amount($cumulativeUsd);
        $note = TrackingInput::note($note, false, 'note');

        return DB::transaction(function () use ($user, $project, $asOf, $amount, $note): ReportedDisbursement {
            $project = $this->projects->lockFor($user, $project->id);
            $this->refuseTakenDate($project, $asOf);

            $figure = new ReportedDisbursement;
            $figure->forceFill([
                'project_id' => $project->id,
                'as_of' => $asOf,
                'cumulative_usd' => $amount,
                'note' => $note,
                'recorded_by' => $user->id,
                'updated_by' => $user->id,
            ])->save();

            $this->audit->record(AuditEvent::DisbursementRecorded, $project, self::describe($figure), $user);

            return $figure;
        });
    }

    /**
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    public function change(User $user, ReportedDisbursement $figure, mixed $asOf, string $cumulativeUsd, ?string $note = null): ReportedDisbursement
    {
        $asOf = TrackingInput::pastDate($asOf, 'date');
        $amount = TrackingInput::amount($cumulativeUsd);
        $note = TrackingInput::note($note, false, 'note');

        return DB::transaction(function () use ($user, $figure, $asOf, $amount, $note): ReportedDisbursement {
            [$project, $figure] = $this->lock($user, $figure);

            if ($asOf !== $figure->as_of) {
                $this->refuseTakenDate($project, $asOf);
            }

            $before = self::describe($figure);
            $figure->forceFill(['as_of' => $asOf, 'cumulative_usd' => $amount, 'note' => $note]);
            $after = self::describe($figure);

            if ($after !== $before) {
                $figure->forceFill(['updated_by' => $user->id])->save();
                $this->audit->record(AuditEvent::DisbursementChanged, $project, ['before' => $before, 'after' => $after], $user);
            }

            return $figure;
        });
    }

    /**
     * Removes a figure entered by mistake. The audit log keeps what it said.
     *
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    public function remove(User $user, ReportedDisbursement $figure): void
    {
        DB::transaction(function () use ($user, $figure): void {
            [$project, $figure] = $this->lock($user, $figure);
            $before = self::describe($figure);
            $figure->delete();

            $this->audit->record(AuditEvent::DisbursementRemoved, $project, $before, $user);
        });
    }

    /** @throws TrackingRefused */
    private function refuseTakenDate(Project $project, string $asOf): void
    {
        if ($project->reportedDisbursements()->where('as_of', $asOf)->exists()) {
            throw new TrackingRefused('There is a figure for '.TrackingInput::show($asOf).' already. Change that one instead. Nothing was changed.');
        }
    }

    /**
     * @return array{0: Project, 1: ReportedDisbursement}
     *
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    private function lock(User $user, ReportedDisbursement $figure): array
    {
        $project = $this->projects->lockFor($user, $figure->project_id);
        $current = ReportedDisbursement::query()
            ->whereKey($figure->getKey())
            ->where('project_id', $project->id)
            ->lockForUpdate()
            ->first();

        if ($current === null) {
            throw new TrackingRefused('Someone removed this figure meanwhile. Nothing was changed.');
        }

        return [$project, $current];
    }

    /**
     * The figure as the audit log shows it.
     *
     * @return array<string, string|null>
     */
    private static function describe(ReportedDisbursement $figure): array
    {
        return [
            'disbursed by' => $figure->as_of,
            'total disbursed' => Usd::format(Usd::cents((string) $figure->cumulative_usd)),
            'note' => $figure->note,
        ];
    }
}
