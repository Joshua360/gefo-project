<?php

namespace App\Modules\ProjectPortfolio\GefSync\Uploads;

/** One file an approver uploaded, before it is checked. */
final readonly class UploadedFeedFile
{
    public function __construct(
        /** The name the file had on the uploader's computer; null once checked if nothing of it was safe to show. */
        public ?string $name,
        public string $contents,
    ) {}
}
