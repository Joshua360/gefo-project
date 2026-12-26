<?php

use App\Modules\ProjectPortfolio\Enums\FocalArea;
use App\Modules\ProjectPortfolio\Enums\FundingSource;
use App\Modules\ProjectPortfolio\Enums\GefProjectType;
use App\Modules\ProjectPortfolio\Enums\ProjectScope;
use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExportReader;
use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExportRow;
use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExports;
use App\Modules\ProjectPortfolio\GefSync\Database\GefDatabaseNormaliser;
use App\Modules\ProjectPortfolio\GefSync\Database\GefDatabaseProject;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidActivity;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidFeed;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;

beforeEach(function () {
    $this->config = require dirname(__DIR__, 4).'/config/gef_sync.php';
    $this->exports = fn (?string $country = null): DatabaseExports => new DatabaseExports(
        new DatabaseExportReader,
        new GefDatabaseNormaliser(GefSyncSettings::fromConfig(array_replace_recursive($this->config, $country === null ? [] : ['database_export' => ['country_name' => $country]]))),
    );
    // The trimmed real export: 23 rows, 15 of them Kenyan.
    $this->fixture = (string) file_get_contents(dirname(__DIR__, 3).'/Fixtures/GefFeed/database.csv');
    $this->read = fn (): array => ($this->exports)()->read($this->fixture)->projects;

    // A Kenyan row as GEF writes it, to change one value at a time.
    $this->row = fn (array $changes = []): DatabaseExportRow => new DatabaseExportRow(7, [
        'Title' => 'Lewa Wildlife Conservancy',
        'ID' => '18',
        'Countries' => 'Kenya',
        'Focal Areas' => 'Biodiversity',
        'Type' => 'Medium-size Project',
        'Agencies' => 'The World Bank',
        'GEF Grant' => '725,000',
        'Cofinancing' => '3,193,000',
        'Status' => 'Completed',
        'Approval FY' => '1999',
        'Funding Source (indexed field)' => 'GEF Trust Fund',
        'GEF Period' => 'GEF - 2',
        ...$changes,
    ]);
    $this->normalise = fn (array $changes = []): ?GefDatabaseProject => (new GefDatabaseNormaliser(GefSyncSettings::fromConfig($this->config)))->normalise(($this->row)($changes));

    $this->csv = function (array $rows, ?array $header = null): string {
        $header ??= ['Title', 'ID', 'Countries', 'Focal Areas', 'Type', 'Agencies', 'GEF Grant', 'Cofinancing', 'Status', 'Approval FY', 'Funding Source (indexed field)', 'GEF Period'];
        $quote = fn (string $value): string => '"'.str_replace('"', '""', $value).'"';

        return implode("\n", array_map(fn (array $row): string => implode(',', array_map($quote, $row)), [$header, ...$rows]))."\n";
    };
    $this->kenyanRow = fn (string $id, string $title = 'A Kenyan project'): array => [$title, $id, 'Kenya', 'Biodiversity', 'Full-size Project', 'The World Bank', '1,000,000', '', 'Project Approved', '2020', 'GEF Trust Fund', 'GEF - 7'];
});

it('keeps the Kenyan projects of the real export, and nothing else', function () {
    $read = ($this->exports)()->read($this->fixture);

    expect($read->rows)->toBe(23)
        ->and(array_map('strval', array_keys($read->projects)))->toBe(['12384', '11636', '11153', '10589', '10201', '9708', '9674', '9071', '5762', '4549', '3808', '3514', '3371', '2123', '18'])
        ->and($read->gefProjectIds)->toHaveCount(15)
        ->and($read->warnings)->toBe([]);
});

it('reads a national project as GEF lists it', function () {
    $lewa = ($this->read)()['18'];

    expect($lewa->gefProjectId)->toBe('18')
        ->and($lewa->title)->toBe('Lewa Wildlife Conservancy')
        ->and($lewa->countries)->toBe(['Kenya'])
        ->and($lewa->scope)->toBe(ProjectScope::National)
        ->and($lewa->focalAreas)->toBe([FocalArea::Biodiversity])
        ->and($lewa->type)->toBe(GefProjectType::MediumSize)
        ->and($lewa->agencies)->toBe(['The World Bank'])
        ->and($lewa->grantUsd)->toBe('725000.00')
        ->and($lewa->coFinancingUsd)->toBe('3193000.00')
        ->and($lewa->stage)->toBe(ProjectStage::Completed)
        ->and($lewa->gefStatus)->toBe('Completed')
        ->and($lewa->approvalYear)->toBe(1999)
        ->and($lewa->fundingSource)->toBe(FundingSource::GefTrustFund)
        ->and($lewa->cycleCode)->toBe('GEF-2')
        ->and($lewa->source['Countries'])->toBe('Kenya');
});

