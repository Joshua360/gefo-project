<?php
/**
 * Title: GEF | Community Discussion and Poll
 * Slug: gef-portal/community-editorial
 * Categories: pages, featured
 * Keywords: community, discussion forum, polls, participation
 * Description: The community structure, including a discussion topic list and an honest poll preview.
 * Inserter: yes
 */
$gef_community_image = esc_url(get_theme_file_uri('assets/images/home-seedling.webp'));
?>
<!-- wp:group {"align":"full","className":"gef-editorial-page gef-dcc-page gef-community-page gef-functional-page","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull gef-editorial-page gef-dcc-page gef-community-page gef-functional-page">
<!-- wp:group {"align":"wide","className":"gef-dcc-hero gef-functional-hero","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-dcc-hero gef-functional-hero">
<!-- wp:columns {"verticalAlignment":"center","className":"gef-dcc-photo-grid"} --><div class="wp-block-columns are-vertically-aligned-center gef-dcc-photo-grid">
<!-- wp:column {"width":"58%","verticalAlignment":"center"} --><div class="wp-block-column is-vertically-aligned-center" style="flex-basis:58%">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">GEF KENYA / COMMUNITY</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":1,"className":"gef-dcc-display"} --><h1 class="wp-block-heading gef-dcc-display">Shared knowledge. Collective action.</h1><!-- /wp:heading -->
<!-- wp:paragraph {"className":"gef-dcc-lede"} --><p class="gef-dcc-lede">A space for environmental conversations, participation and exchanging lessons across communities and projects.</p><!-- /wp:paragraph -->
</div><!-- /wp:column -->
<!-- wp:column {"width":"42%","verticalAlignment":"center"} --><div class="wp-block-column is-vertically-aligned-center" style="flex-basis:42%">
<!-- wp:image {"sizeSlug":"full","linkDestination":"none","className":"gef-dcc-hero-image"} --><figure class="wp-block-image size-full gef-dcc-hero-image"><img src="<?php echo $gef_community_image; ?>" alt="Young plant growing in restored soil"/></figure><!-- /wp:image -->
</div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"wide","className":"gef-community-region","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-community-region">
<!-- wp:shortcode -->[gef_community_hub]<!-- /wp:shortcode -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"wide","className":"gef-functional-footer","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-functional-footer">
<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">Discover more from the field.</h2><!-- /wp:heading -->
<!-- wp:paragraph --><p>Explore published environmental stories and the public project portfolio.</p><!-- /wp:paragraph -->
<!-- wp:buttons --><div class="wp-block-buttons">
<!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url(home_url('/news/')); ?>">Read News</a></div><!-- /wp:button -->
<!-- wp:button {"className":"is-style-outline"} --><div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url(home_url('/projects/')); ?>">Explore Projects</a></div><!-- /wp:button -->
</div><!-- /wp:buttons -->
</div><!-- /wp:group -->
</div><!-- /wp:group -->
