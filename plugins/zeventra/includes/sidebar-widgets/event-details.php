<?php
/**
 * Event Search Sidebar Widget
 */

namespace Zeventra\WP_Sidebar\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use WP_Widget;
use Zeventra_EB_Booking_Functions;

class Event_Details extends WP_Widget {

    public function __construct() {

        parent::__construct(
            'zozo_event_details_widget',
            esc_html__( 'Zeventra – Event Details', 'zeventra' ),
            [
                'description' => esc_html__( 'Shows event details in sidebar.', 'zeventra' ),
            ]
        );
    }

    public function widget( $args, $instance ) {

        if ( ! is_singular( 'zozo_event' ) ) {
            return;
        }

        $show_date      = ! empty( $instance['show_date'] );
        $show_time      = ! empty( $instance['show_time'] );
        $show_location  = ! empty( $instance['show_location'] );
        $show_organizer = ! empty( $instance['show_organizer'] );
        $show_cost      = ! empty( $instance['show_cost'] );
        $show_status    = ! empty( $instance['show_status'] );

        echo wp_kses_post( $args['before_widget'] );

        echo wp_kses_post( $args['before_title'] );
        echo esc_html__( 'Event Details', 'zeventra' );
        echo wp_kses_post( $args['after_title'] );

        echo '<div class="zozo-sidebar-event-details">';

        $start_date = get_post_meta(
            get_the_ID(),
            '_zozo_start_date',
            true
        );

        $end_date = get_post_meta(
            get_the_ID(),
            '_zozo_end_date',
            true
        );

        if ( $show_date && ( $start_date || $end_date ) ) {

            echo '<div class="zozo-sidebar-event-details-item">

                <div class="zozo-sidebar-event-details-icon">
                    <i class="fa-solid fa-calendar-days"></i>
                </div>

                <div class="zozo-sidebar-event-details-content">

                    <span class="zozo-sidebar-event-details-label">
                        Date
                    </span>

                    <span class="zozo-sidebar-event-details-value">'
                        . esc_html( $start_date . ' - ' . $end_date ) .
                    '</span>

                </div>

            </div>';
        }

        $start_time = get_post_meta(
            get_the_ID(),
            '_zozo_start_time',
            true
        );

        $end_time = get_post_meta(
            get_the_ID(),
            '_zozo_end_time',
            true
        );

        if ( $show_time && ( $start_time || $end_time ) ) {

            echo '<div class="zozo-sidebar-event-details-item">

                <div class="zozo-sidebar-event-details-icon">
                    <i class="fa-solid fa-clock"></i>
                </div>

                <div class="zozo-sidebar-event-details-content">

                    <span class="zozo-sidebar-event-details-label">
                        Time
                    </span>

                    <span class="zozo-sidebar-event-details-value">'
                        . esc_html(
                            function_exists( 'zozo_eb_format_event_time_range' )
                                ? zozo_eb_format_event_time_range( $start_time, $end_time )
                                : trim( $start_time . ( $end_time ? ' - ' . $end_time : '' ) )
                        ) .
                    '</span>

                </div>

            </div>';
        }

        $locations = get_the_terms(
            get_the_ID(),
            'zozo_location'
        );

        if (
            $show_location &&
            ! empty( $locations ) &&
            ! is_wp_error( $locations )
        ) {

            echo '<div class="zozo-sidebar-event-details-item">

                <div class="zozo-sidebar-event-details-icon">
                    <i class="fa-solid fa-location-dot"></i>
                </div>

                <div class="zozo-sidebar-event-details-content">

                    <span class="zozo-sidebar-event-details-label">
                        Location
                    </span>

                    <span class="zozo-sidebar-event-details-value">'
                        . esc_html(
                            implode(
                                ', ',
                                wp_list_pluck(
                                    $locations,
                                    'name'
                                )
                            )
                        ) .
                    '</span>

                </div>

            </div>';
        }

        $organizers = get_the_terms(
            get_the_ID(),
            'zozo_organizer'
        );

        if (
            $show_organizer &&
            ! empty( $organizers ) &&
            ! is_wp_error( $organizers )
        ) {

            echo '<div class="zozo-sidebar-event-details-item">

                <div class="zozo-sidebar-event-details-icon">
                    <i class="fa-solid fa-user-tie"></i>
                </div>

                <div class="zozo-sidebar-event-details-content">

                    <span class="zozo-sidebar-event-details-label">
                        Organizer
                    </span>

                    <span class="zozo-sidebar-event-details-value">'
                        . esc_html(
                            implode(
                                ', ',
                                wp_list_pluck(
                                    $organizers,
                                    'name'
                                )
                            )
                        ) .
                    '</span>

                </div>

            </div>';
        }

        $cost = '';
        $event_id_for_cost = get_the_ID();

        if (
            class_exists( 'Zeventra_EB_Booking_Functions' ) &&
            Zeventra_EB_Booking_Functions::is_booking_enabled( $event_id_for_cost )
        ) {
            $ticket_price = Zeventra_EB_Booking_Functions::get_event_ticket_price( $event_id_for_cost );

            if ( $ticket_price <= 0 ) {
                $cost = __( 'Free', 'zeventra' );
            } elseif ( function_exists( 'zozo_eb_format_event_price' ) ) {
                $cost = zozo_eb_format_event_price( $ticket_price, $event_id_for_cost );
            } else {
                $cost = (string) $ticket_price;
            }
        }

        if ( $show_cost && $cost ) {

            echo '<div class="zozo-sidebar-event-details-item">

                <div class="zozo-sidebar-event-details-icon">
                    <i class="fa-solid fa-money-bill-wave"></i>
                </div>

                <div class="zozo-sidebar-event-details-content">

                    <span class="zozo-sidebar-event-details-label">
                        Cost
                    </span>

                    <span class="zozo-sidebar-event-details-value">'
                        . esc_html( $cost ) .
                    '</span>

                </div>

            </div>';
        }

        $status = get_post_meta(
            get_the_ID(),
            '_zozo_event_status',
            true
        );

        if ( $show_status && $status ) {

            echo '<div class="zozo-sidebar-event-details-item">

                <div class="zozo-sidebar-event-details-icon">
                    <i class="fa-solid fa-check-circle"></i>
                </div>

                <div class="zozo-sidebar-event-details-content">

                    <span class="zozo-sidebar-event-details-label">
                        Status
                    </span>

                    <span class="zozo-sidebar-event-details-value">'
                        . esc_html( $status ) .
                    '</span>

                </div>

            </div>';
        }

        echo '</div>';

        echo wp_kses_post( $args['after_widget'] );
    }

