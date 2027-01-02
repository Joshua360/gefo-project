<?php
/** A real document catalog; sample rows are visibly marked and never pretend to be downloads. */
defined('ABSPATH') || exit;

add_action('init', static function (): void {
    register_post_type('gef_document', [
        'labels' => [
            'name' => 'GEF Documents', 'singular_name' => 'GEF Document',
            'add_new_item' => 'Add Public Document', 'edit_item' => 'Edit Public Document',
            'all_items' => 'All Documents',
        ],
        'description' => 'Approved public documents and optional file attachments.',
        'public' => true,
        'show_in_rest' => true,
        'show_in_menu' => true,
        'menu_icon' => 'dashicons-media-document',
        'has_archive' => false,
        'rewrite' => ['slug' => 'resource'],
        'supports' => ['title', 'editor', 'excerpt', 'revisions', 'custom-fields'],
        'taxonomies' => ['gef_document_category'],
    ]);
    register_taxonomy('gef_document_category', ['gef_document'], [
        'labels' => ['name' => 'Document categories', 'singular_name' => 'Document category'],
        'public' => true, 'show_in_rest' => true, 'hierarchical' => true,
        'show_admin_column' => true,
        'rewrite' => ['slug' => 'resource-category'],
    ]);
    register_post_meta('gef_document', '_gef_document_attachment_id', [
        'single' => true, 'type' => 'integer', 'default' => 0,
        'show_in_rest' => true, 'sanitize_callback' => 'absint',
        'auth_callback' => static fn () => current_user_can('upload_files'),
    ]);
    register_post_meta('gef_document', '_gef_document_project_ref', [
        'single' => true, 'type' => 'string', 'default' => '',
        'show_in_rest' => true, 'sanitize_callback' => 'sanitize_text_field',
        'auth_callback' => static fn () => current_user_can('edit_posts'),
    ]);
}, 10);

add_action('add_meta_boxes_gef_document', static function (): void {
    add_meta_box('gef-document-file', 'Document file and reference', 'gef_portal_document_metabox', 'gef_document', 'normal', 'high');
});

function gef_portal_document_metabox(WP_Post $post): void
{
    $id = (int) get_post_meta($post->ID, '_gef_document_attachment_id', true);
    $url = $id > 0 ? wp_get_attachment_url($id) : '';
    $reference = (string) get_post_meta($post->ID, '_gef_document_project_ref', true);
    wp_nonce_field('gef_document_file_' . $post->ID, 'gef_document_file_nonce');
    echo '<p>Choose a public PDF, DOCX, XLSX or PPTX from Media Library. Documents without files remain listed as "File pending".</p>';
    echo '<input type="hidden" id="gef_document_attachment_id" name="gef_document_attachment_id" value="' . esc_attr((string) $id) . '">';
    echo '<p><button type="button" class="button" id="gef_document_select_file">Choose file</button> ';
    echo '<button type="button" class="button-link" id="gef_document_clear_file">Remove selection</button></p>';
    echo '<p id="gef_document_selected_filename">' . ($url ? esc_html(wp_basename((string) parse_url($url, PHP_URL_PATH))) : 'No document file selected') . '</p>';
    echo '<p><label for="gef_document_project_ref">Project reference (optional)</label><br>';
    echo '<input type="text" class="widefat" id="gef_document_project_ref" name="gef_document_project_ref" maxlength="90" value="' . esc_attr($reference) . '" placeholder="e.g. GEF project ID"></p>';
    echo '<p>Set a Document category in the editor sidebar. Use the excerpt for the repository summary.</p>';
}

add_action('admin_enqueue_scripts', static function (): void {
    $screen = get_current_screen();
    if (!$screen || $screen->post_type !== 'gef_document' || $screen->base !== 'post') {
        return;
    }
    wp_enqueue_media();
    // The code runs only in the GEF document editor, not on the public website.
    wp_add_inline_script('media-views', <<<'JS'
(function () {
    document.addEventListener('click', function (event) {
        if (event.target && event.target.id === 'gef_document_clear_file') {
            document.getElementById('gef_document_attachment_id').value = '0';
            document.getElementById('gef_document_selected_filename').textContent = 'No document file selected';
        }
        if (!event.target || event.target.id !== 'gef_document_select_file') return;
        const picker = wp.media({title: 'Select a GEF document', button: {text: 'Use this file'}, multiple: false});
        picker.on('select', function () {
            const file = picker.state().get('selection').first().toJSON();
            document.getElementById('gef_document_attachment_id').value = String(file.id);
            document.getElementById('gef_document_selected_filename').textContent = file.filename || file.title;
        });
        picker.open();
    });
}());
JS
    );
});

