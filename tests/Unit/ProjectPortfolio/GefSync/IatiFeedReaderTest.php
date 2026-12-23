<?php

use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidFeed;
use App\Modules\ProjectPortfolio\GefSync\Parsing\IatiFeedReader;

beforeEach(function () {
    $this->reader = new IatiFeedReader;
});

it('splits a GEF file into its activities', function () {
    $file = $this->reader->read((string) file_get_contents(dirname(__DIR__, 3).'/Fixtures/GefFeed/kenya.xml'));

    expect($file->version)->toBe('2.03')
        ->and($file->generatedAt)->toBe('2026-10-20T12:14:12')
        ->and($file->activities)->toHaveCount(4)
        ->and($file->activities[0])->toStartWith('<iati-activity')
        ->toContain('XI-BRIDGE-6385676864-18')
        ->toEndWith('</iati-activity>');
});

it('gives the same text for the same file, so snapshots compare', function () {
    $xml = (string) file_get_contents(dirname(__DIR__, 3).'/Fixtures/GefFeed/regional.xml');

    expect($this->reader->read($xml)->activities)->toBe($this->reader->read($xml)->activities);
});

it('refuses a file with a DOCTYPE, so entities never reach the parser', function (string $xml) {
    expect(fn () => $this->reader->read($xml))->toThrow(InvalidFeed::class, 'DOCTYPE');
})->with([
    'an external entity (XXE)' => '<?xml version="1.0"?><!DOCTYPE iati-activities [<!ENTITY xxe SYSTEM "file:///etc/passwd">]>'
        .'<iati-activities version="2.03"><iati-activity><iati-identifier>&xxe;</iati-identifier></iati-activity></iati-activities>',
    'entity expansion (billion laughs)' => '<?xml version="1.0"?><!DOCTYPE lolz [<!ENTITY lol "lol"><!ENTITY lol2 "&lol;&lol;&lol;&lol;&lol;">]>'
        .'<iati-activities version="2.03"><iati-activity><title>&lol2;</title></iati-activity></iati-activities>',
    'an external DTD' => '<?xml version="1.0"?><!DOCTYPE iati-activities SYSTEM "https://example.org/evil.dtd"><iati-activities version="2.03"/>',
]);

it('refuses files that are not IATI version 2 activity files', function (string $xml, string $message) {
    expect(fn () => $this->reader->read($xml))->toThrow(InvalidFeed::class, $message);
})->with([
    'empty' => ['  ', 'The file is empty.'],
    'another kind of document' => ['<html><body>Maintenance</body></html>', 'not an IATI activity file'],
    'malformed' => ['<iati-activities version="2.03"><iati-activity></iati-activities>', 'not well-formed XML'],
    'IATI version 1' => ['<iati-activities version="1.05"><iati-activity/></iati-activities>', 'version "1.05"'],
    'no version' => ['<iati-activities><iati-activity/></iati-activities>', 'version ""'],
]);
