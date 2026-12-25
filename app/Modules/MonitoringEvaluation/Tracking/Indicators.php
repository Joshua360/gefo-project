<?php

namespace App\Modules\MonitoringEvaluation\Tracking;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\MonitoringEvaluation\Models\Indicator;
use App\Modules\MonitoringEvaluation\Models\IndicatorFigure;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Support\Quantity;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * What a project measures (M07-005): staff who may change the project's
 * tracking data add an indicator with its unit, and its baseline and target
 * where known, and correct or remove it. A GEF result is tracked by adding
 * it here with GEF's values; the sync never changes these. Internal tracking
 * data saves at once and every change is in the audit log with what it was
 * before (UJ5).
 */
final readonly class Indicators
{
    public function __construct(
        private TrackedProject $projects,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    public function add(User $user, Project $project, ?string $name, ?string $unit, ?string $baseline = null, ?string $target = null, mixed $targetDate = null): Indicator
    {
        $values = self::values($name, $unit, $baseline, $target, $targetDate);

        return DB::transaction(function () use ($user, $project, $values): Indicator {
            $project = $this->projects->lockFor($user, $project->id);
            $this->refuseTakenName($project, $values['name']);

            $indicator = new Indicator;
            $indicator->forceFill([
                ...$values,
                'project_id' => $project->id,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ])->save();

            $this->audit->record(AuditEvent::IndicatorAdded, $project, self::describe($indicator), $user);

            return $indicator;
        });
    }

    /**
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    public function edit(User $user, Indicator $indicator, ?string $name, ?string $unit, ?string $baseline = null, ?string $target = null, mixed $targetDate = null): Indicator
    {
        $values = self::values($name, $unit, $baseline, $target, $targetDate);

        return DB::transaction(function () use ($user, $indicator, $values): Indicator {
            [$project, $indicator] = $this->projects->lockRow($user, $indicator, 'Someone removed this indicator meanwhile. Nothing was changed.');
            $this->refuseTakenName($project, $values['name'], $indicator->id);

            $before = self::describe($indicator);
            $indicator->forceFill($values);
            $after = self::describe($indicator);

            if ($after !== $before) {
                $indicator->forceFill(['updated_by' => $user->id])->save();
                $this->audit->record(AuditEvent::IndicatorChanged, $project, ['before' => $before, 'after' => $after], $user);
            }

            return $indicator;
        });
    }

    /**
     * Removes an indicator added by mistake, with its figures. The audit log
     * keeps what they all said.
     *
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    public function remove(User $user, Indicator $indicator): void
    {
        DB::transaction(function () use ($user, $indicator): void {
            [$project, $indicator] = $this->projects->lockRow($user, $indicator, 'Someone removed this indicator meanwhile. Nothing was changed.');
            $figures = $indicator->figures()->orderBy('as_of')->lockForUpdate()->get();
            $details = [
                ...self::describe($indicator),
                'figures' => $figures->isEmpty() ? null : $figures
                    ->map(static fn (IndicatorFigure $figure): string => Quantity::show($figure->value).' on '.$figure->as_of)
                    ->implode('; '),
            ];

            $indicator->figures()->delete();
            $indicator->delete();

            $this->audit->record(AuditEvent::IndicatorRemoved, $project, $details, $user);
        });
    }

    /**
     * The indicator's values, checked, as the table stores them.
     *
     * @return array{name: string, unit: string, baseline: string|null, target: string|null, target_date: string|null}
     *
     * @throws TrackingRefused
     */
    private static function values(?string $name, ?string $unit, ?string $baseline, ?string $target, mixed $targetDate): array
    {
        $values = [
            'name' => TrackingInput::line($name, 'indicator’s name', TrackingInput::MAX_INDICATOR_NAME_LENGTH),
            'unit' => TrackingInput::line($unit, 'unit', TrackingInput::MAX_UNIT_LENGTH),
            'baseline' => TrackingInput::quantity($baseline, 'baseline', false),
            'target' => TrackingInput::quantity($target, 'target', false),
            'target_date' => TrackingInput::optionalDate($targetDate, 'target date'),
        ];

        if ($values['target'] !== null && $values['target'] === $values['baseline']) {
            throw new TrackingRefused('The target is the same as the baseline. Progress is measured from one to the other, so they must differ. Nothing was changed.');
        }

        if ($values['target_date'] !== null && $values['target'] === null) {
            throw new TrackingRefused('Give the target as well as its date. Nothing was changed.');
        }

        return $values;
    }

    /** @throws TrackingRefused */
    private function refuseTakenName(Project $project, string $name, ?int $except = null): void
    {
        $query = $project->indicators()->whereRaw('lower(name) = lower(?)', [$name]);

        if ($except !== null) {
            $query->whereKeyNot($except);
        }

        if ($query->exists()) {
            throw new TrackingRefused('GEF '.$project->gef_project_id.' has an indicator called “'.$name.'” already. Nothing was changed.');
        }
    }

    /**
     * The indicator as the audit log shows it.
     *
     * @return array<string, string|null>
     */
    private static function describe(Indicator $indicator): array
    {
        return [
            'name' => $indicator->name,
            'unit' => $indicator->unit,
            'baseline' => $indicator->baseline === null ? null : Quantity::show($indicator->baseline),
            'target' => $indicator->target === null ? null : Quantity::show($indicator->target),
            'target date' => $indicator->target_date,
        ];
    }
}
