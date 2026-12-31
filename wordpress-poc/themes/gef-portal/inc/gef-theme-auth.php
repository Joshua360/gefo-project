<?php
/**
 * GEF theme CMS sign-in with opt-in TOTP authentication and recovery codes.
 * Uses WordPress core login/session/authorization; no alternate users table.
 *
 * Operational constraint: this is theme-level auth. Switching themes removes
 * its custom login screen AND TOTP enforcement. Keep the theme active and
 * complete a security review before production use.
 */

if (!defined('ABSPATH')) {
    exit;
}

const GEF_THEME_AUTH_SECRET_META = '_gef_theme_totp_secret_v1';
const GEF_THEME_AUTH_PENDING_META = '_gef_theme_totp_pending_v1';
const GEF_THEME_AUTH_LAST_STEP_META = '_gef_theme_totp_last_step_v1';
const GEF_THEME_AUTH_RECOVERY_META = '_gef_theme_totp_recovery_v1';
const GEF_THEME_AUTH_URI_VERSION = 'gef-theme-login-1';

function gef_theme_auth_url(string $redirect = ''): string
{
    $url = home_url('/sign-in/');
    if ($redirect !== '') {
        $url = add_query_arg('redirect_to', $redirect, $url);
    }
    return $url;
}

/** Register a real, theme-owned login route for direct WordPress and gateway URLs. */
add_action('init', static function (): void {
    add_rewrite_rule('^sign-in/?$', 'index.php?gef_theme_signin=1', 'top');
}, 10);
add_filter('query_vars', static function (array $vars): array {
    $vars[] = 'gef_theme_signin';
    return $vars;
});
add_action('init', static function (): void {
    // Existing installations need one soft rewrite refresh after this new route.
    if (get_option('_gef_theme_signin_route_version') !== GEF_THEME_AUTH_URI_VERSION) {
        flush_rewrite_rules(false);
        update_option('_gef_theme_signin_route_version', GEF_THEME_AUTH_URI_VERSION, false);
    }
}, 30);

/** Send WordPress-generated login links to our custom theme form. */
add_filter('login_url', static function (string $url, string $redirect, bool $force_reauth): string {
    $custom = gef_theme_auth_url($redirect);
    return $force_reauth ? add_query_arg('reauth', '1', $custom) : $custom;
}, 10, 3);

/** Keep password reset and logout in WordPress core, but not its default login UI. */
add_action('login_init', static function (): void {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return;
    }
    $action = isset($_GET['action']) && is_string($_GET['action'])
        ? sanitize_key(wp_unslash($_GET['action'])) : 'login';
    if (!in_array($action, ['', 'login'], true)) {
        return;
    }
    $redirect = isset($_GET['redirect_to']) && is_string($_GET['redirect_to'])
        ? (string) wp_unslash($_GET['redirect_to']) : '';
    wp_safe_redirect(gef_theme_auth_url($redirect), 302);
    exit;
});

/** Never permit a TOTP-enabled user to bypass the second factor via app passwords. */
add_filter('wp_is_application_passwords_available_for_user', static function (bool $available, $user): bool {
    return $user instanceof WP_User && gef_theme_auth_enabled((int) $user->ID) ? false : $available;
}, 10, 2);

/** Only WordPress usernames/passwords + TOTP/recovery code are accepted. */
add_filter('authenticate', 'gef_theme_auth_verify_second_factor', 40, 3);
function gef_theme_auth_verify_second_factor($user, string $username, string $password)
{
    if (!($user instanceof WP_User) || !gef_theme_auth_enabled((int) $user->ID)) {
        return $user;
    }

    // Never implicitly trust a no-code login from wp-login.php, XML-RPC, etc.
    $code = isset($_POST['gef_authenticator_code']) && is_string($_POST['gef_authenticator_code'])
        ? (string) wp_unslash($_POST['gef_authenticator_code']) : '';
    if (!gef_theme_auth_check_code((int) $user->ID, $code, true)) {
        return new WP_Error('authentication_failed', __('Invalid login details or verification code.', 'gef-portal'));
    }
    return $user;
}

