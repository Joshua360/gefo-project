<?php

namespace App\Modules\ProjectPortfolio\GefSync\Uploads;

use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExports;
use App\Modules\ProjectPortfolio\GefSync\Database\DatabaseExportSource;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidFeed;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidUpload;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Parsing\IatiFeedReader;
use Illuminate\Support\Number;

/**
 * GEF's files as an approver uploaded them, checked: any of the IATI files
 * and the project database export, each readable and within the size limit.
 * The run downloads the ones not uploaded, so it still compares the whole
 * of GEF's data with the portal, reads the uploaded ones again with the
 * same parser, and applies the same review rules as to a download.
 */
final readonly class UploadedFeeds
{
    /** @param  array<string, UploadedFeedFile>  $files  by feed */
    private function __construct(public array $files) {}

    /**
     * @param  array<string, UploadedFeedFile>  $files  by feed
     *
     * @throws InvalidUpload
     */
    public static function check(array $files, GefSyncSettings $settings, IatiFeedReader $reader, DatabaseExports $exports): self
    {
        $expected = $settings->sourceKeys();

        foreach (array_keys($files) as $feed) {
            if (! in_array($feed, $expected, true)) {
                throw new InvalidUpload(sprintf('There is no GEF file called "%s". Upload any of: %s.', $feed, implode(', ', $expected)));
            }
        }

        if ($files === []) {
            throw new InvalidUpload(sprintf('Upload at least one file: %s.', implode(', ', $expected)));
        }

        $checked = [];
        $hashes = [];

        foreach ($expected as $feed) {
            $file = $files[$feed] ?? null;

            if ($file === null) {
                continue;
            }

            self::checkContents($feed, $file->contents, $settings, $reader, $exports);

            $hash = hash('sha256', $file->contents);

            if (isset($hashes[$hash])) {
                throw new InvalidUpload("The {$hashes[$hash]} and {$feed} files are the same file.");
            }

            $hashes[$hash] = $feed;
            $checked[$feed] = new UploadedFeedFile(self::displayName($file->name), $file->contents);
        }

        return new self($checked);
    }

    private static function checkContents(string $feed, string $contents, GefSyncSettings $settings, IatiFeedReader $reader, DatabaseExports $exports): void
    {
        if (strlen($contents) > $settings->maxFileBytes) {
            throw new InvalidUpload(sprintf('The %s file is larger than the %s limit.', $feed, Number::fileSize($settings->maxFileBytes)));
        }

        // The database keeps the file as UTF-8 text, as IATI requires and gef.org writes the export.
        if (! mb_check_encoding($contents, 'UTF-8') || str_contains($contents, "\0")) {
            throw new InvalidUpload($feed === DatabaseExportSource::KEY
                ? 'The database file is not UTF-8 text, so it is not GEF’s project database export.'
                : "The {$feed} file is not UTF-8 text, so it is not one of GEF's IATI files.");
        }

        if ($feed === DatabaseExportSource::KEY) {
            try {
                $exports->read($contents);
            } catch (InvalidFeed $invalid) {
                throw new InvalidUpload("The database file was refused. {$invalid->getMessage()}");
            }

            return;
        }

        try {
            $iati = $reader->read($contents);
        } catch (InvalidFeed $invalid) {
            throw new InvalidUpload("The {$feed} file was refused. {$invalid->getMessage()}");
        }

        if ($iati->activities === []) {
            throw new InvalidUpload("The {$feed} file holds no activities.");
        }
    }

    /** The uploader's file name, safe to show: no folders or control characters, and not too long. */
    private static function displayName(?string $name): ?string
    {
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', (string) $name))));

        return $name === '' ? null : mb_substr($name, 0, 255);
    }
}
