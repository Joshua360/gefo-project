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
 * An indicator's actual on a date, as the agency reports it (M07-005,
 * M07-011), with a note on where it comes from. One figure per indicator and
 * date. Internal tracking data saves at once and every change is in the
 * audit log with what it was before (UJ5).
 */
final readonly class IndicatorFigures
{
    private const string INDICATOR_GONE = 'Someone removed this indicator meanwhile. Nothing was changed.';

    private const string FIGURE_GONE = 'Someone removed this figure meanwhile. Nothing was changed.';

    public function __construct(
        private TrackedProject $projects,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    public function record(User $user, Indicator $indicator, mixed $asOf, ?string $value, ?string $note = null): IndicatorFigure
    {
        [$asOf, $value, $note] = self::values($asOf, $value, $note);

        return DB::transaction(function () use ($user, $indicator, $asOf, $value, $note): IndicatorFigure {
            [$project, $indicator] = $this->projects->lockRow($user, $indicator, self::INDICATOR_GONE);
            $this->refuseTakenDate($indicator, $asOf);

            $figure = new IndicatorFigure;
            $figure->forceFill([
                'project_id' => $project->id,
                'indicator_id' => $indicator->id,
                'as_of' => $asOf,
                'value' => $value,
                'note' => $note,
                'recorded_by' => $user->id,
                'updated_by' => $user->id,
            ])->save();

            $this->audit->record(AuditEvent::IndicatorFigureRecorded, $project, self::describe($figure, $indicator), $user);

            return $figure;
        });
    }

    /**
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    public function change(User $user, IndicatorFigure $figure, mixed $asOf, ?string $value, ?string $note = null): IndicatorFigure
    {
        [$asOf, $value, $note] = self::values($asOf, $value, $note);

        return DB::transaction(function () use ($user, $figure, $asOf, $value, $note): IndicatorFigure {
            [$project, $figure, $indicator] = $this->lock($user, $figure);

            if ($asOf !== $figure->as_of) {
                $this->refuseTakenDate($indicator, $asOf);
            }

            $before = self::describe($figure, $indicator);
            $figure->forceFill(['as_of' => $asOf, 'value' => $value, 'note' => $note]);
            $after = self::describe($figure, $indicator);

            if ($after !== $before) {
                $figure->forceFill(['updated_by' => $user->id])->save();
                $this->audit->record(AuditEvent::IndicatorFigureChanged, $project, ['before' => $before, 'after' => $after], $user);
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
    public function remove(User $user, IndicatorFigure $figure): void
    {
        DB::transaction(function () use ($user, $figure): void {
            [$project, $figure, $indicator] = $this->lock($user, $figure);
            $before = self::describe($figure, $indicator);
            $figure->delete();

            $this->audit->record(AuditEvent::IndicatorFigureRemoved, $project, $before, $user);
        });
    }

    /**
     * @return array{0: string, 1: string, 2: string|null}
     *
     * @throws TrackingRefused
     */
    private static function values(mixed $asOf, ?string $value, ?string $note): array
    {
        return [
            TrackingInput::pastDate($asOf, 'date'),
            (string) TrackingInput::quantity($value, 'figure', true),
            TrackingInput::note($note, false, 'note'),
        ];
    }

    /**
     * @return array{0: Project, 1: IndicatorFigure, 2: Indicator}
     *
     * @throws AuthorizationException
     * @throws TrackingRefused
     */
    private function lock(User $user, IndicatorFigure $figure): array
    {
        [$project, $figure] = $this->projects->lockRow($user, $figure, self::FIGURE_GONE);
        // The figure's project is its indicator's (a foreign key says so), so the indicator is there.
        $indicator = $figure->indicator()->sole();

        return [$project, $figure, $indicator];
    }

    /** @throws TrackingRefused */
    private function refuseTakenDate(Indicator $indicator, string $asOf): void
    {
        if ($indicator->figures()->where('as_of', $asOf)->exists()) {
            throw new TrackingRefused('“'.$indicator->name.'” has a figure for '.TrackingInput::show($asOf).' already. Change that one instead. Nothing was changed.');
        }
    }

    /**
     * The figure as the audit log shows it.
     *
     * @return array<string, string|null>
     */
    private static function describe(IndicatorFigure $figure, Indicator $indicator): array
    {
        return [
            'indicator' => $indicator->name,
            'as of' => $figure->as_of,
            'figure' => Quantity::withUnit($figure->value, $indicator->unit),
            'note' => $figure->note,
        ];
    }
}
