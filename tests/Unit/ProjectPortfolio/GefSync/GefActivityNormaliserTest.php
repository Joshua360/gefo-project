<?php

use App\Modules\ProjectPortfolio\Enums\ProjectStage;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidActivity;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Parsing\AgencyReference;
use App\Modules\ProjectPortfolio\GefSync\Parsing\FeedDisbursement;
use App\Modules\ProjectPortfolio\GefSync\Parsing\FeedLocation;
use App\Modules\ProjectPortfolio\GefSync\Parsing\FeedResult;
use App\Modules\ProjectPortfolio\GefSync\Parsing\GefActivity;
use App\Modules\ProjectPortfolio\GefSync\Parsing\GefActivityNormaliser;
use App\Modules\ProjectPortfolio\GefSync\Parsing\IatiFeedReader;

beforeEach(function () {
    $settings = GefSyncSettings::fromConfig(require dirname(__DIR__, 4).'/config/gef_sync.php');
    $this->normaliser = new GefActivityNormaliser($settings);

    // The activities of both test files, by GEF project ID.
    $this->raw = [];
    foreach (['kenya', 'regional'] as $feed) {
        $file = (new IatiFeedReader)->read((string) file_get_contents(dirname(__DIR__, 3)."/Fixtures/GefFeed/{$feed}.xml"));

        foreach ($file->activities as $activity) {
            preg_match('/XI-BRIDGE-6385676864-(\d+)/', $activity, $match);
            $this->raw[$match[1]] = $activity;
        }
    }

    $this->normalise = fn (string $id, array $replace = []): ?GefActivity => $this->normaliser
        ->normalise(strtr($this->raw[$id], $replace), 'kenya', '2026-10-20');
});

it('reads a national project as GEF publishes it', function () {
    $activity = ($this->normalise)('18');

    expect($activity->gefProjectId)->toBe('18')
        ->and($activity->iatiIdentifier)->toBe('XI-BRIDGE-6385676864-18')
        ->and($activity->title)->toBe('Lewa Wildlife Conservancy')
        ->and($activity->description)->toBeNull()
        ->and($activity->stage)->toBe(ProjectStage::Completed)
        ->and($activity->approvalDate)->toBe('1999-07-19')
        ->and($activity->startDate)->toBe('2000-03-22')
        ->and($activity->endDate)->toBe('2003-10-01')
        ->and($activity->grantUsd)->toBe('725000.00')
        ->and($activity->kenyaSharePercent)->toBe('100.0000')
        ->and($activity->sectors)->toBe(['Biodiversity'])
        ->and($activity->implementingAgencies)->toEqual([new AgencyReference('44000', 'World Bank')])
        ->and($activity->executingPartners)->toBe(['Lewa Wildlife Conservancy'])
        ->and($activity->locations)->toBe([])
        ->and($activity->sourceAsOf)->toBe('2026-10-20')
        ->and($activity->sha256)->toBe(hash('sha256', $activity->rawXml));
});

it('reads descriptions, sectors and locations where GEF gives them', function () {
    $mercury = ($this->normalise)('9708');
    $naivasha = ($this->normalise)('10589');

    expect($mercury->stage)->toBe(ProjectStage::UnderImplementation)
        ->and($mercury->endDate)->toBe('2025-12-31')
        ->and($mercury->sectors)->toBe(['Chemicals', 'Environmental policy and administrative management'])
        ->and($mercury->locations)->toEqual([
            new FeedLocation('Vihiga', '0.535990', '34.792580'),
            new FeedLocation('Migori', '-0.573610', '34.642280'),
            new FeedLocation('Kakamega', '0.334000', '34.797000'),
        ])
        ->and($naivasha->description)->toStartWith('To restore forest ecosystems and reduce land degradation')
        ->and($naivasha->sectors)->toBe([])
        ->and(($this->normalise)('11153')->endDate)->toBeNull();
});

it("reads Kenya's share of regional projects and the regional file's quirks", function () {
    $pollinators = ($this->normalise)('2123');
    $nutrition = ($this->normalise)('3808');
    $wildlife = ($this->normalise)('9071');
    $smallGrants = ($this->normalise)('3514');

    expect($pollinators->kenyaSharePercent)->toBe('5.7370')
        ->and($pollinators->title)->toBe('Conservation Management of Pollinators for Sustainable Agriculture through an Ecosystem Approach')
        // GEF lists this grant twice, with the same amount and date: it counts once.
        ->and($nutrition->grantUsd)->toBe('5517618.00')
        ->and($nutrition->implementingAgencies)->toHaveCount(2)
        // A concept (PIF) not yet funded: no money and no start date yet.
        ->and($wildlife->stage)->toBe(ProjectStage::ConceptApproved)
        ->and($wildlife->grantUsd)->toBeNull()
        ->and($wildlife->startDate)->toBeNull()
        ->and($wildlife->kenyaSharePercent)->toBe('0.0000')
        ->and($wildlife->implementingAgencies)->toHaveCount(6)
        ->and($wildlife->executingPartners)->toBe(['Govs of participating countries, Regional Centers of Excellence'])
        ->and($smallGrants->stage)->toBe(ProjectStage::Completed)
        ->and($smallGrants->executingPartners)->toBe([]);
});

it('reads the payments GEF lists, oldest first, leaving out payments of 0', function () {
    expect(($this->normalise)('9708')->disbursements)->toEqual([
        new FeedDisbursement('2021-09-14', '368307.00'),
        new FeedDisbursement('2022-09-11', '582409.00'),
        new FeedDisbursement('2023-09-12', '735366.00'),
        new FeedDisbursement('2024-08-31', '186118.00'),
        new FeedDisbursement('2025-09-05', '705391.00'),
    ])
        // Lewa lists five payments, all of 0.
        ->and(($this->normalise)('18')->disbursements)->toBe([])
        // A concept not yet funded lists none.
        ->and(($this->normalise)('9071')->disbursements)->toBe([]);
});

