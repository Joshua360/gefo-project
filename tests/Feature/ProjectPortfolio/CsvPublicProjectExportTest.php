<?php

use App\Modules\ProjectPortfolio\Models\Agency;
use App\Modules\ProjectPortfolio\Models\Cycle;
use App\Modules\ProjectPortfolio\Models\Project;
use App\Modules\ProjectPortfolio\PublicData\CsvPublicProjectExport;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicCycleCatalog;
use App\Modules\ProjectPortfolio\PublicData\EloquentPublicProjectSearch;
use App\Shared\Contracts\PublicProjectSearch;
use App\Shared\DTOs\PublicProjectData;
use App\Shared\DTOs\PublicProjectFilterOptions;
use App\Shared\DTOs\PublicProjectQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->search = app(EloquentPublicProjectSearch::class);
    $this->export = new CsvPublicProjectExport($this->search, app(EloquentPublicCycleCatalog::class));

    $pilot = Cycle::factory()->create(['code' => 'PILOT', 'name' => 'Pilot phase', 'starts_on' => '1991-07-01', 'ends_on' => '1995-06-30']);
    $undp = Agency::factory()->create(['code' => 'UNDP', 'name' => 'United Nations Development Programme']);
    $unep = Agency::factory()->create(['code' => 'UNEP', 'name' => 'United Nations Environment Programme']);

    Project::factory()->published()->for($pilot)->implementedBy($unep)->implementedBy($undp)->create([
        'gef_project_id' => '50',
        'gef_title' => '=HYPERLINK("http://example.com","Wetland")',
        'gef_description' => "Line one, with a comma.\nLine \"two\".",
        'gef_focal_areas' => ['Biodiversity', 'Land Degradation'],
        'gef_grant_usd' => '1826000.00',
        'gef_co_financing_usd' => '500000.00',
        'gef_start_date' => '1992-01-01',
        'gef_end_date' => '1996-12-31',
        'gef_source_as_of' => '2026-10-20',
    ]);
    Project::factory()->published()->for($pilot)->create([
        'gef_project_id' => '60',
        'gef_title' => 'Another wetland project',
        'gef_description' => '-starts with a minus',
        'gef_grant_usd' => null,
        'gef_start_date' => null,
    ]);
    Project::factory()->for($pilot)->create(['gef_project_id' => '70', 'gef_title' => 'Draft wetland project']);
});

/**
 * The file as rows of cells, the way a spreadsheet would read it.
 *
 * @param  iterable<string>  $pieces
 * @return list<list<string|null>>
 */
function csvRows(iterable $pieces): array
{
    $stream = fopen('php://memory', 'r+');
    fwrite($stream, substr(csvText($pieces), strlen("\u{FEFF}")));
    rewind($stream);
    $rows = [];

    while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
        $rows[] = $row;
    }

    return $rows;
}

/** @param  iterable<string>  $pieces */
function csvText(iterable $pieces): string
{
    $text = '';

    foreach ($pieces as $piece) {
        $text .= $piece;
    }

    return $text;
}

it('starts with a byte-order mark and the header row, and ends lines with CRLF', function () {
    $text = csvText($this->export->csv(new PublicProjectQuery));

    expect($text)->toStartWith("\u{FEFF}GEF ID,Title,Cycle,Approval stage,Implementation status,Implementing agencies,Focal areas,GEF grant (USD),Co-financing (USD),Start date,End date,GEF data as of,Description\r\n")
        ->and($text)->toEndWith("\r\n")
        ->and(substr_count($text, "\r\n"))->toBe(3);
});

it('lists the same projects in the same order as the search', function (PublicProjectQuery $query) {
    $rows = csvRows($this->export->csv($query));
    $searched = array_map(static fn (PublicProjectData $project): string => $project->gefId, $this->search->search($query));

    expect(array_column(array_slice($rows, 1), 0))->toBe($searched);
})->with([
    'everything' => fn () => new PublicProjectQuery,
    'keywords' => fn () => new PublicProjectQuery(text: 'wetland'),
    'an agency' => fn () => new PublicProjectQuery(agency: 'UNDP'),
]);

it('writes each column as agreed with the public portal', function () {
    $rows = csvRows($this->export->csv(new PublicProjectQuery(text: '50')));
    $project = array_combine($rows[0], $rows[1]);

    expect($project)->toBe([
        'GEF ID' => '50',
        'Title' => '\'=HYPERLINK("http://example.com","Wetland")',
        'Cycle' => 'Pilot phase',
        'Approval stage' => 'Under implementation',
        'Implementation status' => '',
        'Implementing agencies' => 'United Nations Development Programme; United Nations Environment Programme',
        'Focal areas' => 'Biodiversity; Land Degradation',
        'GEF grant (USD)' => '1826000.00',
        'Co-financing (USD)' => '500000.00',
        'Start date' => '1992-01-01',
        'End date' => '1996-12-31',
        'GEF data as of' => '2026-10-20',
        'Description' => "Line one, with a comma.\nLine \"two\".",
    ]);
});

it('keeps text that would run as a formula as text, and leaves blanks blank', function () {
    $rows = csvRows($this->export->csv(new PublicProjectQuery(text: '60')));
    $project = array_combine($rows[0], $rows[1]);

    expect($project['Description'])->toBe("'-starts with a minus")
        ->and($project['GEF grant (USD)'])->toBe('')
        ->and($project['Start date'])->toBe('');
});

it('adds a link to each project page only when given one', function () {
    $plain = csvRows($this->export->csv(new PublicProjectQuery(text: '60')));
    $linked = csvRows($this->export->csv(new PublicProjectQuery(text: '60'), static fn (string $gefId): string => 'https://portal.example/projects/'.$gefId));

    expect($plain[0])->toHaveCount(13)
        ->and($linked[0][13])->toBe('Portal page')
        ->and($linked[1][13])->toBe('https://portal.example/projects/60');
});

it('writes only the header when nothing matches', function () {
    expect(csvRows($this->export->csv(new PublicProjectQuery(text: 'nothing matches this'))))->toHaveCount(1);
});

it('never includes a draft', function () {
    $ids = array_column(array_slice(csvRows($this->export->csv(new PublicProjectQuery(text: 'wetland'))), 1), 0);

    expect($ids)->toEqualCanonicalizing(['50', '60'])
        ->and(csvText($this->export->csv(new PublicProjectQuery)))->not->toContain('Draft wetland project');
});

it('searches before the file streams, so a failure is an error page and not half a file', function () {
    $failing = new class implements PublicProjectSearch
    {
        public function search(PublicProjectQuery $query): array
        {
            throw new RuntimeException('The database is down.');
        }

        public function filterOptions(): PublicProjectFilterOptions
        {
            throw new RuntimeException('The database is down.');
        }
    };

    expect(fn () => (new CsvPublicProjectExport($failing, app(EloquentPublicCycleCatalog::class)))->csv(new PublicProjectQuery))
        ->toThrow(RuntimeException::class, 'The database is down.');
});