add_action('save_post_gef_document', static function (int $post_id): void {
    if (wp_is_post_revision($post_id) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) return;
    $nonce = $_POST['gef_document_file_nonce'] ?? '';
    if (!is_string($nonce) || !wp_verify_nonce(sanitize_text_field(wp_unslash($nonce)), 'gef_document_file_' . $post_id)) return;
    if (!current_user_can('edit_post', $post_id)) return;
    if (isset($_POST['gef_document_attachment_id'])) {
        $raw_id = $_POST['gef_document_attachment_id'];
        $id = is_scalar($raw_id) ? absint($raw_id) : 0;
        if ($id === 0 || (get_post_type($id) === 'attachment' && gef_portal_document_allowed_attachment($id))) {
            update_post_meta($post_id, '_gef_document_attachment_id', $id);
        }
    }
    if (isset($_POST['gef_document_project_ref']) && is_string($_POST['gef_document_project_ref'])) {
        update_post_meta($post_id, '_gef_document_project_ref', substr(sanitize_text_field(wp_unslash($_POST['gef_document_project_ref'])), 0, 90));
    }
});

function gef_portal_document_allowed_attachment(int $attachment_id): bool
{
    $mime = get_post_mime_type($attachment_id);
    return is_string($mime) && in_array($mime, [
        'application/pdf', 'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-powerpoint',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ], true);
}

function gef_portal_document_file_url(int $post_id): string
{
    $id = (int) get_post_meta($post_id, '_gef_document_attachment_id', true);
    if (!$id || get_post_type($id) !== 'attachment' || get_post_status($id) === 'trash' || !gef_portal_document_allowed_attachment($id)) return '';
    $path = get_attached_file($id);
    if (!is_string($path) || !is_file($path)) return '';
    return (string) wp_get_attachment_url($id);
}

add_shortcode('gef_document_repository', 'gef_portal_render_document_repository');

