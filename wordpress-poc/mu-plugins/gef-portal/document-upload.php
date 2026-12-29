<?php
/**
 * GEF Documents: authenticated, direct upload from the WordPress dashboard.
 * No external service, database migration, or theme-specific page content.
 */
defined('ABSPATH') || exit;

/** Keep file types limited to the formats supported by the public repository. */
function gef_portal_document_upload_mimes(): array
{
    return [
        'pdf'  => 'application/pdf',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls'  => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ppt'  => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];
}

/** A filename is a sensible starting title; editors can rename the document later. */
function gef_portal_document_title_from_filename(string $filename): string
{
    $stem = (string) pathinfo(wp_basename($filename), PATHINFO_FILENAME);
    $stem = preg_replace('/[-_]+/u', ' ', $stem);
    $stem = is_string($stem) ? trim($stem) : '';
    return $stem !== '' ? sanitize_text_field($stem) : 'Untitled document';
}

/** Extract ordinary individual PHP upload structures from a multiple-file field. */
function gef_portal_document_upload_entries(array $field, int $limit = 20): array
{
    if (!isset($field['name']) || !is_array($field['name'])) {
        return [];
    }
    $entries = [];
    foreach (array_slice($field['name'], 0, $limit, true) as $index => $name) {
        if (!is_string($name) || $name === '') continue;
        $entries[] = [
            'name' => $name,
            'type' => (string) ($field['type'][$index] ?? ''),
            'tmp_name' => (string) ($field['tmp_name'][$index] ?? ''),
            'error' => (int) ($field['error'][$index] ?? UPLOAD_ERR_NO_FILE),
            'size' => (int) ($field['size'][$index] ?? 0),
        ];
    }
    return $entries;
}

add_action('admin_menu', static function (): void {
    add_submenu_page(
        'edit.php?post_type=gef_document',
        'Upload GEF Documents', 'Upload Documents', 'publish_posts',
        'gef-document-upload', 'gef_portal_document_upload_page'
    );
});

