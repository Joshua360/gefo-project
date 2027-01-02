<?php
/**
 * Local-only WordPress ↔ Laravel read-only portfolio integration proof of concept.
 * This must NEVER be presented as official GEF project data: Laravel currently
 * supplies synthetic preview fixtures until Module F01 is completed.
 */
defined('ABSPATH') || exit;

function gef_portal_preview_base(): string
{
    if (!function_exists('wp_get_environment_type') || wp_get_environment_type() !== 'local') {
        return '';
    }
    $raw = trim((string) (getenv('GEF_LARAVEL_PREVIEW_BASE') ?: ''));
    $parts = wp_parse_url($raw);
    if (!is_array($parts)
        || ($parts['scheme'] ?? '') !== 'http'
        || ($parts['host'] ?? '') !== 'host.docker.internal'
        || (int) ($parts['port'] ?? 0) !== 8000
        || !in_array($parts['path'] ?? '', ['', '/'], true)
        || isset($parts['query']) || isset($parts['fragment']) || isset($parts['user'])) {
        return '';
    }
    return 'http://host.docker.internal:8000';
}

/** @return array{state:string,items:array} */
function gef_portal_preview_catalog(string $kind): array
{
    if (!in_array($kind, ['projects', 'cycles'], true)) {
        return ['state' => 'invalid', 'items' => []];
    }
    $base = gef_portal_preview_base();
    if ($base === '') return ['state' => 'not_configured', 'items' => []];

    $key = 'gef_laravel_demo_' . $kind . '_v1';
    $cached = get_transient($key);
    if (is_array($cached) && isset($cached['state'], $cached['items'])) return $cached;

    $response = wp_remote_get($base . '/api/gef-wordpress-preview/v1/' . $kind, [
        'timeout' => 4,
        'redirection' => 0,
        'limit_response_size' => 65536,
        'headers' => ['Accept' => 'application/json'],
    ]);
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return ['state' => 'unavailable', 'items' => []];
    }
    $payload = json_decode((string) wp_remote_retrieve_body($response), true);
    if (!is_array($payload)
        || ($payload['schema_version'] ?? null) !== 1
        || ($payload['kind'] ?? null) !== $kind
        || ($payload['demonstration'] ?? null) !== true
        || ($payload['source'] ?? null) !== 'laravel-local-fixture'
        || !is_array($payload['items'] ?? null)) {
        return ['state' => 'invalid_response', 'items' => []];
    }
    $items = array_slice(array_values(array_filter($payload['items'], 'is_array')), 0, 100);
    $data = ['state' => 'demo', 'items' => $items];
    set_transient($key, $data, 30);
    return $data;
}

function gef_portal_preview_fallback(string $kind, string $state): string
{
    // An informative, structured page should appear even before the demo API
    // is configured. These are explicitly illustrative cards, not project data.
    if (function_exists('gef_portal_placeholder')) {
        return gef_portal_placeholder($kind, $state);
    }
    return '<p>The verified GEF portfolio connection is not available yet.</p>';
}

