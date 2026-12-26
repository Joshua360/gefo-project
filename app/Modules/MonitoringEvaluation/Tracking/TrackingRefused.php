<?php

namespace App\Modules\MonitoringEvaluation\Tracking;

use RuntimeException;

/**
 * A change to tracking data that was refused; the message says why, in words
 * staff understand. Not final: a related refusal, such as a request for an
 * update (UpdateRequestRefused), is shown the same way.
 */
class TrackingRefused extends RuntimeException {}
