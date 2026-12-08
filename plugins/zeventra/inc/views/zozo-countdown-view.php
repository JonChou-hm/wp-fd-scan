<?php
if (!defined('ABSPATH')) exit;
?>
<?php
/**
 * Zeventra Event Countdown View
 * Shortcode: [event_builder_full_calendar2 view="countdown"]
 */

$zozo_opts = get_option('zozo_eventcalendar', []);

$zozo_eb_enable_custom_colors = !empty($zozo_opts['enable_custom_colors']) ? $zozo_opts['enable_custom_colors'] : false;

if ($zozo_eb_enable_custom_colors) {
    $zozo_eb_primary_color = !empty($zozo_opts['primary_color']) ? $zozo_opts['primary_color'] : '#2196f3';
    $zozo_eb_text_color    = !empty($zozo_opts['text_color']) ? $zozo_opts['text_color'] : '#333333';
    $zozo_eb_heading_color = !empty($zozo_opts['heading_color']) ? $zozo_opts['heading_color'] : '#222222';
    $zozo_eb_excerpt_color = !empty($zozo_opts['excerpt_color']) ? $zozo_opts['excerpt_color'] : '#555555';
}

// Countdown settings
$zozo_eb_end_message     = !empty($zozo_opts['end_message']) ? esc_html($zozo_opts['end_message']) : __('This event has ended.', 'zeventra');

// Pagination
$paged = max(1, get_query_var('paged') ?: (get_query_var('page') ?: 1));

// Current date in WP timezone
$zozo_eb_now = new DateTime('now', wp_timezone());
$zozo_eb_now_date = $zozo_eb_now->format('Y-m-d');

// Query upcoming events (occurrence-aware).
$zozo_eb_args = [
    'post_type'      => 'zozo_event',
    'posts_per_page' => 1,
    'paged'          => $paged,
    'post_status'    => 'publish',
];
if ( function_exists( 'zozo_eb_upgrade_query_to_next_occurrence' ) ) {
	$zozo_eb_args = zozo_eb_upgrade_query_to_next_occurrence( $zozo_eb_args, 'upcoming' );
} else {
	// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
	$zozo_eb_args['meta_query'] = [
		[
			'key'     => '_zozo_start_date',
			'value'   => $zozo_eb_now_date,
			'compare' => '>=',
			'type'    => 'DATE',
		],
	];
	$zozo_eb_args['orderby'] = [
		'_zozo_start_date' => 'ASC',
		'_zozo_start_time' => 'ASC',
	];
}

