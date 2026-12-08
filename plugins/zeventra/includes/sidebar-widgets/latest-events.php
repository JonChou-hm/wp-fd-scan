<?php
/**
 * Event Search Sidebar Widget
 */

namespace Zeventra\WP_Sidebar\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use WP_Query;
use WP_Widget;

class Latest_Events extends WP_Widget {

    public function __construct() {

        parent::__construct(
            'zozo_latest_events',
            esc_html__( 'Zeventra – Latest Events', 'zeventra' ),
            array(
                'description' => esc_html__(
                    'Display latest, past and upcoming Zeventra events.',
                    'zeventra'
                ),
            )
        );
    }

    public function widget( $args, $instance ) {

        if ( ! is_singular( 'zozo_event' ) ) {
            return;
        }

        $count = ! empty( $instance['count'] )
            ? absint( $instance['count'] )
            : 3;

        if ( $count < 1 ) {
            $count = 3;
        }

        $show_thumb = isset( $instance['show_thumb'] )
            ? (bool) $instance['show_thumb']
            : true;

        $show_date = isset( $instance['show_date'] )
            ? (bool) $instance['show_date']
            : true;

        $show_location = isset( $instance['show_location'] )
            ? (bool) $instance['show_location']
            : true;

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public read-only sidebar filter query arg.
        $current_filter = isset( $_GET['zozo_event_filter'] )
            ? sanitize_key( wp_unslash( $_GET['zozo_event_filter'] ) )
            : 'latest';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $allowed_filters = array(
            'latest',
            'past',
            'upcoming',
        );

        if ( ! in_array( $current_filter, $allowed_filters, true ) ) {
            $current_filter = 'latest';
        }

        $current_event_id = get_the_ID();

        $current_date = current_time( 'Y-m-d' );

        $query_args = array(
            'post_type'           => 'zozo_event',
            'posts_per_page'      => $count,
            'post_status'         => 'publish',
            'post__not_in'        => array( $current_event_id ),
            'ignore_sticky_posts' => true,
            'no_found_rows'       => true,
        );

        if ( 'latest' === $current_filter ) {

            $query_args['orderby'] = 'date';
            $query_args['order']   = 'DESC';
        }

        elseif ( 'upcoming' === $current_filter ) {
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
         * PAST — fully ended series (occurrence-aware).
         */
        elseif ( 'past' === $current_filter ) {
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

        echo wp_kses_post( $args['before_widget'] );

        /*
         * Widget title.
         */
        echo wp_kses_post( $args['before_title'] );

        echo esc_html__(
            'Events',
            'zeventra'
        );

        echo wp_kses_post( $args['after_title'] );

        ?>

        <div
            class="zozo-latest-events-widget"
            data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
            data-nonce="<?php echo esc_attr( wp_create_nonce( 'zozo_frontend_event' ) ); ?>"
            data-count="<?php echo esc_attr( $count ); ?>"
            data-show-thumb="<?php echo $show_thumb ? '1' : '0'; ?>"
            data-show-date="<?php echo $show_date ? '1' : '0'; ?>"
            data-show-location="<?php echo $show_location ? '1' : '0'; ?>"
            data-current-event-id="<?php echo esc_attr( $current_event_id ); ?>"
        >

            <!-- EVENT FILTER -->
            <div class="zozo-latest-events-filter-tabs">

                <a
                    href="<?php
                    echo esc_url(
                        add_query_arg(
                            'zozo_event_filter',
                            'latest'
                        )
                    );
                    ?>"
                    class="zozo-latest-events-filter-tab <?php echo 'latest' === $current_filter ? 'active' : ''; ?>"
                    data-filter="latest"
                >
                    <?php
                    esc_html_e(
                        'Latest',
                        'zeventra'
                    );
                    ?>
                </a>


                <a
                    href="<?php
                    echo esc_url(
                        add_query_arg(
                            'zozo_event_filter',
                            'past'
                        )
                    );
                    ?>"
                    class="zozo-latest-events-filter-tab <?php echo 'past' === $current_filter ? 'active' : ''; ?>"
                    data-filter="past"
                >
                    <?php
                    esc_html_e(
                        'Past',
                        'zeventra'
                    );
                    ?>
                </a>


                <a
                    href="<?php
                    echo esc_url(
                        add_query_arg(
                            'zozo_event_filter',
                            'upcoming'
                        )
                    );
                    ?>"
                    class="zozo-latest-events-filter-tab <?php echo 'upcoming' === $current_filter ? 'active' : ''; ?>"
                    data-filter="upcoming"
                >
                    <?php
                    esc_html_e(
                        'Upcoming',
                        'zeventra'
                    );
                    ?>
                </a>

            </div>


            <!-- EVENT LIST -->
            <div class="zozo-latest-events-list" data-latest-events-results>

                <?php if ( $events_query->have_posts() ) : ?>

                    <?php
                    while ( $events_query->have_posts() ) :
                        $events_query->the_post();

                        $event_id = get_the_ID();

                        /*
                         * Active / next occurrence date for listings.
                         */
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

                        /*
                         * Event location.
                         */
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
                                            <?php
                                            echo esc_html( 'At ' .
                                                $location_name
                                            );
                                            ?>
                                        </span>

                                    </div>

                                <?php endif; ?>

                            </div>

                        </div>

                    <?php endwhile; ?>

                    <?php wp_reset_postdata(); ?>

                <?php else : ?>

                    <div class="zozo-latest-events-empty">

                        <?php
                        if ( 'past' === $current_filter ) {

                            esc_html_e(
                                'No past events found.',
                                'zeventra'
                            );

                        } elseif ( 'upcoming' === $current_filter ) {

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
                        ?>

                    </div>

                <?php endif; ?>

            </div>


            <!-- VIEW ALL EVENTS -->
            <div class="zozo-latest-events-footer">

                <?php
                $archive_url = get_post_type_archive_link(
                    'zozo_event'
                );

                if ( ! $archive_url ) {
                    $archive_url = home_url( '/' );
                }
                ?>

                <a
                    href="<?php echo esc_url( $archive_url ); ?>"
                    class="zozo-latest-events-view-all"
                > <?php esc_html_e( 'View All Events', 'zeventra' ); ?></a>

            </div>

        </div>

        <?php

        echo wp_kses_post( $args['after_widget'] );
    }


    /**
     * Widget Settings.
     */
    public function form( $instance ) {

        /*
         * Existing settings.
         */
        $count = isset( $instance['count'] )
            ? absint( $instance['count'] )
            : 3;

        $show_thumb = isset( $instance['show_thumb'] )
            ? (bool) $instance['show_thumb']
            : true;

        $show_date = isset( $instance['show_date'] )
            ? (bool) $instance['show_date']
            : true;

        /*
         * New setting.
         */
        $show_location = isset( $instance['show_location'] )
            ? (bool) $instance['show_location']
            : true;

        ?>

        <p>

            <label>
                <?php
                esc_html_e(
                    'Number of events:',
                    'zeventra'
                );
                ?>
            </label>

            <input
                class="widefat"
                type="number"
                min="1"
                max="20"
                name="<?php
                echo esc_attr(
                    $this->get_field_name( 'count' )
                );
                ?>"
                value="<?php echo esc_attr( $count ); ?>"
            >

        </p>


        <p>

            <input
                type="checkbox"
                class="checkbox"
                name="<?php
                echo esc_attr(
                    $this->get_field_name( 'show_thumb' )
                );
                ?>"
                <?php checked( $show_thumb ); ?>
            >

            <label>
                <?php
                esc_html_e(
                    'Show Thumbnail',
                    'zeventra'
                );
                ?>
            </label>

        </p>


        <p>

            <input
                type="checkbox"
                class="checkbox"
                name="<?php
                echo esc_attr(
                    $this->get_field_name( 'show_date' )
                );
                ?>"
                <?php checked( $show_date ); ?>
            >

            <label>
                <?php
                esc_html_e(
                    'Show Date',
                    'zeventra'
                );
                ?>
            </label>

        </p>


        <p>

            <input
                type="checkbox"
                class="checkbox"
                name="<?php
                echo esc_attr(
                    $this->get_field_name( 'show_location' )
                );
                ?>"
                <?php checked( $show_location ); ?>
            >

            <label>
                <?php
                esc_html_e(
                    'Show Location',
                    'zeventra'
                );
                ?>
            </label>

        </p>

        <?php
    }


    /**
     * Save Widget Settings.
     */
    public function update(
        $new_instance,
        $old_instance
    ) {

        return array(

            'count' => isset( $new_instance['count'] )
                ? min(
                    20,
                    max(
                        1,
                        absint(
                            $new_instance['count']
                        )
                    )
                )
                : 3,

            'show_thumb' => ! empty(
                $new_instance['show_thumb']
            ),

            'show_date' => ! empty(
                $new_instance['show_date']
            ),

            'show_location' => ! empty(
                $new_instance['show_location']
            ),
        );
    }
}

/**
 * Register the sidebar widget.
 */

add_action( 'widgets_init', function () {
	register_widget( 'Zeventra\WP_Sidebar\Widgets\Latest_Events' );
} );
