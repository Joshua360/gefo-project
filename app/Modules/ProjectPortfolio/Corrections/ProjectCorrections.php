<?php

namespace App\Modules\ProjectPortfolio\Corrections;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFields;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFieldText;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFieldWriter;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\PublicDataChanges;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;

/**
 * Puts an approved correction on a project (DC3). The project shows the new
 * value at once, everywhere. For a project from GEF's feed, GEF's value is
 * kept with the correction (D15), so the sync never overwrites it: when GEF
 * changes the field again, the review queue asks. Correcting a field back to
 * GEF's value removes the correction. A project added by hand has no GEF
 * values yet, so its fields just change; they are compared with GEF's when
 * the feed has it (ManualProjectMerge).
 *
 * Called by ProjectCorrectionApproval inside Approvals' transaction, with the
 * project locked and the correction checked.
 */
final readonly class ProjectCorrections
{
    public function __construct(
        private Gate $gate,
        private SyncedFieldWriter $writer,
        private AuditTrail $audit,
        private PublicDataChanges $publicData,
    ) {}

    /**
     * @param  array<string, mixed>  $values  the new values, by field, as CorrectableFields gives them
     *
     * @throws AuthorizationException when the approver may not publish the project's data
     */
    public function apply(User $approver, Project $project, array $values, string $reason, User $sender, string $approvedIn): void
    {
        $this->gate->forUser($approver)->authorize('publish', $project);

        $shown = SyncedFields::fromProject($project);
        $gef = $project->source === ProjectSource::Manual ? null : SyncedFields::gefValues($project);

        foreach ($values as $field => $value) {
            $this->writer->write($project, $field, $value);
        }

        $project->save();

        foreach ($values as $field => $value) {
            $details = [
                'field' => SyncedFieldText::label($field),
                'was' => SyncedFieldText::value($field, $shown[$field]),
                'now' => SyncedFieldText::value($field, $value),
                'reason' => $reason,
                'proposed_by' => $sender->name,
                'approved_in' => $approvedIn,
            ];

            if ($gef !== null) {
                $this->keepGefValue($project, $field, $value, $gef[$field], $reason, $sender);
                $details['GEF_value'] = SyncedFieldText::value($field, $gef[$field]);
            }

            $this->audit->record(AuditEvent::ProjectCorrected, $project, $details, $approver);
        }

        $project->unsetRelation('overrides');
    }

    private function keepGefValue(Project $project, string $field, mixed $value, mixed $gefValue, string $reason, User $sender): void
    {
        if (SyncedFields::same($value, $gefValue)) {
            if ($project->overrides()->where('field', $field)->delete() > 0) {
                $this->publicData->project($project);
            }

            return;
        }

        $project->overrides()->updateOrCreate(['field' => $field], [
            'value' => $value,
            'gef_value' => $gefValue,
            'reason' => $reason,
            'user_id' => $sender->getKey(),
        ]);
    }
}
