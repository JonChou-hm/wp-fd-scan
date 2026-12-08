<?php

namespace Zeventra;

if (!defined('ABSPATH')) exit;

use WP_Query;
use Zeventra_EB_Booking_CPT;
use Zeventra_EB_Booking_Functions;
use Zeventra_EB_Booking_Pages;

require_once ZEVENTRA_PLUGIN_DIR . 'includes/membership/Login.php';
require_once ZEVENTRA_PLUGIN_DIR . 'includes/membership/Register.php';

class Funtions {
 
       public function __construct() {

        add_action('wp_enqueue_scripts', [$this, 'zozo_eb_enqueue_assets']);
        add_action( 'wp_ajax_zozo_eb_yearly_events', [ $this, 'zozo_eb_get_yearly_events' ] );
        add_action( 'wp_ajax_nopriv_zozo_eb_yearly_events', [ $this, 'zozo_eb_get_yearly_events' ] );
        add_action('wp_ajax_zozo_filter_timeline', [$this, 'zozo_eb_filter_timeline']);
        add_action(
            'wp_ajax_nopriv_zozo_filter_timeline',
            array( $this, 'zozo_eb_filter_timeline' )
        );
        add_action('wp_ajax_zozo_load_more_events', [$this, 'zozo_eb_load_more_events']);
        add_action('wp_ajax_nopriv_zozo_load_more_events', [$this, 'zozo_eb_load_more_events']);
        add_action('wp_enqueue_scripts', [$this, 'zozo_eb_enqueue_modern_timeline_assets']);
        add_action('wp_ajax_zozo_get_event_bookings', [$this, 'zozo_eb_get_event_bookings']);
        add_action('wp_ajax_nopriv_zozo_get_event_bookings', [$this, 'zozo_eb_get_event_bookings']);
        add_action('wp_ajax_zozo_save_booking', [$this, 'zozo_eb_save_booking']);
        add_action('wp_ajax_nopriv_zozo_save_booking', [$this, 'zozo_eb_save_booking']);
        add_action('wp_ajax_nopriv_zozo_eb_get_events', array($this, 'zozo_eb_get_events'));
        add_action('wp_ajax_zozo_eb_get_events', array($this, 'zozo_eb_get_events'));
        add_action('wp_ajax_zozo_save_frontend_event', array($this, 'zozo_eb_save_frontend_event'));
        add_action('init', [$this, 'zozo_apply_user_capabilities'], 1);
        add_action('updated_option', [$this, 'zozo_maybe_apply_capabilities_on_option_update'], 10, 3);
        add_action('added_option', [$this, 'zozo_maybe_apply_capabilities_on_option_add'], 10, 2);
        add_filter('map_meta_cap', [$this, 'zozo_map_meta_cap'], 10, 4);
        add_action( 'post_edit_form_tag', array( $this, 'zozo_eb_add_enctype_to_post_form' ) );
        add_action('wp_enqueue_scripts', [$this, 'zozo_zc_enqueue_event_styles']);
        add_action('wp_ajax_nopriv_zozo_event_styles', [$this, 'zozo_zc_ajax_event_styles']);
        add_action('wp_ajax_zozo_event_styles', [$this, 'zozo_zc_ajax_event_styles']);
        add_action('wp_enqueue_scripts', [$this, 'zozo_zc_enqueue_masonry_scripts']);
        add_action('wp_enqueue_scripts', [$this, 'zozo_zc_enqueue_timetable_scripts'], 25);
        add_action('wp_enqueue_scripts', [$this, 'zozo_eb_enqueue_timeline_scripts']);
        add_action('wp_enqueue_scripts', [$this,'zozo_eb_enqueue_taxonomy_slider']);
        add_action('wp_enqueue_scripts', [$this,'zozo_eb_enqueue_organizer_slider']);
        add_action('wp_enqueue_scripts', [$this,'zozo_eb_enqueue_location_slider']);
        add_action('wp_enqueue_scripts', [$this,'zozo_eb_enqueue_archive_slider']);
        add_action( 'widgets_init', [ $this, 'zozo_eb_register_event_sidebar' ] );
        add_filter('template_include', [ $this, 'archive_template' ], PHP_INT_MAX);
 
    }

    public function register_assets() {

        $hook = apply_filters('zozo_eb_enqueue_assets_hook', 'wp_enqueue_scripts');

        $callback = apply_filters('zozo_eb_enqueue_assets_callback', [$this, 'zozo_eb_enqueue_assets']);

        add_action($hook, $callback);
    }

    /**
     * Default enqueue function for Zeventra assets
     */
    public function zozo_eb_enqueue_assets() {

        if ( is_admin() ) {
            return;
        }

        // Register only — enqueue is handled by Zeventra_Event_Builder / slider-specific loaders.
        if ( ! wp_style_is( 'swiper-css', 'registered' ) && ! wp_style_is( 'zozo-swiper-el-styles', 'registered' ) ) {
            wp_register_style(
                'swiper-css',
                ZEVENTRA_PLUGIN_URL . 'libraries/swiper/swiper-bundle.min.css',
                [],
                '14.2.0'
            );
        }

        if ( ! wp_script_is( 'swiper-js', 'registered' ) && ! wp_script_is( 'zozo-swiper-el', 'registered' ) ) {
            wp_register_script(
                'swiper-js',
                ZEVENTRA_PLUGIN_URL . 'libraries/swiper/swiper-bundle.min.js',
                [],
                '14.2.0',
                true
            );
        }
    }

    /**
     * Whether legacy plugin-wide assets from this class should load.
     *
     * @return bool
     */
    private function zozo_eb_should_load_plugin_assets() {

        if (
            is_singular( 'zozo_event' ) ||
            is_post_type_archive( 'zozo_event' ) ||
            is_singular( 'zozo_schedule' )
        ) {
            return true;
        }

        $taxes = array( 'zozo_organizer', 'zozo_location', 'zozo_event_category', 'zozo_event_tag', 'zozo_event_label', 'zozo_speaker' );
        foreach ( $taxes as $tax ) {
            if ( is_tax( $tax ) ) {
                return true;
            }
        }

        global $post;

        if ( $post ) {
            $shortcodes = array(
                'event_builder_full_calendar',
                'event_builder_full_calendar2',
                'zozo_login_form',
                'zozo_register_form',
                'zozo_user_button',
                'zozo_event_booking_form',
                'zozo_event_payment',
                'zozo_payment_success',
            );

            foreach ( $shortcodes as $shortcode ) {
                if ( has_shortcode( $post->post_content, $shortcode ) ) {
                    return true;
                }
            }
        }

        if ( class_exists( '\Elementor\Plugin' ) ) {
            $elementor = \Elementor\Plugin::$instance;
            if ( isset( $elementor->frontend ) && $elementor->frontend->has_elementor_in_page() ) {
                return true;
            }
        }

        return (bool) apply_filters( 'zozo_eb_force_load_frontend_assets', false );
    }