function gef_portal_document_upload_page(): void
{
    if (!current_user_can('publish_posts') || !current_user_can('upload_files')) {
        wp_die('You do not have permission to upload public documents.', '', ['response' => 403]);
    }

    $terms = get_terms(['taxonomy' => 'gef_document_category', 'hide_empty' => false]);
    if (is_wp_error($terms)) $terms = [];
    $status_key = 'gef_document_upload_results_' . get_current_user_id();
    $notice = get_transient($status_key);
    delete_transient($status_key);
    $limit = min(20, max(1, (int) ini_get('max_file_uploads')));
    ?>
    <div class="wrap">
      <h1>Upload GEF Documents</h1>
      <p>Add public PDF, Word, Excel, or PowerPoint files directly to the searchable <strong>Documents repository</strong>. The document title is generated from its filename; you can edit it afterwards.</p>
      <?php if (is_array($notice)): ?>
        <div class="notice notice-<?php echo !empty($notice['errors']) ? 'warning' : 'success'; ?>" role="status">
          <p><strong><?php echo esc_html((string) count($notice['created'] ?? [])); ?> document(s) imported.</strong>
             <?php if (!empty($notice['errors'])): ?> <?php echo esc_html((string) count($notice['errors'])); ?> file(s) could not be imported.<?php endif; ?></p>
          <?php if (!empty($notice['created'])): ?>
            <ul>
            <?php foreach ($notice['created'] as $created): ?>
              <li><a href="<?php echo esc_url(get_edit_post_link((int) $created['id'], '')); ?>"><?php echo esc_html((string) $created['title']); ?></a>
                  — <?php echo $created['published'] ? 'Published and searchable' : 'Saved as draft'; ?></li>
            <?php endforeach; ?>
            </ul>
          <?php endif; ?>
          <?php if (!empty($notice['errors'])): ?><ul>
            <?php foreach ($notice['errors'] as $error): ?><li><?php echo esc_html((string) $error); ?></li><?php endforeach; ?>
          </ul><?php endif; ?>
        </div>
      <?php endif; ?>
      <form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="max-width:780px;background:white;border:1px solid #d3d6d9;padding:24px;margin-top:20px">
        <input type="hidden" name="action" value="gef_document_upload">
        <?php wp_nonce_field('gef_document_upload', 'gef_document_upload_nonce'); ?>
        <table class="form-table" role="presentation"><tbody>
          <tr><th><label for="gef-document-files">Document files</label></th>
          <td><input type="file" name="gef_document_files[]" id="gef-document-files" multiple required
                     accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx">
            <p class="description">Up to <?php echo esc_html((string) $limit); ?> files at a time. Maximum upload size per file: <strong><?php echo esc_html(size_format(wp_max_upload_size())); ?></strong>.</p></td></tr>
          <tr><th><label for="gef-document-category">Category</label></th>
          <td><select name="gef_document_category" id="gef-document-category">
              <option value="0">No category (general resources)</option>
              <?php foreach ($terms as $term): ?><option value="<?php echo esc_attr((string) $term->term_id); ?>"><?php echo esc_html($term->name); ?></option><?php endforeach; ?>
              </select>
              <p class="description"><a href="<?php echo esc_url(admin_url('edit-tags.php?taxonomy=gef_document_category&post_type=gef_document')); ?>">Manage categories</a> first if you need a new one.</p>
          </td></tr>
          <tr><th><label for="gef-document-reference">Project reference</label></th>
          <td><input id="gef-document-reference" class="regular-text" type="text" name="gef_document_reference" maxlength="90" placeholder="Optional — used for all selected files"></td></tr>
          <tr><th>Publication</th><td><label><input type="checkbox" name="gef_document_publish" value="1" checked> Publish directly to the public Documents repository</label>
          <p class="description">Only upload information approved for public release. Uncheck to keep document listings unpublished. WordPress Media Library file URLs may still be public; do not upload confidential files.</p></td></tr>
        </tbody></table>
        <?php submit_button('Upload documents'); ?>
      </form>
      <p><a href="<?php echo esc_url(admin_url('edit.php?post_type=gef_document')); ?>">View all GEF Documents</a> ·
         <a href="<?php echo esc_url(home_url('/documents/')); ?>" target="_blank" rel="noopener">View public repository</a></p>
    </div>
    <?php
}

add_action('admin_post_gef_document_upload', 'gef_portal_handle_document_upload');