$zozo_eb_events = new WP_Query($zozo_eb_args);
?>
<div class="container">
    <?php if ($zozo_eb_events->have_posts()) : ?>
    <div class="zozo-events-countdown-wrap"> 
        <div class="zozo-countdown-container">
            <?php while ($zozo_eb_events->have_posts()) : $zozo_eb_events->the_post();
				$zozo_eb_event_id = get_the_ID();
				$zozo_eb_display  = function_exists( 'zozo_eb_get_countdown_display' )
					? zozo_eb_get_countdown_display( $zozo_eb_event_id )
					: array();
				$zozo_eb_dates = function_exists( 'zozo_eb_get_listing_event_dates' )
					? zozo_eb_get_listing_event_dates( $zozo_eb_event_id )
					: array();

				$zozo_eb_iso_datetime = isset( $zozo_eb_display['start_iso'] ) ? (string) $zozo_eb_display['start_iso'] : '';
				$zozo_eb_iso_end      = isset( $zozo_eb_display['end_iso'] ) ? (string) $zozo_eb_display['end_iso'] : '';
				$zozo_eb_state        = isset( $zozo_eb_display['state'] ) ? (string) $zozo_eb_display['state'] : 'ended';

				if ( '' === $zozo_eb_iso_datetime && ! empty( $zozo_eb_dates['start_ts'] ) ) {
					try {
						$zozo_eb_iso_datetime = ( new DateTime( '@' . (int) $zozo_eb_dates['start_ts'] ) )
							->setTimezone( wp_timezone() )
							->format( 'c' );
					} catch ( Exception $e ) {
						$zozo_eb_iso_datetime = '';
					}
				}
				if ( '' === $zozo_eb_iso_end && ! empty( $zozo_eb_dates['end_ts'] ) ) {
					try {
						$zozo_eb_iso_end = ( new DateTime( '@' . (int) $zozo_eb_dates['end_ts'] ) )
							->setTimezone( wp_timezone() )
							->format( 'c' );
					} catch ( Exception $e ) {
						$zozo_eb_iso_end = $zozo_eb_iso_datetime;
					}
				} elseif ( '' === $zozo_eb_iso_end ) {
					$zozo_eb_iso_end = $zozo_eb_iso_datetime;
				}

				$zozo_eb_start_date = isset( $zozo_eb_dates['start'] ) ? $zozo_eb_dates['start'] : get_post_meta( $zozo_eb_event_id, '_zozo_start_date', true );
				if ( ! empty( $zozo_eb_iso_datetime ) ) {
					try {
						$zozo_eb_start_date = ( new DateTime( $zozo_eb_iso_datetime ) )->format( 'Y-m-d' );
					} catch ( Exception $e ) {
						// Keep listing date fallback.
					}
				}
				$zozo_eb_start_time = get_post_meta( $zozo_eb_event_id, '_zozo_start_time', true ) ?: '00:00:00';
				$zozo_eb_end_time   = get_post_meta( $zozo_eb_event_id, '_zozo_end_time', true ) ?: '23:59:59';
        ?>
        <div class="zozo-countdown-modern"
            data-start="<?php echo esc_attr($zozo_eb_iso_datetime); ?>"
            data-end="<?php echo esc_attr($zozo_eb_iso_end); ?>"
            data-next-date="<?php echo esc_attr( isset( $zozo_eb_display['next_start_iso'] ) ? $zozo_eb_display['next_start_iso'] : '' ); ?>"
            data-next-end-at="<?php echo esc_attr( isset( $zozo_eb_display['next_end_iso'] ) ? $zozo_eb_display['next_end_iso'] : '' ); ?>"
            data-state="<?php echo esc_attr( $zozo_eb_state ); ?>"
            data-startmessage="<?php echo esc_attr( isset( $zozo_eb_display['ongoing_label'] ) ? $zozo_eb_display['ongoing_label'] : __( 'Event Ongoing', 'zeventra' ) ); ?>"
            data-endmessage="<?php echo esc_attr($zozo_eb_end_message); ?>">

            <div class="countdown-image" style="background-image:url('<?php echo esc_url(get_the_post_thumbnail_url(get_the_ID(),'large')); ?>')">
                <div class="image-overlay"></div>
            </div>

            <div class="countdown-content">
                <div class="countdown-header">
                    <span class="event-label">Next Event</span>
                    <h2 class="countdown-event-title">
                        <a href="<?php the_permalink(); ?>"><?php the_title(); ?></a>
                    </h2>
                    <div class="countdown-event-top-meta">
                        <span class="event-date">
                            <i class="fa-solid fa-calendar"></i>
                            <?php
							echo esc_html(
								function_exists( 'zozo_eb_format_occurrence_date' )
									? zozo_eb_format_occurrence_date( $zozo_eb_start_date )
									: date_i18n( get_option( 'date_format' ), strtotime( $zozo_eb_start_date ) )
							);
							?>
                        </span>
                        <?php if ($zozo_eb_start_time && $zozo_eb_start_time !== '00:00:00') : ?>
                            <span class="event-time"><i class="fa-solid fa-clock"></i> <?php
                                echo esc_html(
                                    function_exists( 'zozo_eb_format_event_time_range' )
                                        ? zozo_eb_format_event_time_range(
                                            $zozo_eb_start_time,
                                            ( ! empty( $zozo_eb_end_time ) && $zozo_eb_end_time !== '23:59:59' ) ? $zozo_eb_end_time : ''
                                        )
                                        : $zozo_eb_start_time
                                );
                            ?></span>
                        <?php endif; ?>
                    </div>
                    <p class="zozo-countdown-excerpt"><?php echo esc_html( zozo_eb_get_event_content_text( get_the_ID(), 15, '...' ) ); ?></p>
                    <a href="<?php the_permalink(); ?>" class="event-btn btn-primary1">
                        <?php esc_html_e('View Event', 'zeventra'); ?> <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>

                <div class="countdown-timer">
                    <div class="timer-box"><div class="countdown-circle"></div><span class="cd-days">00</span><small><?php esc_html_e('Days', 'zeventra'); ?></small></div>
                    <div class="timer-box"><div class="countdown-circle"></div><span class="cd-hours">00</span><small><?php esc_html_e('Hours', 'zeventra'); ?></small></div>
                    <div class="timer-box"><div class="countdown-circle"></div><span class="cd-minutes">00</span><small><?php esc_html_e('Minutes', 'zeventra'); ?></small></div>
                    <div class="timer-box"><div class="countdown-circle"></div><span class="cd-seconds">00</span><small><?php esc_html_e('Seconds', 'zeventra'); ?></small></div>
                </div>
            </div>
        </div>
        <?php endwhile; ?>
    </div>
</div>
    <!-- Pagination -->
    <div class="zozo-events-pagination">
        <?php
        $zozo_eb_pagination = paginate_links([
            'base'      => str_replace(999999999, '%#%', esc_url(get_pagenum_link(999999999))),
            'format'    => '?paged=%#%',
            'current'   => $paged,
            'total'     => $zozo_eb_events->max_num_pages,
            'show_all'  => false,
            'prev_text' => '<i class="fa-solid fa-chevron-left"></i>',
            'next_text' => '<i class="fa-solid fa-chevron-right"></i>',
            'type'      => 'list',
        ]);

            if (!empty($zozo_eb_pagination)) {
                echo wp_kses_post($zozo_eb_pagination);
            }
            ?>
        </div>
        <?php wp_reset_postdata(); ?>
    <?php else : ?>
        <p><?php esc_html_e('No upcoming events found.', 'zeventra'); ?></p>
    <?php endif; ?>
</div>