<?php
/**
 * GEF WordPress / Local-only Documents, Community and Contact setup.
 *
 * Usage inside Docker:
 *   php /tmp/gef-setup-final-pages.php --check
 *   php /tmp/gef-setup-final-pages.php --apply
 *
 * Only populates existing, genuinely empty WordPress pages. It does NOT
 * create pages, update existing body content, modify menus, configure mail,
 * or touch the Laravel application.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
$args = array_slice($_SERVER['argv'] ?? [], 1);
if (count($args) !== 1 || !in_array($args[0], ['--check', '--apply'], true)) {
    fwrite(STDERR, "Usage: php /tmp/gef-setup-final-pages.php --check | --apply\n");
    exit(2);
}
$apply = $args[0] === '--apply';
$bootstrap = '/var/www/html/wp-load.php';
if (!is_file($bootstrap)) {
    fwrite(STDERR, "STOP: WordPress bootstrap is not available. Run this inside the local WordPress Docker container.\n");
    exit(3);
}
require_once $bootstrap;

$host = strtolower((string) parse_url(home_url('/'), PHP_URL_HOST));
if (!function_exists('wp_get_environment_type') || wp_get_environment_type() !== 'local'
    || !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
    fwrite(STDERR, "STOP: This setup only operates on the localhost WordPress proof of concept.\n");
    exit(4);
}
if (get_stylesheet() !== 'gef-portal'
    || !is_file(get_theme_file_path('templates/page-gef-editorial.html'))
    || !is_file(get_theme_file_path('assets/css/documents-community-contact.css'))) {
    fwrite(STDERR, "STOP: Activate the GEF theme and install the final-page design files first.\n");
    exit(5);
}

$pages = [
    'documents' => ['label' => 'Documents', 'pattern' => 'documents-editorial.php', 'marker' => 'gef-documents-page'],
    'community' => ['label' => 'Community', 'pattern' => 'community-editorial.php', 'marker' => 'gef-community-page'],
    'contact' => ['label' => 'Contact', 'pattern' => 'contact-editorial.php', 'marker' => 'gef-contact-page'],
];
/**
 * Empty Gutenberg paragraph placeholders are treated as blank; any real text,
 * image, file, custom HTML or other block counts as user content and is kept.
 */
function gef_final_page_is_empty(string $content): bool
{
    if (trim($content) === '') return true;
    $withoutEmptyParagraphComments = preg_replace('~<!--\s*/?wp:paragraph[^>]*-->~s', '', $content);
    $withoutEmptyParagraphs = preg_replace('~<p(?:\s+[^>]*)?>\s*</p>~is', '', $withoutEmptyParagraphComments);
    return trim((string) $withoutEmptyParagraphs) === '';
}
$errors = 0;
$ready = [];

echo 'GEF WordPress final pages — '.($apply ? 'APPLY' : 'CHECK')." (LOCAL ONLY)\n";

foreach ($pages as $slug => $entry) {
    $page = get_page_by_path($slug, OBJECT, 'page');
    if (!($page instanceof WP_Post) || in_array($page->post_status, ['trash', 'auto-draft'], true)) {
        echo strtoupper($slug).": ERROR — page not found. Create the page in WordPress first; nothing will be created automatically.\n";
        $errors++;
        continue;
    }
    $existing = trim((string)$page->post_content);
    if (str_contains($existing, $entry['marker'])) {
        echo strtoupper($slug).": KEEP — GEF layout is already present; your edits are preserved.\n";
        continue;
    }
    if (!gef_final_page_is_empty($existing)) {
        echo strtoupper($slug).": SKIP — existing page content is protected; no overwrite.\n";
        echo "  To use the design without removing your work, insert the appropriate GEF pattern in the WordPress page editor.\n";
        continue;
    }

    $path = get_theme_file_path('patterns/'.$entry['pattern']);
    if (!is_file($path)) {
        echo strtoupper($slug).": ERROR — the matching Gutenberg pattern is missing.\n";
        $errors++;
        continue;
    }
    ob_start();
    try {
        require $path;
        $content = trim((string) ob_get_clean());
    } catch (Throwable $e) {
        ob_end_clean();
        echo strtoupper($slug).": ERROR — pattern failed to render: ".$e->getMessage()."\n";
        $errors++;
        continue;
    }
    if ($content === '' || !str_contains($content, $entry['marker'])
        || !str_contains($content, '<!-- wp:group')
        || !str_contains($content, '<!-- wp:heading')) {
        echo strtoupper($slug).": ERROR — pattern is empty or incomplete.\n";
        $errors++;
        continue;
    }
    $ready[$slug] = ['page' => $page, 'content' => $content];
    echo strtoupper($slug).': READY — empty page can receive the Gutenberg design';
    if ($page->post_status !== 'publish') {
        echo ' (current status: '.$page->post_status.'; status will be preserved)';
    }
    echo ".\n";
}

if ($errors > 0) {
    echo "RESULT: STOP — $errors issue(s) must be addressed. No content was changed.\n";
    exit(9);
}
if (!$apply) {
    echo 'RESULT: CHECK PASS — '.count($ready)." empty page(s) eligible. This run made no changes.\n";
    exit(0);
}

$updated = 0;
foreach ($ready as $slug => $entry) {
    $page = $entry['page'];
    // Recheck immediately before saving, protecting another editor's work.
    $fresh = get_post((int)$page->ID);
    if (!($fresh instanceof WP_Post)
        || !gef_final_page_is_empty((string)$fresh->post_content)
        || $fresh->post_status !== $page->post_status) {
        echo strtoupper($slug).": SKIP — page changed after preflight; current content protected.\n";
        continue;
    }
    $saved = wp_update_post([
        'ID' => (int)$page->ID,
        'post_content' => $entry['content'],
        'post_status' => $page->post_status,
        'page_template' => 'page-gef-editorial',
    ], true);
    if (is_wp_error($saved) || (int)$saved !== (int)$page->ID) {
        echo strtoupper($slug).": ERROR — WordPress could not save the page.\n";
        $errors++;
        continue;
    }
    update_post_meta((int)$page->ID, '_wp_page_template', 'page-gef-editorial');
    $check = get_post((int)$page->ID);
    if (!($check instanceof WP_Post) || !str_contains((string)$check->post_content, $pages[$slug]['marker'])) {
        echo strtoupper($slug).": ERROR — post-save verification failed; check the page in WordPress.\n";
        $errors++;
        continue;
    }
    $updated++;
    echo strtoupper($slug).": INSTALLED — Gutenberg content inserted. Status: ".$check->post_status.". URL: ".get_permalink((int)$page->ID)."\n";
}
echo "RESULT: $updated page(s) updated; $errors error(s). Other pages, posts, logo, navigation and media were not changed.\n";
exit($errors ? 10 : 0);
