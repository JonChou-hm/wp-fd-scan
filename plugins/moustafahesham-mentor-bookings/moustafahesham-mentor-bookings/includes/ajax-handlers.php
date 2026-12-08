<?php

if (!defined('ABSPATH')) exit;

/* ======================================================
   BOOKING CREATION
====================================================== */

add_action('wp_ajax_mhmb_mentor_booking', 'mhmb_mentor_booking_ajax');
add_action('wp_ajax_nopriv_mhmb_mentor_booking', 'mhmb_mentor_booking_ajax');
function mhmb_mentor_booking_ajax() {

    $options = get_option('mhmb_settings');

    // Require login if enabled
    if (!empty($options['mhmb_loggedin']) && !is_user_logged_in()) {
        wp_send_json_error(array('message' => __( 'You must be logged in to book a session.', 'moustafahesham-mentor-bookings' )));
    }

    check_ajax_referer('mhmb_booking_nonce', 'security');

    $mentor_id = isset($_POST['mentor_id']) ? intval($_POST['mentor_id']) : 0;
    if (get_post_type($mentor_id) !== 'mhmb_mentor') {
        wp_send_json_error(array('message' => __( 'Invalid mentor.', 'moustafahesham-mentor-bookings' )));
    }

    // Prevent mentors from booking themselves
    if (is_user_logged_in()) {
        $current_user_id = get_current_user_id();
        $mentor_author_id = get_post_field('post_author', $mentor_id);
        if ($current_user_id == $mentor_author_id) {
            wp_send_json_error(array('message' => __( 'You cannot book a session with yourself.', 'moustafahesham-mentor-bookings' )));
        }
    }

    $mentor       = MHMB_Mentor::get_mentor($mentor_id);
    $mentor_email = $mentor ? $mentor->get_email() : '';

    $mentor_name = isset($_POST['mentor_name']) ? sanitize_text_field(wp_unslash($_POST['mentor_name'])) : '';
    $name        = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
    $email       = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
    $phone       = isset($_POST['phone']) ? sanitize_text_field(wp_unslash($_POST['phone'])) : '';
    $question    = isset($_POST['message']) ? sanitize_text_field(wp_unslash($_POST['message'])) : '';

    $start_time  = isset($_POST['start_time']) ? sanitize_text_field(wp_unslash($_POST['start_time'])) : '';
    $end_time    = isset($_POST['end_time']) ? sanitize_text_field(wp_unslash($_POST['end_time'])) : '';

    // Reject any slot that wasn't actually offered — prevents double-booking and booking
    // outside the mentor's configured availability window.
    if (!$start_time || !$end_time || !mhmb_is_slot_available($mentor_id, $start_time, $end_time)) {
        wp_send_json_error(array('message' => __( 'That time slot is no longer available. Please pick another.', 'moustafahesham-mentor-bookings' )));
    }

    $start_email = wp_date('l, F j, Y \a\t g:i A', strtotime($start_time));
    $end_email   = wp_date('l, F j, Y \a\t g:i A', strtotime($end_time));

    // Create booking
    $post_id = wp_insert_post([
        'post_type'   => 'mhmb_booking',
        'post_title'  => "$name - $mentor_name - $start_email",
        'post_status' => 'publish',
    ]);

    if ($post_id) {
        update_post_meta($post_id, '_mhmb_mentor', $mentor_id);
        update_post_meta($post_id, '_mhmb_name', $name);
        update_post_meta($post_id, '_mhmb_email', $email);
        update_post_meta($post_id, '_mhmb_phone_number', $phone);
        update_post_meta($post_id, '_mhmb_start_time', $start_time);
        update_post_meta($post_id, '_mhmb_end_time', $end_time);
        update_post_meta($post_id, '_mhmb_status', 'pending');
    }

    $timezone   = $options['mhmb_timezone'] ?? 'UTC';
    $adminEmail = $options['mhmb_admin_email'] ?? '';

    $placeholders = [
        '{client_name}'    => $name,
        '{mentor_name}'    => $mentor_name,
        '{start_time}'     => $start_email,
        '{end_time}'       => $end_email,
        '{timezone}'       => $timezone,
        '{client_phone}'   => $phone,
        '{client_email}'   => $email,
        '{client_message}' => $question,
    ];

    $headers = ['Content-Type: text/plain; charset=UTF-8'];

    // Messages
    $clientMessage = wp_strip_all_tags(str_replace(array_keys($placeholders), array_values($placeholders),
        $options['mhmb_client_initial_message'] ?? __( 'Booking received.', 'moustafahesham-mentor-bookings' )
    ));

    $adminMessage = wp_strip_all_tags(str_replace(array_keys($placeholders), array_values($placeholders),
        $options['mhmb_admin_initial_message'] ?? __( 'New booking received.', 'moustafahesham-mentor-bookings' )
    ));

    $mentorMessage = wp_strip_all_tags(str_replace(array_keys($placeholders), array_values($placeholders),
        $options['mhmb_mentor_initial_message'] ?? __( 'New booking assigned.', 'moustafahesham-mentor-bookings' )
    ));

    // SEND EMAILS (BOOKING)
    if (!empty($options['mhmb_client_initial_message_enabled'])) {
        wp_mail($email, __( 'Booking Received', 'moustafahesham-mentor-bookings' ), $clientMessage, $headers);
    }

    if (!empty($options['mhmb_admin_initial_message_enabled'])) {
        /* translators: %s: mentor name */
        wp_mail($adminEmail, sprintf( __( 'New Booking: %s', 'moustafahesham-mentor-bookings' ), $mentor_name ), $adminMessage, $headers);
    }

    if (!empty($options['mhmb_mentor_initial_message_enabled'])) {
        wp_mail($mentor_email, __( 'New Booking Request', 'moustafahesham-mentor-bookings' ), $mentorMessage, $headers);
    }

    wp_send_json_success();
}


