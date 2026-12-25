<?php

namespace App\Modules\ProjectPortfolio\Publishing;

use App\Models\User;
use App\Modules\IdentityAdministration\Audit\AuditEvent;
use App\Modules\IdentityAdministration\Audit\AuditTrail;
use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\Models\Project;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Facades\DB;

/**
 * Puts a project on the public site, or takes it off (step 6c). Only users
 * with projects.publish who reach the project may (ProjectPolicy), and every
 * time with a reason, which goes to the audit log. Since step 9a nothing on
 * screen calls publish() directly: an approver approves the project in
 * Approvals, and ProjectPublicationApproval calls it.
 *
 * A project with items waiting in the review queue isn't published: the
 * public would see values, a cycle or agencies nobody has checked yet.
 * Taking a project off keeps everything else, corrections included; it is a
 * draft again until someone publishes it.
 *
 * Each runs in one transaction with the project locked, so a sync can't add a
 * review item between the check and the change.
 */
final readonly class ProjectPublishing
{
    public const int MAX_REASON_LENGTH = 1000;

    public function __construct(
        private Gate $gate,
        private AuditTrail $audit,
    ) {}

    /**
     * @throws AuthorizationException when the user may not publish the project
     * @throws PublishingRefused when it is published already, has items waiting in the review queue, or the reason is missing
     */
    public function publish(User $user, Project $project, string $reason): Project
    {
        $reason = self::reason($reason);

        return DB::transaction(function () use ($user, $project, $reason): Project {
            $project = $this->lock($project);
            $this->gate->forUser($user)->authorize('publish', $project);

            if ($project->visibility === ProjectVisibility::Published) {
                throw new PublishingRefused("GEF {$project->gef_project_id} is on the public site already. Nothing was changed.");
            }

            $waiting = $project->openReviewItems()->count();

            if ($waiting > 0) {
                throw new PublishingRefused("GEF {$project->gef_project_id} has {$waiting} ".($waiting === 1 ? 'item' : 'items')
                    .' waiting in the review queue. Decide '.($waiting === 1 ? 'it' : 'them').' first. Nothing was changed.');
            }

            $project->forceFill([
                'visibility' => ProjectVisibility::Published,
                'published_at' => now(),
            ])->save();

            $this->audit->record(AuditEvent::ProjectPublished, $project, ['reason' => $reason], $user);

            return $project;
        });
    }

    /**
     * @throws AuthorizationException when the user may not take the project off the public site
     * @throws PublishingRefused when it isn't published, or the reason is missing
     */
    public function unpublish(User $user, Project $project, string $reason): Project
    {
        $reason = self::reason($reason);

        return DB::transaction(function () use ($user, $project, $reason): Project {
            $project = $this->lock($project);
            $this->gate->forUser($user)->authorize('unpublish', $project);

            if ($project->visibility !== ProjectVisibility::Published) {
                throw new PublishingRefused("GEF {$project->gef_project_id} isn’t on the public site. Nothing was changed.");
            }

            $project->forceFill([
                'visibility' => ProjectVisibility::Draft,
                'published_at' => null,
            ])->save();

            $this->audit->record(AuditEvent::ProjectUnpublished, $project, ['reason' => $reason], $user);

            return $project;
        });
    }

    /**
     * A reason is required every time, and kept in full.
     *
     * @throws PublishingRefused when it is empty or too long
     */
    private static function reason(string $reason): string
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw new PublishingRefused('Give a reason. Nothing was changed.');
        }

        if (mb_strlen($reason) > self::MAX_REASON_LENGTH) {
            throw new PublishingRefused('The reason is longer than '.self::MAX_REASON_LENGTH.' characters. Nothing was changed.');
        }

        return $reason;
    }

    private function lock(Project $project): Project
    {
        return Project::query()->whereKey($project->getKey())->lockForUpdate()->firstOrFail();
    }
}
