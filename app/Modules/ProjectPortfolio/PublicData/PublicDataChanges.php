<?php

namespace App\Modules\ProjectPortfolio\PublicData;

use App\Modules\ProjectPortfolio\Enums\ProjectVisibility;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Shared\Events\PublicDataChanged;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Sends PublicDataChanged (J3) when what the public sees for a project
 * changes. A project created or changed sends it from its model events;
 * changes Eloquent doesn't see, such as a project's agencies or a
 * correction removed in one query, call project() themselves. Drafts send
 * nothing: the public never saw them.
 */
final readonly class PublicDataChanges
{
    public function __construct(private Dispatcher $events) {}

    /** After a project row was created or changed: when it is published, or just stopped being. */
    public function projectSaved(Project $project): void
    {
        if ($project->visibility === ProjectVisibility::Published || $project->wasChanged('visibility')) {
            $this->events->dispatch(new PublicDataChanged($project->gef_project_id));
        }
    }

    /** After something the public sees with a project changed: its agencies, corrections or progress. */
    public function project(Project|int $project): void
    {
        $gefId = Project::query()
            ->whereKey($project instanceof Project ? $project->getKey() : $project)
            ->published()
            ->value('gef_project_id');

        if (is_string($gefId)) {
            $this->events->dispatch(new PublicDataChanged($gefId));
        }
    }
}
