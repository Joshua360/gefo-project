<?php
/** Read-only local WordPress document-repository diagnostic. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli' || !is_file('/var/www/html/wp-load.php')) {
    fwrite(STDERR, "STOP: Run inside the local GEF WordPress Docker container.\n");
    exit(2);
}
require_once '/var/www/html/wp-load.php';
$hostname = strtolower((string) parse_url(home_url('/'), PHP_URL_HOST));
if (wp_get_environment_type() !== 'local' || !in_array($hostname, ['localhost', '127.0.0.1', '::1'], true)) {
    fwrite(STDERR, "STOP: This check is for the local proof of concept only.\n");
    exit(2);
}
echo "GEF DOCUMENT REPOSITORY / READ-ONLY CHECK\n";
$ready = shortcode_exists('gef_document_repository') && function_exists('gef_portal_document_file_url');
echo 'Repository shortcode: ' . ($ready ? 'READY' : 'MISSING') . "\n";
$upload_ready = function_exists('gef_portal_handle_document_upload');
echo 'Dashboard bulk uploader: ' . ($upload_ready ? 'READY' : 'MISSING') . "\n";
$page = get_page_by_path('documents', OBJECT, 'page');
$page_ready = $page instanceof WP_Post && str_contains((string) $page->post_content, '[gef_document_repository]');
echo 'Documents page contains repository: ' . ($page_ready ? 'YES' : 'NO') . "\n";
if (!$ready) exit(3);
$documents = get_posts(['post_type' => 'gef_document', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids']);
$downloadable = 0;
$missing = 0;
foreach ($documents as $id) {
    $url = gef_portal_document_file_url((int) $id);
    if ($url !== '') $downloadable++;
    else {
        $missing++;
        echo 'WARNING: Published document #' . (int) $id . ' has no valid downloadable attachment.\n';
    }
}
echo 'Published records: ' . count($documents) . "\n";
echo 'Working downloads: ' . $downloadable . "\n";
echo 'Published records missing files: ' . $missing . "\n";
$terms = get_terms(['taxonomy' => 'gef_document_category', 'hide_empty' => false]);
$term_count = is_wp_error($terms) ? 0 : count($terms);
echo 'Document categories: ' . $term_count . "\n";
if (count($documents) === 0) {
    echo "NEXT: Open WordPress admin > GEF Documents > Upload Documents and upload your first approved public file.\n";
} else {
    echo 'Public repository: ' . get_permalink($page) . "\n";
}
echo "No WordPress records or files were changed.\n";
exit($page_ready && $upload_ready ? 0 : 4);
