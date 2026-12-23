<?php

namespace App\Modules\ProjectPortfolio\GefSync\Exceptions;

use RuntimeException;

/**
 * A reason a whole sync run stopped without changing anything. The message is
 * written for staff: it is stored with the run and shown to them.
 */
abstract class GefSyncException extends RuntimeException {}