it('tells national, regional and global projects apart as gef.org does', function () {
    $projects = ($this->read)();

    expect($projects['4549']->scope)->toBe(ProjectScope::National)
        ->and($projects['4549']->countries)->toBe(['Kenya'])
        ->and($projects['3808']->scope)->toBe(ProjectScope::Global)
        ->and($projects['3808']->countries)->toBe(['Türkiye', 'Kenya', 'Brazil', 'Sri Lanka'])
        ->and(($this->normalise)(['Countries' => 'Kenya, Uganda, Tanzania, Regional'])->scope)->toBe(ProjectScope::Regional)
        ->and(($this->normalise)(['Countries' => 'Africa, Kenya, Uganda'])->countries)->toBe(['Kenya', 'Uganda']);
});

it('reads the values GEF writes in its own ways', function () {
    $projects = ($this->read)();

    expect($projects['9674']->title)->toBe('Strengthening National Capacity in Kenya to Meet the Transparency Requirements of the Paris Agreement and Sharing Best Practices in the East Africa Region')
        ->and($projects['9674']->fundingSource)->toBe(FundingSource::Cbit)
        ->and($projects['9708']->focalAreas)->toBe([FocalArea::ChemicalsAndWaste])
        ->and($projects['10201']->type)->toBe(GefProjectType::Programme)
        ->and($projects['10201']->grantUsd)->toBe('306439005.00')
        ->and($projects['10201']->coFinancingUsd)->toBe('2734077390.00')
        ->and($projects['10201']->focalAreas)->toBe([FocalArea::Biodiversity, FocalArea::ClimateChange, FocalArea::LandDegradation])
        ->and($projects['10201']->approvalYear)->toBeNull()
        ->and($projects['11636']->type)->toBe(GefProjectType::Gbff)
        ->and($projects['11636']->fundingSource)->toBe(FundingSource::Gbff)
        ->and($projects['11636']->stage)->toBe(ProjectStage::ConceptApproved)
        ->and($projects['3371']->stage)->toBe(ProjectStage::Cancelled)
        ->and($projects['9708']->stage)->toBe(ProjectStage::ProjectApproved)
        ->and($projects['4549']->title)->toBe('Support to Kenya for the Revision of the NBSAPs and Development of Fifth National Report to the CBD');
});

it('keeps projects GEF hasn’t approved yet, without a stage (G2)', function () {
    $projects = ($this->read)();

    expect($projects['12384']->stage)->toBeNull()
        ->and($projects['12384']->gefStatus)->toBe('Concept Proposed')
        ->and($projects['12384']->cycleCode)->toBe('GEF-9')
        ->and($projects['5762']->stage)->toBeNull()
        ->and($projects['5762']->gefStatus)->toBe('Received by GEF Secretariat');
});

it('reads missing values as missing', function () {
    $project = ($this->normalise)(['Focal Areas' => '', 'GEF Grant' => '', 'Cofinancing' => '', 'Approval FY' => '', 'Funding Source (indexed field)' => '', 'GEF Period' => '', 'Agencies' => '']);

    expect($project->focalAreas)->toBe([])
        ->and($project->grantUsd)->toBeNull()
        ->and($project->coFinancingUsd)->toBeNull()
        ->and($project->approvalYear)->toBeNull()
        ->and($project->fundingSource)->toBeNull()
        ->and($project->cycleCode)->toBeNull()
        ->and($project->agencies)->toBe([])
        ->and(($this->normalise)(['GEF Period' => 'Pilot Phase', 'GEF Grant' => '1500.50'])->cycleCode)->toBe('PILOT')
        ->and(($this->normalise)(['GEF Grant' => '1500.50'])->grantUsd)->toBe('1500.50');
});

it('lists focal areas in one order, however GEF orders them, so a reordering isn’t a change', function () {
    expect(($this->normalise)(['Focal Areas' => 'Land Degradation, Biodiversity, Land Degradation'])->focalAreas)
        ->toBe([FocalArea::Biodiversity, FocalArea::LandDegradation]);
});

it('skips a project from another country', function () {
    expect(($this->normalise)(['Countries' => 'Uganda, Tanzania, Regional']))->toBeNull()
        // A country whose name contains "Kenya" isn't Kenya.
        ->and(($this->normalise)(['Countries' => 'Kenyan Highlands']))->toBeNull();
});

it('reads the projects of the country the settings name', function () {
    $read = ($this->exports)('Uganda')->read($this->fixture);

    expect($read->projects)->not->toBeEmpty()
        ->and(array_map(fn (GefDatabaseProject $project): bool => in_array('Uganda', $project->countries, true), array_values($read->projects)))->each->toBeTrue();
});

