<?php
/** Offline WordPress-stub regression: this is not a database/browser test. */
declare(strict_types=1);
define('ABSPATH', '/tmp');
$GLOBALS['filters'] = [];
$GLOBALS['shortcodes'] = [];
$GLOBALS['page_slug'] = 'projects';
$GLOBALS['page_raw'] = '';
function add_filter(string $name, callable $fn, int $priority = 10): void { $GLOBALS['filters'][$name][$priority][] = $fn; }
function add_shortcode(string $tag, callable $fn): void { $GLOBALS['shortcodes'][$tag] = $fn; }
function get_permalink(): string { return 'http://localhost:8090/' . $GLOBALS['page_slug'] . '/'; }
function esc_url(string $value): string { return htmlspecialchars($value, ENT_QUOTES); }
function esc_attr(string $value): string { return htmlspecialchars($value, ENT_QUOTES); }
function esc_html(string $value): string { return htmlspecialchars($value, ENT_QUOTES); }
function sanitize_text_field(string $value): string { return strip_tags($value); }
function wp_unslash(string $value): string { return stripslashes($value); }
function selected(string $a, string $b): void { if ($a === $b) echo ' selected="selected"'; }
function is_admin(): bool { return false; }
function is_feed(): bool { return false; }
function is_singular(string $type): bool { return $type === 'page'; }
function get_queried_object_id(): int { return 10; }
function get_the_ID(): int { return 10; }
function get_post_field(string $field, int $id): string {
    return $field === 'post_name' ? $GLOBALS['page_slug'] : $GLOBALS['page_raw'];
}
function do_shortcode(string $tag): string {
    $shortcode = trim($tag, '[]');
    return ($GLOBALS['shortcodes'][$shortcode])();
}
function wp_get_environment_type(): string { return 'local'; }
function wp_parse_url(string $s): array|false { return $s ? parse_url($s) : false; }
function get_transient(string $k): bool { return false; }
function wp_remote_get(string $url, array $args): array { return []; }
function is_wp_error(mixed $x): bool { return false; }
function wp_remote_retrieve_response_code(array $data): int { return 503; }
require __DIR__ . '/../mu-plugins/gef-portal/laravel-preview.php';
require __DIR__ . '/../mu-plugins/gef-portal/portfolio-placeholders.php';
$render = static function (string $html): string {
    foreach ($GLOBALS['filters']['the_content'] as $priority => $callbacks) {
        foreach ($callbacks as $fn) $html = $fn($html);
    }
    return $html;
};
$projects = $render('<p>Custom editor introduction</p>');
assert(str_contains($projects, 'Custom editor introduction'));
assert(str_contains($projects, 'Landscape restoration'));
assert(str_contains($projects, 'Illustrative layout only'));
assert(str_contains($projects, 'gef-bridge-panel'));
assert(substr_count($projects, 'gef-bridge-panel') === 1);
assert($render($projects) === $projects);
$_GET['gef_project_q'] = 'water';
$filtered = do_shortcode('[gef_laravel_projects]');
assert(str_contains($filtered, 'Water and ecosystem protection'));
assert(!str_contains($filtered, '<h3>Landscape restoration</h3>'));
unset($_GET['gef_project_q']);
$GLOBALS['page_raw'] = '<!-- wp:shortcode -->[gef_laravel_projects]<!-- /wp:shortcode -->';
assert($render('<div class="gef-bridge-panel">Pre-rendered module</div>') === '<div class="gef-bridge-panel">Pre-rendered module</div>');
$GLOBALS['page_slug'] = 'cycles';
$GLOBALS['page_raw'] = '';
$cycles = $render('');
assert(str_contains($cycles, 'GEF-9') && str_contains($cycles, '2026–2030'));
assert(str_contains($cycles, 'GEF-7') && str_contains($cycles, '2018–2022'));
assert(!str_contains($cycles, 'sample project(s)'));
$GLOBALS['page_slug'] = 'contact';
assert($render('<p>Contact stays unchanged</p>') === '<p>Contact stays unchanged</p>');
echo "PASS: Non-destructive portfolio fallback, search, cycle labels, and no duplicates.\n";
