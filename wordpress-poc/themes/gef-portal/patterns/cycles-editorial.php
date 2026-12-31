<?php
/**
 * Title: GEF | Cycles Editorial Landing
 * Slug: gef-portal/cycles-editorial
 * Categories: pages, featured
 * Keywords: cycles, funding, GEF, Kenya
 * Description: A fully editable GEF funding-cycles landing page, with no fabricated cycle or grant figures.
 * Inserter: yes
 */
$gef_cycles_image = esc_url(get_theme_file_uri('assets/images/home-landscape.webp'));
$gef_cycles_projects = esc_url(home_url('/projects/'));
$gef_cycles_documents = esc_url(home_url('/documents/'));
?>
<!-- wp:group {"align":"full","className":"gef-editorial-page gef-cycles-page","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull gef-editorial-page gef-cycles-page">
<!-- wp:group {"align":"wide","className":"gef-ep-hero","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-ep-hero">
<!-- wp:columns {"verticalAlignment":"center","className":"gef-ep-hero-columns"} -->
<div class="wp-block-columns are-vertically-aligned-center gef-ep-hero-columns">
<!-- wp:column {"verticalAlignment":"center","width":"54%","className":"gef-ep-hero-copy"} -->
<div class="wp-block-column is-vertically-aligned-center gef-ep-hero-copy" style="flex-basis:54%">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">GEF FUNDING / EXPLAINED</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":1} --><h1 class="wp-block-heading">Understanding GEF funding cycles.</h1><!-- /wp:heading -->
<!-- wp:paragraph {"className":"gef-ep-lede"} --><p class="gef-ep-lede">Environmental progress is a long-term commitment. Explore how GEF funding periods organize shared priorities, connect partners and support environmental action.</p><!-- /wp:paragraph -->
<!-- wp:paragraph {"className":"gef-ep-link"} --><p class="gef-ep-link"><a href="<?php echo $gef_cycles_documents; ?>">Browse public resources</a></p><!-- /wp:paragraph -->
</div><!-- /wp:column -->
<!-- wp:column {"verticalAlignment":"center","width":"46%"} -->
<div class="wp-block-column is-vertically-aligned-center" style="flex-basis:46%">
<!-- wp:image {"sizeSlug":"full","linkDestination":"none","className":"gef-ep-hero-image"} -->
<figure class="wp-block-image size-full gef-ep-hero-image"><img src="<?php echo $gef_cycles_image; ?>" alt="Green landscapes reflecting long-term environmental stewardship"/></figure><!-- /wp:image -->
</div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"wide","className":"gef-ep-section","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-ep-section">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">A LONG-TERM PERSPECTIVE</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2,"className":"gef-ep-section-heading"} --><h2 class="wp-block-heading gef-ep-section-heading">From priorities to progress.</h2><!-- /wp:heading -->
<!-- wp:columns {"className":"gef-ep-steps"} -->
<div class="wp-block-columns gef-ep-steps">
<!-- wp:column --><div class="wp-block-column">
<!-- wp:group {"className":"gef-ep-step","layout":{"type":"constrained"}} --><div class="wp-block-group gef-ep-step">
<!-- wp:paragraph {"className":"gef-ep-step-number"} --><p class="gef-ep-step-number">01 / PRIORITIES</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Identify needs</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Funding periods help frame environmental priorities and guide dialogue about the challenges that need coordinated responses.</p><!-- /wp:paragraph -->
</div><!-- /wp:group --></div><!-- /wp:column -->
<!-- wp:column --><div class="wp-block-column">
<!-- wp:group {"className":"gef-ep-step","layout":{"type":"constrained"}} --><div class="wp-block-group gef-ep-step">
<!-- wp:paragraph {"className":"gef-ep-step-number"} --><p class="gef-ep-step-number">02 / COLLABORATION</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Develop opportunities</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Institutions and partners develop projects and programmes within the relevant GEF priorities, requirements and country context.</p><!-- /wp:paragraph -->
</div><!-- /wp:group --></div><!-- /wp:column -->
<!-- wp:column --><div class="wp-block-column">
<!-- wp:group {"className":"gef-ep-step","layout":{"type":"constrained"}} --><div class="wp-block-group gef-ep-step">
<!-- wp:paragraph {"className":"gef-ep-step-number"} --><p class="gef-ep-step-number">03 / LEARNING</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Follow implementation</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Project updates, publications and lessons can help explain how environmental initiatives evolve over time.</p><!-- /wp:paragraph -->
</div><!-- /wp:group --></div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"wide","className":"gef-ep-note","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-ep-note">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">EXPLORE BY CYCLE</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">A growing reference for Kenya's GEF portfolio.</h2><!-- /wp:heading -->
<!-- wp:paragraph --><p>This page introduces the funding-cycle framework. Confirmed cycle-specific projects, dates and documents can be added as the portal's data integration is completed. We intentionally have not inserted illustrative funding totals or unverified project lists.</p><!-- /wp:paragraph -->
<!-- wp:paragraph {"className":"gef-ep-link"} --><p class="gef-ep-link"><a href="<?php echo $gef_cycles_projects; ?>">Explore the Projects page</a></p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"full","className":"gef-ep-callout","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull gef-ep-callout">
<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">KNOWLEDGE &amp; TRANSPARENCY</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">Understand the context. Explore the work.</h2><!-- /wp:heading -->
<!-- wp:paragraph --><p>Use the project portfolio and public resources to learn how environmental priorities connect with programmes and partnerships.</p><!-- /wp:paragraph -->
<!-- wp:buttons --><div class="wp-block-buttons">
<!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo $gef_cycles_documents; ?>">View resources</a></div><!-- /wp:button -->
</div><!-- /wp:buttons -->
</div><!-- /wp:group -->
</div><!-- /wp:group -->
</div><!-- /wp:group -->
