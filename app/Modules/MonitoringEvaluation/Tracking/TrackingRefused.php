<?php

namespace App\Modules\MonitoringEvaluation\Tracking;

use RuntimeException;

/** A change to tracking data that was refused; the message says why, in words staff understand. */
final class TrackingRefused extends RuntimeException {}
