<?php
/**
 * Title: GEF - Complete About Page
 * Slug: gef-portal/about-complete
 * Categories: about, featured
 * Description: Fully editable About layout with image, information cards, an introduction, and two closing columns.
 * Viewport Width: 1320
 * Inserter: yes
 */
$gef_about_image = esc_url(get_theme_file_uri('assets/images/gef-wind-farm.webp'));
?>
<!-- wp:group {"className":"gef-about-page","layout":{"type":"constrained"}} -->
<div class="wp-block-group gef-about-page">

<!-- wp:group {"align":"wide","className":"gef-about-summary","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-about-summary">
<!-- wp:paragraph -->
<p>Discover how the Global Environment Facility supports environmental action in Kenya and explore information on projects, funding cycles, environmental priorities, and public resources.</p>
<!-- /wp:paragraph -->
</div><!-- /wp:group -->

<!-- wp:group {"align":"wide","className":"gef-about-hero","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-about-hero">
<!-- wp:columns {"className":"gef-hero-grid"} -->
<div class="wp-block-columns gef-hero-grid">
<!-- wp:column {"width":"57%","className":"gef-about-hero-copy"} -->
<div class="wp-block-column gef-about-hero-copy" style="flex-basis:57%">
<!-- wp:paragraph {"className":"gef-eyebrow"} --><p class="gef-eyebrow">ABOUT GEF IN KENYA</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">Connecting people, projects and environmental progress.</h2><!-- /wp:heading -->
<!-- wp:paragraph --><p>Kenya's natural environment is central to the well-being of its people, the resilience of its communities and the sustainability of its economy. Protecting it requires collaboration, investment and access to reliable information.</p><!-- /wp:paragraph -->
<!-- wp:paragraph --><p>The GEF Kenya Portal is designed to bring information on Global Environment Facility-supported initiatives into one accessible space. Visitors can explore environmental projects, understand funding cycles, access public resources and follow updates on environmental action.</p><!-- /wp:paragraph -->
<!-- wp:paragraph --><p>Our aim is to make environmental information easier to discover, understand and use.</p><!-- /wp:paragraph -->
<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="#gef-about-offerings">Explore the portal</a></div><!-- /wp:button --></div><!-- /wp:buttons -->
</div><!-- /wp:column -->
<!-- wp:column {"width":"43%","className":"gef-photo-column"} -->
<div class="wp-block-column gef-photo-column" style="flex-basis:43%">
<!-- wp:image {"sizeSlug":"full","linkDestination":"none","className":"gef-about-photo"} -->
<figure class="wp-block-image size-full gef-about-photo"><img src="<?php echo $gef_about_image; ?>" alt="Illustrative landscape showing renewable energy wind turbines on green hills"/></figure>
<!-- /wp:image -->
</div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->

<!-- wp:group {"align":"wide","className":"gef-about-features","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-about-features" id="gef-about-offerings">
<!-- wp:paragraph {"className":"gef-eyebrow"} --><p class="gef-eyebrow">WHAT THIS PORTAL OFFERS</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">Making environmental information accessible to everyone.</h2><!-- /wp:heading -->
<!-- wp:columns {"className":"gef-feature-columns"} -->
<div class="wp-block-columns gef-feature-columns">
<!-- wp:column -->
<div class="wp-block-column">
<!-- wp:group {"className":"gef-feature-card","layout":{"type":"constrained"}} -->
<div class="wp-block-group gef-feature-card">
<!-- wp:paragraph {"className":"gef-feature-number"} --><p class="gef-feature-number">01</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Explore environmental projects</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Find information about environmental initiatives, project objectives, partners and areas of intervention across Kenya.</p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
</div><!-- /wp:column -->
<!-- wp:column -->
<div class="wp-block-column">
<!-- wp:group {"className":"gef-feature-card","layout":{"type":"constrained"}} -->
<div class="wp-block-group gef-feature-card">
<!-- wp:paragraph {"className":"gef-feature-number"} --><p class="gef-feature-number">02</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Understand GEF funding</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Explore available information on GEF funding cycles and how environmental priorities are supported through programmes.</p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
</div><!-- /wp:column -->
<!-- wp:column -->
<div class="wp-block-column">
<!-- wp:group {"className":"gef-feature-card","layout":{"type":"constrained"}} -->
<div class="wp-block-group gef-feature-card">
<!-- wp:paragraph {"className":"gef-feature-number"} --><p class="gef-feature-number">03</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Access knowledge and updates</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Follow environmental news, available project updates, publications and educational resources in one place.</p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
</div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->

<!-- wp:group {"align":"wide","className":"gef-about-purpose","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-about-purpose">
<!-- wp:paragraph {"className":"gef-eyebrow"} --><p class="gef-eyebrow">A PARTNERSHIP FOR THE PLANET</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">Understanding the Global Environment Facility</h2><!-- /wp:heading -->
<!-- wp:paragraph --><p>The Global Environment Facility (GEF) brings countries and partners together to address environmental challenges. Its work spans biodiversity, climate change, land degradation, international waters, and chemicals and waste.</p><!-- /wp:paragraph -->
<!-- wp:paragraph --><p>This portal is intended to make information about relevant GEF initiatives in Kenya easier to find and understand. Project-specific claims, partner roles and official statements should be checked against approved sources before publication.</p><!-- /wp:paragraph -->
</div><!-- /wp:group -->

<!-- wp:group {"align":"wide","className":"gef-commitment","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-commitment">
<!-- wp:paragraph {"className":"gef-eyebrow"} --><p class="gef-eyebrow">OUR APPROACH</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">Environmental information that people can use.</h2><!-- /wp:heading -->
<!-- wp:columns -->
<div class="wp-block-columns">
<!-- wp:column -->
<div class="wp-block-column">
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Transparency and accessibility</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>By organizing project information, public resources and updates in one place, the portal aims to help people understand environmental priorities and ongoing initiatives.</p><!-- /wp:paragraph -->
</div><!-- /wp:column -->
<!-- wp:column -->
<div class="wp-block-column">
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Knowledge and collaboration</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Meaningful environmental progress depends on shared knowledge and cooperation. The portal supports information-sharing among public institutions, implementing partners, researchers, civil society and the public.</p><!-- /wp:paragraph -->
</div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->

</div><!-- /wp:group -->
