<?php

use Zeventra\Helper;

if (!defined('ABSPATH')) exit;

add_action('wp_ajax_zozo_get_preview_posts', function() {

    if (
        ! isset( $_POST['zozo_nonce'] ) ||
        ! wp_verify_nonce(
            sanitize_text_field( wp_unslash( $_POST['zozo_nonce'] ) ),
            'zozo_action'
        ) ||
        ! current_user_can( 'edit_posts' )
    ) {
        wp_send_json_error( array( 'msg' => __( 'Invalid request', 'zeventra' ) ) );
    }

    $type = isset( $_POST['type'] )
        ? sanitize_text_field( wp_unslash( $_POST['type'] ) )
        : '';

    $map = [
        'event_single'     => ['type' => 'post_type', 'name' => 'zozo_event'],
        'organizer_single' => ['type' => 'taxonomy',  'name' => 'zozo_organizer'],
        'location_single'  => ['type' => 'taxonomy',  'name' => 'zozo_location'],
    ];

    if ( ! isset( $map[$type] ) ) {
        wp_send_json_error([ 'msg' => __( 'Invalid type', 'zeventra' ), 'type' => $type ]);
    }

    $item_type = $map[$type]['type'];
    $name      = $map[$type]['name'];
    $data      = [];

    if ( $item_type === 'post_type' ) {
        $posts = get_posts([
            'post_type'      => $name,
            'posts_per_page' => -1,
            'post_status'    => ['publish', 'draft', 'private']
        ]);

        if ( empty($posts) ) {
            wp_send_json_error([ 'msg' => __( 'No posts found', 'zeventra' ), 'type' => $type ]);
        }

        foreach ( $posts as $p ) {
            $data[$p->ID] = $p->post_title;
        }

    } else {
        $terms = get_terms([
            'taxonomy'   => $name,
            'hide_empty' => false,
        ]);

        if ( is_wp_error($terms) || empty($terms) ) {
            wp_send_json_error([ 'msg' => __( 'No terms found', 'zeventra' ), 'type' => $type ]);
        }

        foreach ( $terms as $term ) {
            $data[$term->term_id] = $term->name;
        }
    }

    wp_send_json_success($data);
});

add_action('wp_ajax_zozo_elementor_filter_events', 'zozo_elementor_filter_events');
add_action('wp_ajax_nopriv_zozo_elementor_filter_events', 'zozo_elementor_filter_events');
add_action('elementor/ajax/register_actions', function($ajax) {
    $ajax->register_ajax_action('zozo_elementor_filter_events', 'zozo_elementor_filter_events');
});

