<?php
/** Optional guarded sidebar link correction (local/staging same-origin). */
declare(strict_types=1);
$root = realpath($argv[1] ?? '') ?: '';
$mode = $argv[2] ?? '--check';
if (!in_array($mode, ['--check', '--apply'], true) || !$root || !is_file($root . '/artisan')) {
    fwrite(STDERR, "Usage: php fix-cms-link.php <laravel-repository-root> --check|--apply\n");
    exit(2);
}
$path = $root . '/app/Modules/IntegratedPlatform/resources/views/layout.blade.php';
$contents = file_get_contents($path);
if ($contents === false) { fwrite(STDERR, "Cannot read sidebar view.\n"); exit(2); }
$old = "app()->environment(['local', 'testing']) ? 'http://localhost:8075/portal/wp-admin/' : url('/admin')";
$new = "url('/portal/wp-admin/')";
if (str_contains($contents, $new)) { echo "ALREADY SET: CMS uses same-origin WordPress URL.\n"; exit(0); }
if (substr_count($contents, $old) !== 1) {
    fwrite(STDERR, "CONFLICT: Sidebar does not match the expected local version. No changes made.\n"); exit(1);
}
if ($mode === '--check') { echo "CHECK PASS: Sidebar may be updated safely.\n"; exit(0); }
$branch = trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' branch --show-current 2>&1'));
if ($branch !== 'feature/f06-wordpress-portal') {
    fwrite(STDERR, "CONFLICT: Refusing to change branch '$branch'.\n"); exit(1);
}
$dir = $root . '/storage/app/gef-installer-backups/railway-staging-' . gmdate('Ymd-His');
if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
    fwrite(STDERR, "Cannot create private backup directory.\n"); exit(1);
}
$backup = $dir . '/layout.blade.php';
if (!copy($path, $backup)) { fwrite(STDERR, "Cannot back up sidebar.\n"); exit(1); }
if (file_put_contents($path, str_replace($old, $new, $contents)) === false) {
    copy($backup, $path);
    fwrite(STDERR, "Unable to update sidebar; backup restored.\n"); exit(1);
}
echo "UPDATED: CMS points to /portal/wp-admin/ on the current gateway origin. Backup: $backup\n";
