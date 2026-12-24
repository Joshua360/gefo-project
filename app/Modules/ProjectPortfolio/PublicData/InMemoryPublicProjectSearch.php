<?php

namespace App\Modules\ProjectPortfolio\PublicData;

use App\Shared\Contracts\PublicCycleCatalog;
use App\Shared\Contracts\PublicProjectCatalog;
use App\Shared\Contracts\PublicProjectSearch;
use App\Shared\DTOs\PublicFilterOption;
use App\Shared\DTOs\PublicProjectData;
use App\Shared\DTOs\PublicProjectFilterOptions;
use App\Shared\DTOs\PublicProjectQuery;

/**
 * Project search over whatever PublicProjectCatalog lists: Joshua's sample
 * data, where it is bound. Keyword matching is simpler than in the database:
 * every word must appear somewhere, with no word forms or phrases.
 */
final class InMemoryPublicProjectSearch implements PublicProjectSearch
{
    public function __construct(
        private readonly PublicProjectCatalog $catalog,
        private readonly PublicCycleCatalog $cycles,
    ) {}

    public function search(PublicProjectQuery $query): array
    {
        $keywords = $query->text === null ? null : new Keywords($query->text);

        $projects = array_filter(
            $this->catalog->listPublished(),
            static fn (PublicProjectData $project): bool => ($query->cycle === null || $project->cycle === $query->cycle)
                && ($query->focalArea === null || in_array($query->focalArea, $project->focalAreas, true))
                && ($query->agency === null || in_array($query->agency, $project->implementingAgencies, true))
                && ProjectStatusFilter::matches($project, $query->status)
                && ($keywords === null || $keywords->namesGefId($project->gefId) || self::hasAll(self::searchableText($project), $keywords->words())),
        );

        // Best match first, as in the database: the GEF ID itself, then title matches, then by title.
        usort($projects, static fn (PublicProjectData $a, PublicProjectData $b): int => self::rank($b, $keywords) <=> self::rank($a, $keywords)
            ?: strcasecmp($a->title, $b->title)
            ?: strcmp($a->gefId, $b->gefId));

        return $projects;
    }

    public function filterOptions(): PublicProjectFilterOptions
    {
        $projects = $this->catalog->listPublished();

        return new PublicProjectFilterOptions(
            cycles: $this->cycleOptions($projects),
            focalAreas: CountedOptions::from($projects, static fn (PublicProjectData $project): array => array_combine($project->focalAreas, $project->focalAreas)),
            agencies: CountedOptions::from($projects, static fn (PublicProjectData $project): array => array_combine($project->implementingAgencies, $project->implementingAgencies)),
            statuses: CountedOptions::from($projects, ProjectStatusFilter::choiceOf(...)),
        );
    }

    /**
     * Cycles in the catalogue's order, oldest first. A cycle the catalogue
     * doesn't list still gets a choice, after the others.
     *
     * @param  list<PublicProjectData>  $projects
     * @return list<PublicFilterOption>
     */
    private function cycleOptions(array $projects): array
    {
        $counts = [];

        foreach ($projects as $project) {
            if ($project->cycle !== '') {
                $counts[$project->cycle] = ($counts[$project->cycle] ?? 0) + 1;
            }
        }

        $options = [];

        foreach ($this->cycles->listCycles() as $cycle) {
            if (isset($counts[$cycle->code])) {
                $options[] = new PublicFilterOption(value: $cycle->code, label: $cycle->name, projectCount: $counts[$cycle->code]);
                unset($counts[$cycle->code]);
            }
        }

        foreach ($counts as $code => $count) {
            $options[] = new PublicFilterOption(value: (string) $code, label: (string) $code, projectCount: $count);
        }

        return $options;
    }

    private static function rank(PublicProjectData $project, ?Keywords $keywords): int
    {
        if ($keywords === null) {
            return 0;
        }

        return ($keywords->namesGefId($project->gefId) ? 2 : 0)
            + (self::hasAll(mb_strtolower($project->title), $keywords->words()) ? 1 : 0);
    }

    private static function searchableText(PublicProjectData $project): string
    {
        return mb_strtolower(implode("\n", [
            $project->gefId,
            $project->title,
            $project->description,
            ...$project->implementingAgencies,
            ...$project->focalAreas,
        ]));
    }

    /** @param  list<string>  $words  None, as for a search of only quotes, matches nothing. */
    private static function hasAll(string $text, array $words): bool
    {
        if ($words === []) {
            return false;
        }

        foreach ($words as $word) {
            if (! str_contains($text, $word)) {
                return false;
            }
        }

        return true;
    }
}
