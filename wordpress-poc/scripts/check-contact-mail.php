<?php
/** Read-only local diagnostic; --send-test sends one non-personal test email to Mailpit. */
if (PHP_SAPI !== 'cli') { fwrite(STDERR, "CLI only.\n"); exit(1); }
require_once '/var/www/html/wp-load.php';
if (!function_exists('wp_get_environment_type') || wp_get_environment_type() !== 'local') {
    fwrite(STDERR, "STOP: Contact mail diagnostic is localhost-only.\n"); exit(2);
}
if (!function_exists('gef_portal_contact_delivery')) {
    fwrite(STDERR, "ERROR: GEF Contact component is not active.\n"); exit(3);
}
$mode = gef_portal_contact_delivery();
echo "GEF Contact / local mail diagnostic\n";
echo 'Mode: ' . $mode['mode'] . "\n";
echo 'Form enabled: ' . ($mode['enabled'] ? 'YES' : 'NO') . "\n";
echo 'Mailpit URL: ' . gef_portal_local_mailpit_url() . "\n";
if (in_array('--send-test', $argv, true)) {
    if ($mode['mode'] !== 'local') { fwrite(STDERR, "STOP: Test sending requires local Mailpit capture.\n"); exit(4); }
    $sent = wp_mail('gef-contact-test@example.test', '[GEF Test] Contact mail transport',
        'This message verifies the local GEF WordPress to Mailpit SMTP connection. No user data included.');
    echo $sent ? "TEST ACCEPTED: Open Mailpit to verify the captured email.\n" : "TEST FAILED: Check Docker mailpit service and WordPress logs.\n";
    exit($sent ? 0 : 5);
}
