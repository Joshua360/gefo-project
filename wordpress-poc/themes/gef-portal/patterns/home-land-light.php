<?php
/**
 * Title: GEF | Complete Homepage (Land & Light)
 * Slug: gef-portal/home-land-light
 * Categories: featured, pages
 * Keywords: homepage, GEF, Kenya, environmental portal
 * Description: A complete editorial homepage with editable Cover, Group, Image, Columns, and Query blocks.
 * Viewport Width: 1440
 * Inserter: yes
 */

// URLs are resolved inside WordPress at pattern registration time.
// The images are starting points: editors can use Replace > Media Library / Upload.
$gef_home_hero   = esc_url( get_theme_file_uri( 'assets/images/home-hero-terraces.webp' ) );
$gef_home_plant  = esc_url( get_theme_file_uri( 'assets/images/home-seedling.webp' ) );
$gef_home_wind   = esc_url( get_theme_file_uri( 'assets/images/home-wind.webp' ) );
$gef_home_water  = esc_url( get_theme_file_uri( 'assets/images/home-water.webp' ) );
$gef_home_land   = esc_url( get_theme_file_uri( 'assets/images/home-landscape.webp' ) );
$gef_url_about   = esc_url( home_url( '/about/' ) );
$gef_url_cycles  = esc_url( home_url( '/cycles/' ) );
$gef_url_projects= esc_url( home_url( '/projects/' ) );
$gef_url_news    = esc_url( home_url( '/news/' ) );
$gef_url_gallery = esc_url( home_url( '/gallery/' ) );
$gef_url_docs    = esc_url( home_url( '/documents/' ) );
$gef_url_contact = esc_url( home_url( '/contact/' ) );
?>
<!-- wp:group {"align":"full","className":"gef-home-page","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull gef-home-page">

<!-- wp:cover {"url":"<?php echo $gef_home_hero; ?>","dimRatio":0,"minHeight":740,"minHeightUnit":"px","isDark":true,"align":"full","className":"gef-home-hero"} -->
<div class="wp-block-cover alignfull is-dark gef-home-hero" style="min-height:740px"><span aria-hidden="true" class="wp-block-cover__background has-background-dim-0 has-background-dim"></span><img class="wp-block-cover__image-background" alt="Terraced green landscape seen from above" src="<?php echo $gef_home_hero; ?>" data-object-fit="cover"/><div class="wp-block-cover__inner-container">
<!-- wp:group {"className":"gef-home-hero-inner","layout":{"type":"constrained"}} -->
<div class="wp-block-group gef-home-hero-inner">
<!-- wp:paragraph {"className":"gef-home-kicker gef-home-hero-kicker"} --><p class="gef-home-kicker gef-home-hero-kicker">GLOBAL ENVIRONMENT FACILITY <span aria-hidden="true">/</span> KENYA</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":1,"className":"gef-home-hero-title"} --><h1 class="wp-block-heading gef-home-hero-title">The future of our environment starts with what we know.</h1><!-- /wp:heading -->
<!-- wp:paragraph {"className":"gef-home-hero-description"} --><p class="gef-home-hero-description">Discover environmental initiatives, explore knowledge, and follow the ideas shaping a more resilient Kenya.</p><!-- /wp:paragraph -->
<!-- wp:buttons {"className":"gef-home-hero-actions"} -->
<div class="wp-block-buttons gef-home-hero-actions">
<!-- wp:button {"className":"gef-home-button-primary"} --><div class="wp-block-button gef-home-button-primary"><a class="wp-block-button__link wp-element-button" href="<?php echo $gef_url_projects; ?>">Explore projects</a></div><!-- /wp:button -->
</div><!-- /wp:buttons -->
</div><!-- /wp:group -->
<!-- wp:group {"className":"gef-home-hero-foot","layout":{"type":"flex","justifyContent":"space-between","flexWrap":"wrap"}} -->
<div class="wp-block-group gef-home-hero-foot">
<!-- wp:paragraph --><p>PROJECTS <span aria-hidden="true">·</span> KNOWLEDGE <span aria-hidden="true">·</span> COLLABORATION</p><!-- /wp:paragraph -->
<!-- wp:paragraph --><p>Scroll to explore <span aria-hidden="true">↓</span></p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
</div></div><!-- /wp:cover -->

<!-- wp:group {"align":"wide","className":"gef-home-introduction gef-home-section","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-home-introduction gef-home-section">
<!-- wp:columns {"verticalAlignment":"center","className":"gef-home-intro-columns"} -->
<div class="wp-block-columns are-vertically-aligned-center gef-home-intro-columns">
<!-- wp:column {"verticalAlignment":"center","width":"55%"} -->
<div class="wp-block-column is-vertically-aligned-center" style="flex-basis:55%">
<!-- wp:paragraph {"className":"gef-home-kicker"} --><p class="gef-home-kicker">A SPACE TO EXPLORE</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2,"className":"gef-home-section-heading"} --><h2 class="wp-block-heading gef-home-section-heading">A clearer view of Kenya's environmental journey.</h2><!-- /wp:heading -->
</div><!-- /wp:column -->
<!-- wp:column {"verticalAlignment":"center","width":"45%"} -->
<div class="wp-block-column is-vertically-aligned-center" style="flex-basis:45%">
<!-- wp:paragraph {"className":"gef-home-intro-copy"} --><p class="gef-home-intro-copy">Environmental progress is built across communities, institutions, ecosystems and generations. The GEF Kenya Portal brings together information to help people understand the priorities, initiatives and knowledge behind that work.</p><!-- /wp:paragraph -->
<!-- wp:paragraph {"className":"gef-home-text-link"} --><p class="gef-home-text-link"><a href="<?php echo $gef_url_about; ?>">Get to know the portal</a></p><!-- /wp:paragraph -->
</div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->

<!-- wp:group {"align":"wide","className":"gef-home-pathways","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-home-pathways">
<!-- wp:columns {"className":"gef-home-pathway-columns"} -->
<div class="wp-block-columns gef-home-pathway-columns">
<!-- wp:column -->
<div class="wp-block-column">
<!-- wp:group {"className":"gef-home-pathway","layout":{"type":"constrained"}} -->
<div class="wp-block-group gef-home-pathway">
<!-- wp:paragraph {"className":"gef-home-step"} --><p class="gef-home-step">01 <span> / EXPLORE</span></p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Projects &amp; initiatives</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Discover the environmental issues, places and programmes represented in Kenya's GEF portfolio.</p><!-- /wp:paragraph -->
<!-- wp:paragraph {"className":"gef-home-pathway-link"} --><p class="gef-home-pathway-link"><a href="<?php echo $gef_url_projects; ?>">View projects</a></p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
</div><!-- /wp:column -->
<!-- wp:column -->
<div class="wp-block-column">
<!-- wp:group {"className":"gef-home-pathway","layout":{"type":"constrained"}} -->
<div class="wp-block-group gef-home-pathway">
<!-- wp:paragraph {"className":"gef-home-step"} --><p class="gef-home-step">02 <span> / UNDERSTAND</span></p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">GEF funding cycles</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Learn how funding periods help organize environmental priorities and guide programme planning.</p><!-- /wp:paragraph -->
<!-- wp:paragraph {"className":"gef-home-pathway-link"} --><p class="gef-home-pathway-link"><a href="<?php echo $gef_url_cycles; ?>">Explore cycles</a></p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
</div><!-- /wp:column -->
<!-- wp:column -->
<div class="wp-block-column">
<!-- wp:group {"className":"gef-home-pathway","layout":{"type":"constrained"}} -->
<div class="wp-block-group gef-home-pathway">
<!-- wp:paragraph {"className":"gef-home-step"} --><p class="gef-home-step">03 <span> / DISCOVER</span></p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Resources &amp; insight</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Browse publications, knowledge materials and stories that bring environmental action into focus.</p><!-- /wp:paragraph -->
<!-- wp:paragraph {"className":"gef-home-pathway-link"} --><p class="gef-home-pathway-link"><a href="<?php echo $gef_url_docs; ?>">Explore resources</a></p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
</div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->

<!-- wp:group {"align":"wide","className":"gef-home-feature gef-home-section","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-home-feature gef-home-section">
<!-- wp:columns {"className":"gef-home-feature-columns"} -->
<div class="wp-block-columns gef-home-feature-columns">
<!-- wp:column {"className":"gef-home-feature-photo"} -->
<div class="wp-block-column gef-home-feature-photo">
<!-- wp:image {"sizeSlug":"full","linkDestination":"none","className":"gef-home-feature-image"} -->
<figure class="wp-block-image size-full gef-home-feature-image"><img src="<?php echo $gef_home_plant; ?>" alt="Hands protecting a young green plant in soil"/></figure><!-- /wp:image -->
<!-- wp:paragraph {"className":"gef-home-image-credit"} --><p class="gef-home-image-credit">The work of restoration starts small.</p><!-- /wp:paragraph -->
</div><!-- /wp:column -->
<!-- wp:column {"className":"gef-home-feature-copy"} -->
<div class="wp-block-column gef-home-feature-copy">
<!-- wp:paragraph {"className":"gef-home-kicker"} --><p class="gef-home-kicker">WHY THIS MATTERS</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2,"className":"gef-home-section-heading"} --><h2 class="wp-block-heading gef-home-section-heading">Healthy ecosystems. Stronger communities.</h2><!-- /wp:heading -->
<!-- wp:paragraph --><p>From restoring landscapes to responding to climate challenges, environmental action connects natural systems with the people who depend on them.</p><!-- /wp:paragraph -->
<!-- wp:paragraph --><p>Explore information and learning resources that help make those connections more visible.</p><!-- /wp:paragraph -->
<!-- wp:paragraph {"className":"gef-home-text-link"} --><p class="gef-home-text-link"><a href="<?php echo $gef_url_gallery; ?>">Explore the gallery</a></p><!-- /wp:paragraph -->
</div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->

<!-- wp:group {"align":"wide","className":"gef-home-focus gef-home-section","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-home-focus gef-home-section">
<!-- wp:group {"className":"gef-home-section-intro","layout":{"type":"flex","justifyContent":"space-between","flexWrap":"wrap"}} -->
<div class="wp-block-group gef-home-section-intro">
<!-- wp:group {"layout":{"type":"constrained"}} -->
<div class="wp-block-group">
<!-- wp:paragraph {"className":"gef-home-kicker"} --><p class="gef-home-kicker">CONNECTED PRIORITIES</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2,"className":"gef-home-section-heading"} --><h2 class="wp-block-heading gef-home-section-heading">One environment. Many perspectives.</h2><!-- /wp:heading -->
</div><!-- /wp:group -->
<!-- wp:paragraph {"className":"gef-home-focus-lead"} --><p class="gef-home-focus-lead">A starting point for exploring the themes that shape environmental investment and community resilience.</p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
<!-- wp:columns {"className":"gef-home-focus-grid"} -->
<div class="wp-block-columns gef-home-focus-grid">
<!-- wp:column -->
<div class="wp-block-column">
<!-- wp:group {"className":"gef-home-focus-card","layout":{"type":"constrained"}} -->
<div class="wp-block-group gef-home-focus-card">
<!-- wp:image {"sizeSlug":"full","linkDestination":"none"} --><figure class="wp-block-image size-full"><img src="<?php echo $gef_home_land; ?>" alt="Single tree standing in a green landscape"/></figure><!-- /wp:image -->
<!-- wp:paragraph {"className":"gef-home-topic"} --><p class="gef-home-topic">LAND &amp; BIODIVERSITY</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Protecting what sustains us.</h3><!-- /wp:heading -->
<!-- wp:paragraph {"className":"gef-home-card-link"} --><p class="gef-home-card-link"><a href="<?php echo $gef_url_projects; ?>">Explore projects</a></p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
</div><!-- /wp:column -->
<!-- wp:column -->
<div class="wp-block-column">
<!-- wp:group {"className":"gef-home-focus-card","layout":{"type":"constrained"}} -->
<div class="wp-block-group gef-home-focus-card">
<!-- wp:image {"sizeSlug":"full","linkDestination":"none"} --><figure class="wp-block-image size-full"><img src="<?php echo $gef_home_wind; ?>" alt="Wind turbines across green rolling hills"/></figure><!-- /wp:image -->
<!-- wp:paragraph {"className":"gef-home-topic"} --><p class="gef-home-topic">CLIMATE &amp; ENERGY</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Building for a changing climate.</h3><!-- /wp:heading -->
<!-- wp:paragraph {"className":"gef-home-card-link"} --><p class="gef-home-card-link"><a href="<?php echo $gef_url_cycles; ?>">GEF cycles</a></p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
</div><!-- /wp:column -->
<!-- wp:column -->
<div class="wp-block-column">
<!-- wp:group {"className":"gef-home-focus-card","layout":{"type":"constrained"}} -->
<div class="wp-block-group gef-home-focus-card">
<!-- wp:image {"sizeSlug":"full","linkDestination":"none"} --><figure class="wp-block-image size-full"><img src="<?php echo $gef_home_water; ?>" alt="Aerial view of water treatment basins"/></figure><!-- /wp:image -->
<!-- wp:paragraph {"className":"gef-home-topic"} --><p class="gef-home-topic">WATER &amp; ECOSYSTEMS</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Understanding shared resources.</h3><!-- /wp:heading -->
<!-- wp:paragraph {"className":"gef-home-card-link"} --><p class="gef-home-card-link"><a href="<?php echo $gef_url_gallery; ?>">View gallery</a></p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
</div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->

<!-- wp:group {"align":"wide","className":"gef-home-news gef-home-section","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-home-news gef-home-section">
<!-- wp:group {"className":"gef-home-section-intro","layout":{"type":"flex","justifyContent":"space-between","flexWrap":"wrap"}} -->
<div class="wp-block-group gef-home-section-intro">
<!-- wp:group {"layout":{"type":"constrained"}} -->
<div class="wp-block-group">
<!-- wp:paragraph {"className":"gef-home-kicker"} --><p class="gef-home-kicker">LATEST FROM THE PORTAL</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2,"className":"gef-home-section-heading"} --><h2 class="wp-block-heading gef-home-section-heading">Stories, updates and ideas.</h2><!-- /wp:heading -->
</div><!-- /wp:group -->
<!-- wp:paragraph {"className":"gef-home-text-link"} --><p class="gef-home-text-link"><a href="<?php echo $gef_url_news; ?>">All news and updates</a></p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
<!-- wp:query {"query":{"perPage":3,"pages":0,"offset":0,"postType":"post","order":"desc","orderBy":"date","inherit":false},"className":"gef-home-news-query"} -->
<div class="wp-block-query gef-home-news-query">
<!-- wp:post-template {"layout":{"type":"grid","columnCount":3}} -->
<!-- wp:post-featured-image {"isLink":true,"aspectRatio":"3/2"} /-->
<!-- wp:post-date /-->
<!-- wp:post-title {"isLink":true,"level":3} /-->
<!-- wp:post-excerpt {"moreText":""} /-->
<!-- /wp:post-template -->
<!-- wp:query-no-results -->
<!-- wp:group {"className":"gef-home-news-empty","layout":{"type":"constrained"}} -->
<div class="wp-block-group gef-home-news-empty">
<!-- wp:paragraph --><p>New articles and project stories will appear here as they are published.</p><!-- /wp:paragraph -->
<!-- wp:paragraph {"className":"gef-home-text-link"} --><p class="gef-home-text-link"><a href="<?php echo $gef_url_news; ?>">Visit the news page</a></p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
<!-- /wp:query-no-results -->
</div><!-- /wp:query -->
</div><!-- /wp:group -->

<!-- wp:group {"align":"wide","className":"gef-home-closing","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-home-closing">
<!-- wp:paragraph {"className":"gef-home-kicker"} --><p class="gef-home-kicker">STAY CONNECTED</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">Every environmental story is part of a bigger picture.</h2><!-- /wp:heading -->
<!-- wp:paragraph --><p>Explore information, find useful resources and connect with the work taking shape across Kenya.</p><!-- /wp:paragraph -->
<!-- wp:buttons -->
<div class="wp-block-buttons">
<!-- wp:button {"className":"gef-home-button-primary"} --><div class="wp-block-button gef-home-button-primary"><a class="wp-block-button__link wp-element-button" href="<?php echo $gef_url_about; ?>">Learn about GEF Kenya</a></div><!-- /wp:button -->
<!-- wp:button {"className":"gef-home-button-ghost"} --><div class="wp-block-button gef-home-button-ghost"><a class="wp-block-button__link wp-element-button" href="<?php echo $gef_url_contact; ?>">Get in touch</a></div><!-- /wp:button -->
</div><!-- /wp:buttons -->
</div><!-- /wp:group -->

</div><!-- /wp:group -->
