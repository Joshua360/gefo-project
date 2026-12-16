<?php

return [
    // Temporary access list for the local demonstration only. F07 replaces it.
    'cms_admin_emails' => array_values(array_filter(array_map(
        static fn (string $email): string => strtolower(trim($email)),
        explode(',', (string) env('GEF_DEMO_CMS_ADMINS', '')),
    ))),
];
