<?php
/** Verified public contact details and opt-in email enquiries. No personal data stored in WordPress. */
defined('ABSPATH') || exit;

add_action('admin_menu', static function (): void {
    add_options_page('GEF Portal Contact', 'GEF Portal Contact', 'manage_options', 'gef-portal-contact', 'gef_portal_contact_settings_page');
});

add_action('admin_init', static function (): void {
    register_setting('gef_portal_contact_settings', 'gef_portal_contact_options', [
        'type' => 'array', 'default' => [],
        'sanitize_callback' => 'gef_portal_sanitize_contact_options',
    ]);
});

function gef_portal_sanitize_contact_options($input): array
{
    $input = is_array($input) ? $input : [];
    $email = is_string($input['email'] ?? null) ? sanitize_email($input['email']) : '';
    return [
        'email' => is_email($email) ? $email : '',
        'phone' => is_string($input['phone'] ?? null) ? substr(sanitize_text_field($input['phone']), 0, 100) : '',
        'address' => is_string($input['address'] ?? null) ? substr(sanitize_textarea_field($input['address']), 0, 500) : '',
        'enabled' => !empty($input['enabled']) && is_email($email) ? '1' : '0',
    ];
}

/**
 * WordPress controls the real public mailbox. In the localhost POC, Mailpit can
 * capture test enquiries even before the official public address is known.
 * Production is unchanged: explicit opt-in and a valid recipient are required.
 */
function gef_portal_contact_delivery(): array
{
    if (function_exists('gef_portal_local_mail_capture_enabled')
        && gef_portal_local_mail_capture_enabled()) {
        return [
            'enabled' => true,
            'mode' => 'local',
            'recipient' => 'gef-contact-test@example.test',
        ];
    }

    $opts = (array) get_option('gef_portal_contact_options', []);
    $recipient = is_string($opts['email'] ?? null) ? (string) $opts['email'] : '';
    $enabled = ($opts['enabled'] ?? '0') === '1' && is_email($recipient);

    return [
        'enabled' => $enabled,
        'mode' => $enabled ? 'email' : 'inactive',
        'recipient' => $enabled ? $recipient : '',
    ];
}

function gef_portal_contact_settings_page(): void
{
    if (!current_user_can('manage_options')) return;
    $opts = (array) get_option('gef_portal_contact_options', []);
    ?>
    <div class="wrap"><h1>GEF Portal Contact</h1>
      <p>Enter only approved public contact information. Production email enquiries require a verified inbox and working SMTP transport. Visitor messages are not stored in the WordPress database.</p>
      <?php if (function_exists('gef_portal_local_mail_capture_enabled') && gef_portal_local_mail_capture_enabled()): ?>
        <div class="notice notice-info inline"><p><strong>Local email testing is enabled.</strong> The public Contact form can be tested without an official address. Messages are captured only in the local <a href="<?php echo esc_url(gef_portal_local_mailpit_url()); ?>" target="_blank" rel="noopener noreferrer">Mailpit inbox</a>, not delivered to any external email address. The official public email below remains optional during this test.</p></div>
      <?php endif; ?>
      <form method="post" action="options.php">
        <?php settings_fields('gef_portal_contact_settings'); ?>
        <table class="form-table" role="presentation"><tbody>
          <tr><th><label for="gef_public_email">Official email</label></th><td><input id="gef_public_email" type="email" class="regular-text" name="gef_portal_contact_options[email]" value="<?php echo esc_attr((string) ($opts['email'] ?? '')); ?>"><p class="description">Must be a verified public inbox.</p></td></tr>
          <tr><th><label for="gef_public_phone">Phone (optional)</label></th><td><input id="gef_public_phone" type="text" class="regular-text" maxlength="100" name="gef_portal_contact_options[phone]" value="<?php echo esc_attr((string) ($opts['phone'] ?? '')); ?>"></td></tr>
          <tr><th><label for="gef_public_address">Office address (optional)</label></th><td><textarea id="gef_public_address" rows="3" class="large-text" maxlength="500" name="gef_portal_contact_options[address]"><?php echo esc_textarea((string) ($opts['address'] ?? '')); ?></textarea></td></tr>
          <tr><th>Enable enquiries</th><td><label><input type="checkbox" name="gef_portal_contact_options[enabled]" value="1" <?php checked(($opts['enabled'] ?? '0'), '1'); ?>> Send messages to the official email using wp_mail()</label><p class="description">Local Docker may need a configured email transport. If delivery fails, visitors see an error rather than a false success.</p></td></tr>
        </tbody></table><?php submit_button('Save contact settings'); ?>
      </form>
    </div>
    <?php
}

