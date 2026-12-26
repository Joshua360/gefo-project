<?php

namespace App\Modules\ProjectPortfolio\GefSync\Database;

use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidFeed;

/**
 * Reads GEF's project database export: a CSV file with a header row and one
 * row per GEF project. It checks the file's shape only, refusing a file
 * that isn't UTF-8, lacks a column the sync reads, or has a row of the
 * wrong length; GefDatabaseNormaliser checks each row's values.
 */
final readonly class DatabaseExportReader
{
    /** The columns the sync reads. The export has others too, which are ignored. */
    public const array COLUMNS = [
        'Title', 'ID', 'Countries', 'Focal Areas', 'Type', 'Agencies', 'GEF Grant',
        'Cofinancing', 'Status', 'Approval FY', 'Funding Source (indexed field)', 'GEF Period',
    ];

    /** @throws InvalidFeed */
    public function read(string $contents): DatabaseExportFile
    {
        if (! mb_check_encoding($contents, 'UTF-8') || str_contains($contents, "\0")) {
            throw new InvalidFeed('It is not UTF-8 text, so it is not GEF’s project database export.');
        }

        $stream = fopen('php://memory', 'r+');

        if ($stream === false) {
            throw new InvalidFeed('It could not be read.');
        }

        try {
            fwrite($stream, (string) preg_replace('/^\xEF\xBB\xBF/', '', $contents));
            rewind($stream);

            return new DatabaseExportFile($this->rows($stream, $this->header($stream)));
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param  resource  $stream
     * @return list<string>
     */
    private function header($stream): array
    {
        $header = fgetcsv($stream, null, ',', '"', '');

        if (! is_array($header) || $header === [null]) {
            throw new InvalidFeed('It is empty.');
        }

        $header = array_map(static fn (?string $name): string => trim((string) $name), $header);

        if (count(array_unique($header)) !== count($header)) {
            throw new InvalidFeed('Its first row names a column twice, so it is not GEF’s project database export.');
        }

        $missing = array_values(array_diff(self::COLUMNS, $header));

        if ($missing !== []) {
            throw new InvalidFeed(sprintf(
                'It has no “%s” column, so gef.org’s export has changed or this is another file.',
                implode('”, “', $missing),
            ));
        }

        return $header;
    }

    /**
     * @param  resource  $stream
     * @param  list<string>  $header
     * @return list<DatabaseExportRow>
     */
    private function rows($stream, array $header): array
    {
        $rows = [];
        $wanted = array_flip(self::COLUMNS);
        $number = 1;

        while (($fields = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $number++;

            if ($fields === [null]) {
                continue;
            }

            if (count($fields) !== count($header)) {
                throw new InvalidFeed(sprintf('Its row %d has %d columns, not %d.', $number, count($fields), count($header)));
            }

            $values = array_combine($header, array_map(static fn (?string $value): string => (string) $value, $fields));
            $rows[] = new DatabaseExportRow($number, array_intersect_key($values, $wanted));
        }

        if ($rows === []) {
            throw new InvalidFeed('It lists no projects.');
        }

        return $rows;
    }
}
