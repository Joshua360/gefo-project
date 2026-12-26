<?php

namespace App\Modules\AnalyticsIntelligence\RiskFlags;

use App\Models\User;
use App\Modules\MonitoringEvaluation\Tracking\TrackingInput;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\Models\Project;

/**
 * The projects under implementation that a rule can't check, and what each
 * lacks (S8), worked out from the data as it is now. They are listed, so no
 * project drops out of the flags silently.
 */
final readonly class UncheckedProjects
{
    public function __construct(
        private RiskRules $rules,
        private RiskSubjects $subjects,
    ) {}

    /**
     * Of the projects the user may reach.
     *
     * @return list<array{project: RiskSubject, missing: string}> by project id
     */
    public function reachableBy(User $user): array
    {
        $projects = Project::query()->visibleTo($user)->where('gef_stage', ProjectStage::UnderImplementation->value);
        $today = TrackingInput::today();
        $unchecked = [];

        foreach ($this->subjects->of($projects) as $subject) {
            $missing = RiskRules::missing($this->rules->check($subject, $today));

            if ($missing !== null) {
                $unchecked[] = ['project' => $subject, 'missing' => $missing];
            }
        }

        return $unchecked;
    }

    /** What stops the rules checking one project: "no milestones; no PIR ratings"; null when nothing does. */
    public function missingFor(Project $project): ?string
    {
        $subject = $this->subjects->of(Project::query()->whereKey($project->getKey()))[0] ?? null;

        return $subject === null ? null : RiskRules::missing($this->rules->check($subject, TrackingInput::today()));
    }
}
