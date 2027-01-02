<?php
declare(strict_types=1);

define('GEF_CTA_TEST_FUNCTIONS_ONLY', true);
define('GEF_PREVIEW_TEST_FUNCTIONS_ONLY', true);
require __DIR__ . '/../scripts/remove-contact-legacy-cta.php';
require __DIR__ . '/../scripts/attach-laravel-preview-panels.php';

$contact = file_get_contents(__DIR__ . '/../scripts/legacy-dcc-patterns/contact-editorial.php');
assert(!str_contains($contact, 'Explore the work. Share the knowledge.'));
$original = file_get_contents(__DIR__ . '/../scripts/legacy-dcc-patterns/community-editorial.php');
// Test the original nested-group structure without touching WordPress database content.
$oldContact = <<<'BLOCKS'
<!-- wp:group {"align":"full","className":"gef-dcc-page","layout":{"type":"default"}} -->
<div class="wp-block-group gef-dcc-page">
<!-- wp:group {"align":"wide","className":"gef-ep-section","layout":{"type":"constrained"}} -->
<div class="wp-block-group gef-ep-section"><h2>An open door for informed questions.</h2></div><!-- /wp:group -->
<!-- wp:group {"align":"full","className":"gef-dcc-bottom","layout":{"type":"default"}} -->
<div class="wp-block-group gef-dcc-bottom">
<!-- wp:group {"align":"wide","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide"><h2>Explore the work. Share the knowledge.</h2></div><!-- /wp:group -->
</div><!-- /wp:group -->
</div><!-- /wp:group -->
BLOCKS;
$oldContact = "<!-- wp:shortcode -->[gef_contact_hub]<!-- /wp:shortcode -->\n" . $oldContact;
[$stripped, $state] = gef_contact_strip_legacy_cta($oldContact);
if ($state !== 'ready' || str_contains($stripped, 'Explore the work. Share the knowledge.')
    || !str_contains($stripped, '[gef_contact_hub]')
    || !str_contains($stripped, 'An open door for informed questions.')) {
    throw new RuntimeException('Contact CTA cleanup failed');
}
[, $repeat] = gef_contact_strip_legacy_cta($stripped);
if ($repeat !== 'already_removed') throw new RuntimeException('Contact rerun was not safe');

foreach (['projects','cycles'] as $slug) {
    $original = file_get_contents(__DIR__ . '/../themes/gef-portal/patterns/' . $slug . '-editorial.php');
    [$updated, $status] = gef_preview_replace_placeholder($original, $slug);
    if ($status !== 'ready'
        || !str_contains($updated, '[gef_laravel_' . $slug . ']')
        || !str_contains($updated, 'gef-ep-hero')
        || !str_contains($updated, 'gef-ep-callout')) {
        throw new RuntimeException("{$slug} panel insertion failed ({$status})");
    }
    [, $repeat] = gef_preview_replace_placeholder($updated, $slug);
    if ($repeat !== 'already_connected') throw new RuntimeException("{$slug} rerun not safe");
    $edited = str_replace(
        $slug === 'projects' ? 'Project information, in one place.' : "A growing reference for Kenya's GEF portfolio.",
        'CUSTOM AUTHOR TEXT', $original
    );
    [, $protected] = gef_preview_replace_placeholder($edited, $slug);
    if ($protected !== 'protected_edited_placeholder') {
        throw new RuntimeException("{$slug} edited-page protection failed ({$protected})");
    }
}

// Minimal WordPress stubs for the read-only API adapter.
define('ABSPATH','/');
$GLOBALS['gef_shortcodes'] = [];
$GLOBALS['gef_transients'] = [];
function add_shortcode($n,$cb) { $GLOBALS['gef_shortcodes'][$n] = $cb; }
function wp_get_environment_type() { return 'local'; }
function wp_parse_url($url) { return parse_url($url); }
function get_transient($key) { return $GLOBALS['gef_transients'][$key] ?? false; }
function set_transient($key,$value,$seconds) { $GLOBALS['gef_transients'][$key]=$value; }
function wp_remote_get($url, $args) {
    $kind = str_ends_with($url,'/projects') ? 'projects' : 'cycles';
    $items = $kind === 'projects' ? [[
        'id'=>'DEMO-001', 'title'=>'Sample forest programme', 'cycle'=>'GEF-8',
        'summary'=>'Synthetic preview', 'focal_areas'=>['Biodiversity']
    ]] : [['code'=>'GEF-8','sample_project_count'=>1]];
    return ['response'=>['code'=>200], 'body'=>json_encode([
        'schema_version'=>1,'kind'=>$kind,'demonstration'=>true,
        'source'=>'laravel-local-fixture','items'=>$items
    ])];
}
function wp_remote_retrieve_response_code($r) { return $r['response']['code']; }
function wp_remote_retrieve_body($r) { return $r['body']; }
function is_wp_error($x) { return false; }
function esc_html($x) { return htmlspecialchars((string)$x, ENT_QUOTES, 'UTF-8'); }
function esc_attr($x) { return esc_html($x); }
function esc_url($x) { return esc_attr($x); }
function get_permalink() { return 'http://localhost:8090/projects/'; }
function selected($a,$b) { if($a===$b) echo 'selected'; }
function sanitize_text_field($x) { return strip_tags($x); }
function wp_unslash($x) { return stripslashes($x); }
putenv('GEF_LARAVEL_PREVIEW_BASE=http://host.docker.internal:8000');
require __DIR__ . '/../mu-plugins/gef-portal/laravel-preview.php';
$proj = $GLOBALS['gef_shortcodes']['gef_laravel_projects']();
$cycles = $GLOBALS['gef_shortcodes']['gef_laravel_cycles']();
foreach ([$proj,$cycles] as $html) {
    if (!str_contains($html, 'Demonstration records only.')) {
        throw new RuntimeException('Demo labelling missing');
    }
}
if (!str_contains($proj,'Sample forest programme') || !str_contains($cycles, 'GEF-8')) {
    throw new RuntimeException('Sample fixture rendering failed');
}
putenv('GEF_LARAVEL_PREVIEW_BASE=');
if (gef_portal_preview_base() !== '') throw new RuntimeException('Failed to disable bridge');
echo "PASS: contact CTA removal, panel injection, protected edits, repeat runs, demo bridge and opt-out.\n";
