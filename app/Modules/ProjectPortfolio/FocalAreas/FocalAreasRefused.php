<?php

namespace App\Modules\ProjectPortfolio\FocalAreas;

use RuntimeException;

/** A draft's focal areas can't be set now. The message says why; nothing was changed. */
final class FocalAreasRefused extends RuntimeException {}
