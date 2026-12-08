<?php
if (!defined('ABSPATH')) exit;
?>
<?php
//   Zeventra Event Timeline View
//   Shortcode : [event_builder_full_calendar2 view="timeline"]
?>

<div class="zozo-filter-bar">
  <div class="filter-group">
    <input type="text" id="filter-start" placeholder="Start date & time">
    <input type="text" id="filter-end" placeholder="End date & time">
    <button id="apply-filter"> Filter</button>
  </div>
</div>

<div class="zozo-events-timeline-wrap">
<div id="zozo-timeline"></div>
</div>
<?php
$zozo_eb_timeline_args = [
    'post_type'              => 'zozo_event',
    'post_status'            => 'publish',
    'posts_per_page'         => 300,
    'no_found_rows'          => true,
    'update_post_meta_cache' => true,
    'update_post_term_cache' => false,
    'order'                  => 'ASC',
];
if ( function_exists( 'zozo_eb_upgrade_query_to_next_occurrence' ) ) {
	$zozo_eb_timeline_args = zozo_eb_upgrade_query_to_next_occurrence( $zozo_eb_timeline_args, 'upcoming' );
} else {
	// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Required for chronological timeline ordering.
	$zozo_eb_timeline_args['meta_key']  = '_zozo_start_date';
	$zozo_eb_timeline_args['orderby']   = 'meta_value';
	$zozo_eb_timeline_args['meta_type'] = 'DATETIME';
}

$zozo_eb_events = new WP_Query( $zozo_eb_timeline_args );

$zozo_eb_data = [];

if ( $zozo_eb_events->have_posts() ) :

    while ( $zozo_eb_events->have_posts() ) :

        $zozo_eb_events->the_post();

        $zozo_eb_event_id = get_the_ID();

		$zozo_eb_dates = function_exists( 'zozo_eb_get_listing_event_dates' )
			? zozo_eb_get_listing_event_dates( $zozo_eb_event_id )
			: array(
				'start' => get_post_meta( $zozo_eb_event_id, '_zozo_start_date', true ),
				'end'   => get_post_meta( $zozo_eb_event_id, '_zozo_end_date', true ),
			);

        $zozo_eb_start = isset( $zozo_eb_dates['start'] ) ? $zozo_eb_dates['start'] : '';
        $zozo_eb_end   = isset( $zozo_eb_dates['end'] ) ? $zozo_eb_dates['end'] : '';

        /*
         * Skip events without a valid start date.
         */
        if ( empty( $zozo_eb_start ) ) {
            continue;
        }

        /*
         * If no end date exists, use start date.
         */
        if ( empty( $zozo_eb_end ) ) {
            $zozo_eb_end = $zozo_eb_start;
        }

        /*
         * Generate deterministic event color.
         */
        $zozo_eb_color = '#' . substr(
            md5( (string) $zozo_eb_event_id ),
            0,
            6
        );

        $zozo_eb_data[] = [
            'id'      => (string) $zozo_eb_event_id,

            'content' =>
                '<div class="timeline-title">' .
                esc_html( zozo_eb_get_plain_post_title( get_the_ID() ) ) .
                '</div>',

            'start'   => $zozo_eb_start,
            'end'     => $zozo_eb_end,

            'link'    => get_permalink( $zozo_eb_event_id ),

            'title'   => zozo_eb_get_plain_post_title( get_the_ID() ),

            'style'   =>
                'background-color:' . esc_attr( $zozo_eb_color ) .
                ';border:none;' .
                'color:#fff;' .
                'padding:4px 8px;' .
                'border-radius:6px;' .
                'cursor:pointer;',
        ];

    endwhile;

    wp_reset_postdata();

endif;

wp_add_inline_script( 'zozo-ec-frontend', 'window.zozoEvents = ' . wp_json_encode( $zozo_eb_data ) . ';', 'before' );
