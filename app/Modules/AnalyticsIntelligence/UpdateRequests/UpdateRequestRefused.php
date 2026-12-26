<?php

namespace App\Modules\AnalyticsIntelligence\UpdateRequests;

use App\Modules\MonitoringEvaluation\Tracking\TrackingRefused;

/**
 * A request for an update that can't be sent or marked done, with why, in
 * words staff can act on. Nothing was changed. It is a kind of
 * TrackingRefused, so the project's screens show it as they show theirs.
 */
final class UpdateRequestRefused extends TrackingRefused {}
