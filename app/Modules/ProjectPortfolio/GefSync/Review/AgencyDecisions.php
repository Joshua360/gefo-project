<?php

namespace App\Modules\ProjectPortfolio\GefSync\Review;

use App\Models\User;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\GefSync\Enums\ReviewResolution;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\DecisionRefused;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFields;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\PublicDataChanges;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;

/**
 * DC2: an implementing agency GEF names that the portal doesn't know. Staff
 * link it to an agency the portal has, which records GEF's IATI reference on
 * that agency, or add it as a new agency. Either way later syncs recognise
 * it, the agency joins the project, and the same agency waiting on other
 * projects is answered too.
 */
final readonly class AgencyDecisions
{
    /** Agency codes look like the ones the portal has: UNDP, WWF-US, CI. */
    public const string CODE_PATTERN = '/^[A-Z0-9][A-Z0-9-]{0,31}$/';

    public function __construct(
        private ReviewItems $items,
        private PublicDataChanges $publicData,
    ) {}

    /**
     * @throws AuthorizationException|DecisionRefused
     */
    public function link(User $user, SyncChange $item, Agency $agency, string $reason): SyncChange
    {
        return $this->items->decide($user, $item, SyncChangeKind::UnknownAgency, ReviewResolution::AgencyLinked, $reason,
            function (Project $project, SyncChange $item, string $reason) use ($user, $agency): array {
                [$ref, $name] = $this->reference($item);

                if ($ref === null) {
                    throw new DecisionRefused("GEF gives “{$name}” no IATI reference, so the portal couldn’t recognise it next time. Add it as an agency with GEF’s name instead. Nothing was changed.");
                }

                $agency = Agency::query()->whereKey($agency->getKey())->lockForUpdate()->firstOrFail();
                $holder = Agency::query()->where('iati_org_ref', $ref)->first();

                if ($holder !== null && ! $holder->is($agency)) {
                    throw new DecisionRefused("{$holder->code} already has GEF’s reference {$ref}. Link it to {$holder->code} instead. Nothing was changed.");
                }

                if ($agency->iati_org_ref !== null && $agency->iati_org_ref !== $ref) {
                    throw new DecisionRefused("{$agency->code} already has the IATI reference {$agency->iati_org_ref}, so it can’t take GEF’s {$ref} as well. Nothing was changed.");
                }

                $agency->forceFill(['iati_org_ref' => $ref])->save();

                return [
                    'agency' => "{$agency->code} ({$agency->name})",
                    'IATI_reference' => $ref,
                    ...$this->join($user, $project, $item, $agency, ReviewResolution::AgencyLinked, $reason),
                ];
            },
        );
    }

    /**
     * @throws AuthorizationException|DecisionRefused
     */
    public function add(User $user, SyncChange $item, string $code, string $name, string $reason): SyncChange
    {
        $code = mb_strtoupper(trim($code));
        $name = trim($name);

        if (preg_match(self::CODE_PATTERN, $code) !== 1) {
            throw new DecisionRefused('An agency code is 1 to 32 capital letters, digits and hyphens, such as UNDP or WWF-US. Nothing was changed.');
        }

        if ($name === '' || mb_strlen($name) > 255) {
            throw new DecisionRefused('Give the agency’s name, in at most 255 characters. Nothing was changed.');
        }

        return $this->items->decide($user, $item, SyncChangeKind::UnknownAgency, ReviewResolution::AgencyAdded, $reason,
            function (Project $project, SyncChange $item, string $reason) use ($user, $code, $name): array {
                [$ref, $gefName] = $this->reference($item);

                if ($ref === null && mb_strtolower($name) !== mb_strtolower((string) $gefName)) {
                    throw new DecisionRefused("GEF gives this agency no IATI reference, so the portal recognises it by name: keep GEF’s name, “{$gefName}”. Nothing was changed.");
                }

                if (Agency::query()->where('code', $code)->exists()) {
                    throw new DecisionRefused("The portal already has an agency with the code {$code}. Link to it, or choose another code. Nothing was changed.");
                }

                $holder = $ref === null ? null : Agency::query()->where('iati_org_ref', $ref)->first();

                if ($holder !== null) {
                    throw new DecisionRefused("{$holder->code} already has GEF’s reference {$ref}. Link it to {$holder->code} instead. Nothing was changed.");
                }

                $agency = new Agency;
                $agency->forceFill(['code' => $code, 'name' => $name, 'iati_org_ref' => $ref, 'is_gef_agency' => true])->save();

                return [
                    'agency' => "{$agency->code} ({$agency->name})",
                    'IATI_reference' => $ref ?? 'none',
                    ...$this->join($user, $project, $item, $agency, ReviewResolution::AgencyAdded, $reason),
                ];
            },
        );
    }

    /**
     * GEF's reference and name for the agency, from the item.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function reference(SyncChange $item): array
    {
        $value = is_array($item->new_value) ? $item->new_value : [];
        $ref = $value['ref'] ?? null;
        $name = $value['name'] ?? null;

        return [is_string($ref) ? $ref : null, is_string($name) ? $name : null];
    }

    /**
     * Adds the agency to the item's project, and answers the same agency
     * waiting on other projects with the same decision.
     *
     * @return array{other_projects: string}
     */
    private function join(User $user, Project $project, SyncChange $item, Agency $agency, ReviewResolution $resolution, string $reason): array
    {
        $this->attach($project, $agency);

        [$ref, $name] = $this->reference($item);
        $others = SyncChange::query()
            ->open()
            ->where('kind', SyncChangeKind::UnknownAgency->value)
            ->whereKeyNot($item->getKey())
            ->where(static function (Builder $same) use ($ref, $name): void {
                $ref === null
                    ? $same->whereNull('new_value->ref')->where('new_value->name', $name)
                    : $same->where('new_value->ref', $ref);
            })
            ->get();

        if ($others->isEmpty()) {
            return ['other_projects' => 'none'];
        }

        // Locked like the item's own project, so a sync can't change them meanwhile.
        $projects = Project::query()
            ->with('overrides')
            ->whereKey($others->pluck('project_id')->unique()->all())
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($others as $other) {
            /** @var Project $otherProject */
            $otherProject = $projects->get($other->project_id);
            $this->attach($otherProject, $agency);
            $this->items->closeAlongside($user, $otherProject, $other, $resolution, $reason, [
                'agency' => "{$agency->code} ({$agency->name})",
                'answered_with' => "item #{$item->id}",
            ]);
        }

        return ['other_projects' => $projects->map(static fn (Project $other): string => "GEF {$other->gef_project_id}")->implode(', ')];
    }

    /**
     * A project the sync keeps in step gets the agency now. One entered by
     * hand, or whose agencies staff corrected, gets it through the review
     * queue after the next sync.
     */
    private function attach(Project $project, Agency $agency): void
    {
        if ($project->source !== ProjectSource::Iati || $project->overrides->contains('field', SyncedFields::IMPLEMENTING_AGENCIES)) {
            return;
        }

        if ($project->implementingAgencies()->syncWithoutDetaching([$agency->getKey()])['attached'] !== []) {
            $this->publicData->project($project);
        }

        $project->unsetRelation('implementingAgencies');
    }
}