function gef_portal_render_document_repository(): string
{
    $raw_q = $_GET['doc_q'] ?? '';
    $q = is_string($raw_q) ? substr(sanitize_text_field(wp_unslash($raw_q)), 0, 120) : '';
    $raw_category = $_GET['doc_category'] ?? '';
    $category = is_string($raw_category) ? sanitize_title(wp_unslash($raw_category)) : '';
    $raw_page = $_GET['doc_page'] ?? 1;
    $page = max(1, min(9999, is_scalar($raw_page) ? absint($raw_page) : 1));

    $terms = get_terms(['taxonomy' => 'gef_document_category', 'hide_empty' => true]);
    if (is_wp_error($terms)) $terms = [];
    $valid_slugs = array_map(static fn ($term): string => $term->slug, $terms);
    if ($category !== '' && !in_array($category, $valid_slugs, true)) $category = '';

    $args = [
        'post_type' => 'gef_document', 'post_status' => 'publish',
        'posts_per_page' => 10, 'paged' => $page,
        'orderby' => 'date', 'order' => 'DESC',
        'no_found_rows' => false,
    ];
    if ($q !== '') $args['s'] = $q;
    if ($category !== '') {
        $args['tax_query'] = [[
            'taxonomy' => 'gef_document_category', 'field' => 'slug', 'terms' => [$category],
        ]];
    }
    $documents = new WP_Query($args);
    $real_count = (int) wp_count_posts('gef_document')->publish;
    $samples = [];
    if ($real_count === 0) {
        $samples = [
            ['title' => 'Sample project overview report', 'category' => 'Project report', 'reference' => 'DEMO-001'],
            ['title' => 'Sample portfolio briefing', 'category' => 'Briefing', 'reference' => 'Portfolio-wide'],
        ];
        if ($q !== '') $samples = array_values(array_filter($samples, static fn ($s): bool => stripos($s['title'] . ' ' . $s['category'] . ' ' . $s['reference'], $q) !== false));
        if ($category !== '') $samples = [];
    }
    $page_url = get_permalink(get_page_by_path('documents', OBJECT, 'page')) ?: home_url('/documents/');
    ob_start();
    ?>
    <section class="gef-repository" aria-labelledby="gef-repository-heading">
      <div class="gef-repository-heading">
        <div><p class="gef-module-kicker">PUBLIC DOCUMENT REPOSITORY</p><h2 id="gef-repository-heading">Reports and resources</h2><p>Search available public records or browse by document category.</p></div>
        <span class="gef-record-counter"><?php echo esc_html((string) ($real_count ?: count($samples))); ?> <?php echo $real_count ? 'published records' : 'illustrative records'; ?></span>
      </div>
      <form class="gef-document-search" action="<?php echo esc_url($page_url); ?>" method="get" role="search">
        <label for="gef-document-query">Search documents
          <input type="search" id="gef-document-query" name="doc_q" value="<?php echo esc_attr($q); ?>" maxlength="120" placeholder="Search title or description">
        </label>
        <label for="gef-document-category">Category
          <select id="gef-document-category" name="doc_category">
            <option value="">All categories</option>
            <?php foreach ($terms as $term): ?><option value="<?php echo esc_attr($term->slug); ?>" <?php selected($category, $term->slug); ?>><?php echo esc_html($term->name); ?></option><?php endforeach; ?>
          </select>
        </label>
        <button type="submit">Search</button>
        <a href="<?php echo esc_url($page_url); ?>" class="gef-search-clear">Clear</a>
      </form>
      <?php if ($real_count === 0): ?><p class="gef-repository-note">Demonstration records only. Approved files will become downloadable once added to <strong>GEF Documents</strong> in WordPress administration.</p><?php endif; ?>
      <div class="gef-document-list" role="list">
      <?php if ($documents->have_posts()): while ($documents->have_posts()): $documents->the_post();
          $post_id = get_the_ID();
          $file = gef_portal_document_file_url($post_id);
          $tags = get_the_terms($post_id, 'gef_document_category');
          $label = is_array($tags) && $tags ? implode(', ', array_map(static fn ($t) => $t->name, $tags)) : 'Public document';
          $reference = (string) get_post_meta($post_id, '_gef_document_project_ref', true);
          ?>
        <article class="gef-document-item" role="listitem">
          <span class="gef-document-icon" aria-hidden="true">DOC</span>
          <div class="gef-document-body"><span class="gef-document-kind"><?php echo esc_html($label); ?></span><h3><?php echo esc_html(get_the_title()); ?></h3>
            <p><?php echo esc_html($reference !== '' ? $reference . ' / ' : 'Portfolio-wide / '); ?><?php echo esc_html(get_the_date('j M Y')); ?></p>
            <?php if (has_excerpt()): ?><p class="gef-document-excerpt"><?php echo esc_html(get_the_excerpt()); ?></p><?php endif; ?>
          </div>
          <?php if ($file !== ''): ?><a class="gef-document-download" href="<?php echo esc_url($file); ?>" target="_blank" rel="noopener">View / download</a>
          <?php else: ?><span class="gef-document-pending">File not connected</span><?php endif; ?>
        </article>
      <?php endwhile; wp_reset_postdata(); elseif ($samples): foreach ($samples as $sample): ?>
        <article class="gef-document-item" role="listitem"><span class="gef-document-icon" aria-hidden="true">DOC</span>
          <div class="gef-document-body"><span class="gef-document-kind"><?php echo esc_html($sample['category']); ?></span><h3><?php echo esc_html($sample['title']); ?></h3>
            <p><?php echo esc_html($sample['reference']); ?> / No publication date</p></div>
          <span class="gef-document-pending">Sample / no file</span>
        </article>
      <?php endforeach; else: ?><div class="gef-repository-empty" role="listitem"><h3>No matching public document records</h3><p>Try a different search term or clear the category filter.</p></div><?php endif; ?>
      </div>
      <?php if ($real_count > 0 && $documents->max_num_pages > 1): ?>
        <nav class="gef-repository-pagination" aria-label="Document pages">
          <?php for ($p = 1; $p <= min(20, $documents->max_num_pages); $p++): ?>
            <a <?php if ($p === $page) echo 'aria-current="page"'; ?> href="<?php echo esc_url(add_query_arg(['doc_q' => $q, 'doc_category' => $category, 'doc_page' => $p], $page_url)); ?>"><?php echo esc_html((string) $p); ?></a>
          <?php endfor; ?>
        </nav>
      <?php endif; ?>
    </section>
    <?php
    return (string) ob_get_clean();
}
