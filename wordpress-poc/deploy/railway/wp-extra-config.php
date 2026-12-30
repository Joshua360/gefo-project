// Evaluated by the official WordPress Docker wp-config.php (NO opening PHP tag).
// The public origin is the Railway HTTPS GATEWAY, never the WordPress service URL.
$gef_stage_origin = rtrim((string) getenv('GEF_PUBLIC_ORIGIN'), '/');
if (!preg_match('~^https://[A-Za-z0-9.-]+(?::[0-9]+)?$~', $gef_stage_origin)) {
    throw new RuntimeException('GEF_PUBLIC_ORIGIN must be an HTTPS origin without a path.');
}
define('WP_HOME', $gef_stage_origin . '/portal');
define('WP_SITEURL', $gef_stage_origin . '/portal');

// TLS is terminated by Railway, so PHP runs on HTTP inside the private network.
if (isset($_SERVER['HTTP_X_FORWARDED_PROTO'])
    && strpos((string) $_SERVER['HTTP_X_FORWARDED_PROTO'], 'https') !== false) {
    $_SERVER['HTTPS'] = 'on';
    $_SERVER['SERVER_PORT'] = '443';
}

define('DISALLOW_FILE_EDIT', true);
if (!defined('WP_ENVIRONMENT_TYPE')) {
    define('WP_ENVIRONMENT_TYPE', 'staging');
}
