<?php

namespace App\Modules\ProjectPortfolio\GefSync\Exceptions;

use RuntimeException;

/** A review queue decision that was refused and changed nothing; the message says why, for staff. */
final class DecisionRefused extends RuntimeException {}
