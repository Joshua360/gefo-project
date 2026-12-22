<?php

return [
    /*
    | Where the public pages get project data from: "database" (the real
    | tables) or "fixtures" (Joshua's sample data). Leave it unset to use the
    | sample data wherever Joshua's code provides it (local, testing and
    | GEF_PREVIEW_MODE=true) and the database everywhere else.
    */
    'public_data_source' => env('GEF_PUBLIC_DATA_SOURCE'),
];
