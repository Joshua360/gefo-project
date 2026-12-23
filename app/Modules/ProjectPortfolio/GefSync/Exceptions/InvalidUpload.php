<?php

namespace App\Modules\ProjectPortfolio\GefSync\Exceptions;

use RuntimeException;

/** Uploaded GEF files that were refused; the message says why, for the uploader. */
final class InvalidUpload extends RuntimeException {}
