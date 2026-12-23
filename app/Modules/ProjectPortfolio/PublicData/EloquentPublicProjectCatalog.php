<?php

namespace App\Modules\ProjectPortfolio\PublicData;

use App\Modules\ProjectPortfolio\Models\Project;
use App\Shared\Contracts\PublicProjectCatalog;
use App\Shared\DTOs\PublicProjectData;
use Illuminate\Database\Eloquent\Builder;

/** The public project list, read from the database. Drafts never leave it. */
final class EloquentPublicProjectCatalog implements PublicProjectCatalog
{
    public function __construct(private readonly PublicProjectMapper $mapper) {}

    public function listPublished(?string $search = null, ?string $cycle = null): array
    {
        $search = trim($search ?? '');

        return $this->published()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $pattern = '%'.$this->escapeLike($search).'%';
                $query->where(function (Builder $match) use ($pattern): void {
                    $match->whereLike('gef_title', $pattern)
                        ->orWhereLike('gef_project_id', $pattern);
                });
            })
            ->when($cycle !== null && $cycle !== '', function (Builder $query) use ($cycle): void {
                $query->whereRelation('cycle', 'code', $cycle);
            })
            ->orderBy('gef_title')
            ->orderBy('id')
            ->get()
            ->map(fn (Project $project): PublicProjectData => $this->mapper->toData($project))
            ->values()
            ->all();
    }

    public function findPublishedByGefId(string $gefId): ?PublicProjectData
    {
        $project = $this->published()->where('gef_project_id', $gefId)->first();

        return $project === null ? null : $this->mapper->toData($project);
    }

    /** @return Builder<Project> */
    private function published(): Builder
    {
        return Project::query()->published()->with(PublicProjectMapper::RELATIONS);
    }

    /** Make %, _ and \ in the visitor's search match themselves, not any text. */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