add_shortcode('gef_laravel_projects', static function (): string {
    $catalog = gef_portal_preview_catalog('projects');
    if ($catalog['state'] !== 'demo') return gef_portal_preview_fallback('projects', $catalog['state']);
    $search = isset($_GET['gef_project_q']) && is_string($_GET['gef_project_q'])
        ? substr(sanitize_text_field(wp_unslash($_GET['gef_project_q'])), 0, 100) : '';
    $cycleFilter = isset($_GET['gef_project_cycle']) && is_string($_GET['gef_project_cycle'])
        ? sanitize_text_field(wp_unslash($_GET['gef_project_cycle'])) : '';
    $cycles = [];
    foreach ($catalog['items'] as $item) {
        if (isset($item['cycle']) && is_string($item['cycle']) && preg_match('/^GEF-[0-9]{1,2}$/D', $item['cycle'])) {
            $cycles[$item['cycle']] = true;
        }
    }
    $cycles = array_keys($cycles);
    sort($cycles, SORT_NATURAL);
    $filtered = array_values(array_filter($catalog['items'], static function (array $item) use ($search, $cycleFilter): bool {
        $title = is_string($item['title'] ?? null) ? $item['title'] : '';
        $id = is_string($item['id'] ?? null) ? $item['id'] : '';
        return ($cycleFilter === '' || ($item['cycle'] ?? '') === $cycleFilter)
            && ($search === '' || stripos($title . ' ' . $id, $search) !== false);
    }));
    ob_start(); ?>
    <section class="gef-bridge-panel" aria-label="Project directory demonstration">
      <p class="gef-module-kicker">PROJECT DIRECTORY / PREVIEW</p>
      <h2>Explore projects by name or funding cycle</h2>
      <p class="gef-bridge-demo"><strong>Demonstration records only.</strong> These are not verified or published GEF Kenya projects.</p>
      <form class="gef-bridge-filters" method="get" action="<?php echo esc_url(get_permalink()); ?>" role="search">
        <label>Search sample projects<input type="search" name="gef_project_q" value="<?php echo esc_attr($search); ?>" placeholder="Project title or reference"></label>
        <label>GEF cycle<select name="gef_project_cycle"><option value="">All cycles</option>
          <?php foreach ($cycles as $cycle): ?><option value="<?php echo esc_attr($cycle); ?>" <?php selected($cycleFilter, $cycle); ?>><?php echo esc_html($cycle); ?></option><?php endforeach; ?>
        </select></label>
        <button type="submit">Search projects</button>
      </form>
      <p class="gef-bridge-count"><?php echo esc_html(sprintf('%d sample project(s)', count($filtered))); ?></p>
      <div class="gef-bridge-grid">
        <?php foreach ($filtered as $item):
            $name = substr((string) ($item['title'] ?? ''), 0, 180);
            $id = substr((string) ($item['id'] ?? ''), 0, 80);
            $cycle = (string) ($item['cycle'] ?? '');
            $summary = substr((string) ($item['summary'] ?? ''), 0, 420);
            $areas = array_filter((array) ($item['focal_areas'] ?? []), 'is_string');
          ?>
          <article class="gef-bridge-card"><p class="gef-bridge-card-meta"><?php echo esc_html($cycle); ?> · <?php echo esc_html($id); ?></p>
            <h3><?php echo esc_html($name); ?></h3><p><?php echo esc_html($summary); ?></p>
            <?php if ($areas): ?><p class="gef-bridge-tags"><?php echo esc_html(implode(' · ', array_slice($areas, 0, 5))); ?></p><?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
      <?php if (!$filtered): ?><p>No matching demonstration records.</p><?php endif; ?>
    </section>
    <?php return (string) ob_get_clean();
});

add_shortcode('gef_laravel_cycles', static function (): string {
    $catalog = gef_portal_preview_catalog('cycles');
    if ($catalog['state'] !== 'demo') return gef_portal_preview_fallback('cycles', $catalog['state']);
    ob_start(); ?>
    <section class="gef-bridge-panel" aria-label="Funding cycles demonstration">
      <p class="gef-module-kicker">FUNDING CYCLES / PREVIEW</p>
      <h2>Explore the funding-cycle catalogue</h2>
      <p class="gef-bridge-demo"><strong>Demonstration records only.</strong> Project counts below are synthetic examples, not official portfolio totals.</p>
      <div class="gef-bridge-grid">
        <?php foreach ($catalog['items'] as $item):
          $code = (string) ($item['code'] ?? '');
          if (!preg_match('/^GEF-[0-9]{1,2}$/D', $code)) continue;
          $count = (int) ($item['sample_project_count'] ?? 0);
          ?>
          <article class="gef-bridge-card"><p class="gef-bridge-card-meta">SAMPLE FUNDING COHORT</p>
            <h3><?php echo esc_html($code); ?></h3>
            <p><?php echo esc_html(sprintf('%d sample project(s) in this cycle', max(0, min(100, $count)))); ?></p>
          </article>
        <?php endforeach; ?>
      </div>
    </section>
    <?php return (string) ob_get_clean();
});
