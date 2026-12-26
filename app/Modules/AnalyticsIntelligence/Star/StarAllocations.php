<?php

namespace App\Modules\AnalyticsIntelligence\Star;

use App\Models\User;
use App\Modules\AnalyticsIntelligence\Models\StarAllocation;
use App\Modules\IdentityAdministration\Access\StaffAccess;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Support\Usd;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DatabaseManager;

/**
 * Kenya's STAR allocation for each cycle from GEF-5 (step 10e), by focal
 * area, as the OFP enters it from GEF's letter on the cycle's allocations.
 * An area left empty isn't entered yet. Internal data: a change saves at
 * once, and the audit log keeps what it was before (UJ5).
 */
final readonly class StarAllocations
{
    public function __construct(
        private StaffAccess $access,
        private AuditTrail $audit,
        private DatabaseManager $db,
    ) {}

    /**
     * @param  array<string, mixed>  $amounts  by StarArea value: "8000000", or empty when not known
     *
     * @throws AuthorizationException
     * @throws StarRefused
     */
    public function set(User $user, Cycle $cycle, array $amounts, ?string $note): StarAllocation
    {
        if (! $this->access->canManageStar($user)) {
            throw new AuthorizationException;
        }

        $values = [];

        foreach (StarArea::cases() as $area) {
            $values[$area->column()] = StarInput::allocation($amounts[$area->value] ?? null, $area);
        }

        $note = StarInput::note($note);

        return $this->db->connection()->transaction(function () use ($user, $cycle, $values, $note): StarAllocation {
            // Changes to one cycle's allocation take turns.
            $cycle = Cycle::query()->whereKey($cycle->getKey())->lockForUpdate()->firstOrFail();

            if (! StarCycles::covers($cycle)) {
                throw new StarRefused("STAR began with GEF-5, so {$cycle->name} has no STAR allocation. Nothing was changed.");
            }

            $allocation = $cycle->starAllocation()->first() ?? (new StarAllocation)->forceFill(['cycle_id' => $cycle->id]);
            $allocation->setRelation('cycle', $cycle);
            $before = $allocation->exists ? self::describe($allocation) : null;
            $allocation->forceFill([...$values, 'note' => $note]);
            $after = self::describe($allocation);

            if ($after !== $before) {
                $allocation->forceFill(['updated_by' => $user->id])->save();
                $this->audit->record(AuditEvent::StarAllocationSet, $allocation, $before === null ? $after : ['before' => $before, 'after' => $after], $user);
            }

            return $allocation;
        });
    }

    /**
     * The allocation as the audit log shows it.
     *
     * @return array<string, string|null>
     */
    private static function describe(StarAllocation $allocation): array
    {
        $described = [];

        foreach (StarArea::cases() as $area) {
            $cents = $allocation->cents($area);
            $described[$area->label()] = $cents === null ? 'not entered' : Usd::format($cents);
        }

        return [...$described, 'note' => $allocation->note];
    }
}
