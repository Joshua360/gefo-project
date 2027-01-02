<?php
/**
 * Plugin Name: GEF Local Gateway URL Compatibility
 * Description: Read-only rendering compatibility while testing WordPress at /portal behind the local proxy.
 * Version: 0.1.0
 *
 * Never rewrites stored Gutenberg content, attachment metadata or site URL options.
 */

defined('ABSPATH') || exit;

if (($_SERVER['HTTP_X_GEF_LOCAL_GATEWAY'] ?? '') !== '1') {
    return;
}

/**
 * Existing Gutenberg blocks and Navigation items may have been saved when
 * WordPress was running at http://localhost:8090 (or with root-relative links).
 * Rewrite their *rendered* HTML only; keep the database and rollback pristine.
 */
function gef_local_gateway_rewrite_links(string $html): string
{
    $gateway_port = (int) (getenv('GEF_GATEWAY_PORT') ?: 8075);
    if ($gateway_port < 1024 || $gateway_port > 65535) {
        $gateway_port = 8075;
    }
    $origin = 'http://localhost:' . $gateway_port . '/portal';

    foreach (['http://localhost:8090', 'http://127.0.0.1:8090'] as $old_origin) {
        $html = str_replace($old_origin . '/', $origin . '/', $html);
        $html = str_replace(str_replace('/', '\\/', $old_origin . '/'),
            str_replace('/', '\\/', $origin . '/'), $html);
    }

    // A legacy Home menu item can be stored as href="/" rather than a
    // WordPress permalink. Make that one exact link point to the portal home.
    $html = preg_replace('~\b(href|action)=("|\x27)/\2~i',
        '$1=$2' . $origin . '/$2', $html) ?? $html;

    // Some old custom links omitted the slash after localhost:8090.
    $html = preg_replace('~\b(href|action)=("|\x27)https?://(?:localhost|127\.0\.0\.1):8090(?=\2)~i',
        '$1=$2' . $origin, $html) ?? $html;

    // Rewrite the known public CMS links in older patterns, never generic
    // root-relative links: unrelated URLs may legitimately belong to Laravel.
    $paths = 'about|news|cycles|projects|gallery|documents|community|contact';
    $result = preg_replace_callback(
        '~\b(href|src|action)=("|\x27)/(' . $paths . ')(/[^"\x27]*)?\2~i',
        static function (array $m) use ($origin): string {
            return $m[1] . '=' . $m[2] . $origin . '/' . $m[3] . ($m[4] ?? '') . $m[2];
        },
        $html
    );

    return is_string($result) ? $result : $html;
}

add_filter('render_block', static function (string $html): string {
    return gef_local_gateway_rewrite_links($html);
}, 99, 1);

add_filter('the_content', static function (string $html): string {
    return gef_local_gateway_rewrite_links($html);
}, 99, 1);

// Gutenberg / WP settings may flush .htaccess. The backend's Apache files
// still live at the document root, not /portal; preserve root rewrite rules.
add_filter('mod_rewrite_rules', static function (string $rules): string {
    $rules = str_replace('RewriteBase /portal/', 'RewriteBase /', $rules);
    $rules = str_replace('RewriteRule . /portal/index.php [L]', 'RewriteRule . /index.php [L]', $rules);
    return $rules;
});
