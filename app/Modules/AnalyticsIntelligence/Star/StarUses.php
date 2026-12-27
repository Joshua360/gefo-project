<?php

namespace App\Modules\AnalyticsIntelligence\Star;

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Models\StarUse;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\ProjectPortfolio\Enums\FocalArea;
use App\Modules\ProjectPortfolio\Enums\KenyaCount;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Support\KenyasPart;
use App\Modules\ProjectPortfolio\Support\Usd;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\DatabaseManager;

/**
 * Each project's STAR use (step 10e, S12), by focal area, agency fees and
 * project preparation grants included, as staff enter it from the
 * project's GEF documents: GEF's files don't say which fund a grant came
 * from or how it splits across focal areas. Zero everywhere means the
 * project uses no STAR. Internal data: a change saves at once, and the
 * audit log keeps what it was before (UJ5).
 */
final readonly class StarUses
{
    public function __construct(
        private AuditTrail $audit,
        private Gate $gate,
        private DatabaseManager $db,
    ) {}

    /**
     * @param  array<string, mixed>  $amounts  by StarArea value: "4000000", "0"
     *
     * @throws AuthorizationException
     * @throws StarRefused
     */
    public function set(User $user, Project $project, array $amounts, ?string $note): StarUse
    {
        $values = [];

        foreach (StarArea::cases() as $area) {
            $values[$area->column()] = StarInput::use($amounts[$area->value] ?? null, $area);
        }

        $note = StarInput::note($note);

        return $this->db->connection()->transaction(function () use ($user, $project, $values, $note): StarUse {
            // Changes to one project's STAR use take turns.
            $project = Project::query()->whereKey($project->getKey())->lockForUpdate()->firstOrFail();
            $this->gate->forUser($user)->authorize('setStarUse', $project);
            $why = StarCycles::whyNone($project);

            if ($why !== null) {
                throw new StarRefused("{$why} Nothing was changed.");
            }

            $use = $project->starUse()->first() ?? (new StarUse)->forceFill(['project_id' => $project->id, 'recorded_by' => $user->id]);
            $before = $use->exists ? self::describe($use) : null;
            $use->forceFill([...$values, 'note' => $note]);
            $after = self::describe($use);

            if ($after !== $before) {
                $use->forceFill(['updated_by' => $user->id])->save();
                $this->audit->record(AuditEvent::StarUseSet, $project, $before === null ? $after : ['before' => $before, 'after' => $after], $user);
            }

            return $use;
        });
    }

    /**
     * What the form starts with (S12): the STAR use entered; else, for a
     * national project in one STAR focal area, its GEF grant there and 0
     * elsewhere, to confirm; else nothing. A project is national here when
     * its whole grant is Kenya's (KenyasPart), as for the dashboard.
     *
     * @return array<string, string|null> by StarArea value, as "4000000.00"
     */
    public static function startingValues(Project $project): array
    {
        $use = $project->starUse;
        $values = [];

        foreach (StarArea::cases() as $area) {
            $values[$area->value] = $use === null ? null : Usd::amount($use->cents($area));
        }

        if ($use !== null) {
            return $values;
        }

        $only = self::onlyStarArea($project);

        if ($only === null || $project->gef_grant_usd === null || KenyasPart::forProject($project)->count !== KenyaCount::InFull) {
            return $values;
        }

        foreach (StarArea::cases() as $area) {
            $values[$area->value] = $area === $only ? Usd::amount(Usd::cents((string) $project->gef_grant_usd)) : '0.00';
        }

        return $values;
    }

    /** The project's one focal area, when it has exactly one and STAR allocates it. */
    private static function onlyStarArea(Project $project): ?StarArea
    {
        $areas = $project->gef_focal_areas ?? [];

        if (count($areas) !== 1) {
            return null;
        }

        $area = FocalArea::tryFrom((string) reset($areas));

        return $area === null ? null : StarArea::fromFocalArea($area);
    }

    /**
     * The STAR use as the audit log shows it.
     *
     * @return array<string, string|null>
     */
    private static function describe(StarUse $use): array
    {
        $described = [];

        foreach (StarArea::cases() as $area) {
            $described["STAR use, {$area->label()}"] = Usd::format($use->cents($area));
        }

        return [...$described, 'note' => $use->note];
    }
}
