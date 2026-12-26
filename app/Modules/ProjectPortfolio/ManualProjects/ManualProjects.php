<?php

namespace App\Modules\ProjectPortfolio\ManualProjects;

use App\Models\User;
use App\Modules\BusinessProcesses\Approvals\ApprovalRefused;
use App\Modules\BusinessProcesses\Approvals\Approvals;
use App\Modules\BusinessProcesses\Models\ApprovalItem;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\ProjectPortfolio\Corrections\CorrectableFields;
use App\Modules\ProjectPortfolio\Corrections\InvalidValue;
use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\FocalAreas\FocalAreaList;
use App\Modules\ProjectPortfolio\FocalAreas\FocalAreasApproval;
use App\Modules\ProjectPortfolio\FocalAreas\InvalidFocalAreas;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFields;
use App\Modules\ProjectPortfolio\GefSync\Sync\SyncedFieldWriter;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\Publishing\ProjectPublicationApproval;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * DC4: a project GEF's public feed doesn't list yet, entered by hand. It is
 * saved as a draft and sent for approval at once; the public sees it only
 * once an approver approves it, with "Not in GEF's public feed". When the
 * feed lists the same GEF ID, the sync offers a merge in the review queue
 * (ManualProjectMerge).
 */
final readonly class ManualProjects
{
    /** GEF's project IDs are whole numbers, such as 10589. */
    private const string GEF_ID = '/^[1-9][0-9]{0,9}$/';

    public function __construct(
        private Gate $gate,
        private SyncedFieldWriter $writer,
        private Approvals $approvals,
        private AuditTrail $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $input  the GEF ID ("gef_project_id"), the cycle's code ("cycle"), the focal areas ("focal_areas") and CorrectableFields' fields
     *
     * @throws AuthorizationException when the user may not add projects
     * @throws ApprovalRefused when a value isn't valid, the GEF ID is taken, or the note is too long
     */
    public function add(User $user, array $input, ?string $note = null): ApprovalItem
    {
        $this->gate->forUser($user)->authorize('addByHand', Project::class);

        $gefId = is_string($input['gef_project_id'] ?? null) ? trim($input['gef_project_id']) : '';
        $values = $this->values($gefId, $input);
        $cycle = $this->cycle($input['cycle'] ?? null);
        $areas = $this->focalAreas($input[FocalAreasApproval::FIELD] ?? null);

        try {
            return DB::transaction(function () use ($user, $gefId, $values, $cycle, $areas, $note): ApprovalItem {
                if (Project::query()->where('gef_project_id', $gefId)->exists()) {
                    throw new ApprovalRefused("GEF {$gefId} is in the portal already. Nothing was changed.");
                }

                $project = new Project;
                $project->forceFill([
                    'gef_project_id' => $gefId,
                    'source' => ProjectSource::Manual,
                    'visibility' => ProjectVisibility::Draft,
                    'cycle_id' => $cycle->id,
                    'cycle_is_derived' => false,
                    'gef_focal_areas' => $areas->values(),
                ]);

                foreach ($values as $field => $value) {
                    if ($field !== SyncedFields::IMPLEMENTING_AGENCIES) {
                        $this->writer->write($project, $field, $value);
                    }
                }

                $project->save();
                $this->writer->write($project, SyncedFields::IMPLEMENTING_AGENCIES, $values[SyncedFields::IMPLEMENTING_AGENCIES]);

                $this->audit->record(AuditEvent::ProjectAddedByHand, $project, ['GEF_ID' => $gefId, 'title' => $project->gef_title, 'cycle' => $cycle->code, 'focal_areas' => $areas->text()], $user);

                return $this->approvals->submit($user, ProjectPublicationApproval::KEY, $project, $note);
            });
        } catch (UniqueConstraintViolationException) {
            throw new ApprovalRefused("GEF {$gefId} was added a moment ago by someone else. Nothing was changed.");
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ApprovalRefused
     */
    private function values(string $gefId, array $input): array
    {
        if (preg_match(self::GEF_ID, $gefId) !== 1) {
            throw new ApprovalRefused('Give the GEF ID as a number, such as 10589: GEF’s website shows it on the project’s page. Nothing was changed.');
        }

        $values = [];

        try {
            foreach (CorrectableFields::all() as $field) {
                $values[$field] = CorrectableFields::normalise($field, $input[$field] ?? null);
            }

            CorrectableFields::checkDates($values['gef_start_date'], $values['gef_end_date']);
        } catch (InvalidValue $invalid) {
            throw new ApprovalRefused($invalid->getMessage().' Nothing was changed.', previous: $invalid);
        }

        return $values;
    }

    /** @throws ApprovalRefused */
    private function focalAreas(mixed $names): FocalAreaList
    {
        try {
            return FocalAreaList::from($names);
        } catch (InvalidFocalAreas $invalid) {
            throw new ApprovalRefused($invalid->getMessage().' Nothing was changed.', previous: $invalid);
        }
    }

    /** @throws ApprovalRefused */
    private function cycle(mixed $code): Cycle
    {
        $cycle = is_string($code) ? Cycle::query()->where('code', $code)->first() : null;

        return $cycle ?? throw new ApprovalRefused('Choose the GEF cycle from the list. Nothing was changed.');
    }
}