    // Fetch and return yearly events via AJAX
    public function zozo_eb_get_yearly_events() {

        if (
            ! isset( $_POST['nonce'] ) ||
            ! wp_verify_nonce(
                sanitize_text_field( wp_unslash( $_POST['nonce'] ) ),
                'zozo_frontend_event'
            )
        ) {
            wp_send_json_error(
                array(
                    'message' => __( 'Invalid request', 'zeventra' ),
                )
            );
        }

        $year = isset( $_POST['year'] ) ? absint( wp_unslash( $_POST['year'] ) ) : (int) gmdate( 'Y' );
        $months = range( 1, 12 );

        ob_start();

        foreach ( $months as $m ) {
            $month_name         = gmdate( 'F', mktime( 0, 0, 0, $m, 1, $year ) );
            $zozo_eb_start_date = sprintf( '%s-%02d-01', $year, $m );
            $zozo_eb_end_date   = gmdate( 'Y-m-t', strtotime( $zozo_eb_start_date ) );

			$zozo_eb_year_args = array(
				'post_type'      => 'zozo_event',
				'posts_per_page' => -1,
				'post_status'    => 'publish',
				'order'          => 'ASC',
			);
			if ( function_exists( 'zozo_eb_apply_occurrence_date_window_query_args' ) ) {
				$zozo_eb_year_args = zozo_eb_apply_occurrence_date_window_query_args(
					$zozo_eb_year_args,
					$zozo_eb_start_date,
					$zozo_eb_end_date
				);
			} else {
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				$zozo_eb_year_args['meta_query'] = array(
					array(
						'key'     => '_zozo_start_date',
						'value'   => array( $zozo_eb_start_date, $zozo_eb_end_date ),
						'compare' => 'BETWEEN',
						'type'    => 'DATE',
					),
				);
				$zozo_eb_year_args['orderby'] = 'meta_value';
			}

            $zozo_eb_events = new WP_Query( $zozo_eb_year_args );

            $zozo_eb_events_by_day = [];
			$month_range_start     = function_exists( 'zozo_eb_parse_event_datetime' )
				? zozo_eb_parse_event_datetime( $zozo_eb_start_date, '00:00:00', false )
				: strtotime( $zozo_eb_start_date . ' 00:00:00' );
			$month_range_end       = function_exists( 'zozo_eb_parse_event_datetime' )
				? ( zozo_eb_parse_event_datetime( $zozo_eb_end_date, '23:59:59', true ) + 1 )
				: ( strtotime( $zozo_eb_end_date . ' 23:59:59' ) + 1 );

            if ( $zozo_eb_events->have_posts() ) {
                while ( $zozo_eb_events->have_posts() ) : $zozo_eb_events->the_post();
					$event_id = get_the_ID();
					$occurrences = function_exists( 'zozo_eb_get_event_occurrences' )
						? zozo_eb_get_event_occurrences(
							$event_id,
							0,
							array(
								'range_start' => (int) $month_range_start,
								'range_end'   => (int) $month_range_end,
							)
						)
						: array();

					if ( empty( $occurrences ) ) {
						$fallback_start = get_post_meta( $event_id, '_zozo_start_date', true );
						if ( $fallback_start >= $zozo_eb_start_date && $fallback_start <= $zozo_eb_end_date ) {
							$occurrences = array(
								array(
									'start' => (int) strtotime( $fallback_start . ' 00:00:00' ),
									'end'   => (int) strtotime( ( get_post_meta( $event_id, '_zozo_end_date', true ) ?: $fallback_start ) . ' 23:59:59' ),
								),
							);
						}
					}

					$zozo_eb_event_time = get_post_meta( $event_id, '_zozo_start_time', true );
					if ( function_exists( 'zozo_eb_format_event_time' ) ) {
						$zozo_eb_event_time = zozo_eb_format_event_time( $zozo_eb_event_time );
					}
					$zozo_event_color = get_post_meta( $event_id, '_zozo_event_color', true );
					$title            = zozo_eb_get_plain_post_title( $event_id );
					$link             = get_permalink( $event_id );

					foreach ( $occurrences as $occurrence ) {
						$zozo_eb_event_date = wp_date( 'Y-m-d', (int) $occurrence['start'] );
						$zozo_eb_occ_end    = wp_date( 'Y-m-d', (int) $occurrence['end'] );
						if ( $zozo_eb_event_date < $zozo_eb_start_date || $zozo_eb_event_date > $zozo_eb_end_date ) {
							continue;
						}
						$day_num = (int) wp_date( 'j', (int) $occurrence['start'] );
						$zozo_eb_events_by_day[ $day_num ][] = array(
							'id'    => (int) $event_id,
							'title' => $title,
							'color' => $zozo_event_color,
							'time'  => $zozo_eb_event_time,
							'link'  => $link,
							'start' => $zozo_eb_event_date,
							'end'   => $zozo_eb_occ_end,
						);
					}
                endwhile;
                wp_reset_postdata();
            }

			// Same-day chronological order: start → end → event ID.
			if ( function_exists( 'zozo_eb_sort_calendar_list_rows' ) ) {
				foreach ( $zozo_eb_events_by_day as $day_num => $day_rows ) {
					zozo_eb_sort_calendar_list_rows( $day_rows );
					$zozo_eb_events_by_day[ $day_num ] = $day_rows;
				}
			}

            echo '<div class="zozo-year-month">';
            echo '<h3>' . esc_html( $month_name ) . '</h3>';
            echo '<div class="month-grid">';
            echo '<div class="day-header">S</div>';
            echo '<div class="day-header">M</div>';
            echo '<div class="day-header">T</div>';
            echo '<div class="day-header">W</div>';
            echo '<div class="day-header">T</div>';
            echo '<div class="day-header">F</div>';
            echo '<div class="day-header">S</div>';

            $days_in_month      = gmdate( 't', strtotime( $zozo_eb_start_date ) );
            $first_day_of_week  = gmdate( 'N', strtotime( $zozo_eb_start_date ) ); 
            
            
            $empty_days = $first_day_of_week % 7;

            $previous_month     = $m - 1;
            $previous_year      = $year;

            if ( $previous_month < 1 ) {
                $previous_month = 12;
                $previous_year--;
            }

            $previous_month_start = sprintf( '%s-%02d-01', $previous_year, $previous_month );
            $days_in_previous_month = (int) gmdate( 't', strtotime( $previous_month_start ) );

            for ( $i = $empty_days; $i > 0; $i-- ) {
                $previous_day = $days_in_previous_month - $i + 1;

                echo '<div class="day previous-month">';
                echo '<div class="day-num">' . esc_html( $previous_day ) . '</div>';
                echo '</div>';
            }

            $event_content = [];
            for ( $day = 1; $day <= $days_in_month; $day++ ) {
                echo '<div class="day">';
                echo '<div class="day-num">' . esc_attr( $day ) . '</div>';
                if ( ! empty( $zozo_eb_events_by_day[ $day ] ) ) {
                    echo '<div class="day-events-wrapper">';
                    foreach ( $zozo_eb_events_by_day[ $day ] as $zozo_eb_event ) {
                        $event_content[] = [
                            'title' => $zozo_eb_event['title'],
                            'color' => $zozo_eb_event['color'],
                            'link'  => $zozo_eb_event['link'],
                            'start' => $zozo_eb_event['start'],
                            'end'   => $zozo_eb_event['end']
                        ];
                        echo '<div class="day-event" style="background-color: ' . esc_attr( $zozo_eb_event['color'] ) . ';">';
                        echo '</div>';
                    }
                    echo '</div>';
                }

                echo '</div>';
            }

            echo '</div>';
            echo '<div class="zozo-yearly-events">';
            if ( ! empty( $event_content ) ) {
                foreach ( $event_content as $event ) {
                    echo '<div class="zozo-yearly-event">';
                    echo '<div class="zozo-yearly-event-color" style="background-color: ' . esc_attr( $event['color'] ) . ';"></div>';
                    echo '<div class="zozo-yearly-event-title"><a href="' . esc_url( $event['link'] ) . '">' . esc_html( $event['title'] ) . '</a></div>';
					$range_label = function_exists( 'zozo_eb_format_calendar_occurrence_range' )
						? zozo_eb_format_calendar_occurrence_range(
							$event['start'],
							! empty( $event['end'] ) ? $event['end'] : $event['start']
						)
						: '';
					if ( '' !== $range_label ) {
						echo '<div class="zozo-yearly-event-date">' . esc_html( $range_label ) . '</div>';
					}
                    echo '</div>';
                }
            } else {
                echo '<p>' . esc_html__( 'No events found.', 'zeventra' ) . '</p>';
            }
            echo '</div>';
            echo '</div>';
        }

        $grid_html = ob_get_clean();

        ob_start();

        $year_start = "$year-01-01";
        $year_end   = "$year-12-31";

        $all_events = new WP_Query([
            'post_type'      => 'zozo_event',
            'posts_per_page' => -1,
            'meta_query'     => [// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                [
                'key'     => '_zozo_start_date',
                'value'   => [$year_start, $year_end],
                'compare' => 'BETWEEN',
                'type'    => 'DATE',
            ]
        ],
            'orderby' => 'meta_value',
            'order'   => 'ASC'
        ]);

        if ( $all_events->have_posts() ) {
            while ( $all_events->have_posts() ) : $all_events->the_post();
                $zozo_eb_event_date = get_post_meta( get_the_ID(), '_zozo_start_date', true );
                echo '<a class="sidebar-event" href="' . esc_url( get_permalink() ) . '">';
                echo '<strong>' . esc_html( zozo_eb_get_plain_post_title( get_the_ID() ) ) . '</strong>';
                if ( $zozo_eb_event_date ) {
                    echo ' <span class="event-date">(' . esc_html( gmdate( 'M j', strtotime( $zozo_eb_event_date ) ) ) . ')</span>';
                }
                echo '</a>';
            endwhile;
            wp_reset_postdata();
        } else {
            echo '<p>' . esc_html__( 'No events found.', 'zeventra' ) . '</p>';
        }

        $sidebar_html = ob_get_clean();

