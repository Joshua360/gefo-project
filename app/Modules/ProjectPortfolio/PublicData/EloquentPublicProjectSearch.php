<?php

namespace App\Modules\ProjectPortfolio\PublicData;

use App\Modules\ProjectPortfolio\Enums\AgencyRole;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Shared\Contracts\PublicProjectSearch;
use App\Shared\DTOs\PublicFilterOption;
use App\Shared\DTOs\PublicProjectData;
use App\Shared\DTOs\PublicProjectFilterOptions;
use App\Shared\DTOs\PublicProjectQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Project search over the database, with PostgreSQL full-text search.
 * Drafts never leave it.
 *
 * A search reads at most a few hundred rows, so the text is indexed in the
 * query itself. If the portfolio ever grows to thousands of projects, a
 * stored, indexed search column can replace that without changing callers.
 */
final class EloquentPublicProjectSearch implements PublicProjectSearch
{
    /**
     * Each project's searchable text. The title counts most, then the
     * implementing agencies (short and full names) and the focal areas, then
     * the description. PostgreSQL's English rules mean "wetlands" finds
     * "wetland" and "restoring" finds "restoration". The one binding is the
     * agency role.
     */
    private const string DOCUMENT = <<<'SQL'
        setweight(to_tsvector('english', projects.gef_title), 'A')
        || setweight(to_tsvector('english', coalesce((
            select string_agg(agencies.code || ' ' || agencies.name, ' ')
            from agency_project
            join agencies on agencies.id = agency_project.agency_id
            where agency_project.project_id = projects.id and agency_project.role = ?
        ), '')), 'B')
        || setweight(to_tsvector('english', coalesce((
            select string_agg(focal_area, ' ')
            from jsonb_array_elements_text(projects.gef_focal_areas) as focal_area
        ), '')), 'B')
        || setweight(to_tsvector('english', coalesce(projects.gef_description, '')), 'C')
        SQL;

    public function __construct(private readonly PublicProjectMapper $mapper) {}

    public function search(PublicProjectQuery $query): array
    {
        $projects = $this->published()->with(PublicProjectMapper::RELATIONS)->select('projects.*');

        if ($query->cycle !== null) {
            $projects->whereRelation('cycle', 'code', $query->cycle);
        }

        if ($query->focalArea !== null) {
            $projects->whereJsonContains('projects.gef_focal_areas', $query->focalArea);
        }

        if ($query->agency !== null) {
            $agency = $query->agency;
            $projects->whereHas('implementingAgencies', static function (Builder $agencies) use ($agency): void {
                $agencies->where(static function (Builder $named) use ($agency): void {
                    $named->where('agencies.code', $agency)->orWhere('agencies.name', $agency);
                });
            });
        }

        if ($query->text === null) {
            $projects->orderBy('projects.gef_title')->orderBy('projects.id');
        } else {
            $this->matchKeywords($projects, new Keywords($query->text));
        }

        return $projects->get()
            ->map(fn (Project $project): PublicProjectData => $this->mapper->toData($project))
            ->filter(static fn (PublicProjectData $project): bool => ProjectStatusFilter::matches($project, $query->status))
            ->values()
            ->all();
    }

    public function filterOptions(): PublicProjectFilterOptions
    {
        return new PublicProjectFilterOptions(
            cycles: $this->cycleOptions(),
            focalAreas: $this->focalAreaOptions(),
            agencies: $this->agencyOptions(),
            statuses: CountedOptions::from($this->search(new PublicProjectQuery), ProjectStatusFilter::choiceOf(...)),
        );
    }

    /**
     * Keeps the projects the keywords match, best match first: the GEF ID
     * itself, then title matches, then by full-text rank and title.
     *
     * @param  Builder<Project>  $projects
     */
    private function matchKeywords(Builder $projects, Keywords $keywords): void
    {
        $projects->joinLateral(
            DB::query()->selectRaw(
                self::DOCUMENT." as document, to_tsvector('english', projects.gef_title) as title_document, websearch_to_tsquery('english', ?) as keywords",
                [AgencyRole::Implementing->value, $keywords->text],
            ),
            'search',
        );

        // Part of a word in a title or GEF ID, as the search did before.
        $part = '%'.$keywords->likeEscaped().'%';

        $projects->where(static function (Builder $match) use ($part, $keywords): void {
            $match->whereRaw('search.document @@ search.keywords')
                ->orWhereLike('projects.gef_title', $part)
                ->orWhereLike('projects.gef_project_id', $part);

            if ($keywords->gefId !== null) {
                $match->orWhereRaw('lower(projects.gef_project_id) = ?', [$keywords->gefId]);
            }
        });

        if ($keywords->gefId !== null) {
            $projects->orderByRaw('lower(projects.gef_project_id) = ? desc', [$keywords->gefId]);
        }

        $projects->orderByRaw('(search.title_document @@ search.keywords or projects.gef_title ilike ?) desc', [$part])
            ->orderByRaw('ts_rank(search.document, search.keywords) desc')
            ->orderBy('projects.gef_title')
            ->orderBy('projects.id');
    }

    /** @return list<PublicFilterOption> Oldest first. */
    private function cycleOptions(): array
    {
        return $this->published()
            ->join('cycles', 'cycles.id', '=', 'projects.cycle_id')
            ->groupBy('cycles.id', 'cycles.code', 'cycles.name', 'cycles.starts_on')
            ->orderBy('cycles.starts_on')
            ->orderBy('cycles.code')
            ->toBase()
            ->get(['cycles.code as value', 'cycles.name as label', DB::raw('count(*) as project_count')])
            ->map(self::option(...))
            ->values()
            ->all();
    }

    /** @return list<PublicFilterOption> */
    private function focalAreaOptions(): array
    {
        return $this->published()
            ->crossJoin(DB::raw('jsonb_array_elements_text(projects.gef_focal_areas) as focal_area'))
            ->groupBy('focal_area')
            ->orderBy('focal_area')
            ->toBase()
            ->get([DB::raw('focal_area as value'), DB::raw('focal_area as label'), DB::raw('count(distinct projects.id) as project_count')])
            ->map(self::option(...))
            ->values()
            ->all();
    }

    /** @return list<PublicFilterOption> The value is the agency's short name, such as UNDP. */
    private function agencyOptions(): array
    {
        return $this->published()
            ->join('agency_project', 'agency_project.project_id', '=', 'projects.id')
            ->join('agencies', 'agencies.id', '=', 'agency_project.agency_id')
            ->where('agency_project.role', AgencyRole::Implementing->value)
            ->groupBy('agencies.id', 'agencies.code', 'agencies.name')
            ->orderBy('agencies.name')
            ->orderBy('agencies.code')
            ->toBase()
            ->get(['agencies.code as value', 'agencies.name as label', DB::raw('count(distinct projects.id) as project_count')])
            ->map(self::option(...))
            ->values()
            ->all();
    }

    /** @return Builder<Project> */
    private function published(): Builder
    {
        return Project::query()->published();
    }

    private static function option(stdClass $row): PublicFilterOption
    {
        return new PublicFilterOption(
            value: (string) $row->value,
            label: (string) $row->label,
            projectCount: (int) $row->project_count,
        );
    }
}