function gef_theme_auth_enabled(int $user_id): bool
{
    return (string) get_user_meta($user_id, GEF_THEME_AUTH_SECRET_META, true) !== '';
}

/** Signed lockout keys keep raw usernames and addresses out of the cache. */
function gef_theme_auth_limit_keys(string $username): array
{
    $ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : 'unknown';
    return [
        'gef_signin_ip_' . hash_hmac('sha256', $ip, wp_salt('auth')),
        'gef_signin_id_' . hash_hmac('sha256', strtolower(trim($username)), wp_salt('auth')),
    ];
}

add_filter('authenticate', static function ($user, string $username, string $password) {
    foreach (gef_theme_auth_limit_keys($username) as $i => $key) {
        if ((int) get_transient($key) >= ($i === 0 ? 18 : 8)) {
            return new WP_Error('too_many_attempts', __('Too many sign-in attempts. Try again later.', 'gef-portal'));
        }
    }
    return $user;
}, 5, 3);

add_action('wp_login_failed', static function (string $username): void {
    foreach (gef_theme_auth_limit_keys($username) as $key) {
        set_transient($key, min(100, (int) get_transient($key) + 1), 15 * MINUTE_IN_SECONDS);
    }
}, 10, 1);

add_action('wp_login', static function (string $username): void {
    foreach (gef_theme_auth_limit_keys($username) as $key) {
        delete_transient($key);
    }
}, 10, 1);

/** Strong, random shared secret encoded for standard RFC 6238 authenticator apps. */
function gef_theme_auth_base32_encode(string $bytes): string
{
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $buffer = 0;
    $bits = 0;
    $result = '';
    foreach (unpack('C*', $bytes) as $byte) {
        $buffer = ($buffer << 8) | $byte;
        $bits += 8;
        while ($bits >= 5) {
            $bits -= 5;
            $result .= $alpha[($buffer >> $bits) & 31];
        }
        $buffer &= (1 << $bits) - 1;
    }
    if ($bits) {
        $result .= $alpha[($buffer << (5 - $bits)) & 31];
    }
    return $result;
}

function gef_theme_auth_base32_decode(string $secret): string
{
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secret = strtoupper(str_replace([' ', '-', '='], '', $secret));
    if ($secret === '' || preg_match('/[^A-Z2-7]/', $secret)) {
        return '';
    }
    $buffer = 0;
    $bits = 0;
    $result = '';
    foreach (str_split($secret) as $character) {
        $idx = strpos($alpha, $character);
        if ($idx === false) {
            return '';
        }
        $buffer = ($buffer << 5) | $idx;
        $bits += 5;
        if ($bits >= 8) {
            $bits -= 8;
            $result .= chr(($buffer >> $bits) & 255);
            $buffer &= (1 << $bits) - 1;
        }
    }
    return $result;
}

/** RFC 6238: SHA-1, six digits, 30-second steps, ±1 step for clock drift. */
function gef_theme_auth_totp(string $base32_secret, int $step): string
{
    $key = gef_theme_auth_base32_decode($base32_secret);
    if (strlen($key) < 10 || $step < 0) {
        return '';
    }
    $mac = hash_hmac('sha1', pack('N2', ($step >> 32) & 0xffffffff, $step & 0xffffffff), $key, true);
    $offset = ord(substr($mac, -1)) & 15;
    $num = ((ord($mac[$offset]) & 127) << 24)
        | (ord($mac[$offset + 1]) << 16)
        | (ord($mac[$offset + 2]) << 8)
        | ord($mac[$offset + 3]);
    return str_pad((string) ($num % 1000000), 6, '0', STR_PAD_LEFT);
}

