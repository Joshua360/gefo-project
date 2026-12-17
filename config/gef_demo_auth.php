<?php

return [
    'local_docker' => (bool) filter_var(
        env('GEF_LOCAL_DOCKER', false),
        FILTER_VALIDATE_BOOLEAN
    ),

    'cms_admin_emails' => array_values(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('GEF_DEMO_CMS_ADMINS', '')),
    ))),

    // Explicitly enable demonstration data on Railway when needed.
    'preview_mode' => (bool) filter_var(
        env('GEF_PREVIEW_MODE', false),
        FILTER_VALIDATE_BOOLEAN
    ),
];
