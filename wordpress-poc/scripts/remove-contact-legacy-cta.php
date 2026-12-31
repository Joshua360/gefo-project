<?php
/**
 * Remove exactly one obsolete closing CTA from the existing Contact page.
 * Guarded, repeat-safe, local-only; preserves the rest of the page verbatim.
 * Usage inside WordPress container: php /tmp/gef-remove-contact-cta.php --check|--apply
 */
declare(strict_types=1);

function gef_contact_strip_legacy_cta(string $content): array
{
    $needle = 'Explore the work. Share the knowledge.';
    if (!str_contains($content, $needle)) {
        return [$content, 'already_removed'];
    }
    $re = '~<!--\s*(/?)wp:group(?:\s+\{[^\n]*?\})?\s*(/?)-->~';
    if (!preg_match_all($re, $content, $matches, PREG_OFFSET_CAPTURE)) {
        return [$content, 'unknown_structure'];
    }
    $stack = [];
    $matchesFound = [];
    foreach ($matches[0] as $i => $match) {
        [$text, $offset] = $match;
        $closing = $matches[1][$i][0] === '/';
        $selfClosing = $matches[2][$i][0] === '/';
        if ($closing) {
            $start = array_pop($stack);
            if ($start === null) return [$content, 'malformed_blocks'];
            if (str_contains($start['tag'], 'gef-dcc-bottom')) {
                $end = $offset + strlen($text);
                $section = substr($content, $start['at'], $end - $start['at']);
                if (str_contains($section, $needle)) {
                    $matchesFound[] = [$start['at'], $end];
                }
            }
            continue;
        }
        if (!$selfClosing) {
            $stack[] = ['at' => $offset, 'tag' => $text];
        }
    }
    if (count($matchesFound) !== 1) {
        return [$content, count($matchesFound) === 0 ? 'protected_custom_content' : 'multiple_matches'];
    }
    [$start, $end] = $matchesFound[0];
    $updated = substr($content, 0, $start) . substr($content, $end);
    if (str_contains($updated, $needle)
        || substr_count($updated, '[gef_contact_hub]') !== substr_count($content, '[gef_contact_hub]')) {
        return [$content, 'safety_check_failed'];
    }
    return [$updated, 'ready'];
}

if (defined('GEF_CTA_TEST_FUNCTIONS_ONLY')) {
    return;
}

if (PHP_SAPI !== 'cli' || !in_array($argv[1] ?? '', ['--check', '--apply'], true)) {
    fwrite(STDERR, "Usage: php remove-contact-legacy-cta.php --check|--apply\n");
    exit(2);
}
require_once '/var/www/html/wp-load.php';
if (wp_get_environment_type() !== 'local') {
    fwrite(STDERR, "REFUSED: local WordPress only.\n");
    exit(2);
}
$page = get_page_by_path('contact', OBJECT, 'page');
if (!$page || !in_array($page->post_status, ['publish', 'draft', 'private'], true)) {
    fwrite(STDERR, "REFUSED: Contact page not found or unavailable.\n");
    exit(2);
}
[$updated, $status] = gef_contact_strip_legacy_cta((string) $page->post_content);
echo 'CONTACT: ' . strtoupper($status) . ' (page #' . (int) $page->ID . ")\n";
if ($status === 'already_removed') exit(0);
if ($status !== 'ready') exit(2);
if ($argv[1] === '--check') {
    echo "CHECK PASS: remove only the legacy closing CTA; all other content is preserved.\n";
    exit(0);
}
$original = (string) $page->post_content;
$backupKey = '_gef_contact_cta_backup_20261229';
if (!metadata_exists('post', (int) $page->ID, $backupKey)) {
    add_post_meta((int) $page->ID, $backupKey, $original, true);
}
wp_save_post_revision((int) $page->ID);
$result = wp_update_post(['ID' => (int) $page->ID, 'post_content' => wp_slash($updated)], true);
if (is_wp_error($result) || !$result) {
    fwrite(STDERR, "ERROR: Contact page update failed; backup remains available.\n");
    exit(1);
}
echo "UPDATED: obsolete CTA removed. Contact form and all other page content preserved.\n";
