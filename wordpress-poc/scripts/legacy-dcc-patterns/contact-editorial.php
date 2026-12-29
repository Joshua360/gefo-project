<?php
/**
 * Title: GEF | Contact & Inquiries
 * Slug: gef-portal/contact-editorial
 * Categories: pages, featured
 * Keywords: contact, inquiries, information, Kenya, help
 * Description: An editorial Contact page with inquiry pathways and a ready-to-edit official contact section.
 * Inserter: yes
 */
$gef_contact_image = esc_url(get_theme_file_uri('assets/images/home-water.webp'));
$gef_contact_documents = esc_url(home_url('/documents/'));
$gef_contact_projects = esc_url(home_url('/projects/'));
$gef_contact_news = esc_url(home_url('/news/'));
?>
<!-- wp:group {"align":"full","className":"gef-editorial-page gef-dcc-page gef-contact-page","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull gef-editorial-page gef-dcc-page gef-contact-page">
<!-- wp:group {"align":"wide","className":"gef-dcc-hero gef-contact-hero","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-dcc-hero gef-contact-hero">
<!-- wp:columns {"className":"gef-dcc-photo-grid","verticalAlignment":"center"} -->
<div class="wp-block-columns are-vertically-aligned-center gef-dcc-photo-grid">
<!-- wp:column {"width":"56%","verticalAlignment":"center"} --><div class="wp-block-column is-vertically-aligned-center" style="flex-basis:56%">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">GEF KENYA / CONTACT</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":1,"className":"gef-dcc-display"} --><h1 class="wp-block-heading gef-dcc-display">Let's keep the conversation moving.</h1><!-- /wp:heading -->
<!-- wp:paragraph {"className":"gef-dcc-lede"} --><p class="gef-dcc-lede">Looking for environmental project information, published resources or the right place to direct an inquiry? Here are some useful starting points.</p><!-- /wp:paragraph -->
</div><!-- /wp:column -->
<!-- wp:column {"width":"44%","verticalAlignment":"center"} --><div class="wp-block-column is-vertically-aligned-center" style="flex-basis:44%">
<!-- wp:image {"sizeSlug":"full","linkDestination":"none","className":"gef-dcc-hero-image"} --><figure class="wp-block-image size-full gef-dcc-hero-image"><img src="<?php echo $gef_contact_image; ?>" alt="Natural water landscape"/></figure><!-- /wp:image -->
</div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"wide","className":"gef-contact-directions","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-contact-directions">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">FIND YOUR STARTING POINT</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2,"className":"gef-dcc-section-title"} --><h2 class="wp-block-heading gef-dcc-section-title">What can we help you find?</h2><!-- /wp:heading -->
<!-- wp:columns {"className":"gef-contact-cards"} -->
<div class="wp-block-columns gef-contact-cards">
<!-- wp:column --><div class="wp-block-column">
<!-- wp:group {"className":"gef-contact-card","layout":{"type":"constrained"}} --><div class="wp-block-group gef-contact-card">
<!-- wp:paragraph {"className":"gef-contact-card-label"} --><p class="gef-contact-card-label">01 / RESOURCES</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Public documents</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Find available guidance, reports and public information about environmental initiatives.</p><!-- /wp:paragraph -->
<!-- wp:paragraph {"className":"gef-dcc-inline-link"} --><p class="gef-dcc-inline-link"><a href="<?php echo $gef_contact_documents; ?>">Browse documents</a></p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
</div><!-- /wp:column -->
<!-- wp:column --><div class="wp-block-column">
<!-- wp:group {"className":"gef-contact-card","layout":{"type":"constrained"}} --><div class="wp-block-group gef-contact-card">
<!-- wp:paragraph {"className":"gef-contact-card-label"} --><p class="gef-contact-card-label">02 / PROJECTS</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Project information</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Explore environmental focus areas and the information currently available on the project portfolio.</p><!-- /wp:paragraph -->
<!-- wp:paragraph {"className":"gef-dcc-inline-link"} --><p class="gef-dcc-inline-link"><a href="<?php echo $gef_contact_projects; ?>">Explore projects</a></p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
</div><!-- /wp:column -->
<!-- wp:column --><div class="wp-block-column">
<!-- wp:group {"className":"gef-contact-card","layout":{"type":"constrained"}} --><div class="wp-block-group gef-contact-card">
<!-- wp:paragraph {"className":"gef-contact-card-label"} --><p class="gef-contact-card-label">03 / UPDATES</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">News &amp; updates</h3><!-- /wp:heading -->
<!-- wp:paragraph --><p>Read the latest published stories and updates on environmental knowledge and action.</p><!-- /wp:paragraph -->
<!-- wp:paragraph {"className":"gef-dcc-inline-link"} --><p class="gef-dcc-inline-link"><a href="<?php echo $gef_contact_news; ?>">Read news</a></p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
</div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"wide","className":"gef-contact-inquiries","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-contact-inquiries">
<!-- wp:columns {"className":"gef-contact-inquiries-grid","verticalAlignment":"center"} --><div class="wp-block-columns are-vertically-aligned-center gef-contact-inquiries-grid">
<!-- wp:column {"width":"58%","verticalAlignment":"center"} --><div class="wp-block-column is-vertically-aligned-center" style="flex-basis:58%">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">OFFICIAL CORRESPONDENCE</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">An open door for informed questions.</h2><!-- /wp:heading -->
<!-- wp:paragraph --><p>For a specific inquiry, use the verified correspondence channel published by the responsible GEF coordination or implementing organization. The official portal contact details will appear here once confirmed.</p><!-- /wp:paragraph -->
</div><!-- /wp:column -->
<!-- wp:column {"width":"42%","verticalAlignment":"center"} --><div class="wp-block-column is-vertically-aligned-center" style="flex-basis:42%">
<!-- wp:group {"className":"gef-contact-details-note","layout":{"type":"constrained"}} --><div class="wp-block-group gef-contact-details-note">
<!-- wp:paragraph {"className":"gef-contact-note-label"} --><p class="gef-contact-note-label">CONTACT DETAILS</p><!-- /wp:paragraph -->
<!-- wp:paragraph --><p>Official programme email, telephone and office details will be added when verified for public use.</p><!-- /wp:paragraph -->
<!-- wp:paragraph {"className":"gef-contact-note-sub"} --><p class="gef-contact-note-sub">This area is fully editable in WordPress and can also host a contact-form block when configured.</p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
</div><!-- /wp:column -->
</div><!-- /wp:columns -->
</div><!-- /wp:group -->
</div><!-- /wp:group -->
