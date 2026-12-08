<?php

if (!defined('ABSPATH')) {
    exit;
}

$evqra_events = new WP_Query([
    'post_type' => 'evqra_event',
    'posts_per_page' => 10,
    'meta_key' => '_evqra_event_date',
    'orderby' => 'meta_value',
    'order' => 'ASC',
    'meta_query' => [
        [
            'key' => '_evqra_event_date',
            'value' => wp_date('Y-m-d'),
            'compare' => '>=',
            'type' => 'DATE'
        ]
    ]
]);

if ($evqra_events->have_posts()) : ?>
    <div class="evqra-event-list">
        <?php while ($evqra_events->have_posts()) : $evqra_events->the_post(); ?>
            <div class="evqra-event-card">
                <h3><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
                <p><strong><?php echo esc_html(get_post_meta(get_the_ID(), '_evqra_event_date', true)); ?></strong> @
                   <?php echo esc_html(get_post_meta(get_the_ID(), '_evqra_event_time', true)); ?></p>
                <p><?php the_excerpt(); ?></p>
            </div>
        <?php endwhile; ?>
    </div>
<?php else : ?>
    <p><?php esc_html_e('No upcoming events.', 'eventqora'); ?></p>
<?php endif;

wp_reset_postdata();
