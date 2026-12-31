<?php
/**
 * Local-only safe update of the original GEF Cycles and Projects placeholder
 * sections to WordPress ↔ Laravel preview Shortcode blocks.
 * Existing unrelated Gutenberg blocks are preserved verbatim.
 */
declare(strict_types=1);

function gef_preview_replace_placeholder(string $content, string $slug): array
{
    $shortcode = $slug === 'projects' ? '[gef_laravel_projects]' : '[gef_laravel_cycles]';
    $expected = $slug === 'projects'
        ? 'Project information, in one place.'
        : 'A growing reference for Kenya\'s GEF portfolio.';
    if (str_contains($content, $shortcode)) return [$content, 'already_connected'];
    $startTag = '<!-- wp:group {"align":"wide","className":"gef-ep-note","layout":{"type":"constrained"}} -->';
    $start = strpos($content, $startTag);
    if ($start === false) return [$content, 'protected_no_placeholder'];

    // Group-specific balanced-block scan; strings outside the target block are
    // never parsed, reformatted or changed.
    $tags = [];
    preg_match_all('~<!--\s*(/?)wp:group(?:\s+\{[^\n]*?\})?\s*(/?)-->~', $content, $matches, PREG_OFFSET_CAPTURE);
    $depth = 0;
    $end = null;
    foreach ($matches[0] as $i => $part) {
        [$token, $at] = $part;
        if ($at < $start) continue;
        $closing = $matches[1][$i][0] === '/';
        $selfClosing = $matches[2][$i][0] === '/';
        if ($closing) {
            $depth--;
            if ($depth === 0) { $end = $at + strlen($token); break; }
            if ($depth < 0) return [$content, 'invalid_blocks'];
        } elseif (!$selfClosing) {
            $depth++;
        }
    }
    if ($end === null) return [$content, 'invalid_blocks'];
    $placeholder = substr($content, $start, $end - $start);
    if (!str_contains($placeholder, $expected)) {
        return [$content, 'protected_edited_placeholder'];
    }
    $panel = "<!-- wp:group {\"align\":\"wide\",\"className\":\"gef-bridge-region\",\"layout\":{\"type\":\"constrained\"}} -->\n"
        . '<div class="wp-block-group alignwide gef-bridge-region">'
        . "<!-- wp:shortcode -->\n" . $shortcode . "\n<!-- /wp:shortcode -->"
        . "</div><!-- /wp:group -->";
    $updated = substr($content, 0, $start) . $panel . substr($content, $end);
    if (substr_count($updated, $shortcode) !== 1) return [$content, 'safety_check_failed'];
    return [$updated, 'ready'];
}

if (defined('GEF_PREVIEW_TEST_FUNCTIONS_ONLY')) return;
if (PHP_SAPI !== 'cli' || !in_array($argv[1] ?? '', ['--check','--apply'], true)) {
    fwrite(STDERR, "Usage: php attach-laravel-preview-panels.php --check|--apply\n"); exit(2);
}
require '/var/www/html/wp-load.php';
if (wp_get_environment_type() !== 'local') {
    fwrite(STDERR, "REFUSED: local WordPress only.\n"); exit(2);
}
$updatedCount = 0;
foreach (['projects', 'cycles'] as $slug) {
    $page = get_page_by_path($slug, OBJECT, 'page');
    if (!$page) { echo strtoupper($slug) . ": PROTECTED (page missing).\n"; continue; }
    [$newContent, $status] = gef_preview_replace_placeholder((string) $page->post_content, $slug);
    echo strtoupper($slug) . ': ' . strtoupper($status) . " (page #{$page->ID})\n";
    if ($status !== 'ready' || $argv[1] === '--check') continue;
    $key = '_gef_laravel_bridge_backup_20261229';
    if (!metadata_exists('post', (int) $page->ID, $key)) {
        add_post_meta((int) $page->ID, $key, (string) $page->post_content, true);
    }
    wp_save_post_revision((int) $page->ID);
    $result = wp_update_post(['ID' => (int) $page->ID, 'post_content' => wp_slash($newContent)], true);
    if (is_wp_error($result) || !$result) {
        fwrite(STDERR, "ERROR: Could not update {$slug}; existing content remains backed up.\n"); exit(1);
    }
    $updatedCount++;
}
echo ($argv[1] === '--check' ? 'CHECK COMPLETE: ' : 'APPLIED: ') . $updatedCount . " page(s) updated in this run.\n";
