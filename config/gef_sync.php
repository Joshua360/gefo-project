<?php

/*
| The GEF sync (F01): where GEF's IATI files are, and the rules for applying
| what changes in them. The addresses live here, never in user input (build
| plan D12, "GEF data sync").
*/
return [
    // The files GEF publishes with Kenyan projects. Each has GEF's own address
    // and IATI's cached copy of the same file, used when GEF's host fails.
    'feeds' => [
        'kenya' => [
            'url' => 'https://d2mxkr7359ifh6.cloudfront.net/GEF/KE.xml',
            'fallback_url' => 'https://bulk-data.iatistandard.org/gef/gef-ke.xml',
        ],
        'regional' => [
            'url' => 'https://d2mxkr7359ifh6.cloudfront.net/GEF/GEF%20Regional.xml',
            'fallback_url' => 'https://bulk-data.iatistandard.org/gef/gef-regional.xml',
        ],
    ],

    // An activity is kept when this country is one of its recipient countries.
    'country' => 'KE',

    // GEF's IATI identifiers are this prefix followed by the GEF project ID.
    'identifier_prefix' => 'XI-BRIDGE-6385676864-',

    // A larger file is refused. GEF's regional file is about 3.7 MB.
    'max_file_bytes' => 20 * 1024 * 1024,

    'timeout_seconds' => 60,

    // A change to a project's GEF grant by more than this percentage waits for
    // review; 0 sends every change there. Status changes always wait (O7).
    'review_grant_change_percent' => 0,

    // A run that would mark more projects than this as gone from GEF's feed
    // stops without changing anything: that many at once more likely means a
    // broken file than real departures.
    'max_projects_leaving_per_run' => 5,
];
