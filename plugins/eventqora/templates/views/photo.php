<?php

if (!defined('ABSPATH')) {
    exit;
}

$evqra_events = new WP_Query([
    'post_type' => 'evqra_event',
    'posts_per_page' => 12,
    'meta_key' => '_evqra_event_date',
    'orderby' => 'meta_value',
    'order' => 'ASC',
]);

if ($evqra_events->have_posts()) : ?>
    <div class="evqra-photo-grid">
        <?php while ($evqra_events->have_posts()) : $evqra_events->the_post(); ?>
            <div class="evqra-photo-card">
                <a href="<?php the_permalink(); ?>">
                    <?php if (has_post_thumbnail()) the_post_thumbnail('medium'); ?>
                    <h3><?php the_title(); ?></h3>
                </a>
            </div>
        <?php endwhile; ?>
    </div>
<?php else : ?>
    <p><?php esc_html_e('No events to display.', 'eventqora'); ?></p>
<?php endif;
wp_reset_postdata();
