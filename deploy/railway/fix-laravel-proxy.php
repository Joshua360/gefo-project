<?php
/** Guarded, opt-in Laravel 13 trust-proxy fix for an internal-only staging service. */
declare(strict_types=1);
$root = realpath($argv[1] ?? '') ?: '';
$mode = $argv[2] ?? '--check';
if (!$root || !is_file($root . '/artisan') || !in_array($mode, ['--check','--apply'], true)) {
    fwrite(STDERR, "Usage: php fix-laravel-proxy.php <laravel-repository-root> --check|--apply\n"); exit(2);
}
$path = $root . '/bootstrap/app.php';
$data = @file_get_contents($path);
if (!is_string($data)) { fwrite(STDERR, "Cannot read bootstrap/app.php.\n"); exit(2); }
$before = "->withMiddleware(function (Middleware \$middleware): void {\n        //\n    })";
$after = "->withMiddleware(function (Middleware \$middleware): void {\n        // Only trust forwarded headers when this Laravel service is PRIVATE to the gateway.\n        // Never set GEF_TRUST_PRIVATE_PROXY=1 on a directly public Laravel service.\n        if (getenv('GEF_TRUST_PRIVATE_PROXY') === '1') {\n            \$middleware->trustProxies(\n                at: '*',\n                headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PROTO\n            );\n        }\n    })";
if (str_contains($data, $after)) { echo "ALREADY SET: conditional Laravel proxy trust.\n"; exit(0); }
if (substr_count($data, $before) !== 1) {
    fwrite(STDERR, "CONFLICT: bootstrap/app.php differs from the known baseline; no changes made.\n"); exit(1);
}
if ($mode === '--check') { echo "CHECK PASS: Conditional proxy trust can be added safely.\n"; exit(0); }
$branch = trim((string) shell_exec('git -C ' . escapeshellarg($root) . ' branch --show-current 2>&1'));
if ($branch !== 'feature/f06-wordpress-portal') { fwrite(STDERR, "Refusing to modify branch '$branch'.\n"); exit(1); }
$dir = $root . '/storage/app/gef-installer-backups/railway-proxy-' . gmdate('Ymd-His');
if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
    fwrite(STDERR, "Cannot create private backup directory.\n"); exit(1);
}
$backup = $dir . '/app.php';
if (!copy($path, $backup)) { fwrite(STDERR, "Cannot back up Laravel bootstrap.\n"); exit(1); }
$new = str_replace($before, $after, $data);
if (file_put_contents($path, $new) === false) { copy($backup, $path); fwrite(STDERR, "Write failure; original restored.\n"); exit(1); }
echo "UPDATED: Conditional trusted proxies enabled. Set GEF_TRUST_PRIVATE_PROXY=1 ONLY on private staging Laravel. Backup: $backup\n";
