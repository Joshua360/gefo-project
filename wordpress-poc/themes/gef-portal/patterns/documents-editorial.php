<?php
/**
 * Title: GEF | Searchable Document Repository
 * Slug: gef-portal/documents-editorial
 * Categories: pages, featured
 * Keywords: documents, search, files, reports, repository
 * Description: A real searchable public repository, with clearly marked sample records until official files are added.
 * Inserter: yes
 */
?>
<!-- wp:group {"align":"full","className":"gef-editorial-page gef-dcc-page gef-documents-page gef-functional-page","layout":{"type":"default"}} -->
<div class="wp-block-group alignfull gef-editorial-page gef-dcc-page gef-documents-page gef-functional-page">
<!-- wp:group {"align":"wide","className":"gef-dcc-hero gef-repository-hero","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-dcc-hero gef-repository-hero">
<!-- wp:paragraph {"className":"gef-ep-kicker"} --><p class="gef-ep-kicker">GEF KENYA / PUBLIC RESOURCES</p><!-- /wp:paragraph -->
<!-- wp:heading {"level":1,"className":"gef-dcc-display"} --><h1 class="wp-block-heading gef-dcc-display">Document repository.</h1><!-- /wp:heading -->
<!-- wp:paragraph {"className":"gef-dcc-lede"} --><p class="gef-dcc-lede">Find public reports, portfolio briefings and project documents. Search by title or filter by document type.</p><!-- /wp:paragraph -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"wide","className":"gef-repository-region","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-repository-region">
<!-- wp:shortcode -->[gef_document_repository]<!-- /wp:shortcode -->
</div><!-- /wp:group -->
<!-- wp:group {"align":"wide","className":"gef-functional-footer","layout":{"type":"constrained"}} -->
<div class="wp-block-group alignwide gef-functional-footer">
<!-- wp:heading {"level":2} --><h2 class="wp-block-heading">Need information on a specific project?</h2><!-- /wp:heading -->
<!-- wp:paragraph --><p>Explore the project portfolio or contact the portal team for guidance on available public resources.</p><!-- /wp:paragraph -->
<!-- wp:buttons --><div class="wp-block-buttons">
<!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url(home_url('/projects/')); ?>">Explore Projects</a></div><!-- /wp:button -->
<!-- wp:button {"className":"is-style-outline"} --><div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url(home_url('/contact/')); ?>">Contact us</a></div><!-- /wp:button -->
</div><!-- /wp:buttons -->
</div><!-- /wp:group -->
</div><!-- /wp:group -->
