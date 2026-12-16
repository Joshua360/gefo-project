<?php

declare(strict_types=1);

/**
 * Read-only upload diagnostics for the GEF F06 media library.
 * Usage: php tools/gef-media-diagnose.php [optional-image-path]
 * No credentials or file contents are printed, no application records are changed.
 */

use App\Modules\PublicPortal\Services\Cms\EditorialImageFormat;
use App\Modules\PublicPortal\Services\Cms\EditorialMediaLibrary;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

$root = dirname(__DIR__);
if (! is_file($root.'/vendor/autoload.php') || ! is_file($root.'/bootstrap/app.php')) {
    fwrite(STDERR, "ERROR: Execute this script from the existing Laravel project after Composer dependencies are installed.\n");
    exit(2);
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$errors = 0;
$warnings = 0;
$line = static function (string $level, string $description) use (&$errors, &$warnings): void {
    if ($level === 'FAIL') ++$errors;
    if ($level === 'WARN') ++$warnings;
    echo str_pad($level, 5).' '.$description.PHP_EOL;
};
$bytesFromIni = static function (string $setting): int {
    $value = trim((string) ini_get($setting));
    if ($value === '' || $value === '-1') return PHP_INT_MAX;
    if (! preg_match('/^([0-9]+)\s*([KMG]?)B?$/i', $value, $matches)) return 0;
    return (int) $matches[1] * (1024 ** match (strtoupper($matches[2])) {
        'K' => 1, 'M' => 2, 'G' => 3, default => 0,
    });
};

echo "GEF F06 - Media upload diagnostics (read only)\n";
echo 'PHP '.PHP_VERSION.' / '.PHP_SAPI.' | php.ini: '.(php_ini_loaded_file() ?: '(none)')."\n\n";

$minimumUpload = EditorialImageFormat::MAX_UPLOAD;
foreach (['file_uploads' => (bool) filter_var(ini_get('file_uploads'), FILTER_VALIDATE_BOOL)] as $name => $enabled) {
    $line($enabled ? 'PASS' : 'FAIL', "$name: ".($enabled ? 'enabled' : 'disabled'));
}
foreach (['upload_max_filesize' => $minimumUpload, 'post_max_size' => $minimumUpload + 4 * 1024 * 1024] as $setting => $minimum) {
    $actual = $bytesFromIni($setting);
    $line($actual >= $minimum ? 'PASS' : 'FAIL', "$setting = ".ini_get($setting).' (recommended: '.($setting === 'post_max_size' ? '20M' : '12M').')');
}
$memory = $bytesFromIni('memory_limit');
$line($memory >= 256 * 1024 * 1024 ? ($memory >= 512 * 1024 * 1024 ? 'PASS' : 'WARN') : 'FAIL', 'memory_limit = '.ini_get('memory_limit').' (512M recommended for large image re-encoding)');
$uploads = (int) ini_get('max_file_uploads');
$line($uploads >= 20 ? 'PASS' : 'WARN', 'max_file_uploads = '.$uploads.' (20+ recommended for the bulk selector)');
$line(extension_loaded('fileinfo') ? 'PASS' : 'FAIL', 'PHP fileinfo extension');
$line(extension_loaded('gd') ? 'PASS' : 'FAIL', 'PHP GD extension');
foreach (['image/jpeg' => 'JPEG', 'image/png' => 'PNG', 'image/webp' => 'WebP'] as $mime => $label) {
    $line(EditorialImageFormat::codecsAvailable($mime) ? 'PASS' : 'FAIL', 'GD '.$label.' decoder/encoder');
}

echo "\nLivewire temporary uploads\n";
$temp = config('livewire.temporary_file_upload.disk') ?: config('filesystems.default', 'local');
$finalDisk = EditorialMediaLibrary::DISK;
$line($temp === $finalDisk ? 'WARN' : 'PASS', "Temporary disk: $temp (final editorial media disk: $finalDisk)");
$line((bool) config("filesystems.disks.$temp") ? 'PASS' : 'FAIL', 'Temporary filesystem disk configured');
$rules = config('livewire.temporary_file_upload.rules') ?: ['required', 'file', 'max:12288'];
$rules = is_array($rules) ? $rules : explode('|', (string) $rules);
$mimesRules = array_values(array_filter($rules, static fn ($rule): bool => is_string($rule) && (str_starts_with($rule, 'mimes:') || str_starts_with($rule, 'mimetypes:'))));
if ($mimesRules) {
    $joined = implode('; ', $mimesRules);
    $line(str_contains($joined, 'webp') || str_contains($joined, 'image/*') ? 'PASS' : 'WARN', 'Livewire MIME rules: '.$joined.' (verify WebP is allowed)');
} else {
    $line('PASS', 'Livewire temporary rules do not restrict image MIME types');
}
$line(Route::has('livewire.upload-file') ? 'PASS' : 'WARN', 'Livewire temporary upload route registered');
$line(Route::has('livewire.preview-file') ? 'PASS' : 'WARN', 'Livewire signed preview route registered');

if (config("filesystems.disks.$temp.driver") === 'local') {
    try {
        $rootDir = Storage::disk($temp)->path('');
        $line(is_dir($rootDir) && is_writable($rootDir) ? 'PASS' : 'WARN', 'Livewire temporary disk root exists and is writable by CLI PHP');
        $line(is_dir(sys_get_temp_dir()) && is_writable(sys_get_temp_dir()) ? 'PASS' : 'FAIL', 'PHP system temporary directory is writable');
    } catch (Throwable $exception) {
        $line('WARN', 'Temporary disk path could not be inspected: '.$exception::class);
    }
} else {
    $line('WARN', 'Temporary disk is not local; inspect its access policy and temporary URL configuration');
}
try {
    $targetDisk = Storage::disk($finalDisk);
    $targetRoot = $targetDisk->path('');
    $line(is_dir($targetRoot) && is_writable($targetRoot) ? 'PASS' : 'WARN', 'Permanent private media disk directory exists and is writable by CLI PHP');
    $line(config("filesystems.disks.$finalDisk.serve") === false ? 'PASS' : 'WARN', 'Permanent private media disk is not publicly served');
} catch (Throwable $exception) {
    $line('WARN', 'Permanent disk could not be inspected: '.$exception::class);
}

echo "\nBrowser and application settings\n";
$url = (string) config('app.url');
$host = (string) parse_url($url, PHP_URL_HOST);
$scheme = (string) parse_url($url, PHP_URL_SCHEME);
$line(in_array($host, ['localhost', '127.0.0.1'], true) ? 'PASS' : 'WARN', 'APP_URL host: '.($host ?: '(unset)').' (must match the hostname used in the browser)');
$line($scheme === 'http' || $scheme === 'https' ? 'PASS' : 'WARN', 'APP_URL scheme: '.($scheme ?: '(unset)'));
$sessionDomain = config('session.domain');
$line(empty($sessionDomain) ? 'PASS' : 'WARN', 'Local SESSION_DOMAIN should be unset; current state: '.(empty($sessionDomain) ? 'unset' : 'set'));
$line(config('session.secure') === true && $scheme === 'http' ? 'WARN' : 'PASS', 'Session cookie secure flag is compatible with APP_URL scheme');
$line((bool) config('app.debug') ? 'WARN' : 'PASS', 'Application debug mode: '.(config('app.debug') ? 'on (do not use in production)' : 'off'));

if (isset($argv[1])) {
    echo "\nOptional local image sample\n";
    $sample = $argv[1];
    if (! is_file($sample) || ! is_readable($sample)) {
        $line('FAIL', 'Image file not readable (check the supplied path)');
    } elseif (filesize($sample) > EditorialImageFormat::MAX_UPLOAD) {
        $line('FAIL', 'Image exceeds the 8 MiB application limit');
    } else {
        try {
            $body = file_get_contents($sample);
            if ($body === false) throw new RuntimeException('Could not read image bytes');
            $info = EditorialImageFormat::inspect($body);
            $line('PASS', 'Actual image MIME: '.$info['mime'].'; dimensions: '.$info['width'].'x'.$info['height']);
            if (EditorialImageFormat::codecsAvailable($info['mime'])) {
                $stream = EditorialImageFormat::encode($body, $info);
                if (is_resource($stream)) fclose($stream);
                $line('PASS', 'Image decoder and re-encoder completed successfully');
            } else {
                $line('FAIL', 'The required GD codec is not available for this image');
            }
        } catch (Throwable $exception) {
            $line('FAIL', 'Image was rejected: '.$exception->getMessage());
        }
    }
}

echo "\nResult: $errors failure(s), $warnings warning(s).\n";
echo "If FilePond still says 'Error during upload', inspect the failing Network request (F12) and storage/logs/laravel.log.\n";
echo "HTTP 413 = size limit, 419 = session/CSRF, 422 = validation, 429 = throttling, 500 = server exception.\n";
exit($errors ? 1 : 0);