/* ======================================================
   CONFIRM BOOKING
====================================================== */

add_action('wp_ajax_mhmb_confirm_booking', 'mhmb_confirm_booking_ajax');
function mhmb_confirm_booking_ajax() {

    $booking_id = isset($_POST['booking_id']) ? intval($_POST['booking_id']) : 0;

    if (!mhmb_current_user_can_manage_booking($booking_id)) {
        wp_send_json_error(array('message' => __( 'You do not have permission to manage this booking.', 'moustafahesham-mentor-bookings' )), 403);
    }

    check_ajax_referer('mhmb_confirm_nonce', 'security');

    $booking = MHMB_Booking::get_booking($booking_id);
    if (!$booking) wp_send_json_error();

    $booking->set_status('payment');

    $options    = get_option('mhmb_settings');
    $adminEmail = $options['mhmb_admin_email'] ?? '';
    $mentor_id  = $booking->get_mentor_id();

    $mentor     = MHMB_Mentor::get_mentor($mentor_id);
    $mentorMail = $mentor ? $mentor->get_email() : '';

    $name       = $booking->get_name();
    $email      = $booking->get_email();
    $phone      = $booking->get_phone_number();
    $mentorName = get_the_title($mentor_id);
    $start_time = $booking->get_start_time();
    $end_time   = $booking->get_end_time();
    $start_email = wp_date('l, F j, Y \a\t g:i A', strtotime($start_time));
    $end_email   = wp_date('l, F j, Y \a\t g:i A', strtotime($end_time));
    $timezone   = $options['mhmb_timezone'] ?? 'UTC';

    $placeholders = [
        '{client_name}'    => $name,
        '{mentor_name}'    => $mentorName,
        '{start_time}'     => $start_email,
        '{end_time}'       => $end_email,
        '{timezone}'       => $timezone,
        '{client_phone}'   => $phone,
        '{client_email}'   => $email,
        '{client_message}' => '',
    ];

    $headers = ['Content-Type: text/plain; charset=UTF-8'];

    $clientMessage = wp_strip_all_tags(str_replace(array_keys($placeholders), array_values($placeholders),
        $options['mhmb_client_confirmation_message'] ?? __( 'Booking confirmed.', 'moustafahesham-mentor-bookings' )
    ));

    $adminMessage = wp_strip_all_tags(str_replace(array_keys($placeholders), array_values($placeholders),
        $options['mhmb_admin_confirmation_message'] ?? __( 'Booking confirmed.', 'moustafahesham-mentor-bookings' )
    ));

    $mentorMessage = wp_strip_all_tags(str_replace(array_keys($placeholders), array_values($placeholders),
        $options['mhmb_mentor_confirmation_message'] ?? __( 'Booking confirmed.', 'moustafahesham-mentor-bookings' )
    ));

    if (!empty($options['mhmb_client_confirmation_message_enabled'])) {
        wp_mail($email, __( 'Booking Confirmed', 'moustafahesham-mentor-bookings' ), $clientMessage, $headers);
    }

    if (!empty($options['mhmb_admin_confirmation_message_enabled'])) {
        /* translators: %s: mentor name */
        wp_mail($adminEmail, sprintf( __( 'Booking Confirmed: %s', 'moustafahesham-mentor-bookings' ), $mentorName ), $adminMessage, $headers);
    }

    if (!empty($options['mhmb_mentor_confirmation_message_enabled'])) {
        wp_mail($mentorMail, __( 'Booking Confirmed', 'moustafahesham-mentor-bookings' ), $mentorMessage, $headers);
    }

    wp_send_json_success();
}


