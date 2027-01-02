<?php
/**
 * Single local-only command for the three guarded Gutenberg content updates.
 * --check is read only. --apply creates a revision and post-meta backup before
 * changing exactly the verified Contact, Projects and Cycles sections.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !in_array($argv[1] ?? '', ['--check','--apply'], true)) {
    fwrite(STDERR, "Usage: php setup-catalog-and-contact.php --check|--apply\n"); exit(2);
}
define('GEF_CTA_TEST_FUNCTIONS_ONLY', true);
define('GEF_PREVIEW_TEST_FUNCTIONS_ONLY', true);
require __DIR__ . '/remove-contact-legacy-cta.php';
require __DIR__ . '/attach-laravel-preview-panels.php';
require '/var/www/html/wp-load.php';
if (wp_get_environment_type() !== 'local') {
    fwrite(STDERR, "REFUSED: This command works only in local WordPress.\n"); exit(2);
}
$updated = 0; $protected = 0;
foreach (['contact','projects','cycles'] as $slug) {
    $post = get_page_by_path($slug, OBJECT, 'page');
    if (!$post || !in_array($post->post_status, ['publish','draft','private'], true)) {
        echo strtoupper($slug) . ": PROTECTED: page missing or unavailable.\n";
        $protected++; continue;
    }
    [$newContent,$status] = $slug === 'contact'
        ? gef_contact_strip_legacy_cta((string) $post->post_content)
        : gef_preview_replace_placeholder((string) $post->post_content,$slug);
    echo strtoupper($slug) . ': ' . strtoupper($status) . " (page #{$post->ID})\n";
    if (str_starts_with($status, 'protected') || str_contains($status, 'invalid') || str_contains($status, 'multiple')) {
        $protected++; continue;
    }
    if ($status !== 'ready' || $argv[1] === '--check') continue;
    $key = $slug === 'contact' ? '_gef_contact_cta_backup_20261229' : '_gef_laravel_bridge_backup_20261229';
    if (!metadata_exists('post', (int) $post->ID, $key)) {
        add_post_meta((int) $post->ID, $key, (string) $post->post_content, true);
    }
    wp_save_post_revision((int) $post->ID);
    $saved = wp_update_post(['ID'=>(int) $post->ID,'post_content'=>wp_slash($newContent)],true);
    if (is_wp_error($saved) || !$saved) {
        fwrite(STDERR, "FAILED: could not update {$slug}; stored backup remains.\n"); exit(1);
    }
    $updated++;
}
echo ($argv[1] === '--check' ? 'CHECK COMPLETE' : 'APPLIED')
    . ": {$updated} page(s) changed this run; {$protected} protected for manual review.\n";
