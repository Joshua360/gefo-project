<?php
/**
 * Local-only SMTP capture for the GEF contact form (Mailpit inside the Docker POC).
 * No external SMTP credentials, email delivery services, or production behavior.
 */
defined('ABSPATH') || exit;

function gef_portal_local_mail_capture_enabled(): bool
{
    return function_exists('wp_get_environment_type')
        && wp_get_environment_type() === 'local'
        && getenv('GEF_PORTAL_LOCAL_MAIL_CAPTURE') === '1';
}

/** Local browser URL, adjustable by the optional Compose port override. */
function gef_portal_local_mailpit_url(): string
{
    $port = getenv('GEF_MAILPIT_UI_PORT');
    $port = is_string($port) && ctype_digit($port) && (int) $port > 0 && (int) $port <= 65535
        ? $port : '18025';
    return 'http://localhost:' . $port . '/';
}

add_action('phpmailer_init', static function ($mailer): void {
    if (!gef_portal_local_mail_capture_enabled()) {
        return;
    }

    // SMTP is available solely on the internal Docker Compose network.
    $mailer->isSMTP();
    $mailer->Host = 'mailpit';
    $mailer->Port = 1025;
    $mailer->SMTPAuth = false;
    $mailer->SMTPSecure = '';
    $mailer->SMTPAutoTLS = false;
    $mailer->Timeout = 5;
    $mailer->From = 'no-reply@gef-poc.local.test';
    $mailer->FromName = 'GEF Portal (Local Test)';
}, 1000);
