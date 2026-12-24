<?php

namespace App\Modules\ProjectPortfolio\PublicData;

use App\Modules\ProjectPortfolio\Support\SpreadsheetCsv;
use App\Shared\Contracts\PublicCycleCatalog;
use App\Shared\Contracts\PublicProjectExport;
use App\Shared\Contracts\PublicProjectSearch;
use App\Shared\DTOs\PublicProjectData;
use App\Shared\DTOs\PublicProjectQuery;
use Closure;
use Generator;

/**
 * The projects page as a CSV file: the same projects in the same order,
 * because it asks the same search. It carries only what the public pages
 * already show.
 */
final class CsvPublicProjectExport implements PublicProjectExport
{
    public const array HEADERS = [
        'GEF ID',
        'Title',
        'Cycle',
        'Approval stage',
        'Implementation status',
        'Implementing agencies',
        'Focal areas',
        'GEF grant (USD)',
        'Co-financing (USD)',
        'Start date',
        'End date',
        'GEF data as of',
        'Description',
    ];

    /** Added after the others when the caller can link to project pages. */
    public const string LINK_HEADER = 'Portal page';

    /** So Excel reads the file as UTF-8 and shows accented names correctly. */
    private const string BYTE_ORDER_MARK = "\u{FEFF}";

    private const string LIST_SEPARATOR = '; ';

    public function __construct(
        private readonly PublicProjectSearch $search,
        private readonly PublicCycleCatalog $cycles,
    ) {}

    public function csv(PublicProjectQuery $query, ?Closure $projectUrl = null): iterable
    {
        // Search now rather than while the file streams, so a failure shows
        // an error page instead of sending half a file.
        $projects = $this->search->search($query);
        $cycleNames = [];

        foreach ($this->cycles->listCycles() as $cycle) {
            $cycleNames[$cycle->code] = $cycle->name;
        }

        return $this->lines($projects, $cycleNames, $projectUrl);
    }

    /**
     * @param  list<PublicProjectData>  $projects
     * @param  array<string, string>  $cycleNames
     * @param  (Closure(string): string)|null  $projectUrl
     * @return Generator<int, string>
     */
    private function lines(array $projects, array $cycleNames, ?Closure $projectUrl): Generator
    {
        yield self::BYTE_ORDER_MARK.SpreadsheetCsv::line(
            $projectUrl === null ? self::HEADERS : [...self::HEADERS, self::LINK_HEADER],
        );

        foreach ($projects as $project) {
            $cells = [
                $project->gefId,
                $project->title,
                $cycleNames[$project->cycle] ?? $project->cycle,
                $project->approvalStage,
                $project->implementationStatus,
                implode(self::LIST_SEPARATOR, $project->implementingAgencies),
                implode(self::LIST_SEPARATOR, $project->focalAreas),
                $project->gefGrantUsd,
                $project->coFinancingUsd,
                $project->startDate,
                $project->endDate,
                $project->sourceAsOf,
                $project->description,
            ];

            if ($projectUrl !== null) {
                $cells[] = $projectUrl($project->gefId);
            }

            yield SpreadsheetCsv::line($cells);
        }
    }
}
