<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Zeventra Event Cover View
 * Shortcode: [event_builder_full_calendar2 view="cover"]
 */

// Fetch plugin options
$zozo_opts = get_option( 'zozo_eventcalendar', [] );

// Colors
$zozo_eb_enable_custom_colors = ! empty( $zozo_opts['enable_custom_colors'] );

$zozo_eb_primary_color = $zozo_eb_enable_custom_colors ? ( $zozo_opts['primary_color'] ?? '#2196f3' ) : '';
$zozo_eb_text_color    = $zozo_eb_enable_custom_colors ? ( $zozo_opts['text_color'] ?? '#333' ) : '';
$zozo_eb_heading_color = $zozo_eb_enable_custom_colors ? ( $zozo_opts['heading_color'] ?? '#222' ) : '';
$zozo_eb_excerpt_color = $zozo_eb_enable_custom_colors ? ( $zozo_opts['excerpt_color'] ?? '#555' ) : '';

// Pagination
$paged = get_query_var( 'paged' )
    ? get_query_var( 'paged' )
    : ( get_query_var( 'page' ) ? get_query_var( 'page' ) : 1 );

// Query upcoming events with pagination (occurrence-aware).
// phpcs:disable WordPress.DB.SlowDBQuery
$zozo_eb_args = [
    'post_type'      => 'zozo_event',
    'post_status'    => 'publish',
    'posts_per_page' => 1, // one cover per page
    'paged'          => $paged,
    'order'          => 'ASC',
];
if ( function_exists( 'zozo_eb_upgrade_query_to_next_occurrence' ) ) {
	$zozo_eb_args = zozo_eb_upgrade_query_to_next_occurrence( $zozo_eb_args, 'upcoming' );
} else {
	$zozo_eb_args['orderby']  = 'meta_value';
	$zozo_eb_args['meta_key'] = '_zozo_start_date';
}
// phpcs:enable

$zozo_eb_events = new WP_Query( $zozo_eb_args );

if ( $zozo_eb_events->have_posts() ) :
    while ( $zozo_eb_events->have_posts() ) :
        $zozo_eb_events->the_post();

        $zozo_eb_bg_image   = get_the_post_thumbnail_url( get_the_ID(), 'full' );
		$zozo_eb_dates      = function_exists( 'zozo_eb_get_listing_event_dates' )
			? zozo_eb_get_listing_event_dates( get_the_ID() )
			: array( 'start' => get_post_meta( get_the_ID(), '_zozo_start_date', true ) );
        $zozo_eb_start_date = isset( $zozo_eb_dates['start'] ) ? $zozo_eb_dates['start'] : '';
        ?>
    <div class="zozo-events-cover-wrap">    
        <div class="zozo-cover-split">
            <div class="cover-image" style="background-image:url('<?php echo esc_url( $zozo_eb_bg_image ); ?>')">
                <div class="image-overlay"></div>
            </div>

            <div class="cover-text">
                <div class="cover-content">
                    <?php if ( $zozo_eb_start_date ) : ?>
                        <span class="cover-date">
                            <i class="fa-solid fa-calendar"></i>
                            <?php
							echo esc_html(
								function_exists( 'zozo_eb_format_occurrence_date' )
									? zozo_eb_format_occurrence_date( $zozo_eb_start_date )
									: date_i18n( get_option( 'date_format' ), strtotime( $zozo_eb_start_date ) )
							);
							?>
                        </span>
                    <?php endif; ?>

                    <h1 class="cover-title"><?php the_title(); ?></h1>

                    <p class="zozo-cover-excerpt">
                        <?php echo esc_html( zozo_eb_get_event_content_text( get_the_ID(), 18, '...' ) ); ?>
                    </p>

                    <a href="<?php the_permalink(); ?>" class="cover-btn btn-primary1">
                        <?php esc_html_e( 'View Event', 'zeventra' ); ?>
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
    <?php endwhile; ?>

    <!-- Pagination -->
    <div class="zozo-events-pagination zozo-cover-pagination">
        <?php
        echo wp_kses_post(
            paginate_links( [
                'total'     => intval( $zozo_eb_events->max_num_pages ),
                'current'   => intval( $paged ),
                'prev_text' => '<i class="fa-solid fa-chevron-left"></i>',
                'next_text' => '<i class="fa-solid fa-chevron-right"></i>',
            ] )
        );
        ?>
    </div>


<?php
else :
    echo '<p>' . esc_html__( 'No events found.', 'zeventra' ) . '</p>';
endif;

wp_reset_postdata();