/* ======================================================
   CANCEL BOOKING
====================================================== */

add_action('wp_ajax_mhmb_cancel_booking', 'mhmb_cancel_booking_ajax');
function mhmb_cancel_booking_ajax() {

    $booking_id = isset($_POST['booking_id']) ? intval($_POST['booking_id']) : 0;

    if (!mhmb_current_user_can_manage_booking($booking_id)) {
        wp_send_json_error(array('message' => __( 'You do not have permission to manage this booking.', 'moustafahesham-mentor-bookings' )), 403);
    }

    check_ajax_referer('mhmb_cancel_nonce', 'security');

    $booking = MHMB_Booking::get_booking($booking_id);
    if (!$booking) wp_send_json_error();

    $booking->set_status('cancelled');

    $options    = get_option('mhmb_settings');
    $adminEmail = $options['mhmb_admin_email'] ?? '';

    $mentor_id  = $booking->get_mentor_id();
    $mentor     = MHMB_Mentor::get_mentor($mentor_id);
    $mentorMail = $mentor ? $mentor->get_email() : '';
    $mentorName = get_the_title($mentor_id);

    $name       = $booking->get_name();
    $email      = $booking->get_email();
    $phone      = $booking->get_phone_number();
    $start_time = $booking->get_start_time();
    $end_time   = $booking->get_end_time();
    $start_email = wp_date('l, F j, Y \a\t g:i A', strtotime($start_time));
    $end_email   = wp_date('l, F j, Y \a\t g:i A', strtotime($end_time));
    $timezone   = $options['mhmb_timezone'] ?? 'UTC';

    $placeholders = [
        '{client_name}'    => $name,
        '{mentor_name}'    => $mentorName,
        '{start_time}'     => $start_email,
        '{end_time}'       => $end_email,
        '{timezone}'       => $timezone,
        '{client_phone}'   => $phone,
        '{client_email}'   => $email,
        '{client_message}' => '',
    ];

    $headers = ['Content-Type: text/plain; charset=UTF-8'];

    $clientMessage = wp_strip_all_tags(str_replace(array_keys($placeholders), array_values($placeholders),
        $options['mhmb_client_cancellation_message'] ?? __( 'Booking cancelled.', 'moustafahesham-mentor-bookings' )
    ));

    $adminMessage = wp_strip_all_tags(str_replace(array_keys($placeholders), array_values($placeholders),
        $options['mhmb_admin_cancellation_message'] ?? __( 'Booking cancelled.', 'moustafahesham-mentor-bookings' )
    ));

    $mentorMessage = wp_strip_all_tags(str_replace(array_keys($placeholders), array_values($placeholders),
        $options['mhmb_mentor_cancellation_message'] ?? __( 'Booking cancelled.', 'moustafahesham-mentor-bookings' )
    ));

    if (!empty($options['mhmb_client_cancellation_message_enabled'])) {
        wp_mail($email, __( 'Booking Cancelled', 'moustafahesham-mentor-bookings' ), $clientMessage, $headers);
    }

    if (!empty($options['mhmb_admin_cancellation_message_enabled'])) {
        wp_mail($adminEmail, __( 'Booking Cancelled', 'moustafahesham-mentor-bookings' ), $adminMessage, $headers);
    }

    if (!empty($options['mhmb_mentor_cancellation_message_enabled'])) {
        wp_mail($mentorMail, __( 'Booking Cancelled', 'moustafahesham-mentor-bookings' ), $mentorMessage, $headers);
    }

    wp_send_json_success();
}

