<?php

/**
 * Opt-in production controls for F06.  Neither publishing nor public media
 * is enabled merely by turning on the Filament administration panel.
 */
return [
    'production_enabled' => filter_var(env('GEF_CMS_PRODUCTION_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'publication_enabled' => filter_var(env('GEF_CMS_PUBLICATION_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    // Phase 8: optional editorial approval for page releases, off by default for legacy local workflows.
    'require_page_review_approval' => filter_var(env('GEF_CMS_REQUIRE_PAGE_REVIEW_APPROVAL', false), FILTER_VALIDATE_BOOLEAN),
    // Phase 9: optional unified gate for pages, articles, banners, menus and settings.
    // Remains disabled until editors have tested the full local workflow.
    'require_editorial_approval' => filter_var(env('GEF_CMS_REQUIRE_EDITORIAL_APPROVAL', false), FILTER_VALIDATE_BOOLEAN),
    'public_media_enabled' => filter_var(env('GEF_CMS_PUBLIC_MEDIA_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'media_root' => env('GEF_CMS_MEDIA_ROOT'),
    'railway_environment' => env('RAILWAY_ENVIRONMENT'),
    'railway_volume_mount_path' => env('RAILWAY_VOLUME_MOUNT_PATH'),
];
