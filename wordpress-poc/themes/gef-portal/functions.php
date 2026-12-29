<?php
/**
 * GEF Portal proof-of-concept theme helpers.
 * Theme code only; no Laravel or WordPress routing modifications.
 */

defined('ABSPATH') || exit;

add_action('wp_enqueue_scripts', static function (): void {
    wp_enqueue_style(
        'gef-portal-theme',
        get_stylesheet_uri(),
        [],
        (string) wp_get_theme()->get('Version')
    );
});

add_action('wp_enqueue_scripts', static function (): void {
    $editorial_file = get_theme_file_path('assets/css/editorial.css');
    wp_enqueue_style(
        'gef-portal-editorial',
        get_theme_file_uri('assets/css/editorial.css'),
        ['gef-portal-theme'],
        is_file($editorial_file) ? (string) filemtime($editorial_file) : (string) wp_get_theme()->get('Version')
    );
});

add_action('after_setup_theme', static function (): void {
    add_theme_support('editor-styles');
    add_editor_style(['style.css', 'assets/css/editorial.css']);
});

// Scopable Gutenberg homepage styling, kept separate from the existing About design.
add_action('wp_enqueue_scripts', static function (): void {
    $path = get_theme_file_path('assets/css/home.css');
    wp_enqueue_style(
        'gef-portal-home',
        get_theme_file_uri('assets/css/home.css'),
        ['gef-portal-editorial'],
        is_file($path) ? (string) filemtime($path) : (string) wp_get_theme()->get('Version')
    );
});

add_action('after_setup_theme', static function (): void {
    add_editor_style('assets/css/home.css');
}, 20);


/**
 * Use WordPress Site Identity as the sole source of logo imagery.
 * Gutenberg stores this attachment in the site_logo option; WordPress's
 * own get_custom_logo() resolves it through the theme-mod compatibility filter.
 */
add_action('after_setup_theme', static function (): void {
    add_theme_support('custom-logo', [
        'width' => 260,
        'height' => 90,
        'flex-width' => true,
        'flex-height' => true,
    ]);
});

/**
 * Compatibility for Site Editor customizations saved in wp_template_part.
 * Such user-edited headers override parts/header.html; instead of overwriting
 * the editor's navigation and styling, add the configured logo to its rendered
 * branding group when the old header lacks the Site Logo block.
 *
 * This is render-only and never modifies post content or database records.
 */
add_filter('render_block_core/template-part', static function (string $html, array $parsed_block): string {
    if (($parsed_block['attrs']['slug'] ?? '') !== 'header') {
        return $html;
    }
    if (!str_contains($html, 'gef-branding') || str_contains($html, 'wp-block-site-logo')) {
        return $html;
    }

    $saved_logo = get_custom_logo();
    if ($saved_logo === '') {
        return $html;
    }

    // Only insert into the existing GEF branding group; leave menus and all
    // unrelated header content untouched. WordPress handles logo URL/alt safely.
    $logo = '<div class="wp-block-site-logo gef-site-logo-runtime">' . $saved_logo . '</div>';
    $result = preg_replace_callback(
        '~<div\\b[^>]*\\bclass=["\'][^"\']*(?<![\\w-])gef-branding(?![\\w-])[^"\']*["\'][^>]*>~i',
        static fn (array $match): string => $match[0] . $logo,
        $html,
        1
    );

    return is_string($result) ? $result : $html;
}, 10, 2);


/**
 * Shared 90%-width site shell and the native Gutenberg Cycles/Projects
 * landing-page styling. These styles are loaded last so the width rule also
 * applies to site-editor-customized headers and saved page content.
 */
add_action('wp_enqueue_scripts', static function (): void {
    foreach ([
        'gef-portal-site-layout' => ['assets/css/site-layout.css', 'gef-portal-home'],
        'gef-portal-inner-pages' => ['assets/css/inner-pages.css', 'gef-portal-site-layout'],
    ] as $handle => [$relative, $dependency]) {
        $path = get_theme_file_path($relative);
        if (!is_file($path)) {
            continue;
        }
        wp_enqueue_style(
            $handle,
            get_theme_file_uri($relative),
            [$dependency],
            (string) filemtime($path)
        );
    }
}, 50);

add_action('after_setup_theme', static function (): void {
    add_editor_style(['assets/css/site-layout.css', 'assets/css/inner-pages.css']);
}, 40);

/**
 * News/insights and the native Gutenberg photo gallery.
 * This only adds presentation styles; it never modifies posts or media records.
 */
add_action('wp_enqueue_scripts', static function (): void {
    $relative = 'assets/css/news-gallery.css';
    $path = get_theme_file_path($relative);
    if (is_file($path)) {
        wp_enqueue_style(
            'gef-portal-news-gallery',
            get_theme_file_uri($relative),
            ['gef-portal-inner-pages'],
            (string) filemtime($path)
        );
    }
}, 60);

add_action('after_setup_theme', static function (): void {
    add_editor_style('assets/css/news-gallery.css');
}, 50);

/**
 * Documents, Community and Contact Gutenberg landing pages.
 * Scoped styles avoid changing Home, News, Gallery or saved Site Editor parts.
 */
add_action('wp_enqueue_scripts', static function (): void {
    $relative = 'assets/css/documents-community-contact.css';
    $path = get_theme_file_path($relative);
    if (is_file($path)) {
        wp_enqueue_style(
            'gef-portal-documents-community-contact',
            get_theme_file_uri($relative),
            ['gef-portal-news-gallery'],
            (string) filemtime($path)
        );
    }
}, 70);

add_action('after_setup_theme', static function (): void {
    add_editor_style('assets/css/documents-community-contact.css');
}, 60);

/** The functional portal search, repository and participation panels use dedicated styling. */
add_action('wp_enqueue_scripts', static function (): void {
    $relative = 'assets/css/portal-features.css';
    $path = get_theme_file_path($relative);
    if (is_file($path)) {
        wp_enqueue_style('gef-portal-features', get_theme_file_uri($relative),
            ['gef-portal-documents-community-contact'], (string) filemtime($path));
    }
}, 80);

add_action('after_setup_theme', static function (): void {
    add_editor_style('assets/css/portal-features.css');
}, 70);

/**
 * GEF header brand sizing and the new Manrope headline treatment.
 * The font falls back to the visitor's system sans serif if Google Fonts
 * cannot load; no third-party font files are bundled with the theme.
 */
add_action('wp_enqueue_scripts', static function (): void {
    wp_enqueue_style(
        'gef-portal-headline-font',
        'https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap',
        [],
        null
    );

    $relative = 'assets/css/brand-refresh.css';
    $path = get_theme_file_path($relative);
    if (is_file($path)) {
        wp_enqueue_style('gef-portal-brand-refresh', get_theme_file_uri($relative),
            ['gef-portal-features', 'gef-portal-headline-font'], (string) filemtime($path));
    }
}, 90);

add_action('enqueue_block_editor_assets', static function (): void {
    wp_enqueue_style('gef-portal-headline-font-editor',
        'https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap',
        [], null);
});

add_action('after_setup_theme', static function (): void {
    add_editor_style('assets/css/brand-refresh.css');
}, 80);

/**
 * Branded CMS sign-in and per-user authenticator-app verification.
 * Intentionally belongs to this GEF theme (not a separate plugin).
 * Core WordPress accounts, permissions and session cookies remain authoritative.
 */
require_once get_theme_file_path('inc/gef-theme-auth.php');
