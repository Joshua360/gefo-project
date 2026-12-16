<?php
/**
 * GEF F06 upload diagnostics. Read-only; no database writes or file modifications.
 * Run: php tools/gef-media-diagnose.php [optional-local-image-path]
 */
if (PHP_SAPI !== 'cli') { exit(1); }
$project = dirname(__DIR__);
require $project.'/vendor/autoload.php';
$app = require $project.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function item(string $label, mixed $value): void
{
    printf("%-28s %s\n", $label.':', is_bool($value) ? ($value ? 'YES' : 'NO') : ($value ?? '(unset)'));
}
function bytesFromIni(string|false $value): int
{
    if (!is_string($value) || !preg_match('/^\s*([0-9]+)\s*([KMG]?)\s*$/i', $value, $matches)) return 0;
    return (int) $matches[1] * (1024 ** match (strtoupper($matches[2])) { 'K' => 1, 'M' => 2, 'G' => 3, default => 0 });
}

echo "GEF F06 | Upload diagnostics (read-only)\n";
item('PHP version', PHP_VERSION);
item('PHP config', php_ini_loaded_file());
item('Upload max', ini_get('upload_max_filesize'));
item('POST max', ini_get('post_max_size'));
item('Memory limit', ini_get('memory_limit'));
item('Max file uploads', ini_get('max_file_uploads'));
item('Fileinfo enabled', extension_loaded('fileinfo'));
item('GD enabled', extension_loaded('gd'));
$gd = extension_loaded('gd') ? gd_info() : [];
foreach (['JPEG Support', 'PNG Support', 'WebP Support'] as $codec) {
    item('GD '.$codec, (bool) ($gd[$codec] ?? false));
}
item('APP_URL', config('app.url'));
item('App environment', app()->environment());
item('SESSION_DOMAIN', config('session.domain'));
$tempDisk = config('livewire.temporary_file_upload.disk') ?: config('filesystems.default');
item('Livewire tmp disk', $tempDisk);
$tempRoot = config('filesystems.disks.'.$tempDisk.'.root');
if (is_string($tempRoot)) {
    item('Livewire tmp root', $tempRoot);
    item('Livewire tmp writable', is_dir($tempRoot) ? is_writable($tempRoot) : (is_dir(dirname($tempRoot)) && is_writable(dirname($tempRoot))));
}
$rules = config('livewire.temporary_file_upload.rules');
item('Livewire tmp rules', $rules === null ? 'Default max:12288 KiB' : json_encode($rules));
$private = config('filesystems.disks.gef_f06_media.root');
item('Private media disk', $private ?: 'NOT CONFIGURED');
if (is_string($private)) {
    item('Private root exists', is_dir($private));
    item('Private root writable', is_dir($private) ? is_writable($private) : (is_dir(dirname($private)) && is_writable(dirname($private))));
}
$tempDir = sys_get_temp_dir();
item('System temp writable', is_writable($tempDir));

if (bytesFromIni(ini_get('upload_max_filesize')) < 10 * 1024 * 1024) {
    echo "WARNING: upload_max_filesize is small. Set >= 12M in the active php.ini.\n";
}
if (bytesFromIni(ini_get('post_max_size')) < 16 * 1024 * 1024) {
    echo "WARNING: post_max_size is small. Set >= 20M in the active php.ini.\n";
}
if (!extension_loaded('gd') || !($gd['WebP Support'] ?? false)) {
    echo "WARNING: WebP re-encoding unavailable; WebP cannot be stored by the existing media service.\n";
}
if (isset($argv[1])) {
    $path = realpath($argv[1]);
    echo "\nOptional supplied image:\n";
    if (!$path || !is_file($path) || !is_readable($path)) {
        echo "Cannot read the supplied file.\n";
    } else {
        item('Image size (bytes)', filesize($path));
        item('Detected MIME', (new finfo(FILEINFO_MIME_TYPE))->file($path));
        $image = @getimagesize($path);
        item('Dimensions', $image ? $image[0].' x '.$image[1] : 'unrecognised image');
    }
}
echo "\nIf FilePond says 'error during upload', inspect browser DevTools > Network for the\n";
echo "POST to livewire/upload-file (413 PHP limit; 422 validation; 419 session/CSRF; 500 server error).\n";
echo "Also inspect storage/logs/laravel.log for application errors.\n";