function zozo_elementor_filter_events() {

    if (ob_get_length()) {
        ob_clean();
    }

    /*
     * Nonce verification (plugin-specific first, Elementor last):
     *
     * 1) zozo_filter_nonce — archive/filter forms via wp_nonce_field().
     * 2) nonce — localized callers (zozo_ajax / zozoEventFilter) for
     *    zozo_elementor_filter_events.
     * 3) _nonce + elementor_ajax — Elementor editor AJAX compatibility only.
     *    Elementor authenticates with elementor_ajax before dispatching actions
     *    registered on elementor/ajax/register_actions, and does not send the
     *    plugin-specific nonce. Re-checking here is required because this same
     *    callback is also exposed on wp_ajax_* / wp_ajax_nopriv_*.
     *
     * This is not an open bypass: a valid WordPress nonce is always required.
     * Frontend/public requests must use the plugin-specific nonce (paths 1–2).
     */
    $nonce_verified = false;

    if ( isset( $_POST['zozo_filter_nonce'] ) ) {
        $nonce_verified = (bool) wp_verify_nonce(
            sanitize_text_field( wp_unslash( $_POST['zozo_filter_nonce'] ) ),
            'zozo_elementor_filter_events'
        );
    }

    if ( ! $nonce_verified && isset( $_POST['nonce'] ) ) {
        $nonce_verified = (bool) wp_verify_nonce(
            sanitize_text_field( wp_unslash( $_POST['nonce'] ) ),
            'zozo_elementor_filter_events'
        );
    }

    if ( ! $nonce_verified && isset( $_POST['_nonce'] ) ) {
        $nonce_verified = (bool) wp_verify_nonce(
            sanitize_text_field( wp_unslash( $_POST['_nonce'] ) ),
            'elementor_ajax'
        );
    }

    if ( ! $nonce_verified ) {
        wp_send_json_error(
            array(
                'msg' => __( 'Invalid request', 'zeventra' ),
            )
        );
    }

    // Archive layout rendering depends on Elementor\Widget_Base. Fail safely when Elementor is unavailable.
    if ( ! did_action( 'elementor/loaded' ) || ! class_exists( '\Elementor\Widget_Base' ) ) {
        wp_send_json_error(
            array(
                'msg' => __( 'Elementor is required for this feature.', 'zeventra' ),
            )
        );
    }

    $paged = isset( $_POST['page'] ) ? absint( wp_unslash( $_POST['page'] ) ) : 1;

    $settings = [];

    if ( ! empty( $_POST['settings'] ) ) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON widget settings decoded and sanitized per-key when applied.
        $raw_settings = wp_unslash( $_POST['settings'] );

        if ( is_string( $raw_settings ) ) {
            $decoded = json_decode( $raw_settings, true );
            if ( is_array( $decoded ) ) {
                $settings = $decoded;
            }
        } elseif ( is_array( $raw_settings ) ) {
            $settings = $raw_settings;
        }
    }

    if ( ! is_array( $settings ) ) {
        $settings = [];
    }

    $posts_per_page = ! empty( $settings['ec_post_per_page'] )
        ? absint( $settings['ec_post_per_page'] )
        : 6;

    $args = [
        'post_type'      => 'zozo_event',
        'posts_per_page' => $posts_per_page ? $posts_per_page : 6,
        'paged'          => $paged,
        'post_status'    => 'publish',
    ];

    // Search
    if ( ! empty( $_POST['s'] ) ) {
        $args['s'] = sanitize_text_field( wp_unslash( $_POST['s'] ) );
    }

    $meta_query = array( 'relation' => 'AND' );

    $start = ! empty( $_POST['event_start'] )
        ? sanitize_text_field( wp_unslash( $_POST['event_start'] ) )
        : '';

    $end = ! empty( $_POST['event_end'] )
        ? sanitize_text_field( wp_unslash( $_POST['event_end'] ) )
        : '';

	$occurrence_window_start = '';
	$occurrence_window_end   = '';

    if ($start && $end) {
		$occurrence_window_start = $start;
		$occurrence_window_end   = $end;
    } elseif ($start) {
		$occurrence_window_start = $start;
		$occurrence_window_end   = '9999-12-31';
    } elseif ($end) {
		$occurrence_window_start = '1970-01-01';
		$occurrence_window_end   = $end;
    }

    if (!$start && !$end) {

        $year = ! empty( $_POST['year'] )
            ? absint( wp_unslash( $_POST['year'] ) )
            : 0;

        $month_raw = isset( $_POST['month'] )
            ? sanitize_text_field( wp_unslash( $_POST['month'] ) )
            : '';
        $month_num = absint( $month_raw );
        $month     = ( $month_num >= 1 && $month_num <= 12 )
            ? str_pad( (string) $month_num, 2, '0', STR_PAD_LEFT )
            : '';

        $day_raw = isset( $_POST['day'] )
            ? sanitize_text_field( wp_unslash( $_POST['day'] ) )
            : '';
        $day_num = absint( $day_raw );
        $day     = ( $day_num >= 1 && $day_num <= 31 )
            ? str_pad( (string) $day_num, 2, '0', STR_PAD_LEFT )
            : '';

        if ( $year && $month && $day ) {
			$occurrence_window_start = sprintf( '%04d-%s-%s', $year, $month, $day );
			$occurrence_window_end   = $occurrence_window_start;
        } elseif ( $year && $month ) {
            $occurrence_window_start = sprintf( '%04d-%s-01', $year, $month );
            $occurrence_window_end   = gmdate( 'Y-m-t', strtotime( $occurrence_window_start ) );
        } elseif ( $year ) {
			$occurrence_window_start = sprintf( '%04d-01-01', $year );
			$occurrence_window_end   = sprintf( '%04d-12-31', $year );
        } elseif ( $month ) {
			// Month-only LIKE cannot express recurrence; keep legacy series-start match.
            $meta_query[] = [
                'key'     => '_zozo_start_date',
                'value'   => '-' . $month . '-',
                'compare' => 'LIKE',
            ];
        } elseif ( $day ) {
            $meta_query[] = [
                'key'     => '_zozo_start_date',
                'value'   => '-' . $day,
                'compare' => 'LIKE',
            ];
        }
    }

    $free_event = isset( $_POST['free_event'] )
        ? absint( wp_unslash( $_POST['free_event'] ) )
        : 0;
    $filter_price = ! empty( $_POST['filter_price'] );

    $min_price_raw = isset( $_POST['min_price'] )
        ? sanitize_text_field( wp_unslash( $_POST['min_price'] ) )
        : '';
    $min_price     = ( '' !== $min_price_raw ) ? floatval( $min_price_raw ) : null;

    $max_price_raw = isset( $_POST['max_price'] )
        ? sanitize_text_field( wp_unslash( $_POST['max_price'] ) )
        : '';
    $max_price     = ( '' !== $max_price_raw ) ? floatval( $max_price_raw ) : null;

    // Price filtering compares numeric values after stripping currency symbols.
    // Do not use NUMERIC meta_query on possibly symbol-prefixed stored values.
    if ( $free_event || $filter_price ) {
        $args = zozo_eb_apply_price_filter_to_query_args(
            $args,
            (bool) $free_event,
            (bool) $filter_price,
            $min_price,
            $max_price
        );
    }

    // Only attach meta_query when real clauses exist (relation alone is not enough).
    if ( count( $meta_query ) > 1 ) {
        $args['meta_query'] = $meta_query;
    }

	if ( $occurrence_window_start || $occurrence_window_end ) {
		if ( function_exists( 'zozo_eb_apply_occurrence_date_window_query_args' ) ) {
			$args = zozo_eb_apply_occurrence_date_window_query_args(
				$args,
				$occurrence_window_start,
				$occurrence_window_end
			);
		}
	}

    $tax_query = [];

    // Support all event taxonomies (core + any custom ones registered for zozo_event).
    $taxonomies = get_object_taxonomies( 'zozo_event', 'names' );
    if ( empty( $taxonomies ) || ! is_array( $taxonomies ) ) {
        $taxonomies = [
            'zozo_event_category',
            'zozo_event_tag',
            'zozo_event_label',
            'zozo_organizer',
            'zozo_location',
        ];
    }

    foreach ($taxonomies as $tax) {

        $tax_key = sanitize_key( $tax );

        if ( ! empty( $_POST[ $tax_key ] ) ) {

            $terms = array_map(
                'sanitize_text_field',
                (array) wp_unslash( $_POST[ $tax_key ] )
            );
            $terms = array_filter( $terms );

            if (!empty($terms)) {
                $tax_query[] = [
                    'taxonomy' => $tax_key,
                    'field'    => 'slug',
                    'terms'    => $terms,
                    'operator' => 'IN'
                ];
            }
        }
    }

    if ( ! empty( $tax_query ) ) {

        if ( count( $tax_query ) > 1 ) {
            $tax_query['relation'] = 'AND';
        }

        $args['tax_query'] = $tax_query;
    }

    $orderby = isset( $_POST['orderby'] )
        ? sanitize_text_field( wp_unslash( $_POST['orderby'] ) )
        : 'date';

    $allowed_orderby = array( 'date', 'title', 'ID', 'rand' );
    if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
        $orderby = 'date';
    }

    $order = isset( $_POST['order'] )
        ? strtoupper( sanitize_text_field( wp_unslash( $_POST['order'] ) ) )
        : 'DESC';

    $order = in_array($order, ['ASC','DESC']) ? $order : 'DESC';

    switch ($orderby) {

        case 'title':
            $args['orderby'] = 'title';
            $args['order']   = $order;
            break;

        case 'ID':
            $args['orderby'] = 'ID';
            $args['order']   = $order;
            break;

        case 'rand':
            $args['orderby'] = 'rand';
            break;

        case 'date':
        default:
			if ( function_exists( 'zozo_eb_apply_occurrence_query_args' ) ) {
				$args = zozo_eb_apply_occurrence_query_args( $args, 'all' );
				$args['order'] = $order;
			} else {
				$args['meta_key']  = '_zozo_start_date';
				$args['orderby']   = 'meta_value';
				$args['meta_type'] = 'DATE';
				$args['order']     = $order;
			}

            break;
    }

    $query = new WP_Query($args);

    if (!isset($settings['ec_post_items']) || empty($settings['ec_post_items'])) {
        $settings['ec_post_items'] = [
            'enabled' => [
                'thumb'   => 'Feature Image',
                'title'   => 'Title',
                'excerpt' => 'Excerpt',
            ]
        ];
    }

    /*
     * Archive layout AJAX depends on Zeventra_Event_Archive_Layout_Widget
     * (historically Template Builder). That class is not present in this
     * plugin tree. Fail closed with an accurate message — do not blame
     * Elementor when it is loaded, and do not invent a render fallback.
     */
    if ( ! class_exists( 'Zeventra_Event_Archive_Layout_Widget' ) ) {
        wp_send_json_error(
            array(
                'msg' => __(
                    'The archive layout feature is unavailable. The required archive layout widget is not installed in this plugin build.',
                    'zeventra'
                ),
            )
        );
    }

    ob_start();

    if ( $query->have_posts() ) {

        $widget = new \Zeventra_Event_Archive_Layout_Widget();

        $widget->render_event_loop_html(
            $query,
            $settings,
            $paged,
            $settings['ec_load_more_type'] ?? 'none'
        );

    } else {
        echo '<p>' . esc_html__( 'No events found', 'zeventra' ) . '</p>';
    }

    wp_reset_postdata();

    $html = ob_get_clean();

    wp_send_json_success([
        'html'      => $html,
        'max_pages' => $query->max_num_pages,
        'count'     => $query->found_posts
    ]);
}

