<?php

namespace App\Modules\ProjectPortfolio\GefSync\Uploads;

use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidFeed;
use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidUpload;
use App\Modules\ProjectPortfolio\GefSync\GefSyncSettings;
use App\Modules\ProjectPortfolio\GefSync\Parsing\IatiFeedReader;
use Illuminate\Support\Number;

/**
 * GEF's files as an approver uploaded them, checked: one for each of GEF's
 * files, each a readable IATI file within the size limit. The run reads them
 * again with the same parser and applies the same review rules as a download.
 */
final readonly class UploadedFeeds
{
    /** @param  array<string, UploadedFeedFile>  $files  by feed */
    private function __construct(public array $files) {}

    /**
     * Every file is needed, because the run compares the whole feed with the
     * portal: a project missing from an absent file would look gone.
     *
     * @param  array<string, UploadedFeedFile>  $files  by feed
     *
     * @throws InvalidUpload
     */
    public static function check(array $files, GefSyncSettings $settings, IatiFeedReader $reader): self
    {
        $expected = $settings->feedKeys();

        foreach (array_keys($files) as $feed) {
            if (! in_array($feed, $expected, true)) {
                throw new InvalidUpload(sprintf('There is no GEF file called "%s". Upload one file for each of: %s.', $feed, implode(', ', $expected)));
            }
        }

        $checked = [];
        $hashes = [];

        foreach ($expected as $feed) {
            $file = $files[$feed] ?? throw new InvalidUpload(sprintf('The %s file is missing. Upload one file for each of: %s.', $feed, implode(', ', $expected)));

            self::checkContents($feed, $file->contents, $settings, $reader);

            $hash = hash('sha256', $file->contents);

            if (isset($hashes[$hash])) {
                throw new InvalidUpload("The {$hashes[$hash]} and {$feed} files are the same file.");
            }

            $hashes[$hash] = $feed;
            $checked[$feed] = new UploadedFeedFile(self::displayName($file->name), $file->contents);
        }

        return new self($checked);
    }

    private static function checkContents(string $feed, string $contents, GefSyncSettings $settings, IatiFeedReader $reader): void
    {
        if (strlen($contents) > $settings->maxFileBytes) {
            throw new InvalidUpload(sprintf('The %s file is larger than the %s limit.', $feed, Number::fileSize($settings->maxFileBytes)));
        }

        // The database keeps the file as UTF-8 text, as IATI requires.
        if (! mb_check_encoding($contents, 'UTF-8') || str_contains($contents, "\0")) {
            throw new InvalidUpload("The {$feed} file is not UTF-8 text, so it is not one of GEF's IATI files.");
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
