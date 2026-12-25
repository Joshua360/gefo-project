<?php

namespace App\Modules\ProjectPortfolio\Corrections;

use RuntimeException;

/** A value staff entered for a GEF field isn't valid; the message says why, for them. */
final class InvalidValue extends RuntimeException {}
