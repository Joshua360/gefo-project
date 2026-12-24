<?php

/*
 * Staff sign-in rules (F07, step 5). The values come from the user journeys
 * (ST1, ST2) and the step 5 proposal Joshua agreed on 24 Dec 2026.
 */
return [
    // Staff are signed out after this many minutes without a request (ST2).
    'idle_minutes' => 30,

    // Two-factor is required everywhere. A developer may turn it off on their
    // own machine with GEF_LOCAL_SKIP_TWO_FACTOR=true; it is ignored unless
    // APP_ENV=local.
    'local_skip_two_factor' => (bool) filter_var(
        env('GEF_LOCAL_SKIP_TWO_FACTOR', false),
        FILTER_VALIDATE_BOOLEAN,
    ),

    // The staff screens show times in Kenya's time zone; the database keeps UTC.
    'display_timezone' => 'Africa/Nairobi',

    // The most audit log entries one CSV download may hold. Narrow the dates
    // for more.
    'audit_export_max_rows' => 10000,
];
