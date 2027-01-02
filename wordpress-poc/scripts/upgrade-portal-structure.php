<?php
/**
 * Update only the original seeded Documents, Community and Contact pages.
 * Real WordPress content changes are never overwritten by the default mode.
 *
 * docker compose cp ./scripts/upgrade-portal-structure.php wordpress:/tmp/gef-upgrade-portal-structure.php
 * docker compose exec -T wordpress php /tmp/gef-upgrade-portal-structure.php --check
 * docker compose exec -T wordpress php /tmp/gef-upgrade-portal-structure.php --apply
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
$mode = $argv[1] ?? '';
if (count($argv) !== 2 || !in_array($mode, ['--check', '--apply'], true)) {
    fwrite(STDERR, "Usage: php upgrade-portal-structure.php --check | --apply\n");
    exit(2);
}
if (!is_file('/var/www/html/wp-load.php')) {
    fwrite(STDERR, "STOP: Execute inside the local WordPress Docker container.\n");
    exit(3);
}
require_once '/var/www/html/wp-load.php';
$host = strtolower((string) parse_url(home_url('/'), PHP_URL_HOST));
if (wp_get_environment_type() !== 'local' || !in_array($host, ['localhost', '127.0.0.1', '::1'], true) || get_stylesheet() !== 'gef-portal') {
    fwrite(STDERR, "STOP: Only the localhost GEF WordPress theme is supported.\n");
    exit(4);
}
if (!shortcode_exists('gef_document_repository') || !shortcode_exists('gef_community_hub') || !shortcode_exists('gef_contact_hub')) {
    fwrite(STDERR, "STOP: Functional portal module is not loaded. Recreate the WordPress container with the new mu-plugin mount.\n");
    exit(5);
}

$pages = [
    'documents' => ['pattern' => 'documents-editorial.php', 'marker' => '[gef_document_repository]'],
    'community' => ['pattern' => 'community-editorial.php', 'marker' => '[gef_community_hub]'],
    'contact' => ['pattern' => 'contact-editorial.php', 'marker' => '[gef_contact_hub]'],
];

function gef_upgrade_pattern_source(string $path): string
{
    if (!is_file($path)) throw new RuntimeException('Missing pattern file: ' . $path);
    ob_start();
    try {
        require $path;
        return trim((string) ob_get_clean());
    } catch (Throwable $e) {
        ob_end_clean();
        throw $e;
    }
}
function gef_upgrade_blank(string $content): bool
{
    if (trim($content) === '') return true;
    $without = preg_replace('~<!--\s*/?wp:paragraph[^>]*-->~s', '', $content);
    $without = preg_replace('~<p(?:\s+[^>]*)?>\s*</p>~is', '', (string) $without);
    return trim((string) $without) === '';
}
$errors = 0;
$pending = [];
$custom = 0;
echo 'GEF Functional Pages / ' . strtoupper(ltrim($mode, '-')) . " / LOCAL ONLY\n";
foreach ($pages as $slug => $entry) {
    $page = get_page_by_path($slug, OBJECT, 'page');
    if (!$page instanceof WP_Post || in_array($page->post_status, ['trash', 'auto-draft'], true)) {
        echo strtoupper($slug) . ": ERROR / WordPress page not found.\n";
        $errors++;
        continue;
    }
    try {
        $legacy_path = __DIR__ . '/legacy-dcc-patterns/' . $entry['pattern'];
        $new_path = get_theme_file_path('patterns/' . $entry['pattern']);
        $legacy = gef_upgrade_pattern_source($legacy_path);
        $new = gef_upgrade_pattern_source($new_path);
    } catch (Throwable $e) {
        echo strtoupper($slug) . ': ERROR / ' . $e->getMessage() . "\n";
        $errors++;
        continue;
    }
    if (!str_contains($new, $entry['marker'])) {
        echo strtoupper($slug) . ": ERROR / Functional shortcode missing in new pattern.\n";
        $errors++;
        continue;
    }
    $current = trim((string) $page->post_content);
    if (str_contains($current, $entry['marker'])) {
        echo strtoupper($slug) . ": KEEP / Functional layout already present; no changes.\n";
        continue;
    }
    if (gef_upgrade_blank($current)) {
        $kind = 'EMPTY';
    } elseif ($current === $legacy) {
        $kind = 'UNCHANGED LEGACY';
    } else {
        $kind = 'CUSTOMIZED';
        $custom++;
        echo strtoupper($slug) . ": PROTECTED / Custom content found. Will not overwrite.\n";
        echo "  Editor option: add a Shortcode block containing " . $entry['marker'] . " to keep your content.\n";
        continue;
    }
    $pending[$slug] = ['page' => $page, 'old' => $current, 'new' => $new];
    echo strtoupper($slug) . ': READY / ' . $kind . ' page will receive functional content. Status remains ' . $page->post_status . ".\n";
}
if ($errors) {
    echo "STOP: $errors errors. No pages modified.\n";
    exit(9);
}
if ($mode === '--check') {
    echo 'CHECK PASS: ' . count($pending) . ' page(s) eligible; ' . $custom . " protected custom page(s). No changes.\n";
    exit(0);
}
$updated = 0;
foreach ($pending as $slug => $data) {
    $page = $data['page'];
    $fresh = get_post((int) $page->ID);
    if (!$fresh instanceof WP_Post || trim((string) $fresh->post_content) !== $data['old'] || $fresh->post_status !== $page->post_status) {
        echo strtoupper($slug) . ": SKIP / Page changed since preflight.\n";
        continue;
    }
    // Explicit original-content backup in addition to WordPress's normal revision history.
    if (!metadata_exists('post', $page->ID, '_gef_original_structure_backup_20261229')) {
        add_post_meta((int) $page->ID, '_gef_original_structure_backup_20261229', (string) $fresh->post_content, true);
    }
    $result = wp_update_post([
        'ID' => (int) $page->ID,
        'post_content' => wp_slash($data['new']),
        'post_status' => $page->post_status,
        'page_template' => 'page-gef-editorial',
    ], true);
    if (is_wp_error($result) || (int) $result !== (int) $page->ID) {
        echo strtoupper($slug) . ": ERROR / WordPress rejected the update.\n";
        $errors++;
        continue;
    }
    update_post_meta((int) $page->ID, '_wp_page_template', 'page-gef-editorial');
    echo strtoupper($slug) . ": UPDATED / " . get_permalink((int) $page->ID) . "\n";
    $updated++;
}
echo "RESULT: $updated updated, $custom customized page(s) protected, $errors errors.\n";
exit($errors ? 10 : 0);