function gef_theme_auth_totp_step(string $secret, string $code, int $now, int $last_accepted = -1): int
{
    $code = preg_replace('/\s+/', '', $code) ?? '';
    if (!preg_match('/^\d{6}$/D', $code)) {
        return -1;
    }
    $current = intdiv($now, 30);
    for ($offset = -1; $offset <= 1; $offset++) {
        $step = $current + $offset;
        if ($step > $last_accepted && hash_equals(gef_theme_auth_totp($secret, $step), $code)) {
            return $step;
        }
    }
    return -1;
}

/** Encrypt authenticator secrets at rest using authenticated encryption and WP salts. */
function gef_theme_auth_encrypt(string $plaintext): string
{
    if (!function_exists('openssl_encrypt')) {
        return '';
    }
    $iv = random_bytes(12);
    $tag = '';
    $key = hash('sha256', wp_salt('auth') . wp_salt('secure_auth'), true);
    $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, 'gef-portal-mfa-v1');
    return $ciphertext === false ? '' : 'v1:' . base64_encode($iv . $tag . $ciphertext);
}

function gef_theme_auth_decrypt(string $encoded): string
{
    if (!str_starts_with($encoded, 'v1:') || !function_exists('openssl_decrypt')) {
        return '';
    }
    $raw = base64_decode(substr($encoded, 3), true);
    if ($raw === false || strlen($raw) < 29) {
        return '';
    }
    $key = hash('sha256', wp_salt('auth') . wp_salt('secure_auth'), true);
    $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA,
        substr($raw, 0, 12), substr($raw, 12, 16), 'gef-portal-mfa-v1');
    return is_string($plain) ? $plain : '';
}

/** Consumes a successful OTP or recovery code so it cannot be used again. */
function gef_theme_auth_check_code(int $user_id, string $input, bool $consume): bool
{
    $encrypted = (string) get_user_meta($user_id, GEF_THEME_AUTH_SECRET_META, true);
    if ($encrypted === '') {
        return false;
    }
    $secret = gef_theme_auth_decrypt($encrypted);
    if ($secret === '') {
        return false; // Fail closed if encryption key was lost or corrupted.
    }
    $input = trim($input);
    $last = (int) get_user_meta($user_id, GEF_THEME_AUTH_LAST_STEP_META, true);
    $step = gef_theme_auth_totp_step($secret, $input, time(), $last > 0 ? $last : -1);
    if ($step >= 0) {
        if ($consume) {
            update_user_meta($user_id, GEF_THEME_AUTH_LAST_STEP_META, $step);
        }
        return true;
    }
    $normalized = strtolower(preg_replace('/[\s-]+/', '', $input) ?? '');
    if (!preg_match('/^[0-9a-f]{12}$/D', $normalized)) {
        return false;
    }
    $hashes = get_user_meta($user_id, GEF_THEME_AUTH_RECOVERY_META, true);
    if (!is_array($hashes)) {
        return false;
    }
    foreach ($hashes as $index => $hash) {
        if (is_string($hash) && password_verify($normalized, $hash)) {
            if ($consume) {
                unset($hashes[$index]);
                update_user_meta($user_id, GEF_THEME_AUTH_RECOVERY_META, array_values($hashes));
            }
            return true;
        }
    }
    return false;
}

