<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * EventQora event category detail template.
 */
wp_enqueue_style( 'evqra-directories', EVQRA_CSS_URL . 'evqra-directories.css', [ 'evqra-events-style' ], EVQRA_PLUGIN_VERSION );
get_header();
$term = get_queried_object();
$evqra_palette_class = evqra_get_category_palette_class( $term->term_id );
$evqra_image_id = absint( get_term_meta( $term->term_id, 'evqra_category_image', true ) );
$evqra_events = new WP_Query(
    [
        'post_type'      => 'evqra_event',
        'post_status'    => 'publish',
        'posts_per_page' => 12,
        'paged'          => max( 1, get_query_var( 'paged' ) ?: 1 ),
        'tax_query'      => [
            [
                'taxonomy' => 'evqra_event_category',
                'field'    => 'term_id',
                'terms'    => $term->term_id,
            ],
        ],
        'meta_key'       => '_evqra_event_date',
        'orderby'        => 'meta_value',
        'order'          => 'ASC',
    ]
);
$evqra_count = (int) $term->count;
$evqra_related_categories = get_terms(
    [
        'taxonomy'   => 'evqra_event_category',
        'hide_empty' => true,
        'exclude'    => [ $term->term_id ],
        'orderby'    => 'count',
        'order'      => 'DESC',
        'number'     => 12,
    ]
);
?>
<?php echo '<div class="evqra-page-chrome">' . wp_kses_post(wp_kses_post(EVQRA_Core::frontend_navigation())) . '</div>'; ?>
<main class="evqra-category-single-page">
    <section class="evqra-category-hero <?php echo esc_attr( $evqra_palette_class ); ?>">
        <div class="evqra-category-hero-copy">
            <span class="evqra-content-eyebrow"><?php esc_html_e( 'Event category', 'eventqora' ); ?></span>
            <h1><?php echo esc_html( $term->name ); ?></h1>
            <?php if ( ! empty( $term->description ) ) : ?>
                <p><?php echo esc_html( $term->description ); ?></p>
            <?php else : ?>
                <p><?php esc_html_e( 'Explore upcoming experiences and events in this category.', 'eventqora' ); ?></p>
            <?php endif; ?>
            <div class="evqra-category-hero-stats">
                <span><strong><?php echo esc_html( number_format_i18n( $evqra_count ) ); ?></strong> <?php echo esc_html( _n( 'event', 'events', $evqra_count, 'eventqora' ) ); ?></span>
                <a href="<?php echo esc_url( get_page_link( absint( get_option( 'evqra_events_page_id' ) ) ) ); ?>">← <?php esc_html_e( 'All events', 'eventqora' ); ?></a>
            </div>
        </div>
        <div class="evqra-category-hero-art">
            <?php if ( $evqra_image_id ) : ?>
                <?php echo wp_get_attachment_image( $evqra_image_id, 'large', [ 'loading' => 'eager' ] ); ?>
            <?php else : ?>
                <span><?php echo esc_html( function_exists( 'mb_substr' ) ? mb_substr( $term->name, 0, 1 ) : substr( $term->name, 0, 1 ) ); ?></span>
            <?php endif; ?>
        </div>
    </section>

    <section class="evqra-category-events-wrap">
        <div class="evqra-profile-card-head">
            <div>
                <span class="evqra-content-eyebrow"><?php esc_html_e( 'Browse events', 'eventqora' ); ?></span>
                <h2><?php esc_html_e( 'Upcoming in this category', 'eventqora' ); ?></h2>
            </div>
        </div>
        <?php if ( $evqra_events->have_posts() ) : ?>
            <div class="evqra-event-list-wrapper evqra-category-events-grid">
                <?php while ( $evqra_events->have_posts() ) : $evqra_events->the_post(); $id = get_the_ID(); $evqra_date = get_post_meta( $id, '_evqra_event_date', true ); $evqra_time = get_post_meta( $id, '_evqra_event_time', true ); $evqra_venue_id = absint( get_post_meta( $id, '_evqra_event_venue_id', true ) ); $evqra_organizer_id = absint( get_post_meta( $id, '_evqra_event_organizer_id', true ) ); ?>
                    <article class="evqra-event-card">
                        <a href="<?php the_permalink(); ?>" class="evqra-event-thumb">
                            <?php if ( has_post_thumbnail() ) : ?>
                                <?php echo get_the_post_thumbnail( $id, 'medium_large', [ 'loading' => 'lazy' ] ); ?>
                            <?php else : ?>
                                <span class="evqra-card-placeholder" aria-hidden="true">✦</span>
                            <?php endif; ?>
                            <span class="evqra-card-arrow" aria-hidden="true">↗</span>
                        </a>
                        <div class="evqra-event-info">
                            <div class="evqra-event-date-badge"><span><?php echo esc_html( $evqra_date ? wp_date( 'M', strtotime( $evqra_date ) ) : '' ); ?></span><strong><?php echo esc_html( $evqra_date ? wp_date( 'd', strtotime( $evqra_date ) ) : '' ); ?></strong></div>
                            <h3 class="evqra-event-name"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
                            <p class="evqra-event-excerpt"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( get_the_excerpt() ?: get_the_content() ), 18 ) ); ?></p>
                            <div class="evqra-event-meta-list">
                                <span><i aria-hidden="true">◷</i><?php echo esc_html( $evqra_date ? wp_date( get_option( 'date_format' ), strtotime( $evqra_date ) ) : '' ); ?><?php if ( $evqra_time ) echo ' · ' . esc_html( $evqra_time ); ?></span>
                                <?php if ( $evqra_venue_id ) : ?><span><i aria-hidden="true">⌖</i><?php echo esc_html( get_the_title( $evqra_venue_id ) ); ?></span><?php endif; ?>
                                <?php if ( $evqra_organizer_id ) : ?><span><i aria-hidden="true">◎</i><?php echo esc_html( get_the_title( $evqra_organizer_id ) ); ?></span><?php endif; ?>
                            </div>
                            <div class="evqra-card-footer"><a class="evqra-event-discover-link" href="<?php the_permalink(); ?>"><?php esc_html_e( 'View details', 'eventqora' ); ?> →</a></div>
                        </div>
                    </article>
                <?php endwhile; ?>
            </div>
            <div class="evqra-category-pagination">
                <nav aria-label="<?php esc_attr_e( 'Category events pagination', 'eventqora' ); ?>"><?php echo wp_kses_post( paginate_links( [ 'total' => $evqra_events->max_num_pages, 'current' => max( 1, get_query_var( 'paged' ) ), 'type' => 'list', 'prev_text' => '← ' . esc_html__( 'Previous', 'eventqora' ), 'next_text' => esc_html__( 'Next', 'eventqora' ) . ' →' ] ) ); ?></nav>
            </div>
            <?php wp_reset_postdata(); ?>
        <?php else : ?>
            <div class="evqra-directory-empty">
                <h3><?php esc_html_e( 'No events in this category yet', 'eventqora' ); ?></h3>
                <p><?php esc_html_e( 'Check back soon or browse all events to discover more.', 'eventqora' ); ?></p>
                <a class="evqra-btn evqra-btn--primary" href="<?php echo esc_url( get_page_link( absint( get_option( 'evqra_events_page_id' ) ) ) ); ?>"><?php esc_html_e( 'Browse all events', 'eventqora' ); ?></a>
            </div>
        <?php endif; ?>
    </section>

    <?php if ( ! is_wp_error( $evqra_related_categories ) && ! empty( $evqra_related_categories ) ) : ?>
        <section class="evqra-related-categories" aria-labelledby="evqra-related-categories-title">
            <div class="evqra-related-categories-head">
                <div>
                    <span class="evqra-content-eyebrow"><?php esc_html_e( 'Discover more', 'eventqora' ); ?></span>
                    <h2 id="evqra-related-categories-title"><?php esc_html_e( 'Related categories', 'eventqora' ); ?></h2>
                </div>
                <span class="evqra-related-categories-hint"><?php esc_html_e( 'Swipe or scroll to explore', 'eventqora' ); ?></span>
            </div>
            <div class="evqra-related-categories-track" role="region" aria-label="<?php esc_attr_e( 'Related event categories', 'eventqora' ); ?>" tabindex="0">
                <?php foreach ( $evqra_related_categories as $evqra_related_term ) :
                    $evqra_related_palette_class = evqra_get_category_palette_class( $evqra_related_term->term_id );
                    $evqra_related_initial = function_exists( 'mb_substr' ) ? mb_substr( $evqra_related_term->name, 0, 1 ) : substr( $evqra_related_term->name, 0, 1 );
                    ?>
                    <a class="evqra-related-category-card <?php echo esc_attr( $evqra_related_palette_class ); ?>" href="<?php echo esc_url( get_term_link( $evqra_related_term ) ); ?>">
                        <span class="evqra-related-category-icon" aria-hidden="true"><?php echo esc_html( $evqra_related_initial ); ?></span>
                        <span class="evqra-related-category-copy"><strong><?php echo esc_html( $evqra_related_term->name ); ?></strong><small><?php echo esc_html( number_format_i18n( (int) $evqra_related_term->count ) ); ?> <?php echo esc_html( _n( 'event', 'events', (int) $evqra_related_term->count, 'eventqora' ) ); ?></small></span>
                        <span class="evqra-related-category-arrow" aria-hidden="true">→</span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</main>
<?php get_footer(); ?>
