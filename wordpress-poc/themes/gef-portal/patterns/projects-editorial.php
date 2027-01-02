<?php
/**
 * Title: GEF | Projects Editorial Landing
 * Slug: gef-portal/projects-editorial
 * Categories: pages, featured
 * Keywords: projects, GEF, Kenya, portfolio
 * Description: A fully editable projects landing page; actual project records will be integrated from Laravel later.
 * Inserter: yes
 */
$gef_projects_photo = esc_url(get_theme_file_uri('assets/images/home-seedling.webp'));
$gef_projects_cycles = esc_url(home_url('/cycles/'));
$gef_projects_docs = esc_url(home_url('/documents/'));
$gef_projects_contact = esc_url(home_url('/contact/'));
?>
<!-- wp:group {"align":"full","className":"gef-editorial-page gef-projects-page","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull gef-editorial-page gef-projects-page">
<!-- wp:group {"align":"wide","className":"gef-ep-hero","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-ep-hero">
<!-- wp:columns {"verticalAlignment":"center","className":"gef-ep-hero-columns"} -->
<div class="wp-block-columns are-vertically-aligned-center gef-ep-hero-columns">
<!-- wp:column {"verticalAlignment":"center","width":"54%","className":"gef-ep-hero-copy"} -->
<div class="wp-block-column is-vertically-aligned-center gef-ep-hero-copy" style="flex-basis:54%">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">GEF KENYA / PROJECTS</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":1} --><h1 class="wp-block-heading">Where environmental priorities become action.</h1><!-- /wp:heading -->
<!-- wp:paragraph {"className":"gef-ep-lede"} --><p class="gef-ep-lede">Explore the themes, people and partnerships behind environmental initiatives. This portal will connect projects with the knowledge and resources that make their work easier to understand.</p><!-- /wp:paragraph -->
<!-- wp:paragraph {"className":"gef-ep-link"} --><p class="gef-ep-link"><a href="<?php echo $gef_projects_cycles; ?>">Understand GEF funding cycles</a></p><!-- /wp:paragraph -->
</div><!-- /wp:column -->
<!-- wp:column {"verticalAlignment":"center","width":"46%"} -->
<div class="wp-block-column is-vertically-aligned-center" style="flex-basis:46%">
<!-- wp:image {"sizeSlug":"full","linkDestination":"none","className":"gef-ep-hero-image"} -->
<figure class="wp-block-image size-full gef-ep-hero-image"><img src="<?php echo $gef_projects_photo; ?>" alt="Hands tending a young seedling in soil"/></figure><!-- /wp:image -->
</div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"wide","className":"gef-ep-section","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-ep-section">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">AREAS OF ACTION</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2,"className":"gef-ep-section-heading"} --><h2 class="wp-block-heading gef-ep-section-heading">A connected approach to environmental challenges.</h2><!-- /wp:heading -->
<!-- wp:columns {"className":"gef-ep-focus-columns"} -->
<div class="wp-block-columns gef-ep-focus-columns">
<!-- wp:column --><div class="wp-block-column">
<!-- wp:group {"className":"gef-ep-focus","layout":{"type":"constrained"}} --><div class="wp-block-group gef-ep-focus">
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Nature &amp; biodiversity</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Discover how conservation, landscape stewardship and ecosystem health shape environmental priorities.</p><!-- /wp:paragraph -->
</div><!-- /wp:group --></div><!-- /wp:column -->
<!-- wp:column --><div class="wp-block-column">
<!-- wp:group {"className":"gef-ep-focus","layout":{"type":"constrained"}} --><div class="wp-block-group gef-ep-focus">
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Climate &amp; resilience</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Learn about approaches that help people and ecosystems respond to changing environmental conditions.</p><!-- /wp:paragraph -->
</div><!-- /wp:group --></div><!-- /wp:column -->
<!-- wp:column --><div class="wp-block-column">
<!-- wp:group {"className":"gef-ep-focus","layout":{"type":"constrained"}} --><div class="wp-block-group gef-ep-focus">
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Land &amp; water</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Explore the connections between land restoration, healthy watersheds and sustainable resource use.</p><!-- /wp:paragraph -->
</div><!-- /wp:group --></div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"wide","className":"gef-ep-note","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-ep-note">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">PROJECT DIRECTORY</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">Project information, in one place.</h2><!-- /wp:heading -->
<!-- wp:paragraph --><p>Individual project records, implementing partners, locations and progress information will be connected from the verified GEF platform data. For now, this page provides an editable introduction without inventing project names or outcomes.</p><!-- /wp:paragraph -->
<!-- wp:paragraph {"className":"gef-ep-link"} --><p class="gef-ep-link"><a href="<?php echo $gef_projects_docs; ?>">Browse documents</a></p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"full","className":"gef-ep-callout","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull gef-ep-callout">
<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">CONNECT &amp; CONTRIBUTE</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">A place to discover, learn and connect.</h2><!-- /wp:heading -->
<!-- wp:paragraph --><p>Find out more about the portal, explore published resources, or get in touch with the GEF Kenya team through the contact page.</p><!-- /wp:paragraph -->
<!-- wp:buttons --><div class="wp-block-buttons">
<!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo $gef_projects_contact; ?>">Contact the team</a></div><!-- /wp:button -->
</div><!-- /wp:buttons -->
</div><!-- /wp:group -->
</div><!-- /wp:group -->
</div><!-- /wp:group -->
