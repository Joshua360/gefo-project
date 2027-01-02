<?php
/**
 * Title: GEF | Gallery Editorial Landing
 * Slug: gef-portal/gallery-editorial
 * Categories: pages, featured
 * Keywords: gallery, photographs, images, Kenya, landscape
 * Description: Editable photo-led GEF gallery with native WordPress Gallery block and replaceable starter images.
 * Inserter: yes
 */
$gef_gallery_landscape = esc_url(get_theme_file_uri('assets/images/home-landscape.webp'));
$gef_gallery_water = esc_url(get_theme_file_uri('assets/images/home-water.webp'));
$gef_gallery_wind = esc_url(get_theme_file_uri('assets/images/home-wind.webp'));
$gef_gallery_terraces = esc_url(get_theme_file_uri('assets/images/home-hero-terraces.webp'));
$gef_gallery_news = esc_url(home_url('/news/'));
$gef_gallery_projects = esc_url(home_url('/projects/'));
?>
<!-- wp:group {"align":"full","className":"gef-editorial-page gef-gallery-page","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull gef-editorial-page gef-gallery-page">
<!-- wp:group {"align":"wide","className":"gef-gallery-intro","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-gallery-intro">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">GEF KENYA / VISUAL STORIES</p><!-- /wp:paragraph -->
<!-- wp:columns {"className":"gef-gallery-intro-grid","verticalAlignment":"bottom"} -->
<div class="wp-block-columns are-vertically-aligned-bottom gef-gallery-intro-grid">
<!-- wp:column {"width":"63%","verticalAlignment":"bottom"} -->
<div class="wp-block-column is-vertically-aligned-bottom" style="flex-basis:63%">
<!-- wp:heading {"level":1,"className":"gef-gallery-title"} --><h1 class="wp-block-heading gef-gallery-title">The environment, seen differently.</h1><!-- /wp:heading -->
</div><!-- /wp:column -->
<!-- wp:column {"width":"37%","verticalAlignment":"bottom"} -->
<div class="wp-block-column is-vertically-aligned-bottom" style="flex-basis:37%">
<!-- wp:paragraph {"className":"gef-gallery-lede"} --><p class="gef-gallery-lede">A visual window into the landscapes, ecosystems and people at the heart of environmental stewardship.</p><!-- /wp:paragraph -->
</div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"wide","className":"gef-gallery-feature","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-gallery-feature">
<!-- wp:image {"sizeSlug":"full","linkDestination":"none","className":"gef-gallery-cover"} -->
<figure class="wp-block-image size-full gef-gallery-cover"><img src="<?php echo $gef_gallery_terraces; ?>" alt="Terraced green landscape under changing light"/></figure><!-- /wp:image -->
<!-- wp:group {"className":"gef-gallery-feature-caption","layout":{"type":"flex","justifyContent":"space-between","flexWrap":"wrap"}} -->
<div class="wp-block-group gef-gallery-feature-caption">
<!-- wp:paragraph --><p>LANDSCAPES &amp; LIVELIHOODS</p><!-- /wp:paragraph -->
<!-- wp:paragraph --><p>Nature · People · Place</p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"wide","className":"gef-gallery-collection","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-gallery-collection">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">A GROWING VISUAL ARCHIVE</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2,"className":"gef-gallery-section-title"} --><h2 class="wp-block-heading gef-gallery-section-title">Scenes of environmental action</h2><!-- /wp:heading -->
<!-- wp:paragraph {"className":"gef-gallery-section-description"} --><p class="gef-gallery-section-description">Explore themes of land, water and energy through imagery that connects the natural environment with the decisions shaping our shared future.</p><!-- /wp:paragraph -->
<!-- wp:gallery {"columns":3,"linkTo":"none","sizeSlug":"large","className":"gef-gallery-native"} -->
<figure class="wp-block-gallery has-nested-images columns-3 is-cropped gef-gallery-native">
<!-- wp:image {"sizeSlug":"large","linkDestination":"none"} -->
<figure class="wp-block-image size-large"><img src="<?php echo $gef_gallery_landscape; ?>" alt="Green rolling landscape"/></figure><!-- /wp:image -->
<!-- wp:image {"sizeSlug":"large","linkDestination":"none"} -->
<figure class="wp-block-image size-large"><img src="<?php echo $gef_gallery_water; ?>" alt="Waterway and green natural surroundings"/></figure><!-- /wp:image -->
<!-- wp:image {"sizeSlug":"large","linkDestination":"none"} -->
<figure class="wp-block-image size-large"><img src="<?php echo $gef_gallery_wind; ?>" alt="Wind energy infrastructure in an open landscape"/></figure><!-- /wp:image -->
</figure><!-- /wp:gallery -->
<!-- wp:paragraph {"className":"gef-gallery-credit"} --><p class="gef-gallery-credit">Illustrative imagery for this local design preview; verified project photography can be added as the collection grows.</p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"full","className":"gef-gallery-bottom","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull gef-gallery-bottom">
<!-- wp:group {"align":"wide","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">THE STORY CONTINUES</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">Every photograph has a story.</h2><!-- /wp:heading -->
<!-- wp:paragraph --><p>Learn more about the environmental themes behind the images through projects, field stories and public resources.</p><!-- /wp:paragraph -->
<!-- wp:buttons --><div class="wp-block-buttons">
<!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo $gef_gallery_news; ?>">Read latest news</a></div><!-- /wp:button -->
<!-- wp:button {"className":"is-style-outline"} --><div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="<?php echo $gef_gallery_projects; ?>">Explore projects</a></div><!-- /wp:button -->
</div><!-- /wp:buttons -->
</div><!-- /wp:group -->
</div><!-- /wp:group -->
</div><!-- /wp:group -->
