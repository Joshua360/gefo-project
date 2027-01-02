<?php
/**
 * Opt-in, one-time WordPress About page seeder for Docker CLI use only.
 * Never overwrites an existing About page or publishes to non-local environments.
 * Invocation: docker compose cp scripts/seed-about.php wordpress:/tmp/gef-seed-about.php
 *             docker compose exec -T wordpress php /tmp/gef-seed-about.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once '/var/www/html/wp-load.php';

if (!function_exists('wp_get_environment_type') || wp_get_environment_type() !== 'local') {
    fwrite(STDERR, "STOP: Only for the local WordPress proof of concept.\n");
    exit(2);
}

if (get_stylesheet() !== 'gef-portal') {
    fwrite(STDERR, "STOP: Activate the GEF Portal Proof of Concept theme first.\n");
    exit(3);
}

if (get_page_by_path('about', OBJECT, 'page')) {
    echo "UNCHANGED: An About page already exists. Edit it normally in Pages, or insert the GEF - Complete About Page pattern manually.\n";
    exit(0);
}

$pattern = get_theme_file_path('patterns/about-complete.php');
if (!is_file($pattern)) {
    fwrite(STDERR, "STOP: About pattern is missing from the active theme.\n");
    exit(4);
}

ob_start();
require $pattern;
$content = trim((string) ob_get_clean());
if ($content === '' || !str_contains($content, '<!-- wp:group')) {
    fwrite(STDERR, "STOP: Could not render the About pattern.\n");
    exit(5);
}

$adminIds = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
$authorId = (int) ($adminIds[0] ?? 0);
if ($authorId <= 0) {
    fwrite(STDERR, "STOP: Create a WordPress administrator first.\n");
    exit(7);
}

$pageId = wp_insert_post([
    'post_author' => $authorId,
    'post_type' => 'page',
    'post_title' => 'About GEF in Kenya',
    'post_name' => 'about',
    'post_content' => $content,
    'post_excerpt' => 'GEF initiatives, project information, and environmental priorities in Kenya.',
    'post_status' => 'publish',
], true);

if (is_wp_error($pageId)) {
    fwrite(STDERR, 'ERROR: '.$pageId->get_error_message()."\n");
    exit(6);
}

echo "CREATED: About page #{$pageId}\n";
echo "PUBLIC URL: ".get_permalink($pageId)."\n";
echo "EDIT URL: ".admin_url('post.php?post='.$pageId.'&action=edit')."\n";
echo "EDIT -> UPDATE: Changes appear immediately on the WordPress test site.\n";
