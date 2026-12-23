<?php

namespace App\Modules\ProjectPortfolio\GefSync\Parsing;

use App\Modules\ProjectPortfolio\GefSync\Exceptions\InvalidFeed;
use LibXMLError;
use XMLReader;

/**
 * Splits an IATI activity file into its activities, one at a time, without
 * building the whole document in memory. It never touches the network and
 * refuses any document with a DOCTYPE, so external entities and entity
 * expansion attacks can't reach the parser; IATI files never have one.
 */
final class IatiFeedReader
{
    /** @throws InvalidFeed */
    public function read(string $xml): IatiFile
    {
        if (trim($xml) === '') {
            throw new InvalidFeed('The file is empty.');
        }

        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            return $this->split($xml);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function split(string $xml): IatiFile
    {
        $reader = new XMLReader;

        if (! $reader->XML($xml, null, LIBXML_NONET)) {
            throw new InvalidFeed('The file could not be opened as XML.');
        }

        $rootSeen = false;
        $version = null;
        $generatedAt = null;
        $activities = [];

        $moved = $reader->read();

        while ($moved) {
            if ($reader->nodeType === XMLReader::DOC_TYPE) {
                throw new InvalidFeed('The file declares a DOCTYPE, which IATI files never do, so it was refused.');
            }

            if ($reader->nodeType === XMLReader::ELEMENT && $reader->depth === 0) {
                if ($reader->localName !== 'iati-activities') {
                    throw new InvalidFeed('The file is not an IATI activity file.');
                }

                $rootSeen = true;
                $version = $reader->getAttribute('version');
                $generatedAt = $reader->getAttribute('generated-datetime');
            } elseif ($reader->nodeType === XMLReader::ELEMENT && $reader->depth === 1 && $reader->localName === 'iati-activity') {
                $activities[] = $reader->readOuterXml();
                $moved = $reader->next();

                continue;
            }

            $moved = $reader->read();
        }

        $reader->close();
        $this->failOnErrors();

        if (! $rootSeen) {
            throw new InvalidFeed('The file is not an IATI activity file.');
        }

        if ($version === null || ! str_starts_with($version, '2.')) {
            throw new InvalidFeed(sprintf('The file is IATI version "%s"; the sync reads version 2 files.', (string) $version));
        }

        return new IatiFile($version, $generatedAt, $activities);
    }

    private function failOnErrors(): void
    {
        $errors = array_filter(
            libxml_get_errors(),
            static fn (LibXMLError $error): bool => $error->level >= LIBXML_ERR_ERROR,
        );

        if ($errors !== []) {
            $first = reset($errors);

            throw new InvalidFeed(sprintf('The file is not well-formed XML: %s (line %d).', trim($first->message), $first->line));
        }
    }
}