add_shortcode('gef_contact_hub', static function (): string {
    $opts = (array) get_option('gef_portal_contact_options', []);
    $email = is_email((string) ($opts['email'] ?? '')) ? (string) $opts['email'] : '';
    $phone = trim((string) ($opts['phone'] ?? ''));
    $address = trim((string) ($opts['address'] ?? ''));
    $delivery = gef_portal_contact_delivery();
    $enabled = (bool) $delivery['enabled'];
    $local_capture = $delivery['mode'] === 'local';
    $status = isset($_GET['gef_contact_status']) && is_string($_GET['gef_contact_status']) ? sanitize_key(wp_unslash($_GET['gef_contact_status'])) : '';
    $messages = [
        'sent' => 'Thank you. The portal has accepted your enquiry for email delivery.',
        'local_sent' => 'Your test enquiry was captured in the local Mailpit inbox. No external email was sent.',
        'error' => 'The enquiry could not be delivered. Please try again later or use the official email address.',
        'invalid' => 'Please check your name, email address, subject and message before trying again.',
        'limited' => 'Please wait a little before submitting another enquiry.',
        'inactive' => 'Online enquiries are not currently enabled.',
    ];
    ob_start();
    ?>
    <section class="gef-contact-hub" aria-labelledby="gef-contact-hub-title">
      <div class="gef-contact-hub-heading"><p class="gef-module-kicker">GET IN TOUCH</p><h2 id="gef-contact-hub-title">Contact &amp; public enquiries</h2><p>Find official contact information or send a question about the public portal.</p></div>
      <div class="gef-contact-hub-grid">
        <section class="gef-contact-info" aria-labelledby="gef-contact-details-title"><span class="gef-module-kicker">OFFICIAL CONTACT DETAILS</span><h3 id="gef-contact-details-title">We're here to help.</h3>
          <div class="gef-contact-line"><span>General enquiries</span><?php if ($email): ?><a href="<?php echo esc_url('mailto:' . $email); ?>"><?php echo esc_html($email); ?></a><?php else: ?><strong>Official email pending</strong><?php endif; ?></div>
          <div class="gef-contact-line"><span>Office information</span><strong><?php echo $address !== '' ? nl2br(esc_html($address)) : 'Official address pending'; ?></strong></div>
          <?php if ($phone !== ''): ?><div class="gef-contact-line"><span>Telephone</span><strong><?php echo esc_html($phone); ?></strong></div><?php endif; ?>
          <div class="gef-contact-line"><span>Portal resources</span><a href="<?php echo esc_url(home_url('/documents/')); ?>">Browse public documents</a></div>
          <?php if (current_user_can('manage_options')): ?><p class="gef-contact-admin-hint">Administrators: <a href="<?php echo esc_url(admin_url('options-general.php?page=gef-portal-contact')); ?>">edit verified contact details</a>.</p><?php endif; ?>
        </section>
        <section class="gef-contact-enquiry" aria-labelledby="gef-enquiry-form-title"><span class="gef-module-kicker">PUBLIC ENQUIRIES</span><h3 id="gef-enquiry-form-title">Send an enquiry</h3>
          <?php if ($status !== '' && isset($messages[$status])): ?><div class="gef-enquiry-message" role="status"><?php echo esc_html($messages[$status]); ?></div><?php endif; ?>
          <?php if ($local_capture): ?><p class="gef-contact-disabled-note">Local test mode: enquiries are captured in Mailpit and are not emailed externally.</p><?php elseif (!$enabled): ?><p class="gef-contact-disabled-note">Form preview only. Submissions are disabled until an official inbox and working email delivery are configured. No messages are stored or sent.</p><?php endif; ?>
          <form class="gef-contact-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="gef_portal_enquiry">
            <?php wp_nonce_field('gef_portal_enquiry', 'gef_enquiry_nonce'); ?>
            <div class="gef-quiet-field" aria-hidden="true"><label>Leave blank <input type="text" name="gef_homepage" tabindex="-1" autocomplete="off"></label></div>
            <?php if (!$enabled): ?><fieldset disabled><?php endif; ?>
              <label>Your name <input name="gef_name" type="text" placeholder="Full name" maxlength="120" required></label>
              <label>Email address <input name="gef_email" type="email" placeholder="name@example.org" maxlength="254" required></label>
              <label>Subject <select name="gef_subject" required>
                <option value="General enquiry">General enquiry</option><option value="Project information">Project information</option>
                <option value="Public documents">Public documents</option><option value="Website support">Website support</option>
              </select></label>
              <label>Message <textarea name="gef_message" rows="5" maxlength="3000" placeholder="How can we help?" required></textarea></label>
              <button type="submit" <?php disabled(!$enabled); ?>><?php echo $enabled ? 'Send enquiry' : 'Send enquiry (not enabled)'; ?></button>
            <?php if (!$enabled): ?></fieldset><?php endif; ?>
            <?php if ($enabled): ?><p class="gef-form-privacy"><?php echo $local_capture ? 'Testing only: your enquiry stays in the local test inbox, not an external mailbox.' : 'Your message is submitted to the official email inbox; this website does not store a copy.'; ?></p><?php endif; ?>
          </form>
        </section>
      </div>
    </section>
    <?php
    return (string) ob_get_clean();
});

