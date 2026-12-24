<?php

use App\Modules\ProjectPortfolio\Support\SpreadsheetCsv;

it('keeps a cell that would run as a formula as text', function (string $value) {
    expect(SpreadsheetCsv::cell($value))->toBe("'".$value);
})->with([
    'equals' => '=HYPERLINK("http://example.com")',
    'plus' => '+1+2',
    'minus' => '-2+3',
    'at' => '@SUM(A1)',
    'tab' => "\t=1",
    'carriage return' => "\r=1",
]);

it('leaves ordinary text and numbers alone, and writes nothing for null', function () {
    expect(SpreadsheetCsv::cell('Mangrove restoration'))->toBe('Mangrove restoration')
        ->and(SpreadsheetCsv::cell('5000000.00'))->toBe('5000000.00')
        ->and(SpreadsheetCsv::cell('a = b'))->toBe('a = b')
        ->and(SpreadsheetCsv::cell(null))->toBe('');
});

it('writes one record, quoting only the cells that need it, ending in CRLF', function () {
    expect(SpreadsheetCsv::line(['5404', 'Wetlands, rivers', 'Say "hello"', "Two\nlines", null, '=1']))
        ->toBe('5404,"Wetlands, rivers","Say ""hello""","Two'."\n".'lines",,\'=1'."\r\n");
});
