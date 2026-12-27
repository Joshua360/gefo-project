<?php

namespace App\Modules\ProjectPortfolio\GefSync\Review;

use App\Models\User;
use App\Modules\ProjectPortfolio\GefSync\Enums\ReviewResolution;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeKind;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\DecisionRefused;
use App\Modules\ProjectPortfolio\GefSync\Models\SyncChange;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFields;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFieldText;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFieldWriter;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\PublicDataChanges;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * DC2: a field GEF changed that waits for someone: a status or grant change,
 * a field staff corrected (a conflict), or a field of a project staff entered
 * by hand (a merge). Staff accept GEF's value or keep the portal's, with a
 * reason either way.
 */
final readonly class FieldDecisions
{
    public function __construct(
        private ReviewItems $items,
        private SyncedFieldWriter $writer,
        private PublicDataChanges $publicData,
    ) {}

    /**
     * GEF's value shows from now on, and any correction of the field goes.
     *
     * @throws AuthorizationException|DecisionRefused
     */
    public function acceptGef(User $user, SyncChange $item, string $reason): SyncChange
    {
        return $this->items->decide($user, $item, SyncChangeKind::FieldChanged, ReviewResolution::AcceptedGef, $reason,
            function (Project $project, SyncChange $item): array {
                $field = $this->field($item);
                $shown = SyncedFields::fromProject($project)[$field];

                $this->writer->write($project, $field, $item->new_value);
                $project->save();
                if ($project->overrides()->where('field', $field)->delete() > 0) {
                    $this->publicData->project($project);
                }

                $project->unsetRelation('overrides');

                return [
                    'field' => SyncedFieldText::label($field),
                    'GEF_value' => SyncedFieldText::value($field, $item->new_value),
                    'portal_showed' => SyncedFieldText::value($field, $shown),
                ];
            },
        );
    }

    /**
     * The portal keeps showing its value, as a correction with the reason
     * (DC3). GEF's value is kept with it, so later syncs ask again only when
     * GEF changes the field again. Focal areas and the cycle need no
     * correction: the project keeps GEF's database's value beside the
     * portal's already (SyncedFields::isKeptApart).
     *
     * @throws AuthorizationException|DecisionRefused
     */
    public function keepOurs(User $user, SyncChange $item, string $reason): SyncChange
    {
        return $this->items->decide($user, $item, SyncChangeKind::FieldChanged, ReviewResolution::KeptOurs, $reason,
            function (Project $project, SyncChange $item, string $reason) use ($user): array {
                $field = $this->field($item);

                if (! SyncedFields::canKeepOurs($field)) {
                    throw new DecisionRefused(SyncedFieldText::label($field).' always comes from GEF, so the portal can’t keep its own. Nothing was changed.');
                }

                $shown = SyncedFields::fromProject($project)[$field];

                if (! SyncedFields::isKeptApart($field)) {
                    $project->overrides()->updateOrCreate(['field' => $field], [
                        'value' => $shown,
                        'gef_value' => $item->new_value,
                        'reason' => $reason,
                        'user_id' => $user->getKey(),
                    ]);
                    $project->unsetRelation('overrides');
                }

                return [
                    'field' => SyncedFieldText::label($field),
                    'GEF_value' => SyncedFieldText::value($field, $item->new_value),
                    'portal_shows' => SyncedFieldText::value($field, $shown),
                ];
            },
        );
    }

    private function field(SyncChange $item): string
    {
        return is_string($item->field) && SyncedFields::isField($item->field)
            ? $item->field
            : throw new DecisionRefused("Item #{$item->id} names no field the sync knows. Nothing was changed.");
    }
}
