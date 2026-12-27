<?php

namespace App\Modules\ProjectPortfolio\Support;

use App\Modules\ProjectPortfolio\Enums\GefProjectType;
use App\Modules\ProjectPortfolio\Enums\KenyaCount;
use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Models\Project;

/**
 * What of a project's money is Kenya's, so a total counts Kenya's money once
 * (D21: J2, G3 and G4). The home page, the dashboard, STAR's starting values
 * and the Projects list all use this one rule:
 *
 * - A programme (PFD) never counts: its projects carry the money.
 * - Where GEF's IATI files give Kenya's share, the only source of it, that
 *   share counts; 100% is the whole amount.
 * - Otherwise a national project counts in full. So does a project whose
 *   scope GEF doesn't give, such as one entered by hand (ProjectScope::of).
 * - A regional or global project without Kenya's share is listed apart
 *   with its whole grant, and left out of the totals.
 */
final readonly class KenyasPart
{
    private function __construct(
        public KenyaCount $count,
        /** Kenya's share ("7.6923"), when it counts ByShare. */
        public ?string $sharePercent,
    ) {}

    /** @param  string|null  $kenyaSharePercent  as GEF's IATI files give it ("7.6923", "100.0000") */
    public static function of(?ProjectScope $scope, ?GefProjectType $type, ?string $kenyaSharePercent): self
    {
        return match (true) {
            $type === GefProjectType::Programme => new self(KenyaCount::Programme, null),
            $kenyaSharePercent !== null && bccomp($kenyaSharePercent, '100', 4) === 0 => new self(KenyaCount::InFull, null),
            $kenyaSharePercent !== null => new self(KenyaCount::ByShare, $kenyaSharePercent),
            ProjectScope::of($scope, null) === ProjectScope::National => new self(KenyaCount::InFull, null),
            default => new self(KenyaCount::Apart, null),
        };
    }

    public static function forProject(Project $project): self
    {
        $share = $project->gef_kenya_share_percent;

        return self::of($project->gef_scope, $project->gef_project_type, $share === null ? null : (string) $share);
    }

    /**
     * Kenya's part of one of the project's amounts, in cents, rounded to the
     * cent; null when the project has no such amount, or its money doesn't
     * count (KenyaCount::counts()).
     */
    public function part(?int $cents): ?int
    {
        return match (true) {
            $cents === null => null,
            $this->count === KenyaCount::InFull => $cents,
            $this->count === KenyaCount::ByShare && $this->sharePercent !== null => Usd::percentOf($cents, $this->sharePercent),
            default => null,
        };
    }

    /**
     * The same rule in SQL: each row of the projects table's KenyaCount
     * value, for filtering a list. A test checks it agrees with of().
     */
    public static function sql(): string
    {
        return sprintf(
            "case when projects.gef_project_type = '%s' then '%s'"
            .' when projects.gef_kenya_share_percent = 100 then \'%s\''
            .' when projects.gef_kenya_share_percent is not null then \'%s\''
            ." when projects.gef_scope in ('%s', '%s') then '%s'"
            ." else '%s' end",
            GefProjectType::Programme->value,
            KenyaCount::Programme->value,
            KenyaCount::InFull->value,
            KenyaCount::ByShare->value,
            ProjectScope::Regional->value,
            ProjectScope::Global->value,
            KenyaCount::Apart->value,
            KenyaCount::InFull->value,
        );
    }
}
