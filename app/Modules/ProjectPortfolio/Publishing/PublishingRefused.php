<?php

namespace App\Modules\ProjectPortfolio\Publishing;

use RuntimeException;

/** A publish or unpublish that was refused and changed nothing; the message says why, for staff. */
final class PublishingRefused extends RuntimeException {}
