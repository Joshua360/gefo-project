<?php

namespace App\Modules\ProjectPortfolio\GefSync\Sync;

use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\PublicDataChanges;
use InvalidArgumentException;

/**
 * Puts one of SyncedFields' values on a project: a column, the cycle, the
 * implementing agencies or GEF's locations. The sync uses it for changes it
 * applies, and the review queue for GEF's values staff accept. Columns are
 * filled for the caller to save; agencies and locations are written at once.
 */
final readonly class SyncedFieldWriter
{
    public function __construct(private PublicDataChanges $publicData) {}

    public function write(Project $project, string $field, mixed $value): void
    {
        match ($field) {
            SyncedFields::CYCLE => $this->cycle($project, $value),
            SyncedFields::IMPLEMENTING_AGENCIES => $this->agencies($project, $value),
            SyncedFields::LOCATIONS => $this->locations($project, $value),
            default => in_array($field, SyncedFields::COLUMNS, true)
                ? $project->forceFill([$field => $value])
                : throw new InvalidArgumentException("{$field} is not a field the GEF sync writes."),
        };
    }

    /** A cycle from GEF's data is derived from the approval date until a clerk confirms it. */
    private function cycle(Project $project, mixed $code): void
    {
        $cycle = is_string($code) ? Cycle::query()->where('code', $code)->first() : null;

        $project->forceFill(['cycle_id' => $cycle?->id, 'cycle_is_derived' => $cycle !== null]);
        $project->setRelation('cycle', $cycle);
    }

    /** The agencies by code; executing partners are left alone. */
    private function agencies(Project $project, mixed $codes): void
    {
        $codes = array_values(array_filter(is_array($codes) ? $codes : [], is_string(...)));

        $changes = $project->implementingAgencies()->sync(Agency::query()->whereIn('code', $codes)->pluck('id')->all());

        if ($changes['attached'] !== [] || $changes['detached'] !== []) {
            $this->publicData->project($project);
        }

        $project->unsetRelation('implementingAgencies');
    }

    /** GEF's locations replace GEF's earlier ones; places staff entered stay. */
    private function locations(Project $project, mixed $locations): void
    {
        $rows = [];

        foreach (is_array($locations) ? $locations : [] as $location) {
            if (! is_array($location) || ! is_string($location[0] ?? null)) {
                throw new InvalidArgumentException('A location from GEF has no name.');
            }

            $rows[] = [
                'source' => ProjectSource::Iati,
                'name' => $location[0],
                'latitude' => $location[1] ?? null,
                'longitude' => $location[2] ?? null,
            ];
        }

        $project->locations()->where('source', ProjectSource::Iati->value)->delete();
        $project->locations()->createMany($rows);
        $project->unsetRelation('locations');
    }
}