        wp_send_json_success([
            'grid'    => $grid_html,
            'sidebar' => $sidebar_html
        ]);
    }

    // Filter timeline events by date
    public function zozo_eb_filter_timeline() {
        if (
            ! isset( $_POST['zozo_nonce'] ) ||
            ! wp_verify_nonce(
                sanitize_text_field( wp_unslash( $_POST['zozo_nonce'] ) ),
                'zozo_event_action'
            )
        ) {
            wp_send_json_error(
                array(
                    'message' => __( 'Security check failed.', 'zeventra' ),
                ),
                403
            );
        }

        $zozo_eb_start_raw = isset( $_POST['start'] )
            ? sanitize_text_field( wp_unslash( $_POST['start'] ) )
            : '';

        $zozo_eb_end_raw = isset( $_POST['end'] )
            ? sanitize_text_field( wp_unslash( $_POST['end'] ) )
            : '';

        if ( empty( $zozo_eb_start_raw ) || empty( $zozo_eb_end_raw ) ) {
            wp_send_json_error(
                array(
                    'message' => __( 'Please select both start and end dates.', 'zeventra' ),
                ),
                400
            );
        }

        $zozo_eb_start_timestamp = strtotime( $zozo_eb_start_raw );
        $zozo_eb_end_timestamp   = strtotime( $zozo_eb_end_raw );

        if ( false === $zozo_eb_start_timestamp || false === $zozo_eb_end_timestamp ) {
            wp_send_json_error(
                array(
                    'message' => __( 'Invalid date range.', 'zeventra' ),
                ),
                400
            );
        }

		$window_start_ymd = gmdate( 'Y-m-d', $zozo_eb_start_timestamp );
		$window_end_ymd   = gmdate( 'Y-m-d', $zozo_eb_end_timestamp );

		$zozo_eb_filter_args = array(
			'post_type'              => 'zozo_event',
			'post_status'            => 'publish',
			'posts_per_page'         => -1,
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'order'                  => 'ASC',
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
		);

		if ( function_exists( 'zozo_eb_apply_occurrence_date_window_query_args' ) ) {
			$zozo_eb_filter_args = zozo_eb_apply_occurrence_date_window_query_args(
				$zozo_eb_filter_args,
				$window_start_ymd,
				$window_end_ymd
			);
		} else {
			// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$zozo_eb_filter_args['meta_key'] = '_zozo_start_date';
			$zozo_eb_filter_args['orderby']  = 'meta_value';
			$zozo_eb_filter_args['meta_query'] = array(
				'relation' => 'AND',
				array(
					'key'     => '_zozo_start_date',
					'value'   => gmdate( 'Y-m-d H:i:s', $zozo_eb_end_timestamp ),
					'compare' => '<=',
					'type'    => 'DATETIME',
				),
			);
			// phpcs:enable
		}

        $zozo_eb_events = new WP_Query( $zozo_eb_filter_args );

        $zozo_eb_data = array();

        if ( $zozo_eb_events->have_posts() ) {

            while ( $zozo_eb_events->have_posts() ) {

                $zozo_eb_events->the_post();

                $zozo_eb_event_id = get_the_ID();

				$occurrences = function_exists( 'zozo_eb_get_event_occurrences' )
					? zozo_eb_get_event_occurrences(
						$zozo_eb_event_id,
						0,
						array(
							'range_start' => $zozo_eb_start_timestamp,
							'range_end'   => $zozo_eb_end_timestamp + 1,
						)
					)
					: array();

				if ( empty( $occurrences ) ) {
					continue;
				}

                $zozo_eb_color = '#' . substr(
                    md5( (string) $zozo_eb_event_id ),
                    0,
                    6
                );

                $plain_title = function_exists( 'zozo_eb_get_fullcalendar_event_title' )
                    ? zozo_eb_get_fullcalendar_event_title( $zozo_eb_event_id )
                    : wp_strip_all_tags( html_entity_decode( (string) get_post_field( 'post_title', $zozo_eb_event_id, 'raw' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );

				foreach ( $occurrences as $occurrence ) {
					$zozo_eb_data[] = array(
						'id'      => $zozo_eb_event_id . '-' . (int) $occurrence['start'],
						'content' => '<strong>' . esc_html( $plain_title ) . '</strong>',
						'start'   => wp_date( 'Y-m-d', (int) $occurrence['start'] ),
						'end'     => wp_date( 'Y-m-d', (int) $occurrence['end'] ),
						'link'    => get_permalink( $zozo_eb_event_id ),
						'style'   =>
							'background:' . esc_attr( $zozo_eb_color ) . ';' .
							'color:#fff;' .
							'border:none;' .
							'border-radius:8px;' .
							'padding:6px 12px;' .
							'font-weight:500;' .
							'box-shadow:0 2px 6px rgba(0,0,0,0.15);' .
							'cursor:pointer;',
						'title'   => $plain_title,
					);
				}
            }

            wp_reset_postdata();
        }

        wp_send_json_success( $zozo_eb_data );
    }

    // Load more events
    public function zozo_eb_load_more_events() {
        if ( isset( $_POST['zozo_event_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['zozo_event_nonce'] ) ), 'zozo_event_load_more' ) ) {

            // Sanitize the page number
            $page = ! empty( $_POST['page'] ) ? intval( wp_unslash( $_POST['page'] ) ) : 1;

            $query = new WP_Query([
                'post_type'      => 'zozo_event',
                'post_status'    => 'publish',
                'posts_per_page' => 12,
                'paged'          => $page,
            ]);

            // Process your query results here

        } else {
            wp_send_json_error( esc_html__( 'Security check failed', 'zeventra' ) );
        }


        $zozo_opts = get_option( 'zozo_eventcalendar', array() );
        if ( ! is_array( $zozo_opts ) ) {
            $zozo_opts = array();
        }

        // Current settings from zozo_eventcalendar.
        $zozo_eb_lazy_load = array_key_exists( 'lazy_load', $zozo_opts )
            ? (bool) $zozo_opts['lazy_load']
            : true;

        if ($query->have_posts()) :
            while ($query->have_posts()) : $query->the_post(); ?>
                <article class="zozo-pinterest-card">
                    <div class="zozo-pinterest-link">
                        <div class="zozo-pinterest-thumb">
                            <a href="<?php the_permalink(); ?>">
                                <?php
                                if (has_post_thumbnail()) {
                                    if ($zozo_eb_lazy_load) {
                                        the_post_thumbnail('large', ['loading' => 'lazy']);
                                    } else {
                                        the_post_thumbnail('large', ['loading' => 'eager']);
                                    }
                                } else {
                                    echo '<span class="zozo-pinterest-no-image" aria-hidden="true"></span>';
                                }
                                ?>
                            </a>
                        </div>
                        <div class="zozo-pinterest-overlay">
                            <h3 class="zozo-pinterest-title"><?php the_title(); ?></h3>
                            <p class="zozo-masonry-desc"><?php echo esc_html( zozo_eb_get_event_content_text( get_the_ID(), 12, '...' ) ); ?></p>
                            <a href="<?php the_permalink(); ?>" class="zozo-pinterest-btn">Read More</a>
                        </div>
                    </div>
                </article>
            <?php endwhile;
            wp_reset_postdata();
        endif;
        wp_die();
    }

    // Enqueue the modern timeline assets
    public function zozo_eb_enqueue_modern_timeline_assets() {

        global $post;

        if ( empty( $post ) ) {
            return;
        }

        if (
            ! has_shortcode( $post->post_content, 'event_builder_full_calendar' )
            && ! has_shortcode( $post->post_content, 'event_builder_full_calendar2' )
        ) {
            return;
        }

        wp_enqueue_style(
            'vis-timeline-css',
            ZEVENTRA_PLUGIN_URL .
            'libraries/vis-time-line/vis-timeline-graph2d.min.css',
            [],            
            '7.7.0'        
        );

        wp_enqueue_style(
            'flatpickr-css',
            ZEVENTRA_PLUGIN_URL .
            'libraries/flat-picker/flatpickr.min.css',
            [],
            '4.6.13'
        );

        // JS
        wp_enqueue_script(
            'vis-timeline-js',
            ZEVENTRA_PLUGIN_URL .
            'libraries/vis-time-line/vis-timeline-graph2d.min.js',
            [],            
            '7.7.0',       
            true           
        );

        wp_enqueue_script(
            'flatpickr-js',
            ZEVENTRA_PLUGIN_URL .
            'libraries/flat-picker/flatpickr.min.js',
            [],
            '4.6.13',
            true
        );

        if ( ! wp_script_is( 'zozo-ec-frontend', 'registered' ) ) {
            wp_register_script(
                'zozo-ec-frontend',
                ZEVENTRA_PLUGIN_URL . 'assets/js/frontend-script.js',
                array( 'jquery', 'vis-timeline-js', 'flatpickr-js' ),
                ZEVENTRA_VERSION,
                true
            );
        }

        if ( ! wp_script_is( 'zozo-ec-frontend', 'enqueued' ) ) {
            wp_enqueue_script( 'zozo-ec-frontend' );
        }

        wp_localize_script(
            'zozo-ec-frontend',
            'zozo_ajax',
            array(
                'ajaxurl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( 'zozo_event_action' ),
            )
        );
    }


    /**
     * Legacy calendar AJAX booking endpoint.
     *
     * Historically created incompatible zozo_booking posts (publish + non-_zozo_ meta).
     * Booking creation is owned solely by Zeventra_EB_Booking_CPT::create_booking() via the
     * [zozo_event_booking_form] flow. This handler only validates and redirects there.
     *
     * @return void
     */
    public function zozo_eb_save_booking() {

        if (
            ! isset( $_POST['zozo_event_nonce'] ) ||
            ! wp_verify_nonce(
                sanitize_text_field( wp_unslash( $_POST['zozo_event_nonce'] ) ),
                'zozo_frontend_event'
            )
        ) {
            wp_send_json_error( __( 'Invalid request.', 'zeventra' ) );
        }

        if ( ! is_user_logged_in() ) {
            wp_send_json_error(
                __(
                    'You must be logged in to book this event.',
                    'zeventra'
                )
            );
        }

        $zozo_eb_event_id = isset( $_POST['event_id'] )
            ? absint( wp_unslash( $_POST['event_id'] ) )
            : 0;

        if ( ! $zozo_eb_event_id || 'zozo_event' !== get_post_type( $zozo_eb_event_id ) ) {
            wp_send_json_error( __( 'Invalid event.', 'zeventra' ) );
        }

        $seats = 1;

        if ( isset( $_POST['book_seats'] ) ) {
            $seats = absint( wp_unslash( $_POST['book_seats'] ) );
        } elseif ( isset( $_POST['zozo_seats'] ) ) {
            $seats = absint( wp_unslash( $_POST['zozo_seats'] ) );
        }

        if ( $seats < 1 ) {
            $seats = 1;
        }

        if ( class_exists( 'Zeventra_EB_Booking_Functions' ) ) {

            $booking_window_state = Zeventra_EB_Booking_Functions::get_booking_window_state( $zozo_eb_event_id );
            $window_message       = Zeventra_EB_Booking_Functions::get_booking_window_message( $booking_window_state );

            if ( '' !== $window_message ) {
                wp_send_json_error( $window_message );
            }

            if ( ! Zeventra_EB_Booking_Functions::can_book_event( $zozo_eb_event_id ) ) {
                wp_send_json_error( __( 'Booking is not available for this event.', 'zeventra' ) );
            }

            $max_qty = Zeventra_EB_Booking_Functions::get_max_bookable_quantity( $zozo_eb_event_id );

            if ( $max_qty < 1 ) {
                wp_send_json_error( __( 'Sold Out', 'zeventra' ) );
            }

            if ( $seats > $max_qty ) {
                wp_send_json_error(
                    __(
                        'Requested tickets exceed the available capacity.',
                        'zeventra'
                    )
                );
            }

            $ticket_price = class_exists( 'Zeventra_EB_Booking_Functions' )
                ? Zeventra_EB_Booking_Functions::get_event_ticket_price( $zozo_eb_event_id )
                : (float) get_post_meta( $zozo_eb_event_id, '_zozo_ticket_price', true );
            $booking_type = class_exists( 'Zeventra_EB_Booking_Functions' )
                ? Zeventra_EB_Booking_Functions::derive_booking_type_from_price( $ticket_price )
                : ( $ticket_price > 0 ? 'paid' : 'free' );
            $estimated_total = $ticket_price * $seats;

            if (
                Zeventra_EB_Booking_Functions::is_payment_required(
                    $booking_type,
                    $estimated_total
                ) &&
                ! Zeventra_EB_Booking_Functions::has_available_payment_method()
            ) {
                wp_send_json_error(
                    __(
                        'No payment method is currently available for this event. Please contact the administrator or try again later.',
                        'zeventra'
                    )
                );
            }
        }

        $booking_url = $this->zozo_eb_get_booking_form_url( $zozo_eb_event_id, $seats );

        if ( empty( $booking_url ) ) {
            wp_send_json_error(
                __(
                    'Booking form page not found. Please create a page with the [zozo_event_booking_form] shortcode.',
                    'zeventra'
                )
            );
        }

        wp_send_json_success(
            array(
                'redirect' => $booking_url,
                'message'  => __(
                    'Continue on the booking form to complete your reservation.',
                    'zeventra'
                ),
            )
        );
    }

    /**
     * Public booking form URL for an event (canonical checkout entry).
     *
     * @param int $event_id Event ID.
     * @param int $qty      Ticket quantity.
     * @return string
     */
    private function zozo_eb_get_booking_form_url( $event_id, $qty = 1 ) {

        $event_id = absint( $event_id );
        $qty      = max( 1, absint( $qty ) );

        if ( ! $event_id ) {
            return '';
        }

        if ( class_exists( 'Zeventra_EB_Booking_Functions' ) ) {
            $max_qty = Zeventra_EB_Booking_Functions::get_max_bookable_quantity( $event_id );

            if ( $max_qty < 1 ) {
                return '';
            }

            if ( $qty > $max_qty ) {
                $qty = $max_qty;
            }
        }

        if ( class_exists( 'Zeventra_EB_Booking_Pages' ) ) {
            return Zeventra_EB_Booking_Pages::get_booking_form_url( $event_id, $qty );
        }

        return '';
    }

    /**
     * Return booked seat count for a published event.
     *
     * @return void
     */
    public function zozo_eb_get_event_bookings() {

        check_ajax_referer( 'zozo_frontend_event', 'nonce' );

        $event_id = isset( $_POST['event_id'] )
            ? absint( wp_unslash( $_POST['event_id'] ) )
            : 0;

        if ( ! $event_id || 'zozo_event' !== get_post_type( $event_id ) || 'publish' !== get_post_status( $event_id ) ) {
            wp_send_json_error( __( 'Invalid event.', 'zeventra' ) );
        }

        $total_seats = 0;

        if ( class_exists( 'Zeventra_EB_Booking_CPT' ) ) {
            $total_seats = (int) Zeventra_EB_Booking_CPT::get_booked_count( $event_id );
        }

        wp_send_json_success(
            array(
                'total_seats' => $total_seats,
            )
        );
    }

    /**
     * Build tax_query clauses from Full Calendar shortcode AJAX filters.
     *
     * Empty or missing params are ignored so the unfiltered calendar is unchanged.
     *
     * @return array
     */
    private function zozo_eb_get_calendar_events_tax_query() {

        // Re-verify AJAX nonce so $_POST reads in this helper satisfy nonce requirements.
        check_ajax_referer( 'zozo_frontend_event', 'nonce' );

        $filter_map = [
            'category'  => 'zozo_event_category',
            'tag'       => 'zozo_event_tag',
            'label'     => 'zozo_event_label',
            'organizer' => 'zozo_organizer',
            'location'  => 'zozo_location',
        ];

        $tax_query = [];

        foreach ( $filter_map as $param => $taxonomy ) {

            $raw = isset( $_POST[ $param ] )
                ? sanitize_text_field( wp_unslash( $_POST[ $param ] ) )
                : '';

            if ( '' === $raw ) {
                continue;
            }

            $slugs = array_filter(
                array_map(
                    'sanitize_title',
                    array_map( 'trim', explode( ',', $raw ) )
                )
            );

            if ( empty( $slugs ) ) {
                continue;
            }

            $tax_query[] = [
                'taxonomy' => $taxonomy,
                'field'    => 'slug',
                'terms'    => array_values( $slugs ),
                'operator' => 'IN',
            ];
        }

        if ( empty( $tax_query ) ) {
            return [];
        }

        if ( count( $tax_query ) > 1 ) {
            $tax_query['relation'] = 'AND';
        }

        return $tax_query;
    }

    public function zozo_eb_get_events() {

        check_ajax_referer( 'zozo_frontend_event', 'nonce' );

        $zozo_eb_events = [];

        // FullCalendar fetchInfo start/end (ISO-8601). range_end is exclusive.
        $range_start = null;
        $range_end   = null;
        if ( isset( $_POST['start'] ) ) {
            $start_raw = sanitize_text_field( wp_unslash( $_POST['start'] ) );
            if ( '' !== $start_raw ) {
                try {
                    $range_start = ( new \DateTimeImmutable( $start_raw ) )->getTimestamp();
                } catch ( \Exception $e ) {
                    $parsed = strtotime( $start_raw );
                    $range_start = false !== $parsed ? (int) $parsed : null;
                }
            }
        }
        if ( isset( $_POST['end'] ) ) {
            $end_raw = sanitize_text_field( wp_unslash( $_POST['end'] ) );
            if ( '' !== $end_raw ) {
                try {
                    $range_end = ( new \DateTimeImmutable( $end_raw ) )->getTimestamp();
                } catch ( \Exception $e ) {
                    $parsed = strtotime( $end_raw );
                    $range_end = false !== $parsed ? (int) $parsed : null;
                }
            }
        }

        $query_args = [
            'post_type'      => 'zozo_event',
            'posts_per_page' => -1,
            'post_status'    => 'publish',
        ];

        $tax_query = $this->zozo_eb_get_calendar_events_tax_query();

        if ( ! empty( $tax_query ) ) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
            $query_args['tax_query'] = $tax_query;
        }

        $query = new WP_Query( $query_args );

        while ($query->have_posts()) {

            $query->the_post();

            $post_id = get_the_ID();

            $start_date = get_post_meta(
                $post_id,
                '_zozo_start_date',
                true
            );

            $start_time = get_post_meta(
                $post_id,
                '_zozo_start_time',
                true
            );

            $end_date = get_post_meta(
                $post_id,
                '_zozo_end_date',
                true
            );

            $end_time = get_post_meta(
                $post_id,
                '_zozo_end_time',
                true
            );

            if (empty($start_date)) {
                continue;
            }

            $color = get_post_meta(
                $post_id,
                '_zozo_event_color',
                true
            );

            if (empty($color)) {
                $color = '#2196f3';
            }

            $labels = wp_get_post_terms(
                $post_id,
                'zozo_event_label',
                [
                    'fields' => 'names',
                ]
            );

            if ( ! function_exists( 'zozo_eb_get_fullcalendar_occurrences' )
                && ! function_exists( 'zozo_eb_get_event_occurrences' ) ) {
                continue;
            }

            $occurrence_args = array();
            if ( null !== $range_start && null !== $range_end ) {
                $occurrence_args = array(
                    'range_start' => $range_start,
                    'range_end'   => $range_end,
                );
            }

            // FullCalendar-specific expansion for non-recurring multi-day timed events
            // (avoids week-view full-height bars from one continuous multi-month span).
            $occurrences = function_exists( 'zozo_eb_get_fullcalendar_occurrences' )
                ? zozo_eb_get_fullcalendar_occurrences( $post_id, 0, $occurrence_args )
                : zozo_eb_get_event_occurrences( $post_id, 0, $occurrence_args );

            if (empty($occurrences)) {
                continue;
            }

            $booking_enabled = (
                class_exists('Zeventra_EB_Booking_Functions') &&
                Zeventra_EB_Booking_Functions::is_booking_enabled($post_id)
            );

            $booking_method = class_exists('Zeventra_EB_Booking_Functions')
                ? Zeventra_EB_Booking_Functions::get_booking_method($post_id)
                : 'native_booking';

            $external_booking_link = class_exists('Zeventra_EB_Booking_Functions')
                ? Zeventra_EB_Booking_Functions::get_external_booking_link($post_id)
                : '';

            $ticket_price = class_exists('Zeventra_EB_Booking_Functions')
                ? (float) Zeventra_EB_Booking_Functions::get_event_ticket_price($post_id)
                : (float) get_post_meta(
                    $post_id,
                    '_zozo_ticket_price',
                    true
                );

            $available_tickets = class_exists('Zeventra_EB_Booking_Functions')
                ? Zeventra_EB_Booking_Functions::get_available_seats($post_id)
                : 0;

            $sold_out = (
                class_exists('Zeventra_EB_Booking_Functions') &&
                method_exists(
                    'Zeventra_EB_Booking_Functions',
                    'is_event_sold_out'
                )
            )
                ? (bool) Zeventra_EB_Booking_Functions::is_event_sold_out($post_id)
                : false;


            $ticket_price_display = function_exists(
                'zozo_eb_format_event_price'
            )
                ? zozo_eb_format_event_price(
                    $ticket_price,
                    $post_id
                )
                : number_format_i18n(
                    $ticket_price,
                    2
                );

            if ($sold_out) {

                $available_tickets_display = esc_html__(
                    'Sold Out',
                    'zeventra'
                );

            } elseif (PHP_INT_MAX === (int) $available_tickets) {

                $available_tickets_display = esc_html__(
                    'Unlimited',
                    'zeventra'
                );

            } else {

                $available_tickets_display = absint(
                    $available_tickets
                );
            }

            $currency_symbol = function_exists(
                'zozo_eb_get_event_currency_symbol'
            )
                ? zozo_eb_get_event_currency_symbol($post_id)
                : '$';

            $currency = get_post_meta(
                $post_id,
                '_zozo_currency',
                true
            );

            $capacity = absint(
                get_post_meta(
                    $post_id,
                    '_zozo_event_capacity',
                    true
                )
            );

            $max_tickets = absint(
                get_post_meta(
                    $post_id,
                    '_zozo_max_tickets',
                    true
                )
            );

            foreach ($occurrences as $occurrence) {

                $occ_start_time = !empty($occurrence['start'])
                    ? wp_date(
                        'H:i:s',
                        (int) $occurrence['start']
                    )
                    : $start_time;

                $occ_end_time = !empty($occurrence['end'])
                    ? wp_date(
                        'H:i:s',
                        (int) $occurrence['end']
                    )
                    : $end_time;

                $time_display = function_exists(
                    'zozo_eb_format_event_time_range'
                )
                    ? zozo_eb_format_event_time_range(
                        $occ_start_time,
                        $occ_end_time
                    )
                    : trim(
                        $occ_start_time .
                        (
                            $occ_end_time
                                ? ' - ' . $occ_end_time
                                : ''
                        )
                    );

                $date_display = !empty($occurrence['start'])
                    ? wp_date(
                        get_option('date_format'),
                        (int) $occurrence['start']
                    )
                    : $start_date;

                $datetime_display = trim(
                    $date_display .
                    (
                        $time_display
                            ? ' ' . $time_display
                            : ''
                    )
                );

                $fc_start = function_exists(
                    'zozo_eb_format_fullcalendar_datetime'
                )
                    ? zozo_eb_format_fullcalendar_datetime(
                        $occurrence['start']
                    )
                    : wp_date(
                        'Y-m-d\TH:i:s',
                        (int) $occurrence['start']
                    );

                $event = [

                    // Unique per occurrence/segment so multi-day expansions do not collide.
                    'id' => $post_id . '-' . (int) $occurrence['start'],
                    'post_id' => $post_id,
                    'title' => function_exists( 'zozo_eb_get_fullcalendar_event_title' )
                        ? zozo_eb_get_fullcalendar_event_title( $post_id )
                        : wp_strip_all_tags(
                            html_entity_decode(
                                (string) get_post_field( 'post_title', $post_id, 'raw' ),
                                ENT_QUOTES | ENT_HTML5,
                                'UTF-8'
                            )
                        ),
                    'start' => $fc_start,
                    'url' => get_permalink(),
                    'color' => $color,
                    'labels' => implode(
                        ', ',
                        $labels
                    ),
                    'excerpt' => zozo_eb_get_event_content_text(
                        $post_id,
                        20
                    ),
                    'thumbnail' => get_the_post_thumbnail_url(
                        $post_id,
                        'medium'
                    ),
                    'start_time' => $occ_start_time,
                    'end_time' => $occ_end_time,
                    'time_display' => $time_display,
                    'date_display' => $date_display,
                    'datetime_display' => $datetime_display,
                    'booking_enabled' => $booking_enabled
                        ? '1'
                        : '0',
                    'booking_method' => $booking_method,
                    'external_booking_link' => $external_booking_link,
                    'ticket_price' => $ticket_price,
                    'ticket_price_display' => $ticket_price_display,
                    'currency' => $currency,
                    'currency_symbol' => $currency_symbol,
                    'capacity' => $capacity,
                    'max_tickets' => $max_tickets,
                    'available_tickets' => $available_tickets,
                    'available_tickets_display' => $available_tickets_display,
                    'sold_out' => $sold_out,

                ];

                if (!empty($occurrence['end'])) {

                    $event['end'] = function_exists(
                        'zozo_eb_format_fullcalendar_datetime'
                    )
                        ? zozo_eb_format_fullcalendar_datetime(
                            $occurrence['end']
                        )
                        : wp_date(
                            'Y-m-d\TH:i:s',
                            (int) $occurrence['end']
                        );
                }
                
                if ( current_user_can( 'manage_options' ) && current_user_can( 'edit_post', $post_id ) ) {
                    // 'raw' so the frontend can use the URL in an href attribute.
                    $event['edit_url'] = get_edit_post_link( $post_id, 'raw' );
                }

                $zozo_eb_events[] = $event;
            }
        }

        wp_reset_postdata();

        wp_send_json_success(
            $zozo_eb_events
        );
    }


    public function zozo_eb_save_frontend_event() {

        if ( ! wp_doing_ajax() ) {
            return;
        }
        while ( ob_get_level() ) {
            ob_end_clean();
        }

        if (
            empty( $_POST['zozo_event_nonce'] ) ||
            ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['zozo_event_nonce'] ) ), 'zozo_frontend_event' )
        ) {
            wp_send_json_error( __( 'Security check failed.', 'zeventra' ) );
            exit;
        }

        // Administrator-managed events: require manage_options for create and update.
        $can_manage = function_exists( 'zozo_eb_current_user_can_create_events' )
            ? zozo_eb_current_user_can_create_events()
            : ( is_user_logged_in() && current_user_can( 'manage_options' ) );

        if ( ! $can_manage ) {
            wp_send_json_error( __( 'You do not have permission to submit events.', 'zeventra' ), 403 );
            exit;
        }

        if ( empty( $_POST['post_title'] ) || empty( $_POST['zozo_start_date'] ) ) {
            wp_send_json_error( __( 'Event title and start date are required.', 'zeventra' ) );
            exit;
        }

        $requested_status = isset( $_POST['post_status'] )
            ? sanitize_key( wp_unslash( $_POST['post_status'] ) )
            : '';

        $existing_event_id = isset( $_POST['event_id'] ) ? absint( wp_unslash( $_POST['event_id'] ) ) : 0;

        // Defer occurrence sync until after date/meta writes so derived meta sees final values.
        // Recurrence fields are intentionally not accepted here (wp-admin is canonical).
        $deferred_occurrence_sync = function_exists( 'zozo_eb_on_save_sync_occurrence_meta' );
        if ( $deferred_occurrence_sync ) {
            remove_action( 'save_post_zozo_event', 'zozo_eb_on_save_sync_occurrence_meta', 20 );
        }

        // Frontend calendar save creates events. Updates also require edit_post on the event.
        if ( $existing_event_id ) {
            if ( 'zozo_event' !== get_post_type( $existing_event_id ) ) {
                if ( $deferred_occurrence_sync ) {
                    add_action( 'save_post_zozo_event', 'zozo_eb_on_save_sync_occurrence_meta', 20, 2 );
                }
                wp_send_json_error( __( 'Invalid event.', 'zeventra' ), 400 );
                exit;
            }
            if ( ! current_user_can( 'edit_post', $existing_event_id ) ) {
                if ( $deferred_occurrence_sync ) {
                    add_action( 'save_post_zozo_event', 'zozo_eb_on_save_sync_occurrence_meta', 20, 2 );
                }
                wp_send_json_error( __( 'You do not have permission to edit this event.', 'zeventra' ), 403 );
                exit;
            }

            $event_id = wp_update_post(
                array(
                    'ID'           => $existing_event_id,
                    'post_title'   => sanitize_text_field( wp_unslash( $_POST['post_title'] ) ),
                    'post_content' => ! empty( $_POST['zozo_event_content'] )
                        ? wp_kses_post( wp_unslash( $_POST['zozo_event_content'] ) )
                        : '',
                ),
                true
            );
        } else {
            $event_id = wp_insert_post(
                array(
                    'post_title'   => sanitize_text_field( wp_unslash( $_POST['post_title'] ) ),
                    'post_type'    => 'zozo_event',
                    'post_status'  => $this->zozo_eb_get_frontend_event_post_status( $requested_status ),
                    'post_content' => ! empty( $_POST['zozo_event_content'] )
                        ? wp_kses_post( wp_unslash( $_POST['zozo_event_content'] ) )
                        : '',
                ),
                true
            );
        }

        if ( $deferred_occurrence_sync ) {
            add_action( 'save_post_zozo_event', 'zozo_eb_on_save_sync_occurrence_meta', 20, 2 );
        }

        if ( is_wp_error( $event_id ) ) {
            wp_send_json_error( $event_id->get_error_message() );
            exit;
        }

        // Date/status/location only — never write recurrence meta from the frontend modal.
        $meta_fields = [
            '_zozo_start_date'   => 'zozo_start_date',
            '_zozo_end_date'     => 'zozo_end_date',
            '_zozo_start_time'   => 'zozo_start_time',
            '_zozo_end_time'     => 'zozo_end_time',
            '_zozo_event_color'  => 'zozo_event_color',
            '_zozo_location'     => 'zozo_location',
            '_zozo_event_status' => 'zozo_event_status',
        ];

        foreach ( $meta_fields as $meta_key => $field ) {
            if ( isset( $_POST[ $field ] ) && $_POST[ $field ] !== '' ) {

                $value = sanitize_text_field( wp_unslash( $_POST[ $field ] ) );

                if ( $meta_key === '_zozo_event_color' ) {
                    $value = sanitize_hex_color( $value );
                }

                update_post_meta( $event_id, $meta_key, $value );
            }
        }

        if ( ! empty( $_POST['zozo_organizer_id'] ) ) {
            $organizer_id = absint( wp_unslash( $_POST['zozo_organizer_id'] ) );
            if ( $organizer_id > 0 && term_exists( $organizer_id, 'zozo_organizer' ) ) {
                wp_set_object_terms(
                    $event_id,
                    $organizer_id,
                    'zozo_organizer',
                    false
                );
            }
        }

        // Sync after final date meta so listings/FC use correct next/final occurrence data.
        // Runs before optional image upload so a later upload capability failure cannot skip sync.
        if ( function_exists( 'zozo_eb_clear_occurrence_cache' ) ) {
            zozo_eb_clear_occurrence_cache( $event_id );
        }
        if ( function_exists( 'zozo_eb_sync_event_occurrence_meta' ) ) {
            zozo_eb_sync_event_occurrence_meta( $event_id );
        }

        if ( ! empty( $_FILES['zozo_event_image']['name'] ) ) {
            if ( ! current_user_can( 'upload_files' ) ) {
                wp_send_json_error( __( 'You do not have permission to upload files.', 'zeventra' ), 403 );
                exit;
            }

            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';

            ob_start();

            $attachment_id = media_handle_upload( 'zozo_event_image', $event_id );

            ob_end_clean();

            if ( ! is_wp_error( $attachment_id ) ) {
                set_post_thumbnail( $event_id, $attachment_id );
            }
        }

        $response = array(
            'event_id' => (int) $event_id,
            'message'  => __( 'Event saved successfully', 'zeventra' ),
        );

        // Capability-gated admin edit URL for advanced fields (modal is essentials-only).
        if ( current_user_can( 'edit_post', $event_id ) ) {
            $edit_url = get_edit_post_link( $event_id, 'raw' );
            if ( $edit_url ) {
                $response['edit_url'] = $edit_url;
            }
        }

        wp_send_json_success( $response );

        exit; 
    }

    /**
     * Resolve post status for frontend event creation.
     *
     * Only administrators reach this path. Submitted post_status is never
     * trusted unless it is in the allowed list.
     *
     * @param string $requested Requested post status from the form.
     * @return string
     */
    private function zozo_eb_get_frontend_event_post_status( $requested = '' ) {

        $requested = sanitize_key( (string) $requested );
        $allowed   = array( 'publish', 'pending', 'draft', 'future' );

        if ( in_array( $requested, $allowed, true ) ) {
            return $requested;
        }

        return 'publish';
    }

    /**
     * Plugin event-management capability package for administrators.
     *
     * Includes CPT/taxonomy/template/menu caps required by custom post types.
     * Core WordPress `read` is never stripped from roles.
     *
     * @return string[]
     */
    private function zozo_get_event_capability_package() {
        return array(
            'edit_event',
            'edit_events',
            'edit_others_events',
            'edit_published_events',
            'publish_events',
            'manage_bookings',
            'delete_event',
            'delete_events',
            'delete_others_events',
            'delete_published_events',
            'spectate_events',
            'publish_locations',
            'delete_others_locations',
            'edit_others_locations',
            'delete_locations',
            'edit_locations',
            'spectate_locations',
            'publish_organizers',
            'delete_others_organizers',
            'edit_others_organizers',
            'delete_organizers',
            'edit_organizers',
            'spectate_organizers',
            'publish_categories',
            'publish_tags',
            'publish_labels',
            'spectate_categories',
            'spectate_tags',
            'spectate_labels',
            'delete_event_categories',
            'delete_event_tags',
            'delete_event_labels',
            'edit_event_categories',
            'edit_event_tags',
            'edit_event_labels',
            'assign_event_categories',
            'assign_event_tags',
            'assign_event_labels',
            'manage_event_shortcodes_setting',
            'manage_event_settings',
            'manage_event_templates',
            'manage_event_organizers',
            'assign_organizers',
            'manage_event_locations',
            'assign_event_locations',
            'manage_event_shortcodes',
            'manage_event_speakers',
            'assign_speakers',
            'edit_speakers',
            'delete_speakers',
            'edit_event_template',
            'read_event_template',
            'delete_event_template',
            'edit_event_templates',
            'edit_others_event_templates',
            'publish_event_templates',
            'read_private_event_templates',
            'delete_event_templates',
            'delete_private_event_templates',
            'delete_published_event_templates',
            'delete_others_event_templates',
            'edit_private_event_templates',
            'edit_published_event_templates',
        );
    }

    /**
     * Map package capability keys to the caps WordPress actually checks.
     *
     * @return array<string, string[]>
     */
    private function zozo_get_capability_aliases() {
        return array(
            'edit_event'              => array( 'edit_events' ),
            'delete_event'            => array( 'delete_events' ),
            'read_event'              => array( 'spectate_events' ),
            'assign_event_categories' => array( 'spectate_categories' ),
            'assign_event_tags'       => array( 'spectate_tags' ),
            'assign_event_labels'     => array( 'spectate_labels' ),

            'manage_bookings'         => array(
                'edit_zozo_bookings',
                'read_zozo_bookings',
                'delete_zozo_bookings',
                'edit_others_zozo_bookings',
                'publish_zozo_bookings',
                'read_private_zozo_bookings',
            ),
        );
    }

    /**
     * Flatten capability aliases into a unique list for strip/grant helpers.
     *
     * @return string[]
     */
    private function zozo_get_capability_alias_list() {
        $aliases = $this->zozo_get_capability_aliases();
        $flat    = array();

        foreach ( $aliases as $alias_caps ) {
            foreach ( $alias_caps as $alias_cap ) {
                $flat[] = $alias_cap;
            }
        }

        return array_values( array_unique( $flat ) );
    }

    /**
     * Re-ensure administrator caps when plugin options are updated.
     *
     * @param string $option    Option name.
     * @param mixed  $old_value Previous value.
     * @param mixed  $value     New value.
     * @return void
     */
    public function zozo_maybe_apply_capabilities_on_option_update( $option, $old_value, $value ) {
        unset( $old_value, $value );

        if ( 'zozo_eventcalendar' === $option ) {
            $this->zozo_apply_user_capabilities();
        }
    }

    /**
     * Re-ensure administrator caps when plugin options are first created.
     *
     * @param string $option Option name.
     * @param mixed  $value  New value.
     * @return void
     */
    public function zozo_maybe_apply_capabilities_on_option_add( $option, $value ) {
        unset( $value );

        if ( 'zozo_eventcalendar' === $option ) {
            $this->zozo_apply_user_capabilities();
        }
    }

    /**
     * Strip event-management capabilities from a role (never removes core caps like read).
     *
     * @param \WP_Role|null $role Role object.
     * @param string[]      $caps Capability package.
     * @return void
     */
    private function zozo_strip_event_capabilities( $role, $caps ) {
        if ( ! $role ) {
            return;
        }
        foreach ( $caps as $cap ) {
            $role->remove_cap( $cap );
        }
    }

    /**
     * Grant event-management capabilities, including taxonomy/meta aliases.
     *
     * @param \WP_Role|null $role Role object.
     * @param string[]      $caps Capability package.
     * @return void
     */
    private function zozo_grant_event_capabilities( $role, $caps ) {
        if ( ! $role ) {
            return;
        }

        $aliases = $this->zozo_get_capability_aliases();

        foreach ( $caps as $cap ) {
            // Avoid writing wp_user_roles on every page load when the cap exists.
            if ( ! $role->has_cap( $cap ) ) {
                $role->add_cap( $cap );
            }

            if ( isset( $aliases[ $cap ] ) ) {
                foreach ( $aliases[ $cap ] as $alias_cap ) {
                    if ( ! $role->has_cap( $alias_cap ) ) {
                        $role->add_cap( $alias_cap );
                    }
                }
            }
        }
    }

    /**
     * Ensure administrators hold the event capability package.
     *
     * Event management is administrator-only. A one-time migration strips the
     * package from editor/author/contributor/subscriber so ordinary page loads
     * do not repeatedly mutate roles. Existing `zozo_eventcalendar` option keys
     * for User Access Level are left in the database but are no longer read.
     *
     * @return void
     */
    public function zozo_apply_user_capabilities() {
        static $applying = false;

        if ( $applying ) {
            return;
        }

        $applying = true;

        $package     = $this->zozo_get_event_capability_package();
        $alias_caps  = $this->zozo_get_capability_alias_list();
        $strip_caps  = array_values( array_unique( array_merge( $package, $alias_caps ) ) );
        $migrated    = (bool) get_option( 'zeventra_admin_only_caps_migrated', false );

        if ( ! $migrated ) {
            foreach ( array( 'editor', 'author', 'contributor', 'subscriber' ) as $role_name ) {
                $role = get_role( $role_name );
                $this->zozo_strip_event_capabilities( $role, $strip_caps );
            }

            update_option( 'zeventra_admin_only_caps_migrated', 1, false );
        }

        $admin = get_role( 'administrator' );
        if ( $admin ) {
            $this->zozo_grant_event_capabilities( $admin, $package );
        }

        $applying = false;
    }


    // Map meta capabilities
        /**
     * Map Event Builder meta capabilities.
     *
     * Booking access is controlled by one capability:
     * `manage_bookings`.
     *
     * If the current user does not have `manage_bookings`, all
     * booking post operations are denied.
     *
     * @param string[] $caps    Required primitive capabilities.
     * @param string   $cap     Capability being checked.
     * @param int      $user_id User ID.
     * @param mixed    $args     Capability arguments.
     * @return string[]
     */
    public function zozo_map_meta_cap( $caps, $cap, $user_id, $args ) {

        $event_cap_map = array(
            'edit_event'              => 'edit_events',
            'delete_event'            => 'delete_events',
            'edit_published_events'   => 'edit_events',
            'edit_private_events'     => 'edit_events',
            'delete_published_events' => 'delete_events',
            'delete_private_events'   => 'delete_events',
        );

        /*
        * -------------------------------------------------------------
        * Booking capability control.
        * -------------------------------------------------------------
        *
        * Event Builder intentionally uses ONE permission for bookings:
        *
        *     manage_bookings
        *
        * If the user does not have it, every booking operation is denied.
        */
        $booking_post_id = isset( $args[0] ) && is_array( $args ) ? absint( $args[0] ) : 0;

        $booking_capabilities = array(
            'edit_post',
            'delete_post',
            'read_post',
            'publish_post',
            'edit_others_posts',
            'delete_others_posts',
            'edit_private_posts',
            'delete_private_posts',
            'read_private_posts',
        );

        /*
        * Existing booking.
        */
        if (
            $booking_post_id &&
            in_array( $cap, $booking_capabilities, true )
        ) {
            $post = get_post( $booking_post_id );

            if ( $post && 'zozo_booking' === $post->post_type ) {
                return user_can( $user_id, 'manage_bookings' )
                    ? array( 'manage_bookings' )
                    : array( 'do_not_allow' );
            }
        }

        /*
        * Booking post-type capability checks that may happen without
        * a specific post ID.
        */
        $booking_caps_without_post = array(
            'edit_zozo_bookings',
            'edit_others_zozo_bookings',
            'publish_zozo_bookings',
            'read_private_zozo_bookings',
            'delete_zozo_bookings',
            'delete_private_zozo_bookings',
            'delete_published_zozo_bookings',
            'delete_others_zozo_bookings',
        );

        if ( in_array( $cap, $booking_caps_without_post, true ) ) {
            return user_can( $user_id, 'manage_bookings' )
                ? array( 'manage_bookings' )
                : array( 'do_not_allow' );
        }

        /*
        * Existing Event Builder event mapping.
        */
        if ( isset( $args[0] ) ) {
            $post = get_post( $args[0] );

            if ( $post && 'zozo_event' === $post->post_type ) {
                switch ( $cap ) {

                    case 'edit_post':
                        if ( (int) $post->post_author !== (int) $user_id ) {
                            $caps = array( 'edit_others_events' );
                        } else {
                            $caps = array( 'edit_events' );
                        }
                        break;

                    case 'delete_post':
                        $caps = ( (int) $post->post_author === (int) $user_id )
                            ? array( 'delete_events' )
                            : array( 'delete_others_events' );
                        break;

                    case 'edit_others_posts':
                        $caps = array( 'edit_others_events' );
                        break;

                    case 'delete_others_posts':
                        $caps = array( 'delete_others_events' );
                        break;
                }
            }
        }

        /*
        * Map Event Builder custom capabilities.
        */
        $caps = array_map(
            function ( $mapped_cap ) use ( $event_cap_map ) {
                return isset( $event_cap_map[ $mapped_cap ] )
                    ? $event_cap_map[ $mapped_cap ]
                    : $mapped_cap;
            },
            $caps
        );

        return $caps;
    }

    // Add multipart/form-data enctype to post edit form
    public function zozo_eb_add_enctype_to_post_form() {
        global $post;

        echo ' enctype="multipart/form-data"';

        // Booking metabox fields live inside #post; HTML5 constraints block Update while autosave still runs.
        if ( $post && 'zozo_event' === $post->post_type ) {
            echo ' novalidate';
        }
    }
    
    public function zozo_zc_enqueue_event_styles() {

        if ( ! $this->zozo_eb_should_load_plugin_assets() ) {
            return;
        }

        $brand_ver = class_exists( '\Zeventra\Helper' )
            ? \Zeventra\Helper::get_brand_colors_version()
            : '1';

        $dynamic_css_url = add_query_arg(
            [
                'action' => 'zozo_event_styles',
                'v'      => $brand_ver,
                'nonce'  => wp_create_nonce( 'zozo_event_styles' ),
            ],
            admin_url( 'admin-ajax.php' )
        );

        $deps = array();
        if ( wp_style_is( 'zozo-ec-frontend', 'registered' ) || wp_style_is( 'zozo-ec-frontend', 'enqueued' ) ) {
            $deps[] = 'zozo-ec-frontend';
        }

        wp_enqueue_style(
            'zozo-event-styles',
            $dynamic_css_url,
            $deps,
            ZEVENTRA_VERSION . '-' . $brand_ver
        );

        // Also inject brand variables directly so color changes are not stuck behind AJAX CSS cache.
        if ( class_exists( '\Zeventra\Helper' ) ) {
            \Zeventra\Helper::enqueue_brand_styles( 'zozo-event-styles' );
            \Zeventra\Helper::enqueue_brand_styles( 'zozo-ec-frontend' );
            \Zeventra\Helper::enqueue_brand_styles( 'zozo-ec-base-styles' );
        }
    }

    public function zozo_zc_ajax_event_styles() {
        $nonce = isset( $_REQUEST['nonce'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified immediately below.
            ? sanitize_text_field( wp_unslash( $_REQUEST['nonce'] ) )
            : '';

        // Stylesheet is loaded via GET (admin-ajax.php link href); reject invalid/missing nonce without HTML output.
        if ( ! $nonce || ! wp_verify_nonce( $nonce, 'zozo_event_styles' ) ) {
            if ( ! headers_sent() ) {
                status_header( 403 );
                header( 'Content-Type: text/css; charset=UTF-8' );
            }
            exit;
        }

        if ( ! headers_sent() ) {
            header( 'Content-Type: text/css; charset=UTF-8' );
        }
        include ZEVENTRA_PLUGIN_DIR . 'admin/framework/zozo-event-styles.php';
        exit;
    }

    public function zozo_eb_enqueue_slider() {

        $script_handle = 'zozo-swiper-el';
        $style_handle  = 'zozo-swiper-el-styles';

        if ( ! wp_script_is( $script_handle, 'registered' ) ) {
            if ( wp_script_is( 'swiper-js', 'registered' ) ) {
                $script_handle = 'swiper-js';
            } else {
                wp_register_script(
                    $script_handle,
                    ZEVENTRA_PLUGIN_URL . 'libraries/swiper/swiper-bundle.min.js',
                    array(),
                    '14.2.0',
                    true
                );
            }
        }

        if ( ! wp_style_is( $style_handle, 'registered' ) ) {
            if ( wp_style_is( 'swiper-css', 'registered' ) ) {
                $style_handle = 'swiper-css';
            } else {
                wp_register_style(
                    $style_handle,
                    ZEVENTRA_PLUGIN_URL . 'libraries/swiper/swiper-bundle.min.css',
                    array(),
                    '14.2.0'
                );
            }
        }

        wp_enqueue_style( $style_handle );
        wp_enqueue_script( $script_handle );

        $wp_scripts = wp_scripts();
        if ( isset( $wp_scripts->registered['zozo-ec-frontend'] ) && ! in_array( $script_handle, $wp_scripts->registered['zozo-ec-frontend']->deps, true ) ) {
            $wp_scripts->registered['zozo-ec-frontend']->deps[] = $script_handle;
        }

        if ( ! wp_script_is( 'zozo-ec-frontend', 'registered' ) ) {
            wp_register_script(
                'zozo-ec-frontend',
                ZEVENTRA_PLUGIN_URL . 'assets/js/frontend-script.js',
                array( 'jquery', $script_handle ),
                ZEVENTRA_VERSION,
                true
            );
        }

        if ( ! wp_script_is( 'zozo-ec-frontend', 'enqueued' ) ) {
            wp_enqueue_script( 'zozo-ec-frontend' );
        }
    }

    public function zozo_eb_enqueue_organizer_slider() {
        if ( ! is_tax( 'zozo_organizer' ) ) {
            return;
        }

        $this->zozo_eb_enqueue_slider(); 

        $zozo_opts = get_option('zozo_eventcalendar', []); 
        $options = [
            'autoplayDelay'     => intval($zozo_opts['zozo_organizer_slider_autoplay_delay'] ?? 3300),
            'pauseOnHover'      => !empty($zozo_opts['zozo_organizer_slider_pause_on_hover']),
            'effect'            => $zozo_opts['zozo_organizer_slider_effect'] ?? 'slide',
            'autoplayDirection' => $zozo_opts['zozo_organizer_slider_autoplay_direction'] ?? 'next',
            'autoplayEnabled'   => !empty($zozo_opts['zozo_organizer_slider_autoplay']),
        ];

        wp_localize_script( 'zozo-ec-frontend', 'ZozoOrganizerOptions', $options );
    }

    public function zozo_eb_enqueue_location_slider() {
        if ( ! is_tax( 'zozo_location' ) ) {
            return;
        }

        $this->zozo_eb_enqueue_slider(); 

        $zozo_opts = get_option('zozo_eventcalendar', []); 
        $options = [
            'autoplayDelay'     => intval($zozo_opts['zozo_location_slider_autoplay_delay'] ?? 3300),
            'pauseOnHover'      => !empty($zozo_opts['zozo_location_slider_pause_on_hover']),
            'effect'            => $zozo_opts['zozo_location_slider_effect'] ?? 'slide',
            'autoplayDirection' => $zozo_opts['zozo_location_slider_autoplay_direction'] ?? 'next',
            'autoplayEnabled'   => !empty($zozo_opts['zozo_location_slider_autoplay']),
        ];

        wp_localize_script( 'zozo-ec-frontend', 'ZozoLocationOptions', $options );
    }

    public function zozo_eb_enqueue_taxonomy_slider() {
        if (
            ! is_tax( 'zozo_event_category' )
            && ! is_tax( 'zozo_event_tag' )
            && ! is_tax( 'zozo_event_label' )
        ) {
            return;
        }

        $this->zozo_eb_enqueue_slider(); 

        $zozo_opts = get_option('zozo_eventcalendar', []);
        $term = get_queried_object(); 

        if (!$term) return;

        $taxonomy = $term->taxonomy ?? '';
        $options = [];

        switch ($taxonomy) {
            case 'zozo_event_category':
                $options = [
                    'autoplayEnabled'   => !empty($zozo_opts['zozo_categories_slider_autoplay']),
                    'autoplayDelay' => intval($zozo_opts['zozo_categories_slider_autoplay_delay'] ?? 3300),
                    'pauseOnHover' => !empty($zozo_opts['zozo_categories_slider_pause_on_hover']),
                    'effect' => $zozo_opts['zozo_categories_slider_effect'] ?? 'slide',
                    'autoplayDirection' => $zozo_opts['zozo_categories_slider_autoplay_direction'] ?? 'next',
                ];
                break;
            case 'zozo_event_tag':
                $options = [
                    'autoplayEnabled'   => !empty($zozo_opts['zozo_tags_slider_autoplay']),
                    'autoplayDelay' => intval($zozo_opts['zozo_tags_slider_autoplay_delay'] ?? 3300),
                    'pauseOnHover' => !empty($zozo_opts['zozo_tags_slider_pause_on_hover']),
                    'effect' => $zozo_opts['zozo_tags_slider_effect'] ?? 'slide',
                    'autoplayDirection' => $zozo_opts['zozo_tags_slider_autoplay_direction'] ?? 'next',
                ];
                break;
            case 'zozo_event_label':
                $options = [
                    'autoplayEnabled'   => !empty($zozo_opts['zozo_label_slider_autoplay']),
                    'autoplayDelay' => intval($zozo_opts['zozo_label_slider_autoplay_delay'] ?? 3300),
                    'pauseOnHover' => !empty($zozo_opts['zozo_label_slider_pause_on_hover']),
                    'effect' => $zozo_opts['zozo_label_slider_effect'] ?? 'slide',
                    'autoplayDirection' => $zozo_opts['zozo_label_slider_autoplay_direction'] ?? 'next',
                ];
                break;
            default:
                $options = [
                    'autoplayDelay' => 3300,
                    'pauseOnHover' => true,
                    'effect' => 'slide',
                    'autoplayDirection' => 'next',
                ];
                break;
        }

        wp_localize_script( 'zozo-ec-frontend', 'ZozoSwiperOptions', $options );
    }

    public function zozo_eb_enqueue_archive_slider() {
        if ( ! is_post_type_archive( 'zozo_event' ) ) {
            return;
        }

        $this->zozo_eb_enqueue_slider(); 

        $zozo_opts = get_option('zozo_eventcalendar') ?: [];
        $options = [
            'autoplayDelay'     => intval($zozo_opts['zozo_taxonomy_slider_autoplay_delay'] ?? 3300),
            'pauseOnHover'      => !empty($zozo_opts['zozo_taxonomy_slider_pause_on_hover']),
            'effect'            => $zozo_opts['zozo_taxonomy_slider_effect'] ?? 'coverflow',
            'autoplayDirection' => $zozo_opts['zozo_taxonomy_slider_autoplay_direction'] ?? 'next',
            'autoplayEnabled'   => !empty($zozo_opts['zozo_taxonomy_slider_autoplay']),
            'loop'              => true,
            'spaceBetween'      => 50,
            'slidesPerView'     => 'auto',
            'centeredSlides'    => true,
            'grabCursor'        => true,
        ];

        wp_localize_script( 'zozo-ec-frontend', 'ZozoArchiveOptions', $options );
    }

    public function zozo_zc_enqueue_masonry_scripts() {
        // Masonry data is localized onto zozo-ec-frontend in Zeventra_Event_Builder::enqueue_frontend_assets().
        // Avoid a second broken enqueue (filesystem path) of frontend-script.js on every page.
        return;
    }
 

    public function zozo_zc_enqueue_timetable_scripts() {
        global $post;

        if ( empty( $post ) || ! has_shortcode( $post->post_content, 'event_builder_full_calendar2' ) ) {
            return;
        }

        if (
            false === strpos( $post->post_content, 'view="timetable"' ) &&
            false === strpos( $post->post_content, "view='timetable'" )
        ) {
            return;
        }

        $zozo_opts = get_option( 'zozo_eventcalendar', [] );
        $slot_interval = '30';
        $display_mode = 'week';
        $show_empty_slots = false;

        $zozo_eb_data = [
            'slotDuration'   => '00:' . str_pad( $slot_interval, 2, '0', STR_PAD_LEFT ) . ':00',
            'initialView'    => ( $display_mode === 'day' ) ? 'timeGridDay' : 'timeGridWeek',
            'showEmptySlots' => $show_empty_slots,
        ];

        if ( wp_script_is( 'zozo-ec-frontend', 'enqueued' ) || wp_script_is( 'zozo-ec-frontend', 'registered' ) ) {
            wp_localize_script( 'zozo-ec-frontend', 'ZozoTimetableSettings', $zozo_eb_data );
        }
    }

    public function zozo_eb_enqueue_timeline_scripts() {
        if ( empty( $GLOBALS['zozo_timeline_events'] ) ) {
            return;
        }

        wp_enqueue_script(
            'zozo-timeline',
            ZEVENTRA_PLUGIN_URL . 'assets/js/frontend-script.js',
            [ 'jquery' ],
            '1.0.0',
            true
        );

        wp_localize_script(
            'zozo-timeline',
            'zozoTimelineData',
            [
                'events' => $GLOBALS['zozo_timeline_events'],
            ]
        );
    }

    public function zozo_eb_register_event_sidebar() {

        register_sidebar( [
            'name'          => __( 'Zeventra Left Sidebar', 'zeventra' ),
            'id'            => 'zozo-event-left-sidebar',
            'description'   => __( 'Widgets shown in the left sidebar of Zeventra Event pages.', 'zeventra' ),
            'before_widget' => '<div id="%1$s" class="zozo-event-box widget %2$s">',
            'after_widget'  => '</div>',
            'before_title'  => '<h2 class="widget-title">',
            'after_title'   => '</h2>',
        ] );

        register_sidebar( [
            'name'          => __( 'Zeventra Right Sidebar', 'zeventra' ),
            'id'            => 'zozo-event-right-sidebar',
            'description'   => __( 'Widgets shown in the right sidebar of Zeventra Event pages.', 'zeventra' ),
            'before_widget' => '<div id="%1$s" class="zozo-event-box widget %2$s">',
            'after_widget'  => '</div>',
            'before_title'  => '<h2 class="widget-title">',
            'after_title'   => '</h2>',
        ] );
    }

   public function archive_template($template) {
        if ( is_tax('zozo_event_category') || is_tax('zozo_event_tag') || is_tax('zozo_event_label') ) {
            $file = ZEVENTRA_PLUGIN_DIR . 'cpts/templates/taxonomy-event.php';
            if ( file_exists($file) ) {
                return $file;
            }
        }

        return $template;
    }
    

    

}
new Funtions();