it('counts a payment GEF lists once per agency once, and keeps reversals', function () {
    // Project 3808 has two implementing agencies, and GEF lists each payment for both.
    expect(($this->normalise)('3808')->disbursements)->toEqual([
        new FeedDisbursement('2018-09-15', '4995000.00'),
        new FeedDisbursement('2020-09-03', '-2339893.00'),
        new FeedDisbursement('2025-07-11', '2865118.00'),
    ]);
});

it('reads the results GEF lists, in its order, with the unit from the indicator', function () {
    expect(($this->normalise)('10589')->results)->toEqual([
        new FeedResult('Area of land and ecosystems under restoration', 'Hectares', '2023-07-01', '2027-12-31', '1600.0000', '0.0000'),
        new FeedResult('Area of landscapes under improved practices (excluding protected areas)', 'Hectares', '2023-07-01', '2027-12-31', '37086.0000', '0.0000'),
        new FeedResult('Greenhouse gas emission mitigated in the AFOLU sector', 'Metric Tons of CO₂e', '2023-07-01', '2027-12-31', '1413610.0000', '0.0000'),
        new FeedResult('People benefiting from GEF-financed investments', 'Number', '2023-07-01', '2027-12-31', '3200.0000', '0.0000'),
    ])
        // GEF lists results only for its newer projects.
        ->and(($this->normalise)('18')->results)->toBe([])
        ->and(($this->normalise)('9708')->results)->toBe([]);
});

it('keeps a value GEF leaves out unknown, not zero', function () {
    $results = ($this->normalise)('10589', ['<target value="1600"/>' => '<target/>', '<actual value="0"/>' => ''])->results;

    expect($results[0])->toEqual(new FeedResult('Area of land and ecosystems under restoration', 'Hectares', '2023-07-01', '2027-12-31', null, null))
        ->and($results[1]->target)->toBe('37086.0000')
        ->and($results[1]->actual)->toBeNull();
});

it('counts a repeated result once, and keeps one with no period', function () {
    $repeat = '<target value="3200"/><actual value="0"/></period><period><period-start iso-date="2023-07-01"/><period-end iso-date="2027-12-31"/><target value="3200"/>';
    $noPeriod = ['<period>' => '', '</period>' => '', '<period-start iso-date="2023-07-01"/>' => '', '<period-end iso-date="2027-12-31"/>' => '', '<target value="1600"/>' => '', '<target value="37086"/>' => '', '<target value="1413610"/>' => '', '<target value="3200"/>' => '', '<actual value="0"/>' => ''];

    expect(($this->normalise)('10589', ['<target value="3200"/>' => $repeat])->results)->toHaveCount(4)
        ->and(($this->normalise)('10589', $noPeriod)->results[3])->toEqual(new FeedResult('People benefiting from GEF-financed investments', 'Number', null, null, null, null));
});

it('names an indicator by its own title when the result has none, with no unit', function () {
    $results = ($this->normalise)('10589', ['<narrative>People benefiting from GEF-financed investments</narrative>' => ''])->results;

    expect($results[3]->indicator)->toBe('Number')
        ->and($results[3]->unit)->toBeNull();
});

it('leaves out activities that are not for Kenya', function () {
    expect(($this->normalise)('11892'))->toBeNull()
        ->and(($this->normalise)('11901'))->toBeNull();
});

it('skips an activity it cannot read with confidence, naming the project', function (string $id, array $replace, string $message, ?string $gefProjectId) {
    try {
        ($this->normalise)($id, $replace);
        $this->fail('Expected the activity to be skipped.');
    } catch (InvalidActivity $invalid) {
        expect($invalid->getMessage())->toContain($message)
            ->and($invalid->gefProjectId)->toBe($gefProjectId);
    }
})->with([
    'a status with no GEF stage' => ['18', ['<activity-status code="3"' => '<activity-status code="6"'], 'status code "6" has no matching GEF stage', '18'],
    'an identifier from another publisher' => ['18', ['XI-BRIDGE-6385676864-18' => 'XM-DAC-41114-18'], 'is not a GEF project identifier', null],
    'an amount in another currency' => ['18', ['default-currency="USD"' => 'default-currency="EUR"', 'currency="USD"' => 'currency="EUR"'], 'not US dollars', '18'],
    'a malformed amount' => ['18', ['>725000  </value>' => '>725,000</value>'], 'is not an amount', '18'],
    'a payment in another currency' => ['9708', ['<value currency="USD" value-date="2021-09-14">' => '<value currency="EUR" value-date="2021-09-14">'], 'its disbursement is in "EUR", not US dollars', '9708'],
    'a malformed payment' => ['9708', ['>705391  </value>' => '>705,391</value>'], 'its disbursement "705,391" is not an amount', '9708'],
    'an end before the start' => ['18', ['"2003-10-01"' => '"1999-01-01"'], 'end date 1999-01-01 is before its start date', '18'],
    'no title' => ['18', ['<narrative>Lewa Wildlife Conservancy</narrative>' => '<narrative>NA</narrative>'], 'has no title', '18'],
    'a malformed result value' => ['10589', ['<target value="1600"/>' => '<target value="1,600"/>'], 'its result target "1,600" is not a number', '10589'],
    'a result period that ends before it starts' => ['10589', ['<period-end iso-date="2027-12-31"/>' => '<period-end iso-date="2020-01-01"/>'], "a result's period ends on 2020-01-01, before it starts on 2023-07-01", '10589'],
]);
