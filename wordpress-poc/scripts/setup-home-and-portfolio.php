<?php
/**
 * Local WordPress Gutenberg update: remove only the secondary About button in
 * the Home hero and add one shortcode block to Projects/Cycles. Never replace
 * unrelated Gutenberg blocks or user content. --check remains read-only.
 */
declare(strict_types=1);

function gef_next_home_one_cta(string $content): array
{
    $start = strpos($content, 'gef-home-hero');
    if ($start === false) return [$content, 'protected_no_home_hero'];
    $end = strpos($content, '<!-- /wp:cover -->', $start);
    if ($end === false) return [$content, 'protected_invalid_hero'];
    $hero = substr($content, $start, $end - $start);
    if (!str_contains($hero, 'gef-home-button-primary')) return [$content, 'protected_primary_missing'];
    if (!str_contains($hero, 'About the portal')) return [$content, 'already_one_cta'];
    $pattern = '~<!-- wp:button\b(?:(?!-->).)*gef-home-button-ghost(?:(?!-->).)*-->.*?<!-- /wp:button -->\s*~s';
    $matched = preg_match_all($pattern, $hero, $matches);
    if ($matched !== 1 || !str_contains($matches[0][0], 'About the portal')) {
        return [$content, 'protected_hero_customized'];
    }
    $newHero = preg_replace($pattern, '', $hero, 1);
    if (!is_string($newHero) || str_contains($newHero, 'About the portal') || !str_contains($newHero, 'gef-home-button-primary')) {
        return [$content, 'protected_safety_check'];
    }
    return [substr($content, 0, $start) . $newHero . substr($content, $end), 'ready'];
}

function gef_next_portfolio_block(string $content, string $slug): array
{
    if (!in_array($slug, ['projects', 'cycles'], true)) return [$content, 'protected_invalid_slug'];
    $tag = $slug === 'projects' ? 'gef_laravel_projects' : 'gef_laravel_cycles';
    if (str_contains($content, '[' . $tag . ']')) return [$content, 'already_active'];
    $block = "<!-- wp:group {\"align\":\"wide\",\"className\":\"gef-bridge-region\",\"layout\":{\"type\":\"constrained\"}} -->\n"
        . '<div class="wp-block-group alignwide gef-bridge-region">' . "\n"
        . "<!-- wp:shortcode -->\n[{$tag}]\n<!-- /wp:shortcode -->\n"
        . "</div><!-- /wp:group -->\n\n";
    return [$block . $content, 'ready'];
}

if (defined('GEF_NEXT_STAGE_TEST_FUNCTIONS_ONLY')) return;
if (PHP_SAPI !== 'cli' || !in_array($argv[1] ?? '', ['--check', '--apply'], true)) {
    fwrite(STDERR, "Usage: php setup-home-and-portfolio.php --check|--apply\n"); exit(2);
}
require '/var/www/html/wp-load.php';
if (wp_get_environment_type() !== 'local') {
    fwrite(STDERR, "REFUSED: local WordPress only.\n"); exit(2);
}
$ready = 0;
$protected = 0;
$applied = 0;
foreach (['home', 'projects', 'cycles'] as $slug) {
    $page = get_page_by_path($slug, OBJECT, 'page');
    if (!$page || !in_array($page->post_status, ['publish','private','draft'], true)) {
        echo strtoupper($slug) . ": PROTECTED (page missing or unavailable)\n";
        $protected++;
        continue;
    }
    $raw = (string) $page->post_content;
    [$updated, $status] = $slug === 'home'
        ? gef_next_home_one_cta($raw)
        : gef_next_portfolio_block($raw, $slug);
    echo strtoupper($slug) . ': ' . strtoupper($status) . " (page #{$page->ID})\n";
    if (str_starts_with($status, 'protected')) { $protected++; continue; }
    if ($status !== 'ready') continue;
    $ready++;
    if ($argv[1] === '--check') continue;

    $backup = '_gef_next_stage_before_20261229';
    if (!metadata_exists('post', (int) $page->ID, $backup)) {
        add_post_meta((int) $page->ID, $backup, $raw, true);
    }
    wp_save_post_revision((int) $page->ID);
    $result = wp_update_post(['ID' => (int) $page->ID, 'post_content' => wp_slash($updated)], true);
    if (is_wp_error($result) || !$result) {
        fwrite(STDERR, "ERROR: Could not update {$slug}; backup is retained.\n"); exit(1);
    }
    $applied++;
}
echo ($argv[1] === '--check' ? 'CHECK COMPLETE' : 'APPLIED')
    . ": {$ready} ready; {$applied} updated; {$protected} protected.\n";