/* ======================================================
   COMPLETE BOOKING
====================================================== */
add_action('wp_ajax_mhmb_complete_booking', 'mhmb_complete_booking_ajax');
function mhmb_complete_booking_ajax() {

    $booking_id = isset($_POST['booking_id']) ? intval($_POST['booking_id']) : 0;

    if (!mhmb_current_user_can_manage_booking($booking_id)) {
        wp_send_json_error(array('message' => __( 'You do not have permission to manage this booking.', 'moustafahesham-mentor-bookings' )), 403);
    }

	// Check nonce for security
    check_ajax_referer('mhmb_complete_nonce', 'security');

    // Check if booking exists
    if ($booking_id <= 0 || get_post_type($booking_id) !== 'mhmb_booking') {
        wp_send_json_error(array('message' => __( 'Invalid booking ID', 'moustafahesham-mentor-bookings' )));
    }

    // Update booking status to completed
    $booking = MHMB_Booking::get_booking($booking_id);
    if (!$booking) {
        wp_send_json_error(array('message' => __( 'Booking not found', 'moustafahesham-mentor-bookings' )));
    }
    $booking->set_status('completed');

	$name = $booking->get_name();
	$email = $booking->get_email();
	$phone = $booking->get_phone_number();
	$mentor_id = $booking->get_mentor_id();
	$mentor_name = get_the_title($mentor_id);
	$start_time = $booking->get_start_time();
	$end_time = $booking->get_end_time();
	$start_time_email = wp_date('l, F j, Y \a\t g:i A', strtotime($start_time));
	$end_time_email = wp_date('l, F j, Y \a\t g:i A', strtotime($end_time));

	$options = get_option('mhmb_settings');
	$timezone = isset($options['mhmb_timezone']) ? $options['mhmb_timezone'] : 'Africa/Cairo';
	$adminEmail = $options['mhmb_admin_email'] ?? '';

	$mentor = MHMB_Mentor::get_mentor($mentor_id);
	$mentorMail = $mentor ? $mentor->get_email() : '';

	$placeholders = [
		'{client_name}' => sanitize_text_field($name),
		'{mentor_name}' => sanitize_text_field($mentor_name),
		'{start_time}' => sanitize_text_field($start_time_email),
		'{end_time}' => sanitize_text_field($end_time_email),
		'{timezone}' => sanitize_text_field($timezone),
		'{client_phone}' => sanitize_text_field($phone),
		'{client_email}' => sanitize_email($email),
		'{client_message}' => '',
	];

	$headers = ['Content-Type: text/plain; charset=UTF-8'];

	$clientMessage = wp_strip_all_tags(str_replace(array_keys($placeholders), array_values($placeholders),
		$options['mhmb_client_completed_message'] ?? __( 'Session completed.', 'moustafahesham-mentor-bookings' )
	));

	$adminMessage = wp_strip_all_tags(str_replace(array_keys($placeholders), array_values($placeholders),
		$options['mhmb_admin_completed_message'] ?? __( 'Session completed.', 'moustafahesham-mentor-bookings' )
	));

	$mentorMessage = wp_strip_all_tags(str_replace(array_keys($placeholders), array_values($placeholders),
		$options['mhmb_mentor_completed_message'] ?? __( 'Session completed.', 'moustafahesham-mentor-bookings' )
	));

	// Send emails
	if (!empty($options['mhmb_client_completed_message_enabled'])) {
		wp_mail($email, __( 'Session Completed', 'moustafahesham-mentor-bookings' ), $clientMessage, $headers);
	}

	if (!empty($options['mhmb_admin_completed_message_enabled'])) {
		/* translators: %s: mentor name */
		wp_mail($adminEmail, sprintf( __( 'Booking Set as Completed: %s', 'moustafahesham-mentor-bookings' ), $mentor_name ), $adminMessage, $headers);
	}

	if (!empty($options['mhmb_mentor_completed_message_enabled'])) {
		wp_mail($mentorMail, __( 'Session Completed', 'moustafahesham-mentor-bookings' ), $mentorMessage, $headers);
	}

    // Send success response
    wp_send_json_success();
}
