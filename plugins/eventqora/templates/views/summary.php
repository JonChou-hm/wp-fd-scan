<?php

if (!defined('ABSPATH')) {
    exit;
}

$evqra_events = new WP_Query([
    'post_type' => 'evqra_event',
    'posts_per_page' => 10,
    'meta_key' => '_evqra_event_date',
    'orderby' => 'meta_value',
    'order' => 'ASC'
]);

if ($evqra_events->have_posts()) : ?>
    <ul class="evqra-summary-list">
        <?php while ($evqra_events->have_posts()) : $evqra_events->the_post(); ?>
            <li>
                <strong><?php echo esc_html(get_post_meta(get_the_ID(), '_evqra_event_date', true)); ?></strong> —
                <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
            </li>
        <?php endwhile; ?>
    </ul>
<?php else : ?>
    <p><?php esc_html_e('No upcoming events.', 'eventqora'); ?></p>
<?php endif;

wp_reset_postdata();
