<?php

namespace App\Modules\MonitoringEvaluation\Tracking;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\ProjectPortfolio\Models\County;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * The counties a project works in. GEF's files give places, not counties,
 * so staff who may change the project's tracking data choose them. Every
 * change is in the audit log with the counties before and after; choosing
 * the same counties again changes and logs nothing.
 */
final readonly class ProjectCounties
{
    public function __construct(
        private TrackedProject $projects,
        private AuditTrail $audit,
    ) {}

    /**
     * Makes the project's counties exactly these.
     *
     * @param  array<mixed>  $countyIds  as the form sends them
     *
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    public function choose(User $user, Project $project, array $countyIds): void
    {
        $ids = self::ids($countyIds);
        $chosen = County::query()->whereKey($ids)->orderBy('name')->pluck('name')->all();

        if (count($chosen) !== count($ids)) {
            throw new TrackingRefused('Choose the counties from the list. Nothing was changed.');
        }

        DB::transaction(function () use ($user, $project, $ids, $chosen): void {
            $project = $this->projects->lockFor($user, $project->id);
            $before = $project->counties()->orderBy('name')->pluck('name')->all();

            if ($before === $chosen) {
                return;
            }

            $project->counties()->sync($ids);

            $this->audit->record(AuditEvent::CountiesChanged, $project, [
                'before' => ['counties' => self::names($before)],
                'after' => ['counties' => self::names($chosen)],
            ], $user);
        });
    }

    /**
     * @param  array<mixed>  $countyIds
     * @return list<int>
     *
     * @throws TrackingRefused
     */
    private static function ids(array $countyIds): array
    {
        $ids = [];

        foreach ($countyIds as $id) {
            if (is_int($id) && $id > 0) {
                $ids[] = $id;
            } elseif (is_string($id) && preg_match('/^[1-9]\d{0,8}$/', $id) === 1) {
                $ids[] = (int) $id;
            } else {
                throw new TrackingRefused('Choose the counties from the list. Nothing was changed.');
            }
        }

        return array_values(array_unique($ids));
    }

    /** @param  list<string>  $names */
    private static function names(array $names): string
    {
        return $names === [] ? 'None' : implode(', ', $names);
    }
}
