<?php
/**
 * GEF local WordPress portfolio preview while the authoritative Laravel
 * project/cycle module is still being developed. All example project cards
 * are conspicuously NOT actual GEF projects. No external data is invented.
 */
defined('ABSPATH') || exit;

function gef_portal_placeholder(string $kind, string $state = 'not_configured'): string
{
    if (!in_array($kind, ['projects', 'cycles'], true)) {
        return '';
    }
    // The illustrative cards are for the localhost proof of concept only.
    // An unconfigured public environment must not expose sample project rows.
    if (function_exists('wp_get_environment_type') && wp_get_environment_type() !== 'local') {
        $label = $kind === 'projects' ? 'Verified public projects' : 'Verified funding-cycle records';
        return '<section class="gef-bridge-panel" aria-label="' . esc_attr($label) . '"><h2>'
            . esc_html($label) . '</h2><p>The approved public catalogue is being prepared.</p></section>';
    }
    $status = $state === 'not_configured'
        ? 'The verified Laravel catalogue is not connected yet.'
        : 'The Laravel catalogue is unavailable in this local preview.';
    ob_start();
    if ($kind === 'projects') {
        $examples = [
            [
                'title' => 'Landscape restoration', 'focus' => 'Land & biodiversity',
                'description' => 'A sample record format for restoration objectives, project locations, delivery partners and progress updates.',
                'kind' => 'Land',
            ],
            [
                'title' => 'Climate resilience', 'focus' => 'Climate & energy',
                'description' => 'A sample format for describing resilience objectives, the relevant funding cycle and the people or places served.',
                'kind' => 'Climate',
            ],
            [
                'title' => 'Water and ecosystem protection', 'focus' => 'Water & ecosystems',
                'description' => 'A sample format for projects related to watershed protection, ecosystem health and sustainable resource management.',
                'kind' => 'Water',
            ],
        ];
        $search = isset($_GET['gef_project_q']) && is_string($_GET['gef_project_q'])
            ? substr(sanitize_text_field(wp_unslash($_GET['gef_project_q'])), 0, 100) : '';
        $focus = isset($_GET['gef_project_focus']) && is_string($_GET['gef_project_focus'])
            ? substr(sanitize_text_field(wp_unslash($_GET['gef_project_focus'])), 0, 40) : '';
        $shown = array_values(array_filter($examples, static function (array $record) use ($search, $focus): bool {
            return ($focus === '' || $record['kind'] === $focus)
                && ($search === '' || stripos($record['title'] . ' ' . $record['description'] . ' ' . $record['focus'], $search) !== false);
        }));
        ?>
        <section class="gef-bridge-panel gef-structured-placeholder" aria-label="Project directory example layout">
            <p class="gef-module-kicker">PROJECT DIRECTORY / STRUCTURE PREVIEW</p>
            <div class="gef-placeholder-intro">
                <h2>Explore environmental project areas</h2>
                <p>Find projects by topic, funding cycle, location and implementing partner when verified records are available.</p>
            </div>
            <p class="gef-bridge-demo" role="note"><strong>Illustrative layout only.</strong> The cards below describe possible project categories, not actual or approved GEF Kenya projects. <?php echo esc_html($status); ?></p>
            <form class="gef-bridge-filters" method="get" action="<?php echo esc_url(get_permalink()); ?>" role="search">
                <label for="gef-project-search">Search example areas
                    <input id="gef-project-search" type="search" name="gef_project_q" value="<?php echo esc_attr($search); ?>" placeholder="Search topic or keyword">
                </label>
                <label for="gef-project-focus">Focus area
                    <select id="gef-project-focus" name="gef_project_focus">
                        <option value="">All areas</option>
                        <?php foreach (['Land', 'Climate', 'Water'] as $option): ?>
                            <option value="<?php echo esc_attr($option); ?>" <?php selected($focus, $option); ?>><?php echo esc_html($option); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit">Search</button>
            </form>
            <p class="gef-bridge-count" aria-live="polite"><?php echo esc_html(count($shown)); ?> illustrative focus area(s)</p>
            <div class="gef-bridge-grid">
                <?php foreach ($shown as $item): ?>
                    <article class="gef-bridge-card gef-example-card">
                        <p class="gef-bridge-card-meta">EXAMPLE FORMAT · <?php echo esc_html($item['focus']); ?></p>
                        <h3><?php echo esc_html($item['title']); ?></h3>
                        <p><?php echo esc_html($item['description']); ?></p>
                        <dl class="gef-placeholder-metadata">
                            <div><dt>GEF cycle</dt><dd>Awaiting verified data</dd></div>
                            <div><dt>Location</dt><dd>To be confirmed</dd></div>
                            <div><dt>Status</dt><dd>Illustration, not a real project</dd></div>
                        </dl>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php if (!$shown): ?><p>No illustrative areas match your search. <a href="<?php echo esc_url(get_permalink()); ?>">Clear filters</a>.</p><?php endif; ?>
            <p class="gef-placeholder-followup">When Module F01 provides approved records, this area will display actual projects and their verified metadata.</p>
        </section>
        <?php
    } else {
        $periods = [
            ['name' => 'GEF-9', 'period' => '2026–2030', 'label' => 'Current funding period', 'detail' => 'New programming period; country project information will be linked after verification.'],
            ['name' => 'GEF-8', 'period' => '2022–2026', 'label' => 'Previous funding period', 'detail' => 'The prior four-year replenishment period; Kenya project records will be connected later.'],
            ['name' => 'GEF-7', 'period' => '2018–2022', 'label' => 'Historical period', 'detail' => 'A previous GEF funding period; no Kenya-specific project totals are shown here.'],
            ['name' => 'GEF-6', 'period' => '2014–2018', 'label' => 'Historical period', 'detail' => 'Historical funding-cycle context, awaiting the authoritative project catalogue.'],
        ];
        ?>
        <section class="gef-bridge-panel gef-structured-placeholder" aria-label="Global Environment Facility funding periods">
            <p class="gef-module-kicker">GEF CYCLES / PERIOD OVERVIEW</p>
            <div class="gef-placeholder-intro">
                <h2>Explore the GEF funding periods</h2>
                <p>Each funding cycle spans four years. Select a cycle to understand the period before exploring confirmed projects and resources.</p>
            </div>
            <p class="gef-bridge-demo" role="note"><strong>Funding periods are factual GEF references.</strong> The cards are not Kenya-specific project totals or approvals. <?php echo esc_html($status); ?></p>
            <div class="gef-bridge-grid gef-cycle-overview">
                <?php foreach ($periods as $item): ?>
                    <article class="gef-bridge-card gef-cycle-card">
                        <p class="gef-bridge-card-meta"><?php echo esc_html($item['label']); ?></p>
                        <h3><?php echo esc_html($item['name']); ?></h3>
                        <p class="gef-cycle-period"><?php echo esc_html($item['period']); ?></p>
                        <p><?php echo esc_html($item['detail']); ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
            <p class="gef-placeholder-followup">Source: <a href="https://www.thegef.org/who-we-are/funding/gef-9-replenishment" target="_blank" rel="noopener noreferrer">GEF-9 replenishment</a> and <a href="https://www.thegef.org/who-we-are/funding/gef-8-replenishment" target="_blank" rel="noopener noreferrer">GEF-8 replenishment</a>. The Laravel GEF portfolio will supply verified project records in a later integration stage.</p>
        </section>
        <?php
    }
    return (string) ob_get_clean();
}

/**
 * Guarantee an immediately useful portfolio area even on WordPress pages that
 * were edited before the older placeholder-replacement script was introduced.
 * Never modifies post_content, other pages, admin previews, or custom loops.
 */
add_filter('the_content', static function (string $html): string {
    if (is_admin() || !is_singular('page') || is_feed() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return $html;
    }
    $pageId = (int) get_queried_object_id();
    if ($pageId <= 0 || (int) get_the_ID() !== $pageId) {
        return $html;
    }
    $slug = (string) get_post_field('post_name', $pageId);
    if (!in_array($slug, ['projects', 'cycles'], true)) {
        return $html;
    }
    $raw = (string) get_post_field('post_content', $pageId);
    $tag = $slug === 'projects' ? 'gef_laravel_projects' : 'gef_laravel_cycles';
    if (str_contains($raw, '[' . $tag . ']') || str_contains($html, 'gef-bridge-panel')) {
        return $html;
    }
    $panel = do_shortcode('[' . $tag . ']');
    return '<div class="gef-bridge-region gef-automatic-directory">' . $panel . '</div>' . $html;
}, 30);
