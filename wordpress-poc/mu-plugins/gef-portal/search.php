<?php
/** Sitewide WordPress search across posts, pages and approved document records. */
defined('ABSPATH') || exit;

add_action('pre_get_posts', static function (WP_Query $query): void {
    if (is_admin() || !$query->is_main_query() || !$query->is_search()) return;
    $query->set('post_type', ['post', 'page', 'gef_document']);
});

/** Search element used only when the user has saved a custom Site Editor header. */
function gef_portal_header_search_markup(): string
{
    return '<form class="gef-header-search" role="search" method="get" action="' . esc_url(home_url('/')) . '">' .
        '<label class="screen-reader-text" for="gef-header-s">Search the portal</label>' .
        '<input id="gef-header-s" type="search" name="s" value="' . esc_attr(get_search_query()) . '" placeholder="Search the portal" required>' .
        '<button type="submit" aria-label="Search the portal">Search</button></form>';
}

add_filter('render_block_core/template-part', static function (string $html, array $block): string {
    if (($block['attrs']['slug'] ?? '') !== 'header' || str_contains($html, 'gef-header-search')) return $html;
    // Existing saved headers may predate the native Search block; replace only the preview label.
    $form = gef_portal_header_search_markup();
    $new = preg_replace('~<p\b[^>]*>\s*LOCAL DESIGN PREVIEW\s*</p>~i', $form, $html, 1, $count);
    if ($count > 0 && is_string($new)) return $new;
    // If the label was edited away, add a search row before navigation without changing the menu markup.
    $bar = '<div class="gef-header-search-fallback">' . $form . '</div>';
    $new = preg_replace('~(<div\b[^>]*class="[^"]*gef-navigation-band[^"]*"[^>]*>)~i', $bar . '$1', $html, 1, $count);
    return ($count > 0 && is_string($new)) ? $new : $html;
}, 20, 2);
