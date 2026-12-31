<?php
/**
 * Title: GEF | Community & Participation
 * Slug: gef-portal/community-editorial
 * Categories: pages, featured
 * Keywords: community, participation, people, knowledge, collaboration
 * Description: GEF Community landing page with photo-led intro, participation topics and links.
 * Inserter: yes
 */
$gef_community_image = esc_url(get_theme_file_uri('assets/images/home-landscape.webp'));
$gef_community_detail = esc_url(get_theme_file_uri('assets/images/home-seedling.webp'));
$gef_community_news = esc_url(home_url('/news/'));
$gef_community_projects = esc_url(home_url('/projects/'));
$gef_community_contact = esc_url(home_url('/contact/'));
?>
<!-- wp:group {"align":"full","className":"gef-editorial-page gef-dcc-page gef-community-page","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull gef-editorial-page gef-dcc-page gef-community-page">
<!-- wp:group {"align":"wide","className":"gef-dcc-hero gef-community-hero","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-dcc-hero gef-community-hero">
<!-- wp:columns {"className":"gef-dcc-photo-grid","verticalAlignment":"center"} -->
<div class="wp-block-columns are-vertically-aligned-center gef-dcc-photo-grid">
<!-- wp:column {"width":"55%","verticalAlignment":"center"} --><div class="wp-block-column is-vertically-aligned-center" style="flex-basis:55%">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">GEF KENYA / COMMUNITY</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":1,"className":"gef-dcc-display"} --><h1 class="wp-block-heading gef-dcc-display">Environmental change begins with people.</h1><!-- /wp:heading -->
<!-- wp:paragraph {"className":"gef-dcc-lede"} --><p class="gef-dcc-lede">Communities hold knowledge of their landscapes, livelihoods and the changes shaping their future. Explore how participation and shared learning connect to environmental action.</p><!-- /wp:paragraph -->
<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo $gef_community_news; ?>">Explore stories</a></div><!-- /wp:button --></div><!-- /wp:buttons -->
</div><!-- /wp:column -->
<!-- wp:column {"width":"45%","verticalAlignment":"center"} --><div class="wp-block-column is-vertically-aligned-center" style="flex-basis:45%">
<!-- wp:image {"sizeSlug":"full","linkDestination":"none","className":"gef-dcc-hero-image"} --><figure class="wp-block-image size-full gef-dcc-hero-image"><img src="<?php echo $gef_community_image; ?>" alt="A green landscape representing ecosystems and communities"/></figure><!-- /wp:image -->
<!-- wp:paragraph {"className":"gef-dcc-image-caption"} --><p class="gef-dcc-image-caption">LANDSCAPES / PEOPLE / SHARED FUTURES</p><!-- /wp:paragraph -->
</div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"full","className":"gef-community-statement","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull gef-community-statement">
<!-- wp:group {"align":"wide","layout":{"type":"constrained"}} --><div class="wp-block-group alignwide">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">A SHARED RESPONSIBILITY</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">Healthy ecosystems and thriving communities belong in the same conversation.</h2><!-- /wp:heading -->
</div><!-- /wp:group -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"wide","className":"gef-community-pathways","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-community-pathways">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">EXPLORE THE CONNECTIONS</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2,"className":"gef-dcc-section-title"} --><h2 class="wp-block-heading gef-dcc-section-title">Three ways to engage with environmental knowledge.</h2><!-- /wp:heading -->
<!-- wp:columns {"className":"gef-community-steps"} -->
<div class="wp-block-columns gef-community-steps">
<!-- wp:column --><div class="wp-block-column">
<!-- wp:group {"className":"gef-community-step","layout":{"type":"constrained"}} --><div class="wp-block-group gef-community-step">
<!-- wp:paragraph {"className":"gef-community-step-number"} --><p class="gef-community-step-number">01 / DISCOVER</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Learn from stories.</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Follow reporting and reflections that make environmental challenges and responses easier to understand.</p><!-- /wp:paragraph -->
<!-- wp:paragraph {"className":"gef-dcc-inline-link"} --><p class="gef-dcc-inline-link"><a href="<?php echo $gef_community_news; ?>">Read news &amp; insights</a></p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
</div><!-- /wp:column -->
<!-- wp:column --><div class="wp-block-column">
<!-- wp:group {"className":"gef-community-step","layout":{"type":"constrained"}} --><div class="wp-block-group gef-community-step">
<!-- wp:paragraph {"className":"gef-community-step-number"} --><p class="gef-community-step-number">02 / UNDERSTAND</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Explore the work.</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Discover how project information can connect environmental priorities with practical programmes and partnerships.</p><!-- /wp:paragraph -->
<!-- wp:paragraph {"className":"gef-dcc-inline-link"} --><p class="gef-dcc-inline-link"><a href="<?php echo $gef_community_projects; ?>">View projects</a></p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
</div><!-- /wp:column -->
<!-- wp:column --><div class="wp-block-column">
<!-- wp:group {"className":"gef-community-step","layout":{"type":"constrained"}} --><div class="wp-block-group gef-community-step">
<!-- wp:paragraph {"className":"gef-community-step-number"} --><p class="gef-community-step-number">03 / CONNECT</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Start a conversation.</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Find the right starting point for questions about public information, projects and portal resources.</p><!-- /wp:paragraph -->
<!-- wp:paragraph {"className":"gef-dcc-inline-link"} --><p class="gef-dcc-inline-link"><a href="<?php echo $gef_community_contact; ?>">Visit Contact</a></p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
</div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"wide","className":"gef-community-feature","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-community-feature">
<!-- wp:columns {"className":"gef-dcc-feature-grid","verticalAlignment":"center"} -->
<div class="wp-block-columns are-vertically-aligned-center gef-dcc-feature-grid">
<!-- wp:column {"width":"44%","verticalAlignment":"center"} --><div class="wp-block-column is-vertically-aligned-center" style="flex-basis:44%">
<!-- wp:image {"sizeSlug":"full","linkDestination":"none","className":"gef-community-feature-image"} --><figure class="wp-block-image size-full gef-community-feature-image"><img src="<?php echo $gef_community_detail; ?>" alt="A seedling growing in soil"/></figure><!-- /wp:image -->
</div><!-- /wp:column -->
<!-- wp:column {"width":"56%","verticalAlignment":"center"} --><div class="wp-block-column is-vertically-aligned-center" style="flex-basis:56%">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">PEOPLE &amp; PLACE</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">Local understanding can shape lasting outcomes.</h2><!-- /wp:heading -->
<!-- wp:paragraph --><p>Environmental responses become more meaningful when people have access to information and can take part in the conversations that affect their landscapes. The portal brings together resources that support informed engagement.</p><!-- /wp:paragraph -->
</div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"full","className":"gef-dcc-bottom","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull gef-dcc-bottom">
<!-- wp:group {"align":"wide","layout":{"type":"constrained"}} --><div class="wp-block-group alignwide">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">STAY CONNECTED</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">Discover. Learn. Connect.</h2><!-- /wp:heading -->
<!-- wp:paragraph --><p>Explore the public information and resources available across the portal.</p><!-- /wp:paragraph -->
<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo $gef_community_contact; ?>">Visit Contact</a></div><!-- /wp:button -->
<!-- wp:button {"className":"is-style-outline"} --><div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="<?php echo $gef_community_projects; ?>">Explore projects</a></div><!-- /wp:button -->
</div><!-- /wp:buttons -->
</div><!-- /wp:group -->
</div><!-- /wp:group -->
</div><!-- /wp:group -->
