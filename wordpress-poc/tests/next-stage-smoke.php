<?php
/** Zero-database regression checks for targeted Gutenberg changes. */
declare(strict_types=1);
define('GEF_NEXT_STAGE_TEST_FUNCTIONS_ONLY', true);
require __DIR__ . '/../scripts/setup-home-and-portfolio.php';
$hero = <<<'HTML'
<!-- wp:group {"className":"gef-home-page"} -->
<!-- wp:cover {"className":"gef-home-hero"} -->
<div class="gef-home-hero">
<!-- wp:buttons --><div>
<!-- wp:button {"className":"gef-home-button-primary"} --><div>Explore projects</div><!-- /wp:button -->
<!-- wp:button {"className":"gef-home-button-ghost"} --><div>About the portal</div><!-- /wp:button -->
</div><!-- /wp:buttons -->
</div><!-- /wp:cover -->
<!-- wp:paragraph --><p>Other edits stay exactly the same.</p><!-- /wp:paragraph -->
HTML;
[$changed,$status] = gef_next_home_one_cta($hero);
assert($status === 'ready');
assert(!str_contains($changed, 'About the portal'));
assert(str_contains($changed, 'Explore projects'));
assert(str_contains($changed, 'Other edits stay exactly the same.'));
[$again,$repeat] = gef_next_home_one_cta($changed);
assert($again === $changed && $repeat === 'already_one_cta');
[$none,$protected] = gef_next_home_one_cta('<p>Unrelated Gutenberg content</p>');
assert($protected === 'protected_no_home_hero' && $none === '<p>Unrelated Gutenberg content</p>');
foreach (['projects','cycles'] as $slug) {
    [$with,$result] = gef_next_portfolio_block('<!-- wp:paragraph --><p>Existing custom text</p><!-- /wp:paragraph -->', $slug);
    assert($result === 'ready' && str_contains($with,'Existing custom text'));
    assert(substr_count($with, '[gef_laravel_' . $slug . ']') === 1);
    [$again,$result] = gef_next_portfolio_block($with, $slug);
    assert($result === 'already_active' && $again === $with);
}
echo "PASS: Safe Home hero cleanup, custom Gutenberg preservation, and repeat-safe portfolio insertion.\n";
