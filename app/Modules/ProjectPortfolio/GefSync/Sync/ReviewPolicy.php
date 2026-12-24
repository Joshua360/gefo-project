<?php

namespace App\Modules\ProjectPortfolio\GefSync\Sync;

use App\Modules\ProjectPortfolio\Enums\ProjectSource;
use App\Modules\ProjectPortfolio\GefSync\Enums\SyncChangeStatus;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Parsing\FeedValues;
use App\Modules\ProjectPortfolio\Models\Project;

/**
 * Which changes from GEF apply automatically and which wait for a person
 * (build plan, "GEF data sync": the rules table).
 */
final readonly class ReviewPolicy
{
    public function __construct(private GefSyncSettings $settings) {}

    public function decide(Project $project, string $field, mixed $old, mixed $new): ReviewDecision
    {
        if ($project->overrides->contains('field', $field)) {
            return new ReviewDecision(SyncChangeStatus::Conflict, 'Staff corrected this field, and GEF has changed it since. Choose "accept GEF" or "keep ours".');
        }

        if ($project->source === ProjectSource::Manual) {
            return new ReviewDecision(SyncChangeStatus::Pending, 'Staff entered this project by hand and it is now in GEF\'s feed. Accept GEF\'s value or keep ours: once every field is decided, the project joins the sync.');
        }

        if ($field === 'gef_stage') {
            return new ReviewDecision(SyncChangeStatus::Pending, 'Status changes wait for review.');
        }

        if ($field === 'gef_grant_usd' && $this->grantChangeNeedsReview($old, $new)) {
            return new ReviewDecision(SyncChangeStatus::Pending, 'Grant changes wait for review.');
        }

        return new ReviewDecision(SyncChangeStatus::Applied);
    }

    private function grantChangeNeedsReview(mixed $old, mixed $new): bool
    {
        if (! is_string($old) || ! is_string($new)) {
            return true;
        }

        $before = FeedValues::cents($old, 'grant');
        $after = FeedValues::cents($new, 'grant');

        if ($before === 0) {
            return true;
        }

        return abs($after - $before) * 100 / $before > $this->settings->reviewGrantChangePercent;
    }
}