function gef_portal_handle_document_upload(): void
{
    if (!current_user_can('publish_posts') || !current_user_can('upload_files')) {
        wp_die('Permission denied.', '', ['response' => 403]);
    }
    check_admin_referer('gef_document_upload', 'gef_document_upload_nonce');

    $raw_category = $_POST['gef_document_category'] ?? '0';
    $category_id = is_scalar($raw_category) ? absint($raw_category) : 0;
    if ($category_id > 0) {
        $term = get_term($category_id, 'gef_document_category');
        if (!$term instanceof WP_Term || is_wp_error($term)) {
            wp_die('Selected document category does not exist.', '', ['response' => 400]);
        }
    }
    $raw_reference = $_POST['gef_document_reference'] ?? '';
    $reference = is_string($raw_reference)
        ? substr(sanitize_text_field(wp_unslash($raw_reference)), 0, 90)
        : '';
    $publish = isset($_POST['gef_document_publish']) && $_POST['gef_document_publish'] === '1';

    $files = $_FILES['gef_document_files'] ?? [];
    $max_files = min(20, max(1, (int) ini_get('max_file_uploads')));
    $entries = is_array($files) ? gef_portal_document_upload_entries($files, $max_files) : [];
    $results = ['created' => [], 'errors' => []];
    if (is_array($files) && isset($files['name']) && is_array($files['name']) && count($files['name']) > $max_files) {
        $results['errors'][] = 'Only the first ' . $max_files . ' files were considered; upload the remaining files separately.';
    }
    if (!$entries) $results['errors'][] = 'No files received. Check the upload limit and select at least one document.';

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/media.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';

    foreach ($entries as $file) {
        $name = sanitize_file_name($file['name']);
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $results['errors'][] = $name . ': Upload failed (PHP error ' . (int) $file['error'] . ').';
            continue;
        }
        if ($file['size'] <= 0 || $file['size'] > wp_max_upload_size()) {
            $results['errors'][] = $name . ': File is empty or exceeds the server upload limit.';
            continue;
        }
        $extension = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
        if (!isset(gef_portal_document_upload_mimes()[$extension])) {
            $results['errors'][] = $name . ': Only PDF, DOC, DOCX, XLS, XLSX, PPT or PPTX files are accepted.';
            continue;
        }

        // Native media_handle_upload() checks actual content, type and WordPress capabilities.
        $_FILES['gef_document_single_upload'] = $file;
        try {
            $attachment_id = media_handle_upload('gef_document_single_upload', 0, [], [
                'test_form' => false,
                'mimes' => gef_portal_document_upload_mimes(),
            ]);
        } finally {
            unset($_FILES['gef_document_single_upload']);
        }
        if (is_wp_error($attachment_id)) {
            $results['errors'][] = $name . ': ' . $attachment_id->get_error_message();
            continue;
        }
        $attachment_id = (int) $attachment_id;
        if (!gef_portal_document_allowed_attachment($attachment_id)) {
            wp_delete_attachment($attachment_id, true);
            $results['errors'][] = $name . ': WordPress did not identify an approved document format.';
            continue;
        }

        // First create a private draft, connect and validate its file, then publish.
        // A public record should never briefly exist without its attachment.
        $title = gef_portal_document_title_from_filename($name);
        $document_id = wp_insert_post([
            'post_type' => 'gef_document',
            'post_title' => $title,
            'post_status' => 'draft',
            'post_author' => get_current_user_id(),
        ], true);
        if (is_wp_error($document_id) || !$document_id) {
            wp_delete_attachment($attachment_id, true);
            $results['errors'][] = $name . ': Could not create the document record.';
            continue;
        }
        $document_id = (int) $document_id;
        update_post_meta($document_id, '_gef_document_attachment_id', $attachment_id);
        if ($reference !== '') update_post_meta($document_id, '_gef_document_project_ref', $reference);
        $term_error = false;
        if ($category_id > 0) {
            $term_result = wp_set_object_terms($document_id, [$category_id], 'gef_document_category', false);
            $term_error = is_wp_error($term_result);
        }
        if ($term_error || gef_portal_document_file_url($document_id) === '') {
            wp_delete_post($document_id, true);
            wp_delete_attachment($attachment_id, true);
            $results['errors'][] = $name . ': Could not safely connect file and category.';
            continue;
        }
        if ($publish) {
            $published = wp_update_post(['ID' => $document_id, 'post_status' => 'publish'], true);
            if (is_wp_error($published) || !$published) {
                wp_delete_post($document_id, true);
                wp_delete_attachment($attachment_id, true);
                $results['errors'][] = $name . ': Could not publish the document.';
                continue;
            }
        }
        $results['created'][] = ['id' => $document_id, 'title' => $title, 'published' => $publish];
    }

    set_transient('gef_document_upload_results_' . get_current_user_id(), $results, 5 * MINUTE_IN_SECONDS);
    wp_safe_redirect(admin_url('edit.php?post_type=gef_document&page=gef-document-upload&gef_done=1'));
    exit;
}

// Make attachment readiness visible without opening each record.
add_filter('manage_gef_document_posts_columns', static function (array $columns): array {
    $columns['gef_document_file_status'] = 'Download file';
    $columns['gef_document_project_reference'] = 'Project reference';
    return $columns;
});
add_action('manage_gef_document_posts_custom_column', static function (string $column, int $post_id): void {
    if ($column === 'gef_document_file_status') {
        echo gef_portal_document_file_url($post_id) !== '' ? 'Ready' : 'Missing / invalid';
    } elseif ($column === 'gef_document_project_reference') {
        echo esc_html((string) get_post_meta($post_id, '_gef_document_project_ref', true));
    }
}, 10, 2);