add_action(
	'wp_ajax_zozo_latest_events_filter',
	'zozo_latest_events_filter_ajax'
);

add_action(
	'wp_ajax_nopriv_zozo_latest_events_filter',
	'zozo_latest_events_filter_ajax'
);

/**
 * Zeventra - Latest Events AJAX Filter
 *
 * Returns only the event results HTML.
 *
 * @return void
 */
function zozo_latest_events_filter_ajax() {

	$allowed_filters = array(
		'latest',
		'past',
		'upcoming',
	);

	check_ajax_referer( 'zozo_frontend_event', 'nonce' );

	$filter = isset( $_POST['filter'] )
		? sanitize_key( wp_unslash( $_POST['filter'] ) )
		: 'latest';

	if ( ! in_array( $filter, $allowed_filters, true ) ) {
		$filter = 'latest';
	}

	$current_event_id = get_the_ID();

	/*
	 * AJAX requests do not always have the original
	 * singular event as the global post.
	 *
	 * Try to receive it from the request when available.
	 */
	$current_event_id = isset( $_POST['current_event_id'] )
		? absint( wp_unslash( $_POST['current_event_id'] ) )
		: absint( $current_event_id );

	$count = isset( $_POST['count'] )
		? absint( wp_unslash( $_POST['count'] ) )
		: 3;

	if ( $count < 1 ) {
		$count = 3;
	}

	if ( $count > 20 ) {
		$count = 20;
	}

	$show_thumb     = ! empty( $_POST['show_thumb'] );
	$show_date      = ! empty( $_POST['show_date'] );
	$show_location  = ! empty( $_POST['show_location'] );

	$current_date = current_time( 'Y-m-d' );

	$query_args = array(
		'post_type'           => 'zozo_event',
		'posts_per_page'      => $count,
		'post_status'         => 'publish',
		'ignore_sticky_posts' => true,
		'no_found_rows'       => true,
	);

	if ( $current_event_id ) {
		$query_args['post__not_in'] = array(
			$current_event_id,
		);
	}

	/*
	 * Latest events.
	 */
	if ( 'latest' === $filter ) {

		$query_args['orderby'] = 'date';
		$query_args['order']   = 'DESC';
	}

	/*
	 * Upcoming events.
	 */
	elseif ( 'upcoming' === $filter ) {
		if ( function_exists( 'zozo_eb_upgrade_query_to_next_occurrence' ) ) {
			$query_args = zozo_eb_upgrade_query_to_next_occurrence( $query_args, 'upcoming' );
		} else {
			$query_args['meta_query'] = array(
				array(
					'key'     => '_zozo_start_date',
					'value'   => $current_date,
					'compare' => '>=',
					'type'    => 'DATE',
				),
			);
			$query_args['meta_key'] = '_zozo_start_date';
			$query_args['orderby']  = 'meta_value';
			$query_args['order']    = 'ASC';
		}
	}

	/*
	 * Past events.
	 */
	elseif ( 'past' === $filter ) {
		if ( function_exists( 'zozo_eb_upgrade_query_to_next_occurrence' ) ) {
			$query_args = zozo_eb_upgrade_query_to_next_occurrence( $query_args, 'past' );
		} else {
			$query_args['meta_query'] = array(
				array(
					'key'     => '_zozo_start_date',
					'value'   => $current_date,
					'compare' => '<',
					'type'    => 'DATE',
				),
			);
			$query_args['meta_key'] = '_zozo_start_date';
			$query_args['orderby']  = 'meta_value';
			$query_args['order']    = 'DESC';
		}
	}

	$events_query = new WP_Query( $query_args );

	ob_start();

	if ( $events_query->have_posts() ) {

		while ( $events_query->have_posts() ) {

			$events_query->the_post();

			$event_id = get_the_ID();

			$listing_dates = function_exists( 'zozo_eb_get_listing_event_dates' )
				? zozo_eb_get_listing_event_dates( $event_id )
				: array();
			$start_date = ! empty( $listing_dates['start'] )
				? $listing_dates['start']
				: get_post_meta( $event_id, '_zozo_start_date', true );

            $start_date = date_i18n( 'M j', strtotime( $start_date ) );
            
            $start_time = get_post_meta( $event_id, '_zozo_start_time', true );
            $end_time = get_post_meta( $event_id, '_zozo_end_time', true );
            
            $time_display = '';
            if ( $start_time && $end_time ) {
                $time_display = date_i18n( 'g:i A', strtotime( $start_time ) ) . ' - ' . date_i18n( 'g:i A', strtotime( $end_time ) );
            }
			
            $locations = get_the_terms(
				$event_id,
				'zozo_location'
			);

			$location_name = '';

			if (
				! empty( $locations ) &&
				! is_wp_error( $locations )
			) {
				$location_name = $locations[0]->name;
			}
			?>

			<div class="zozo-latest-event-item">

				<?php if ( $show_thumb ) : ?>

					<a
						class="zozo-latest-event-thumb"
						href="<?php echo esc_url( get_permalink() ); ?>"
					>

						<?php if ( has_post_thumbnail() ) : ?>

							<?php
							the_post_thumbnail(
								'thumbnail',
								array(
									'loading' => 'lazy',
									'alt' => zozo_eb_get_plain_post_title( get_the_ID() ),
								)
							);
							?>

						<?php else : ?>

							<span class="zozo-latest-event-no-thumb"></span>

						<?php endif; ?>

					</a>

				<?php endif; ?>


				<div class="zozo-latest-event-content">

					<h4 class="zozo-latest-event-title">

						<a
							href="<?php echo esc_url( get_permalink() ); ?>"
						>
							<?php
							echo esc_html( zozo_eb_get_plain_post_title( get_the_ID() ) );
							?>
						</a>

					</h4>


					<?php if ( $show_date && $start_date ) : ?>

						<div class="zozo-latest-event-meta">
							<span>
								<?php
								echo esc_html(
									$start_date
								);
								if ( $time_display ) {
									echo ' @ ' . esc_html( $time_display );
								}
								?>
							</span>
						</div>

					<?php endif; ?>


					<?php if ( $show_location && $location_name ) : ?>

						<div class="zozo-latest-event-meta">
							<span>
								<?php echo esc_html( 'At ' . $location_name ); ?>
							</span>
						</div>

					<?php endif; ?>

				</div>

			</div>

			<?php
		}

		wp_reset_postdata();

	} else {

		if ( 'past' === $filter ) {

			esc_html_e(
				'No past events found.',
				'zeventra'
			);

		} elseif ( 'upcoming' === $filter ) {

			esc_html_e(
				'No upcoming events found.',
				'zeventra'
			);

		} else {

			esc_html_e(
				'No events found.',
				'zeventra'
			);
		}
	}

    echo wp_kses( ob_get_clean(), Helper::get_allowed_tags() );

	wp_die();
}