add_action('admin_post_gef_portal_enquiry', 'gef_portal_handle_enquiry');
add_action('admin_post_nopriv_gef_portal_enquiry', 'gef_portal_handle_enquiry');

function gef_portal_contact_redirect(string $status): void
{
    $page = get_page_by_path('contact', OBJECT, 'page');
    $url = $page ? get_permalink($page) : home_url('/contact/');
    wp_safe_redirect(add_query_arg('gef_contact_status', $status, $url) . '#gef-enquiry-form-title');
    exit;
}

function gef_portal_handle_enquiry(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') gef_portal_contact_redirect('invalid');
    $delivery = gef_portal_contact_delivery();
    $recipient = (string) $delivery['recipient'];
    if (!$delivery['enabled'] || !is_email($recipient)) gef_portal_contact_redirect('inactive');
    $nonce = $_POST['gef_enquiry_nonce'] ?? '';
    if (!is_string($nonce) || !wp_verify_nonce(sanitize_text_field(wp_unslash($nonce)), 'gef_portal_enquiry')) gef_portal_contact_redirect('invalid');
    if (!empty($_POST['gef_homepage'])) gef_portal_contact_redirect('sent'); // Honeypot; no message sent.

    $name = isset($_POST['gef_name']) && is_string($_POST['gef_name']) ? trim(sanitize_text_field(wp_unslash($_POST['gef_name']))) : '';
    $email = isset($_POST['gef_email']) && is_string($_POST['gef_email']) ? sanitize_email(wp_unslash($_POST['gef_email'])) : '';
    $subject = isset($_POST['gef_subject']) && is_string($_POST['gef_subject']) ? sanitize_text_field(wp_unslash($_POST['gef_subject'])) : '';
    $message = isset($_POST['gef_message']) && is_string($_POST['gef_message']) ? trim(sanitize_textarea_field(wp_unslash($_POST['gef_message']))) : '';
    $subjects = ['General enquiry', 'Project information', 'Public documents', 'Website support'];
    if ($name === '' || strlen($name) > 120 || !is_email($email) || !in_array($subject, $subjects, true) || $message === '' || strlen($message) > 3000) {
        gef_portal_contact_redirect('invalid');
    }
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $limit_key = 'gef_form_' . hash('sha256', $ip);
    if (get_transient($limit_key)) gef_portal_contact_redirect('limited');
    set_transient($limit_key, '1', 45);
    $body = "Portal enquiry\n\nName: $name\nEmail: $email\nSubject: $subject\n\n$message";
    $headers = ['Reply-To: ' . $name . ' <' . $email . '>'];
    $sent = wp_mail($recipient, '[GEF Portal] ' . $subject, $body, $headers);
    gef_portal_contact_redirect($sent ? ($delivery['mode'] === 'local' ? 'local_sent' : 'sent') : 'error');
}
