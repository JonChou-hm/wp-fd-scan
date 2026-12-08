<?php

if (!defined('ABSPATH')) exit;

add_shortcode( 'mhmb_mentor_calendar', function( $atts ) {
        $atts = shortcode_atts( array(
            'mentor_id' => get_the_ID(),
        ), $atts );

        $mentor_id = intval( $atts['mentor_id'] );
        $mentor_post = get_post( $mentor_id );

        if ( ! $mentor_post || $mentor_post->post_type !== 'mhmb_mentor' ) {
            return '<div class="notice notice-error"><p><strong>' . esc_html__( 'Mentor does not exist,', 'moustafahesham-mentor-bookings' ) . '</strong> ' . esc_html__( 'check the provided ID.', 'moustafahesham-mentor-bookings' ) . '</p></div>';
        }

        $mentor = MHMB_Mentor::get_mentor( $mentor_post->ID );
        if ( ! $mentor ) {
            return '<div class="notice notice-error"><p><strong>' . esc_html__( 'Mentor does not exist,', 'moustafahesham-mentor-bookings' ) . '</strong> ' . esc_html__( 'check the provided ID.', 'moustafahesham-mentor-bookings' ) . '</p></div>';
        }

        // Single source of truth for availability, shared with the AJAX booking handler
        // so a slot can never be booked unless it was actually offered here.
        $events = mhmb_get_available_slots( $mentor_post->ID );

        foreach ( $events as &$event ) {
            $event['extendedProps']['session_rate_label'] = esc_html( mhmb_format_currency( $event['extendedProps']['session_rate'] ) );
            unset( $event['start_utc'], $event['end_utc'] );
        }
        unset( $event );

        $options = get_option('mhmb_settings');
        $require_login = ! empty( $options['mhmb_loggedin'] );

        ob_start();
        ?>

        <!-- HTML -->
        <div id="mhmb-mentor-calendar"></div>
        <div id="mhmb-booking-form">
            <button id="mhmb-close-booking-form" type="button">&times;</button>
            <h3><?php echo esc_html__('Book Session with', 'moustafahesham-mentor-bookings'); ?> <span id="mhmb-mentor-name-display"></span></h3>
            <form id="mhmb-booking-form-element">
                <input type="hidden" id="mhmb-mentor-id-input" name="mentor_id">
                <input type="hidden" id="mhmb-mentor-name-input" name="mentor_name">
                <input type="hidden" id="mhmb-start-time-input" name="start_time">
                <input type="hidden" id="mhmb-end-time-input" name="end_time">
                <label>
                    <span class="mhmb-label-title"><span class="mhmb-required-star">*</span><?php echo esc_html__('Name', 'moustafahesham-mentor-bookings'); ?></span>
                    <input type="text" id="mhmb-name-input" name="name" value="<?php echo esc_attr(is_user_logged_in() ? trim(get_user_meta(get_current_user_id(), 'first_name', true) . ' ' . get_user_meta(get_current_user_id(), 'last_name', true)) ?: wp_get_current_user()->user_login : ''); ?>" required>
                </label>
                <label>
                    <span class="mhmb-label-title"><span class="mhmb-required-star">*</span><?php echo esc_html__('Email', 'moustafahesham-mentor-bookings'); ?></span>
                    <input type="email" id="mhmb-email-input" name="email" value="<?php echo esc_attr(is_user_logged_in() ? wp_get_current_user()->user_email : ''); ?>" required>
                </label>
                <label>
                    <span class="mhmb-label-title"><span class="mhmb-required-star">*</span><?php echo esc_html__('Phone', 'moustafahesham-mentor-bookings'); ?></span>
                    <input type="text" id="mhmb-phone-input" name="phone" required>
                </label>
                <label><?php echo esc_html__('Message:', 'moustafahesham-mentor-bookings'); ?> <textarea id="mhmb-message-input" name="message" placeholder="<?php echo esc_attr__('Ask the mentor a question or send them a message...', 'moustafahesham-mentor-bookings'); ?>"></textarea></label>
                <button id="mhmb-booking-submit-btn" type="submit">
                <span class="mhmb-spinner" style="display:none;"></span>
                <span class="mhmb-btn-text"><?php echo esc_html__('Confirm Booking', 'moustafahesham-mentor-bookings'); ?></span>
                </button>
            </form>
        </div>

        <?php
        wp_localize_script( 'mhmb-calendar', 'mhmbCalendarData', array(
            'ajaxurl'      => admin_url( 'admin-ajax.php' ),
            'bookingNonce' => wp_create_nonce( 'mhmb_booking_nonce' ),
            'events'       => $events,
            'requireLogin' => $require_login,
            'isLoggedIn'   => is_user_logged_in(),
            'i18n'         => array(
                'availableTimesOn' => __( 'Available Times on', 'moustafahesham-mentor-bookings' ),
                'book'             => __( 'Book', 'moustafahesham-mentor-bookings' ),
                'mustBeLoggedIn'   => __( 'You must be logged in to be able to book a session.', 'moustafahesham-mentor-bookings' ),
                'bookingSent'      => __( 'Booking request has been sent!', 'moustafahesham-mentor-bookings' ),
                'connectionError'  => __( 'Connection error. Please try again.', 'moustafahesham-mentor-bookings' ),
                'okLabel'          => __( 'OK', 'moustafahesham-mentor-bookings' ),
            ),
        ) );

        return ob_get_clean();
});
