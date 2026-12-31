<?php
/** Community forum topics and honest poll preview. Public visitors cannot post until moderation is built. */
defined('ABSPATH') || exit;

add_action('init', static function (): void {
    register_post_type('gef_discussion', [
        'labels' => [
            'name' => 'Community Topics', 'singular_name' => 'Community Topic',
            'add_new_item' => 'Add Community Topic', 'edit_item' => 'Edit Community Topic',
        ],
        'public' => true, 'show_in_rest' => true,
        'menu_icon' => 'dashicons-groups',
        'has_archive' => false,
        'rewrite' => ['slug' => 'community-topic'],
        'supports' => ['title', 'editor', 'excerpt', 'revisions'],
        'show_in_menu' => true,
    ]);
});

add_shortcode('gef_community_hub', static function (): string {
    $topics = new WP_Query([
        'post_type' => 'gef_discussion', 'post_status' => 'publish',
        'posts_per_page' => 5, 'no_found_rows' => true,
        'orderby' => 'date', 'order' => 'DESC',
    ]);
    $samples = [
        'Environmental restoration and community engagement',
        'Sharing lessons from project implementation',
        'Accessing project information and reports',
    ];
    ob_start();
    ?>
    <section class="gef-community-hub" aria-labelledby="gef-community-hub-title">
      <p class="gef-module-kicker">JOIN THE CONVERSATION</p>
      <h2 id="gef-community-hub-title">Discussion &amp; public participation</h2>
      <p class="gef-community-intro">Explore community topics and a preview of how public feedback could work. Open posting and voting are not enabled in this local demonstration.</p>
      <div class="gef-community-tools-grid">
        <section class="gef-discussion-panel" aria-labelledby="gef-discussion-heading">
          <div class="gef-panel-heading"><span class="gef-module-kicker">DISCUSSIONS</span><h3 id="gef-discussion-heading">Discussion forum</h3><p>Topics for exchange and learning across the environmental portfolio.</p></div>
          <div class="gef-discussion-topics">
            <?php if ($topics->have_posts()): while ($topics->have_posts()): $topics->the_post(); ?>
              <article class="gef-discussion-topic"><h4><a href="<?php the_permalink(); ?>"><?php echo esc_html(get_the_title()); ?></a></h4><p>Published topic / <?php echo esc_html(get_the_date('j M Y')); ?> / Public replies not enabled</p></article>
            <?php endwhile; wp_reset_postdata(); else: foreach ($samples as $sample): ?>
              <article class="gef-discussion-topic"><h4><?php echo esc_html($sample); ?></h4><p>Illustrative topic / Posting not enabled</p></article>
            <?php endforeach; endif; ?>
          </div>
        </section>
        <section class="gef-poll-panel" aria-labelledby="gef-poll-heading">
          <div class="gef-panel-heading"><span class="gef-module-kicker">PUBLIC PARTICIPATION</span><h3 id="gef-poll-heading">Poll preview</h3><p>Which area of the portal would you explore first?</p></div>
          <fieldset disabled aria-describedby="gef-poll-notice"><legend class="screen-reader-text">Example poll choices</legend>
            <?php foreach (['Project information', 'Environmental progress', 'Public reports', 'News and stories'] as $index => $option): ?>
              <label class="gef-poll-choice"><input type="radio" name="gef_poll_preview" value="<?php echo esc_attr((string) $index); ?>"> <span><?php echo esc_html($option); ?></span></label>
            <?php endforeach; ?>
            <button type="button" disabled>Vote (not enabled)</button>
          </fieldset>
          <p id="gef-poll-notice" class="gef-poll-notice">Preview only. No votes or personal information are collected.</p>
        </section>
      </div>
    </section>
    <?php
    return (string) ob_get_clean();
});
