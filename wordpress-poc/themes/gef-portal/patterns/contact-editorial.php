<?php
/**
 * Title: GEF | Contact Details and Enquiry Form
 * Slug: gef-portal/contact-editorial
 * Categories: pages, featured
 * Keywords: contact, enquiries, form, email, address
 * Description: Official contact fields and a public enquiry form, disabled until a verified inbox is configured.
 * Inserter: yes
 */
?>
<!-- wp:group {"align":"full","className":"gef-editorial-page gef-dcc-page gef-contact-page gef-functional-page","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull gef-editorial-page gef-dcc-page gef-contact-page gef-functional-page">
<!-- wp:group {"align":"wide","className":"gef-dcc-hero gef-functional-hero","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-dcc-hero gef-functional-hero">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">GEF KENYA / CONTACT</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":1,"className":"gef-dcc-display"} --><h1 class="wp-block-heading gef-dcc-display">How can we help?</h1><!-- /wp:heading -->
<!-- wp:paragraph {"className":"gef-dcc-lede"} --><p class="gef-dcc-lede">Get in touch about public documents, projects or the portal. Contact details are published only after verification.</p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"wide","className":"gef-contact-region","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-contact-region">
<!-- wp:shortcode -->[gef_contact_hub]<!-- /wp:shortcode -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"wide","className":"gef-functional-footer","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-functional-footer">
<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">Looking for published materials?</h2><!-- /wp:heading -->
<!-- wp:paragraph --><p>Browse the public repository and project pages for available reports and environmental information.</p><!-- /wp:paragraph -->
<!-- wp:buttons --><div class="wp-block-buttons">
<!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url(home_url('/documents/')); ?>">Search documents</a></div><!-- /wp:button -->
</div><!-- /wp:buttons -->
</div><!-- /wp:group -->
</div><!-- /wp:group -->
