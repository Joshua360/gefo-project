<?php
/** WordPress-free smoke test for local capture and contact form status. */
declare(strict_types=1);
const ABSPATH = '/mock-wordpress/';
$GLOBALS['registered_actions'] = [];
$GLOBALS['registered_shortcodes'] = [];
$GLOBALS['env_type'] = 'local';
$GLOBALS['opts'] = ['email' => '', 'phone' => '', 'address' => '', 'enabled' => '0'];
function add_action($name, $fn, $priority = 10): void { $GLOBALS['registered_actions'][$name] = $fn; }
function add_shortcode($name, $fn): void { $GLOBALS['registered_shortcodes'][$name] = $fn; }
function wp_get_environment_type(): string {return $GLOBALS['env_type'];}
function get_option($name,$default=[]){return $GLOBALS['opts'];}
function is_email($email){return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;}
function esc_url($v){return htmlspecialchars($v, ENT_QUOTES);}
function esc_attr($v){return htmlspecialchars($v, ENT_QUOTES);}
function esc_html($v){return htmlspecialchars($v, ENT_QUOTES);}
function esc_textarea($v){return htmlspecialchars($v, ENT_QUOTES);}
function admin_url($s=''){return '/wp-admin/'.$s;}
function home_url($s=''){return 'http://localhost:8090'.$s;}
function current_user_can($s){return false;}
function wp_nonce_field($a,$b){echo '<input type="hidden" name="'.esc_attr($b).'" value="test">';}
function disabled($condition){if ($condition)echo 'disabled';}
function checked($a,$b){if ($a===$b)echo 'checked';}
function sanitize_key($v){return strtolower(preg_replace('/[^a-z0-9_-]/i','',$v));}
function wp_unslash($v){return $v;}
putenv('GEF_PORTAL_LOCAL_MAIL_CAPTURE=1');
require __DIR__ . '/../mu-plugins/gef-portal/local-mail.php';
require __DIR__ . '/../mu-plugins/gef-portal/contact.php';
function require_ok($value,$why):void{if(!$value){fwrite(STDERR,"FAIL: $why\n");exit(1);} }
$local=gef_portal_contact_delivery();
require_ok($local['enabled'] && $local['mode']==='local' && $local['recipient']==='gef-contact-test@example.test','local testing active');
require_ok(gef_portal_local_mailpit_url()==='http://localhost:18025/','local mailpit URL');
putenv('GEF_MAILPIT_UI_PORT=18099');
require_ok(gef_portal_local_mailpit_url()==='http://localhost:18099/','custom mailpit port');
putenv('GEF_MAILPIT_UI_PORT=bad');
require_ok(gef_portal_local_mailpit_url()==='http://localhost:18025/','invalid port safe fallback');
$html=$GLOBALS['registered_shortcodes']['gef_contact_hub']();
require_ok(str_contains($html,'Local test mode') && !str_contains($html,'Send enquiry (not enabled)'), 'local form live');
require_ok(str_contains($html,'gefenquiry')===false || str_contains($html,'gef_portal_enquiry'),'existing form action retained');
class FakeMailer {public $Host;public $Port;public $SMTPAuth;public $SMTPSecure;public $SMTPAutoTLS;public $Timeout;public $From;public $FromName;public $called=false;function isSMTP():void{$this->called=true;}}
$mailer=new FakeMailer();
($GLOBALS['registered_actions']['phpmailer_init'])($mailer);
require_ok($mailer->called && $mailer->Host==='mailpit' && $mailer->Port===1025 && $mailer->SMTPAuth===false,'smtp routed to local mailpit');
$GLOBALS['env_type']='production';
$mailer2=new FakeMailer();
($GLOBALS['registered_actions']['phpmailer_init'])($mailer2);
require_ok(!$mailer2->called,'production mail transport unaffected');
$prod=gef_portal_contact_delivery();
require_ok(!$prod['enabled'] && $prod['mode']==='inactive','production requires explicit opt-in');
$GLOBALS['opts']=['email'=>'contact@example.org','enabled'=>'1'];
require_ok(gef_portal_contact_delivery()['mode']==='email','production approved inbox option');
putenv('GEF_PORTAL_LOCAL_MAIL_CAPTURE=0');
$GLOBALS['env_type']='local';
require_ok(gef_portal_contact_delivery()['mode']==='email','local mail capture can be disabled');
echo "PASS: localhost capture, SMTP config, public form, production safety, custom port.\n";