it('refuses a Kenyan row with a value it doesn’t know, naming the project and row', function (array $changes, string $message) {
    expect(fn () => ($this->normalise)($changes))->toThrow(InvalidActivity::class, $message);
})->with([
    'a new status' => [['Status' => 'Under Review'], 'GEF project 18 (row 7) was skipped: its status "Under Review" is not one the portal knows.'],
    'a new type' => [['Type' => 'Large Project'], 'GEF project 18 (row 7) was skipped: its type "Large Project" is not one the portal knows.'],
    'a new focal area' => [['Focal Areas' => 'Biodiversity, Oceans'], 'its focal area "Oceans" is not one the portal knows'],
    'a new fund' => [['Funding Source (indexed field)' => 'Green Fund'], 'its funding source "Green Fund" is not one the portal knows'],
    'a new period' => [['GEF Period' => 'GEF - Ten'], 'its GEF period "GEF - Ten" is not one the portal knows'],
    'an amount in words' => [['GEF Grant' => 'USD 1 million'], 'its GEF grant "USD 1 million" is not an amount'],
    'a misplaced separator' => [['Cofinancing' => '1,00,000'], 'its co-financing "1,00,000" is not an amount'],
    'a negative amount' => [['GEF Grant' => '-5,000'], 'its GEF grant "-5,000" is not an amount'],
    'an approval year that isn’t one' => [['Approval FY' => '20'], 'its approval year "20" is not a year'],
    'no title' => [['Title' => '  '], 'it has no title'],
]);

it('refuses a Kenyan row without a GEF project ID, naming the row', function (string $id) {
    expect(fn () => ($this->normalise)(['ID' => $id]))->toThrow(InvalidActivity::class, 'Row 7 was skipped: its ID');
})->with(['', '0', '12a', '-18', '12345678901234567']);

it('skips a refused row with a warning, and still counts the project as seen', function () {
    $read = ($this->exports)()->read(($this->csv)([
        ($this->kenyanRow)('100'),
        [...($this->kenyanRow)('101'), 8 => 'Under Review'],
    ]));

    expect(array_map('strval', array_keys($read->projects)))->toBe(['100'])
        ->and($read->gefProjectIds)->toBe(['100', '101'])
        ->and($read->warnings)->toBe(['GEF project 101 (row 3) was skipped: its status "Under Review" is not one the portal knows.']);
});

it('folds a project listed twice the same, and refuses one listed twice differently', function () {
    $read = ($this->exports)()->read(($this->csv)([
        ($this->kenyanRow)('100'),
        ($this->kenyanRow)('100'),
        ($this->kenyanRow)('200', 'First title'),
        ($this->kenyanRow)('200', 'Second title'),
        ($this->kenyanRow)('200', 'First title'),
    ]));

    expect(array_map('strval', array_keys($read->projects)))->toBe(['100'])
        ->and($read->gefProjectIds)->toBe(['100', '200'])
        ->and($read->warnings)->toBe(['GEF project 200 (row 5) was skipped: the export lists it twice, with different values.']);
});

it('refuses a file that isn’t GEF’s export, or holds no Kenyan project', function (string $contents, string $message) {
    expect(fn () => ($this->exports)()->read($contents))->toThrow(InvalidFeed::class, $message);
})->with([
    'empty' => [fn (): string => '', 'It is empty.'],
    'not UTF-8' => [fn (): string => mb_convert_encoding($this->fixture, 'UTF-16'), 'It is not UTF-8 text'],
    'a NUL byte' => [fn (): string => "Title\0", 'It is not UTF-8 text'],
    'a column missing' => [fn (): string => ($this->csv)([], ['Title', 'ID', 'Countries']), 'It has no “Focal Areas”, “Type”, “Agencies”, “GEF Grant”, “Cofinancing”, “Status”, “Approval FY”, “Funding Source (indexed field)”, “GEF Period” column'],
    'a column twice' => [fn (): string => ($this->csv)([], ['Title', 'ID', 'ID']), 'Its first row names a column twice'],
    'only the header' => [fn (): string => ($this->csv)([]), 'It lists no projects.'],
    'a row too short' => [fn (): string => ($this->csv)([($this->kenyanRow)('100'), ['Short row', '101']]), 'Its row 3 has 2 columns, not 12.'],
    'a row too long' => [fn (): string => ($this->csv)([[...($this->kenyanRow)('100'), 'One more']]), 'Its row 2 has 13 columns, not 12.'],
    'no Kenyan project' => [fn (): string => str_replace('Kenya', 'Kenia', $this->fixture), 'It lists no projects in the configured country, so it is probably broken.'],
]);

it('reads a file with a byte order mark, Windows line ends, quoted line breaks and extra columns', function () {
    $contents = "\xEF\xBB\xBF".str_replace("\n", "\r\n", ($this->csv)(
        [[...($this->kenyanRow)('100', "Two\nlines"), 'Yes']],
        ['Title', 'ID', 'Countries', 'Focal Areas', 'Type', 'Agencies', 'GEF Grant', 'Cofinancing', 'Status', 'Approval FY', 'Funding Source (indexed field)', 'GEF Period', 'Non-Grant Instrument (indexed field)'],
    ));

    $project = ($this->exports)()->read($contents)->projects['100'];

    expect($project->title)->toBe('Two lines')
        ->and($project->source)->not->toHaveKey('Non-Grant Instrument (indexed field)');
});
