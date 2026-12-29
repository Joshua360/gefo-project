<?php
/**
 * GEF WordPress News / Gallery local-only setup.
 * php /tmp/gef-setup-news-gallery.php --check
 * php /tmp/gef-setup-news-gallery.php --apply
 *
 * News is displayed by the theme's home.html (Posts page) or page-news.html
 * (if no Posts page has been assigned). This script only populates a truly
 * empty Gallery page and does not change user settings or existing posts.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}
$args = array_slice($_SERVER['argv'] ?? [], 1);
if (count($args) !== 1 || !in_array($args[0], ['--check', '--apply'], true)) {
    fwrite(STDERR, "Usage: php /tmp/gef-setup-news-gallery.php --check | --apply\n");
    exit(2);
}
$apply = $args[0] === '--apply';
$bootstrap = '/var/www/html/wp-load.php';
if (!is_file($bootstrap)) {
    fwrite(STDERR, "STOP: The WordPress bootstrap file does not exist.\n");
    exit(3);
}
require_once $bootstrap;
if (!function_exists('wp_get_environment_type') || wp_get_environment_type() !== 'local'
    || !in_array(strtolower((string) parse_url(home_url('/'), PHP_URL_HOST)), ['localhost', '127.0.0.1', '::1'], true)) {
    fwrite(STDERR, "STOP: Only a locally hosted WordPress site is supported.\n");
    exit(4);
}
if (get_stylesheet() !== 'gef-portal' || !is_file(get_theme_file_path('templates/home.html'))
    || !is_file(get_theme_file_path('patterns/gallery-editorial.php'))
    || !is_file(get_theme_file_path('templates/page-gef-editorial.html'))) {
    fwrite(STDERR, "STOP: Activate the GEF theme and install the News/Gallery files first.\n");
    exit(5);
}

$home = get_page_by_path('home', OBJECT, 'page');
$news = get_page_by_path('news', OBJECT, 'page');
$gallery = get_page_by_path('gallery', OBJECT, 'page');
$front = (int) get_option('page_on_front', 0);
$posts = (int) get_option('page_for_posts', 0);
$frontMode = (string) get_option('show_on_front', 'posts');
$errors = 0;
echo "GEF WordPress News / Gallery: " . ($apply ? 'APPLY' : 'CHECK') . " (LOCAL ONLY)\n";
if ($home instanceof WP_Post && $frontMode === 'page' && $front === (int) $home->ID) {
    echo "HOME: Your existing Home page is the static front page.\n";
} else {
    echo "NOTICE: Settings > Reading should use 'A static page' = Home. We have not changed it.\n";
}
if ($news instanceof WP_Post && !in_array((string)$news->post_status, ['trash', 'auto-draft'], true)) {
    if ($posts === (int) $news->ID) {
        echo "NEWS: Configured as Posts page — new home.html template will show published articles.\n";
    } elseif ($posts === 0) {
        echo "NEWS: Not assigned as Posts page — new page-news.html template will show published articles.\n";
        echo "TIP: Optionally select News under Settings > Reading > Posts page.\n";
    } else {
        echo "NEWS: Another page is assigned as Posts page. News still has a posts grid via page-news.html.\n";
    }
    echo "NEWS: Your articles and News page content are unchanged.\n";
} else {
    echo "ERROR: News page not found. The script never creates or replaces it.\n";
    $errors++;
}
if (!($gallery instanceof WP_Post) || in_array((string)$gallery->post_status, ['trash', 'auto-draft'], true)) {
    echo "ERROR: Gallery page not found. Create it manually as /gallery/ first.\n";
    $errors++;
} else {
    $current = trim((string)$gallery->post_content);
    $already = str_contains($current, 'gef-gallery-page');
    $empty = $current === '' || preg_match('~\A(?:\s*<!--[^>]+-->\s*|\s*<p(?:\s+[^>]*)?>\s*</p>\s*)+\z~s', $current) === 1;
    if ($already) {
        echo "GALLERY: KEEP — GEF gallery already present. Existing edits preserved.\n";
    } elseif (!$empty) {
        echo "GALLERY: SKIP — existing content is protected. No changes.\n";
        echo "TIP: You can manually insert the 'GEF | Gallery Editorial Landing' pattern without losing content.\n";
    } else {
        $pattern = get_theme_file_path('patterns/gallery-editorial.php');
        ob_start();
        try {
            require $pattern;
            $content = trim((string)ob_get_clean());
        } catch (Throwable $exception) {
            ob_end_clean();
            echo "ERROR: Gallery pattern could not be rendered.\n";
            $errors++;
            $content = '';
        }
        if ($content !== '' && (!str_contains($content, 'gef-gallery-page')
                || !str_contains($content, '<!-- wp:gallery')
                || !str_contains($content, '<!-- wp:image'))) {
            echo "ERROR: Gallery layout is incomplete.\n";
            $errors++;
        } elseif ($content !== '' && !$apply) {
            echo "GALLERY: READY — empty page can receive the editable photo gallery.\n";
        } elseif ($content !== '') {
            $saved = wp_update_post([
                'ID' => (int) $gallery->ID,
                'post_content' => $content,
                'post_status' => 'publish',
                'page_template' => 'page-gef-editorial',
            ], true);
            if (is_wp_error($saved) || (int)$saved !== (int)$gallery->ID) {
                echo "ERROR: WordPress failed to save Gallery.\n";
                $errors++;
            } else {
                update_post_meta((int) $gallery->ID, '_wp_page_template', 'page-gef-editorial');
                $checkPost = get_post((int)$gallery->ID);
                if (!$checkPost || !str_contains((string)$checkPost->post_content, 'gef-gallery-page')) {
                    echo "ERROR: Gallery post-save verification failed. Please inspect the page.\n";
                    $errors++;
                } else {
                    echo "GALLERY: UPDATED — Gutenberg page published. Your menu and media are unchanged.\n";
                }
            }
        }
    }
}
echo $errors ? "RESULT: $errors error(s); other content preserved.\n" : "RESULT: OK. No existing post or menu was overwritten.\n";
exit($errors ? 9 : 0);
