<?php
/**
 * Local WordPress GEF landing page installer.
 *   php /tmp/gef-setup-cycles-projects.php --check
 *   php /tmp/gef-setup-cycles-projects.php --apply
 *   php /tmp/gef-setup-cycles-projects.php --apply --fix-home-about-link
 *
 * Creates no new pages; fills the existing empty Cycles and Projects pages.
 * Home content is never changed unless a targeted button-link correction is
 * explicitly requested. No Laravel files, menus, WordPress options or other
 * page content are altered.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
$args = array_slice($_SERVER['argv'] ?? [], 1);
foreach ($args as $arg) {
    if (!in_array($arg, ['--check', '--apply', '--fix-home-about-link'], true)) {
        fwrite(STDERR, "Usage: php /tmp/gef-setup-cycles-projects.php --check | --apply [--fix-home-about-link]\n");
        exit(2);
    }
}
$check = in_array('--check', $args, true);
$apply = in_array('--apply', $args, true);
$fixHomeLink = in_array('--fix-home-about-link', $args, true);
if ($check === $apply || ($fixHomeLink && !$apply)) {
    fwrite(STDERR, "Use --check OR --apply; --fix-home-about-link requires --apply.\n");
    exit(2);
}

$bootstrap = '/var/www/html/wp-load.php';
if (!is_file($bootstrap)) {
    fwrite(STDERR, "STOP: WordPress bootstrap is unavailable in this container.\n");
    exit(3);
}
require_once $bootstrap;
if (!function_exists('wp_get_environment_type') || wp_get_environment_type() !== 'local') {
    fwrite(STDERR, "STOP: This script only runs in WordPress local environment.\n");
    exit(4);
}
$siteHost = strtolower((string) parse_url(home_url('/'), PHP_URL_HOST));
if (!in_array($siteHost, ['localhost', '127.0.0.1', '::1'], true)) {
    fwrite(STDERR, "STOP: WordPress Home URL must be localhost.\n");
    exit(5);
}
if (get_stylesheet() !== 'gef-portal') {
    fwrite(STDERR, "STOP: Activate the GEF Portal Proof of Concept theme first.\n");
    exit(6);
}
if (!is_file(get_theme_file_path('templates/page-gef-editorial.html'))) {
    fwrite(STDERR, "STOP: Install the latest GEF theme patch before running this script.\n");
    exit(7);
}

$pages = [
    'cycles' => ['pattern' => 'cycles-editorial.php', 'marker' => 'gef-cycles-page'],
    'projects' => ['pattern' => 'projects-editorial.php', 'marker' => 'gef-projects-page'],
];
$changes = 0;
$skipped = 0;
$errors = 0;
echo "GEF WordPress: Cycles / Projects setup (local only)\n";

foreach ($pages as $slug => $definition) {
    $page = get_page_by_path($slug, OBJECT, 'page');
    if (!$page || (string) $page->post_type !== 'page' || in_array((string) $page->post_status, ['trash', 'auto-draft'], true)) {
        echo "SKIP: /$slug/ — existing page not found, or it is in Trash. Create it manually in WordPress first.\n";
        $errors++;
        continue;
    }
    $current = trim((string) $page->post_content);
    if (str_contains($current, $definition['marker'])) {
        echo "KEEP: /$slug/ — GEF design already present; keeping your edits.\n";
        $skipped++;
        continue;
    }
    $isEmpty = $current === ''
        || preg_match('~\A(?:\s*<!--[^>]+-->\s*|\s*<p(?:\s+[^>]*)?>\s*</p>\s*)+\z~s', $current) === 1;
    if (!$isEmpty) {
        echo "SKIP: /$slug/ — existing editorial content protected; nothing overwritten.\n";
        $skipped++;
        continue;
    }
    $patternFile = get_theme_file_path('patterns/'.$definition['pattern']);
    if (!is_file($patternFile)) {
        echo "ERROR: /$slug/ — theme pattern missing.\n";
        $errors++;
        continue;
    }
    ob_start();
    try {
        require $patternFile;
        $content = trim((string) ob_get_clean());
    } catch (Throwable $exception) {
        ob_end_clean();
        echo "ERROR: /$slug/ — cannot load theme pattern: ".$exception->getMessage()."\n";
        $errors++;
        continue;
    }
    if (strlen($content) < 2000 || !str_contains($content, $definition['marker'])
        || !str_contains($content, '<!-- wp:columns') || !str_contains($content, '<!-- wp:heading')) {
        echo "ERROR: /$slug/ — theme pattern incomplete.\n";
        $errors++;
        continue;
    }
    if ($check) {
        echo "READY: /$slug/ — empty; will insert editable Gutenberg layout and publish.\n";
        continue;
    }
    $result = wp_update_post([
        'ID' => (int) $page->ID,
        'post_content' => $content,
        'post_status' => 'publish',
        'page_template' => 'page-gef-editorial',
    ], true);
    if (is_wp_error($result) || (int) $result !== (int) $page->ID) {
        echo "ERROR: /$slug/ — WordPress could not save page.\n";
        $errors++;
        continue;
    }
    update_post_meta((int) $page->ID, '_wp_page_template', 'page-gef-editorial');
    $saved = get_post((int) $page->ID);
    if (!$saved || !str_contains((string) $saved->post_content, $definition['marker'])) {
        echo "ERROR: /$slug/ — verification failed; inspect this page.\n";
        $errors++;
        continue;
    }
    echo "UPDATED: /$slug/ — new Gutenberg layout published.\n";
    $changes++;
}

// The default Home pattern already links 'About the portal' to /about/.
// Inspect the *stored* post_content, which may have been edited in Gutenberg.
$home = get_page_by_path('home', OBJECT, 'page');
$about = get_page_by_path('about', OBJECT, 'page');
if ($home && $about) {
    $homeContent = (string) $home->post_content;
    $expectedHref = home_url('/about/');
    $linkPattern = '~<a\b[^>]*>\s*About the portal\s*</a>~iu';
    $matches = [];
    $count = preg_match_all($linkPattern, $homeContent, $matches);
    if ($count === 1) {
        $anchor = (string) $matches[0][0];
        preg_match('~\bhref=(?:"([^"]*)"|\x27([^\x27]*)\x27)~i', $anchor, $linkMatches);
        $href = html_entity_decode((string) ($linkMatches[1] ?? $linkMatches[2] ?? ''), ENT_QUOTES | ENT_HTML5);
        if (rtrim($href, '/') === rtrim($expectedHref, '/')) {
            echo "HOME BUTTON: Already links to About. No action needed.\n";
        } elseif ($check || !$fixHomeLink) {
            echo "HOME BUTTON: Different URL detected. To correct only this link, rerun with --apply --fix-home-about-link.\n";
        } else {
            $replacement = preg_replace('~\bhref=(?:"[^"]*"|\x27[^\x27]*\x27)~i', 'href="'.esc_url($expectedHref).'"', $anchor, 1, $replacements);
            if ($replacements === 1 && is_string($replacement)) {
                $updated = str_replace($anchor, $replacement, $homeContent);
                $result = wp_update_post(['ID' => (int) $home->ID, 'post_content' => $updated], true);
                if (!is_wp_error($result) && (int) $result === (int) $home->ID) {
                    echo "HOME BUTTON: Corrected link to ".$expectedHref."\n";
                    $changes++;
                } else {
                    echo "ERROR: Home button link could not be updated.\n";
                    $errors++;
                }
            } else {
                echo "SKIP: Home button HTML was not recognized. No Home changes.\n";
            }
        }
    } elseif ($count === 0) {
        echo "HOME BUTTON: No exact 'About the portal' button found; Home unchanged.\n";
    } else {
        echo "HOME BUTTON: Multiple matching buttons found; Home unchanged for safety.\n";
    }
} else {
    echo "HOME BUTTON: Home or About page not found, so no link checks were made.\n";
}
echo "RESULT: ".($check ? 'CHECK ONLY' : $changes.' change(s)')."; protected/skipped: $skipped; errors: $errors\n";
exit($errors ? 9 : 0);