/** A self-contained branded sign-in page, not the WordPress default form. */
add_action('template_redirect', 'gef_theme_auth_render_login', 0);
function gef_theme_auth_render_login(): void
{
    if ((string) get_query_var('gef_theme_signin') !== '1') {
        return;
    }

    $redirect = isset($_REQUEST['redirect_to']) && is_string($_REQUEST['redirect_to'])
        ? (string) wp_unslash($_REQUEST['redirect_to']) : '';
    $redirect = wp_validate_redirect($redirect, admin_url());
    if (is_user_logged_in()) {
        wp_safe_redirect($redirect, 302);
        exit;
    }

    // Unlike a default WordPress guest nonce (shared user ID 0), this
    // per-browser, HttpOnly cookie prevents cross-site login submission.
    $cookie_name = 'gef_theme_signin_csrf';
    $cookie_path = (string) (wp_parse_url(home_url('/'), PHP_URL_PATH) ?: '/');
    $cookie_value = isset($_COOKIE[$cookie_name]) && is_string($_COOKIE[$cookie_name])
        && preg_match('/^[a-f0-9]{64}$/D', $_COOKIE[$cookie_name])
        ? $_COOKIE[$cookie_name] : '';
    if ($cookie_value === '' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        $cookie_value = bin2hex(random_bytes(32));
        setcookie($cookie_name, $cookie_value, [
            'expires' => time() + 15 * MINUTE_IN_SECONDS,
            'path' => $cookie_path,
            'secure' => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    $csrf_token = $cookie_value !== '' ? hash_hmac('sha256', $cookie_value, wp_salt('nonce')) : '';
    $error = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $nonce = isset($_POST['gef_signin_nonce']) && is_string($_POST['gef_signin_nonce'])
            ? (string) wp_unslash($_POST['gef_signin_nonce']) : '';
        $posted_csrf = isset($_POST['gef_guest_csrf']) && is_string($_POST['gef_guest_csrf'])
            ? (string) wp_unslash($_POST['gef_guest_csrf']) : '';
        if ($csrf_token === '' || !hash_equals($csrf_token, $posted_csrf)
            || !wp_verify_nonce($nonce, 'gef_theme_signin')) {
            $error = __('Your session expired. Refresh and try again.', 'gef-portal');
        } else {
            $username = isset($_POST['gef_username']) && is_string($_POST['gef_username'])
                ? sanitize_text_field(wp_unslash($_POST['gef_username'])) : '';
            $password = isset($_POST['gef_password']) && is_string($_POST['gef_password'])
                ? (string) wp_unslash($_POST['gef_password']) : '';
            // The authenticate filter handles the supplied OTP/recovery code.
            $user = wp_signon([
                'user_login' => $username,
                'user_password' => $password,
                'remember' => !empty($_POST['gef_remember']),
            ], is_ssl());
            if (!is_wp_error($user)) {
                wp_safe_redirect($redirect, 303);
                exit;
            }
            $error = $user->get_error_code() === 'too_many_attempts'
                ? __('Too many attempts. Try again in 15 minutes.', 'gef-portal')
                : __('Unable to sign in. Check your username, password and authenticator code.', 'gef-portal');
        }
    }

    // An intentionally separate, theme-designed login page (no public header/footer).
    global $wp_query;
    if ($wp_query instanceof WP_Query) {
        $wp_query->is_404 = false;
    }
    status_header(200);
    nocache_headers();
    header('X-Robots-Tag: noindex, nofollow', true);
    $logo = get_custom_logo();
    $title = get_bloginfo('name') ?: 'GEF Kenya';
    $css_file = get_theme_file_path('assets/css/gef-login.css');
    $css_url = get_theme_file_uri('assets/css/gef-login.css');
    $css_version = is_file($css_file) ? (string) filemtime($css_file) : '1';
    ?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
  <meta charset="<?php bloginfo('charset'); ?>">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <title><?php echo esc_html__('Sign in', 'gef-portal') . ' | ' . esc_html($title); ?></title>
  <link rel="stylesheet" href="<?php echo esc_url(add_query_arg('v', $css_version, $css_url)); ?>">
</head>
<body class="gef-login-screen">
  <main class="gef-login-shell">
    <section class="gef-login-story" aria-label="About the portal">
      <div class="gef-login-story-inner">
        <div class="gef-login-eyebrow">GEF / KENYA / CMS</div>
        <div class="gef-login-story-heading">Knowledge.<br>Action.<br><em>Our environment.</em></div>
        <p>Manage stories, resources and public information in a connected environmental portal.</p>
        <div class="gef-login-story-footer">GLOBAL ENVIRONMENT FACILITY &nbsp;·&nbsp; KENYA</div>
      </div>
    </section>
    <section class="gef-login-panel" aria-label="CMS sign in">
      <div class="gef-login-form-wrap">
        <div class="gef-login-identity">
          <?php if ($logo !== '') : ?><div class="gef-login-logo"><?php echo $logo; // WordPress-generated Site Logo HTML. ?></div><?php endif; ?>
          <span class="gef-login-wordmark"><?php echo esc_html($title); ?></span>
        </div>
        <p class="gef-login-section-label">SECURE CMS ACCESS</p>
        <h1>Welcome back.</h1>
        <p class="gef-login-subtitle">Sign in with your WordPress account to manage the GEF portal.</p>
        <?php if ($error !== '') : ?><div role="alert" class="gef-login-error"><?php echo esc_html($error); ?></div><?php endif; ?>
        <form method="post" action="<?php echo esc_url(gef_theme_auth_url()); ?>" autocomplete="on" class="gef-login-form">
          <?php wp_nonce_field('gef_theme_signin', 'gef_signin_nonce'); ?>
          <input type="hidden" name="gef_guest_csrf" value="<?php echo esc_attr($csrf_token); ?>">
          <input type="hidden" name="redirect_to" value="<?php echo esc_attr($redirect); ?>">
          <label for="gef_username">Username or email</label>
          <input id="gef_username" name="gef_username" type="text" autocomplete="username" required autofocus>
          <label for="gef_password">Password</label>
          <input id="gef_password" name="gef_password" type="password" autocomplete="current-password" required>
          <label for="gef_authenticator_code">Authenticator or recovery code <span>(if enabled)</span></label>
          <input id="gef_authenticator_code" name="gef_authenticator_code" type="text" autocomplete="one-time-code" placeholder="6-digit code or recovery code">
          <div class="gef-login-form-row">
            <label class="gef-login-remember"><input type="checkbox" name="gef_remember" value="1"> Keep me signed in</label>
            <a href="<?php echo esc_url(wp_lostpassword_url()); ?>">Forgot password?</a>
          </div>
          <button class="gef-login-submit" type="submit">Sign in <span aria-hidden="true">→</span></button>
        </form>
        <p class="gef-login-help">Authenticator verification is required for accounts that have enabled it. Set it up under <strong>Users → Authenticator app</strong>.</p>
        <a class="gef-login-back" href="<?php echo esc_url(home_url('/')); ?>">← Back to GEF portal</a>
      </div>
    </section>
  </main>
</body>
</html><?php
    exit;
}

/** Dedicated Users submenu avoids invalid nested forms inside Profile. */
add_action('admin_menu', static function (): void {
    add_users_page('Authenticator app', 'Authenticator app', 'read', 'gef-authenticator', 'gef_theme_auth_settings_page');
});
add_action('show_user_profile', static function (WP_User $user): void {
    if ((int) $user->ID !== get_current_user_id()) {
        return;
    }
    echo '<h2>GEF CMS — Authenticator</h2><p>For stronger account protection, <a href="' . esc_url(admin_url('users.php?page=gef-authenticator')) . '">set up an authenticator app</a>.</p>';
});
function gef_theme_auth_settings_page(): void
{
    if (!current_user_can('read')) {
        wp_die('Access denied.', '', ['response' => 403]);
    }
    $user = wp_get_current_user();
    $enabled = gef_theme_auth_enabled((int) $user->ID);
    $pending_raw = get_user_meta($user->ID, GEF_THEME_AUTH_PENDING_META, true);
    $pending = is_array($pending_raw) && isset($pending_raw['value'], $pending_raw['at'])
        && (time() - (int) $pending_raw['at']) <= 15 * MINUTE_IN_SECONDS
        ? gef_theme_auth_decrypt((string) $pending_raw['value']) : '';
    ?><div class="wrap"><div id="gef-theme-mfa" style="margin-top:28px;max-width:800px;background:#f3f7f0;border:1px solid #c8d9c6;padding:24px;border-radius:10px">
      <h2>GEF CMS — Authenticator App</h2>
      <p>Protect your WordPress account with a six-digit code from Microsoft Authenticator, Google Authenticator or another TOTP-compatible app.</p>
      <p><strong>Status:</strong> <?php echo $enabled ? 'Enabled' : 'Not enabled'; ?></p>
      <?php
      $one_time = get_transient('gef_theme_2fa_recovery_once_' . $user->ID);
      if (is_string($one_time) && $one_time !== '') {
          delete_transient('gef_theme_2fa_recovery_once_' . $user->ID);
          $codes = json_decode(gef_theme_auth_decrypt($one_time), true);
          if (is_array($codes)) {
              echo '<div style="padding:14px;background:#fff;border:1px solid #d4b06c"><strong>Save these one-time recovery codes now.</strong> They will not be shown again.<pre style="white-space:pre-wrap">' . esc_html(implode("\n", $codes)) . '</pre></div>';
          }
      }
      if (!$enabled) :
          if ($pending !== '') :
              $issuer = get_bloginfo('name') ?: 'GEF Kenya';
              $account = $user->user_email ?: $user->user_login;
              $uri = 'otpauth://totp/' . rawurlencode($issuer . ':' . $account)
                  . '?secret=' . rawurlencode($pending) . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30';
              ?>
              <p><strong>Step 1:</strong> Open your authenticator app, select <em>Add account → Enter a setup key</em>, and enter this key:</p>
              <p style="font-size:1.25rem;font-weight:700;letter-spacing:.08em;overflow-wrap:anywhere"><code><?php echo esc_html($pending); ?></code></p>
              <p>Account: <code><?php echo esc_html($account); ?></code> · Type: Time-based · Digits: 6</p>
              <p><a href="<?php echo esc_url($uri, ['otpauth']); ?>">Open the account in an authenticator app</a> (on supported devices)</p>
              <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="gef_theme_mfa_confirm">
                <?php wp_nonce_field('gef_theme_mfa_confirm'); ?>
                <label for="gef_mfa_setup_code"><strong>Step 2:</strong> Enter the six-digit code displayed in the app</label><br>
                <input id="gef_mfa_setup_code" name="code" inputmode="numeric" pattern="[0-9]{6}" required maxlength="6" style="min-width:190px;margin:10px 0">
                <?php submit_button('Enable authenticator', 'primary', 'submit', false); ?>
              </form>
          <?php else : ?>
              <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="gef_theme_mfa_begin">
                <?php wp_nonce_field('gef_theme_mfa_begin'); ?>
                <?php submit_button('Set up authenticator app', 'secondary', 'submit', false); ?>
              </form>
          <?php endif;
      else : ?>
          <p>Your sign-in requires a code from the authenticator app or an unused recovery code.</p>
          <details><summary>Disable authenticator (requires your password and current code)</summary>
          <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin:12px 0">
            <input type="hidden" name="action" value="gef_theme_mfa_disable">
            <?php wp_nonce_field('gef_theme_mfa_disable'); ?>
            <p><label for="gef_mfa_disable_password">Password</label><br><input id="gef_mfa_disable_password" name="password" type="password" autocomplete="current-password" required></p>
            <p><label for="gef_mfa_disable_code">Authenticator or recovery code</label><br><input id="gef_mfa_disable_code" name="code" type="text" required></p>
            <?php submit_button('Disable authenticator', 'delete', 'submit', false); ?>
          </form></details>
      <?php endif; ?>
    </div></div><?php
}

function gef_theme_auth_check_admin_post(string $action): int
{
    if (!is_user_logged_in() || !current_user_can('read')) {
        wp_die('Authentication required.', '', ['response' => 403]);
    }
    check_admin_referer($action);
    return get_current_user_id();
}

add_action('admin_post_gef_theme_mfa_begin', static function (): void {
    $id = gef_theme_auth_check_admin_post('gef_theme_mfa_begin');
    if (gef_theme_auth_enabled($id)) {
        wp_die('Two-factor authentication is already enabled.', '', ['response' => 409]);
    }
    $secret = gef_theme_auth_base32_encode(random_bytes(20));
    $encrypted = gef_theme_auth_encrypt($secret);
    if ($encrypted === '') {
        wp_die('Secure authenticator encryption is not available.', '', ['response' => 500]);
    }
    update_user_meta($id, GEF_THEME_AUTH_PENDING_META, ['value' => $encrypted, 'at' => time()]);
    wp_safe_redirect(admin_url('users.php?page=gef-authenticator#gef-theme-mfa'), 303);
    exit;
});

add_action('admin_post_gef_theme_mfa_confirm', static function (): void {
    $id = gef_theme_auth_check_admin_post('gef_theme_mfa_confirm');
    if (gef_theme_auth_enabled($id)) {
        wp_die('Authenticator is already enabled.', '', ['response' => 409]);
    }
    $pending = get_user_meta($id, GEF_THEME_AUTH_PENDING_META, true);
    if (!is_array($pending) || !isset($pending['value'], $pending['at'])
        || time() - (int) $pending['at'] > 15 * MINUTE_IN_SECONDS) {
        wp_die('Setup expired. Begin again.', '', ['response' => 400]);
    }
    $secret = gef_theme_auth_decrypt((string) $pending['value']);
    $code = isset($_POST['code']) && is_string($_POST['code']) ? (string) wp_unslash($_POST['code']) : '';
    $step = $secret !== '' ? gef_theme_auth_totp_step($secret, $code, time(), -1) : -1;
    if ($step < 0) {
        wp_die('Invalid authenticator code. Check your device clock and try again.', '', ['response' => 400]);
    }
    $codes = [];
    $hashes = [];
    for ($i = 0; $i < 10; $i++) {
        $plain = bin2hex(random_bytes(6));
        $codes[] = $plain;
        $hashes[] = password_hash($plain, PASSWORD_DEFAULT);
    }
    update_user_meta($id, GEF_THEME_AUTH_SECRET_META, (string) $pending['value']);
    update_user_meta($id, GEF_THEME_AUTH_LAST_STEP_META, $step);
    update_user_meta($id, GEF_THEME_AUTH_RECOVERY_META, $hashes);
    delete_user_meta($id, GEF_THEME_AUTH_PENDING_META);
    $sealed = gef_theme_auth_encrypt(wp_json_encode($codes));
    if ($sealed !== '') {
        set_transient('gef_theme_2fa_recovery_once_' . $id, $sealed, 3 * MINUTE_IN_SECONDS);
    }
    if (class_exists('WP_Session_Tokens')) {
        WP_Session_Tokens::get_instance($id)->destroy_others(wp_get_session_token());
    }
    wp_safe_redirect(admin_url('users.php?page=gef-authenticator#gef-theme-mfa'), 303);
    exit;
});

add_action('admin_post_gef_theme_mfa_disable', static function (): void {
    $id = gef_theme_auth_check_admin_post('gef_theme_mfa_disable');
    if (!gef_theme_auth_enabled($id)) {
        wp_die('Authenticator is not enabled.', '', ['response' => 400]);
    }
    $password = isset($_POST['password']) && is_string($_POST['password']) ? (string) wp_unslash($_POST['password']) : '';
    $code = isset($_POST['code']) && is_string($_POST['code']) ? (string) wp_unslash($_POST['code']) : '';
    $user = wp_get_current_user();
    if (!wp_check_password($password, $user->user_pass, $id) || !gef_theme_auth_check_code($id, $code, true)) {
        wp_die('Password or verification code not accepted.', '', ['response' => 403]);
    }
    foreach ([GEF_THEME_AUTH_SECRET_META, GEF_THEME_AUTH_PENDING_META, GEF_THEME_AUTH_LAST_STEP_META,
        GEF_THEME_AUTH_RECOVERY_META] as $meta) {
        delete_user_meta($id, $meta);
    }
    wp_safe_redirect(admin_url('users.php?page=gef-authenticator#gef-theme-mfa'), 303);
    exit;
});
