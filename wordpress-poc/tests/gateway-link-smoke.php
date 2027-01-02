<?php
/** Run: php tests/gateway-link-smoke.php (does NOT need a WordPress database). */
error_reporting(E_ALL);
define('ABSPATH', __DIR__ . '/');
$_SERVER['HTTP_X_GEF_LOCAL_GATEWAY'] = '1';
putenv('GEF_GATEWAY_PORT=8075');
$filters = [];
function add_filter(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): void {
    global $filters;
    $filters[$hook][] = $callback;
}
require __DIR__ . '/../mu-plugins/gef-local-gateway.php';
function assert_same(string $actual, string $expected, string $message): void {
    if ($actual !== $expected) {
        fwrite(STDERR, "FAIL: $message\nexpected: $expected\nactual:   $actual\n");
        exit(1);
    }
}
assert_same(
    gef_local_gateway_rewrite_links('<a href="/projects/">Projects</a>'),
    '<a href="http://localhost:8075/portal/projects/">Projects</a>',
    'root-relative WordPress link'
);
assert_same(
    gef_local_gateway_rewrite_links('<img src="http://localhost:8090/wp-content/uploads/p.jpg">'),
    '<img src="http://localhost:8075/portal/wp-content/uploads/p.jpg">',
    'old media URL'
);
assert_same(
    gef_local_gateway_rewrite_links('<a href="/">Home</a>'),
    '<a href="http://localhost:8075/portal/">Home</a>',
    'legacy root-relative homepage link'
);
assert_same(
    gef_local_gateway_rewrite_links('<a href="http://localhost:8090">Home</a>'),
    '<a href="http://localhost:8075/portal">Home</a>',
    'legacy absolute homepage link without slash'
);
assert_same(
    gef_local_gateway_rewrite_links('<a href="/platform">Platform</a>'),
    '<a href="/platform">Platform</a>',
    'Laravel route must not change'
);
assert_same(
    gef_local_gateway_rewrite_links('<a href="https://example.com/about">external</a>'),
    '<a href="https://example.com/about">external</a>',
    'external link must not change'
);
assert_same(
    gef_local_gateway_rewrite_links('<a href="/portal/about/">About</a>'),
    '<a href="/portal/about/">About</a>',
    'already-prefixed URL must not double-prefix'
);
assert_same(
    gef_local_gateway_rewrite_links('<a href="http:\\/\\/localhost:8090\\/about\\/">Old</a>'),
    '<a href="http:\\/\\/localhost:8075\\/portal\\/about\\/">Old</a>',
    'JSON-escaped old URL'
);
$rules = "RewriteBase /portal/\nRewriteRule . /portal/index.php [L]\n";
$rebased = $filters['mod_rewrite_rules'][0]($rules);
assert_same($rebased, "RewriteBase /\nRewriteRule . /index.php [L]\n", 'Apache rewrite base');
echo "PASS: eight URL/route cases and Apache rewrite rule.\n";
