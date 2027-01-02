<?php
/**
 * Plugin Name: GEF Portal Features (Local POC)
 * Description: Searchable public documents, community previews and contact routing for the local GEF WordPress portal.
 * Version: 0.1.0
 */

defined('ABSPATH') || exit;

foreach (['documents.php', 'community.php', 'contact.php', 'search.php'] as $component) {
    require_once __DIR__ . '/gef-portal/' . $component;
}
require_once __DIR__ . '/gef-portal/document-upload.php';
require_once __DIR__ . '/gef-portal/local-mail.php';
require_once __DIR__ . '/gef-portal/laravel-preview.php';
require_once __DIR__ . '/gef-portal/portfolio-placeholders.php';

// Must-use plugins have no activation hook. Refresh localhost rewrite rules once
// after our resource and discussion post types have been registered.
add_action('init', static function (): void {
    if (function_exists('wp_get_environment_type') && wp_get_environment_type() !== 'local') return;
    if (get_option('gef_portal_features_rewrites_v1') === '1') return;
    flush_rewrite_rules(false);
    update_option('gef_portal_features_rewrites_v1', '1', false);
}, 100);