    public function form( $instance ) {

        $show_date      = isset( $instance['show_date'] ) ? (bool) $instance['show_date'] : true;
        $show_time      = isset( $instance['show_time'] ) ? (bool) $instance['show_time'] : true;
        $show_location  = isset( $instance['show_location'] ) ? (bool) $instance['show_location'] : true;
        $show_organizer = isset( $instance['show_organizer'] ) ? (bool) $instance['show_organizer'] : true;
        $show_cost      = isset( $instance['show_cost'] ) ? (bool) $instance['show_cost'] : true;
        $show_status    = isset( $instance['show_status'] ) ? (bool) $instance['show_status'] : true;
        ?>

        <p>
            <input
                type="checkbox"
                class="checkbox"
                id="<?php echo esc_attr( $this->get_field_id( 'show_date' ) ); ?>"
                name="<?php echo esc_attr( $this->get_field_name( 'show_date' ) ); ?>"
                <?php checked( $show_date ); ?>
            >
            <label for="<?php echo esc_attr( $this->get_field_id( 'show_date' ) ); ?>">
                <?php esc_html_e( 'Show Date', 'zeventra' ); ?>
            </label>
        </p>

        <p>
            <input
                type="checkbox"
                class="checkbox"
                id="<?php echo esc_attr( $this->get_field_id( 'show_time' ) ); ?>"
                name="<?php echo esc_attr( $this->get_field_name( 'show_time' ) ); ?>"
                <?php checked( $show_time ); ?>
            >
            <label for="<?php echo esc_attr( $this->get_field_id( 'show_time' ) ); ?>">
                <?php esc_html_e( 'Show Time', 'zeventra' ); ?>
            </label>
        </p>

        <p>
            <input
                type="checkbox"
                class="checkbox"
                id="<?php echo esc_attr( $this->get_field_id( 'show_location' ) ); ?>"
                name="<?php echo esc_attr( $this->get_field_name( 'show_location' ) ); ?>"
                <?php checked( $show_location ); ?>
            >
            <label for="<?php echo esc_attr( $this->get_field_id( 'show_location' ) ); ?>">
                <?php esc_html_e( 'Show Location', 'zeventra' ); ?>
            </label>
        </p>

        <p>
            <input
                type="checkbox"
                class="checkbox"
                id="<?php echo esc_attr( $this->get_field_id( 'show_organizer' ) ); ?>"
                name="<?php echo esc_attr( $this->get_field_name( 'show_organizer' ) ); ?>"
                <?php checked( $show_organizer ); ?>
            >
            <label for="<?php echo esc_attr( $this->get_field_id( 'show_organizer' ) ); ?>">
                <?php esc_html_e( 'Show Organizer', 'zeventra' ); ?>
            </label>
        </p>

        <p>
            <input
                type="checkbox"
                class="checkbox"
                id="<?php echo esc_attr( $this->get_field_id( 'show_cost' ) ); ?>"
                name="<?php echo esc_attr( $this->get_field_name( 'show_cost' ) ); ?>"
                <?php checked( $show_cost ); ?>
            >
            <label for="<?php echo esc_attr( $this->get_field_id( 'show_cost' ) ); ?>">
                <?php esc_html_e( 'Show Cost', 'zeventra' ); ?>
            </label>
        </p>

        <p>
            <input
                type="checkbox"
                class="checkbox"
                id="<?php echo esc_attr( $this->get_field_id( 'show_status' ) ); ?>"
                name="<?php echo esc_attr( $this->get_field_name( 'show_status' ) ); ?>"
                <?php checked( $show_status ); ?>
            >
            <label for="<?php echo esc_attr( $this->get_field_id( 'show_status' ) ); ?>">
                <?php esc_html_e( 'Show Status', 'zeventra' ); ?>
            </label>
        </p>

        <?php
    }

    public function update( $new_instance, $old_instance ) {

        return [
            'show_date'      => ! empty( $new_instance['show_date'] ),
            'show_time'      => ! empty( $new_instance['show_time'] ),
            'show_location'  => ! empty( $new_instance['show_location'] ),
            'show_organizer' => ! empty( $new_instance['show_organizer'] ),
            'show_cost'      => ! empty( $new_instance['show_cost'] ),
            'show_status'    => ! empty( $new_instance['show_status'] ),
        ];
    }
}

/**
 * Register the sidebar widget.
 */

add_action( 'widgets_init', function () {
	register_widget( 'Zeventra\WP_Sidebar\Widgets\Event_Details' );
} );