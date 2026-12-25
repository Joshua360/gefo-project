<?php

namespace App\Modules\MonitoringEvaluation\Tracking;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\MonitoringEvaluation\Enums\PerformanceRating;
use App\Modules\MonitoringEvaluation\Enums\RiskRating;
use App\Modules\MonitoringEvaluation\Models\PirRating;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * The ratings in each year's Project Implementation Report (AS3), on GEF's
 * scales, entered by staff who may change the project's tracking data. One
 * set per PIR year, for years that have ended. Ratings are internal tracking
 * data: they save at once and every change is in the audit log with what it
 * was before (UJ5).
 */
final readonly class PirRatings
{
    public function __construct(
        private TrackedProject $projects,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    public function record(
        User $user,
        Project $project,
        int $year,
        PerformanceRating $objective,
        PerformanceRating $progress,
        RiskRating $risk,
        ?string $note = null,
    ): PirRating {
        $today = TrackingInput::today();

        if (! PirYear::canBeRated($year, $today)) {
            throw new TrackingRefused('Ratings are for a PIR year that has ended: '.PirYear::FIRST.' to '.PirYear::latestEnded($today).'. Nothing was changed.');
        }

        $note = TrackingInput::note($note, false, 'note');

        return DB::transaction(function () use ($user, $project, $year, $objective, $progress, $risk, $note): PirRating {
            $project = $this->projects->lockFor($user, $project->id);

            if ($project->pirRatings()->where('pir_year', $year)->exists()) {
                throw new TrackingRefused('GEF '.$project->gef_project_id.' has ratings for '.PirYear::label($year).' already. Change those instead. Nothing was changed.');
            }

            $ratings = new PirRating;
            $ratings->forceFill([
                'project_id' => $project->id,
                'pir_year' => $year,
                'objective_rating' => $objective,
                'progress_rating' => $progress,
                'risk_rating' => $risk,
                'note' => $note,
                'recorded_by' => $user->id,
                'updated_by' => $user->id,
            ])->save();

            $this->audit->record(AuditEvent::PirRatingsRecorded, $project, self::describe($ratings), $user);

            return $ratings;
        });
    }

    /**
     * Corrects a year's ratings. The year itself stays: to move ratings to
     * another year, remove them and record them again.
     *
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    public function change(
        User $user,
        PirRating $ratings,
        PerformanceRating $objective,
        PerformanceRating $progress,
        RiskRating $risk,
        ?string $note = null,
    ): PirRating {
        $note = TrackingInput::note($note, false, 'note');

        return DB::transaction(function () use ($user, $ratings, $objective, $progress, $risk, $note): PirRating {
            [$project, $ratings] = $this->lock($user, $ratings);
            $before = self::describe($ratings);
            $ratings->forceFill([
                'objective_rating' => $objective,
                'progress_rating' => $progress,
                'risk_rating' => $risk,
                'note' => $note,
            ]);
            $after = self::describe($ratings);

            if ($after !== $before) {
                $ratings->forceFill(['updated_by' => $user->id])->save();
                $this->audit->record(AuditEvent::PirRatingsChanged, $project, ['year' => $after['year'], 'before' => $before, 'after' => $after], $user);
            }

            return $ratings;
        });
    }

    /**
     * Removes ratings entered by mistake. The audit log keeps what they said.
     *
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    public function remove(User $user, PirRating $ratings): void
    {
        DB::transaction(function () use ($user, $ratings): void {
            [$project, $ratings] = $this->lock($user, $ratings);
            $before = self::describe($ratings);
            $ratings->delete();

            $this->audit->record(AuditEvent::PirRatingsRemoved, $project, $before, $user);
        });
    }

    /**
     * @return array{0: Project, 1: PirRating}
     *
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    private function lock(User $user, PirRating $ratings): array
    {
        $project = $this->projects->lockFor($user, $ratings->project_id);
        $current = PirRating::query()
            ->whereKey($ratings->getKey())
            ->where('project_id', $project->id)
            ->lockForUpdate()
            ->first();

        if ($current === null) {
            throw new TrackingRefused('Someone removed these ratings meanwhile. Nothing was changed.');
        }

        return [$project, $current];
    }

    /**
     * The ratings as the audit log shows them.
     *
     * @return array<string, string|null>
     */
    private static function describe(PirRating $ratings): array
    {
        return [
            'year' => PirYear::label($ratings->pir_year),
            'development objective' => $ratings->objective_rating->label(),
            'implementation progress' => $ratings->progress_rating->label(),
            'risk' => $ratings->risk_rating->label(),
            'note' => $ratings->note,
        ];
    }
}
