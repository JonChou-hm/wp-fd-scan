<?php

if (!defined('ABSPATH')) exit;

add_shortcode( 'mhmb_mentor_bookings', function( $atts ) {
    $atts = shortcode_atts( array(
        'mentor_id' => get_the_ID(),
    ), $atts );

    $mentor_id = intval( $atts['mentor_id'] );
    $mentor_post = get_post( $mentor_id );

    if ( ! $mentor_post || $mentor_post->post_type !== 'mhmb_mentor' ) {
        return '<div class="notice notice-error"><p><strong>' . esc_html__( 'Mentor does not exist,', 'moustafahesham-mentor-bookings' ) . '</strong> ' . esc_html__( 'check the provided ID.', 'moustafahesham-mentor-bookings' ) . '</p></div>';
    }

    // This table contains client PII (name, email, phone) — only the mentor who owns
    // this profile or an administrator may view it at all, not just manage it.
    $can_manage_bookings = mhmb_current_user_can_manage_mentor( $mentor_post->ID );

    if ( ! $can_manage_bookings ) {
        return '<div class="notice notice-error"><p>' . esc_html__( 'You do not have permission to view these bookings.', 'moustafahesham-mentor-bookings' ) . '</p></div>';
    }

    // Set up arguments for the query
    $args = array(
        'post_type' => 'mhmb_booking',
        'posts_per_page' => 200,
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- bounded per-mentor lookup; there is no custom table for bookings.
        'meta_query' => array(
            array(
                'key' => '_mhmb_mentor',
                'value' => $mentor_id,
                'compare' => '='
            )
        )
    );

    // Execute the query
    $bookings_query = new WP_Query($args);

    ob_start();

    // Check if we have any bookings
    if ($bookings_query->have_posts()) {
        echo '<div class="mhmb-table-container">';
        echo '<table class="mhmb-bookings-table">';
        echo '<thead><tr>';
        echo '<th>' . esc_html__('Name', 'moustafahesham-mentor-bookings') . '</th>';
        echo '<th>' . esc_html__('Email', 'moustafahesham-mentor-bookings') . '</th>';
        echo '<th>' . esc_html__('Phone', 'moustafahesham-mentor-bookings') . '</th>';
        echo '<th>' . esc_html__('Date & Time', 'moustafahesham-mentor-bookings') . '</th>';
        echo '<th>' . esc_html__('Duration', 'moustafahesham-mentor-bookings') . '</th>';
        echo '<th>' . esc_html__('Status', 'moustafahesham-mentor-bookings') . '</th>';
        echo '<th>' . esc_html__('Actions', 'moustafahesham-mentor-bookings') . '</th>';
        echo '</tr></thead><tbody>';

        while ($bookings_query->have_posts()) {
            $bookings_query->the_post();
            $booking_id = get_the_ID();

            $booking = MHMB_Booking::get_booking($booking_id);
            if ( ! $booking ) {
                continue;
            }

            $name   = $booking->get_name();
            $email  = $booking->get_email();
            $phone  = $booking->get_phone_number();
            $start  = $booking->get_start_time();
            $end    = $booking->get_end_time();
            $status = $booking->get_status();

            /* ---------- Date / Time / Duration ---------- */
            $date_line     = '-';
            $time_line     = '';
            $duration      = '-';

            try {
                if ($start) {
                    $start_dt = new DateTime($start);
                    $date_line = $start_dt->format(get_option('date_format'));
                    $time_line = $start_dt->format(get_option('time_format'));
                }

                if ($start && $end) {
                    $end_dt = new DateTime($end);
                    $interval = $start_dt->diff($end_dt);

                    $hours   = $interval->h + ($interval->d * 24);
                    $minutes = $interval->i;

                    $duration = sprintf('%dh %02dm', $hours, $minutes);

                    $time_line .= ' – ' . $end_dt->format(get_option('time_format'));
                }
            } catch (Exception $e) {}

            /* ---------- Status Badge ---------- */
            $status_translations = array(
                'pending' => __('Pending', 'moustafahesham-mentor-bookings'),
                'confirmed' => __('Confirmed', 'moustafahesham-mentor-bookings'),
                'completed' => __('Completed', 'moustafahesham-mentor-bookings'),
                'cancelled' => __('Cancelled', 'moustafahesham-mentor-bookings'),
            );
            $status_label = isset($status_translations[$status]) ? $status_translations[$status] : ucfirst($status);
            $status_class = 'mhmb-status-badge mhmb-status-' . sanitize_html_class($status);

            echo '<tr>';

            echo '<td data-label="' . esc_attr__( 'Name', 'moustafahesham-mentor-bookings' ) . '">' . esc_html($name ?: '-') . '</td>';
            echo '<td data-label="' . esc_attr__( 'Email', 'moustafahesham-mentor-bookings' ) . '">' . esc_html($email ?: '-') . '</td>';
            echo '<td data-label="' . esc_attr__( 'Phone', 'moustafahesham-mentor-bookings' ) . '">' . esc_html($phone ?: '-') . '</td>';

            echo '<td data-label="' . esc_attr__( 'Date & Time', 'moustafahesham-mentor-bookings' ) . '">' . esc_html($date_line) . '<br><small>' . esc_html($time_line) . '</small></td>';

            echo '<td data-label="' . esc_attr__( 'Duration', 'moustafahesham-mentor-bookings' ) . '">
                    <span title="' . esc_attr__( 'Session length', 'moustafahesham-mentor-bookings' ) . '">' . esc_html($duration ?: '-') . '</span>
                </td>';

            echo '<td data-label="' . esc_attr__( 'Status', 'moustafahesham-mentor-bookings' ) . '">
                    <span class="' . esc_attr($status_class) . '">' . esc_html($status_label) . '</span>
                </td>';

            /* ---------- Actions ---------- */
            echo '<td data-label="' . esc_attr__( 'Actions', 'moustafahesham-mentor-bookings' ) . '" class="mhmb-actions-cell">';

            if ($status === 'pending') {
                echo '<button class="mhmb-confirm-booking" data-booking-id="' . esc_attr($booking_id) . '" title="' . esc_attr__( 'Confirm', 'moustafahesham-mentor-bookings' ) . '">
                        <i class="dashicons dashicons-yes-alt"></i>
                    </button>';
                echo '<button class="mhmb-cancel-booking" data-booking-id="' . esc_attr($booking_id) . '" title="' . esc_attr__( 'Cancel', 'moustafahesham-mentor-bookings' ) . '">
                        <i class="dashicons dashicons-dismiss"></i>
                    </button>';
            } elseif ($status === 'confirmed') {
                echo '<button class="mhmb-complete-booking" data-booking-id="' . esc_attr($booking_id) . '" title="' . esc_attr__( 'Mark Complete', 'moustafahesham-mentor-bookings' ) . '">
                        <i class="dashicons dashicons-yes"></i>
                    </button>';
            }

            echo '<span class="mhmb-spinner" data-booking-id="' . esc_attr($booking_id) . '" style="display:none;"></span>';
            echo '</td>';

            echo '</tr>';
        }

        echo '</tbody></table></div>';
    } else {
        echo '<p>' . esc_html__('No bookings found for this mentor.', 'moustafahesham-mentor-bookings') . '</p>';
    }

    // Reset post data
    wp_reset_postdata();

    wp_localize_script( 'mhmb-bookings', 'mhmbBookingsData', array(
        'ajaxurl'       => admin_url( 'admin-ajax.php' ),
        'confirmNonce'  => wp_create_nonce( 'mhmb_confirm_nonce' ),
        'cancelNonce'   => wp_create_nonce( 'mhmb_cancel_nonce' ),
        'completeNonce' => wp_create_nonce( 'mhmb_complete_nonce' ),
        'i18n'          => array(
            'confirmBookingPrompt' => __( 'Confirm this booking?', 'moustafahesham-mentor-bookings' ),
            'cancelBookingPrompt'  => __( 'Are you sure you want to cancel this booking?', 'moustafahesham-mentor-bookings' ),
            'completeBookingPrompt' => __( 'Mark as Completed?', 'moustafahesham-mentor-bookings' ),
            'confirmedSuccess'     => __( 'Booking confirmed successfully!', 'moustafahesham-mentor-bookings' ),
            'cancelledSuccess'     => __( 'Booking cancelled successfully!', 'moustafahesham-mentor-bookings' ),
            'completedSuccess'     => __( 'Booking marked as completed!', 'moustafahesham-mentor-bookings' ),
            'connectionError'      => __( 'Connection error. Please try again.', 'moustafahesham-mentor-bookings' ),
            'confirmLabel'         => __( 'Confirm', 'moustafahesham-mentor-bookings' ),
            'cancelLabel'          => __( 'Cancel', 'moustafahesham-mentor-bookings' ),
            'okLabel'              => __( 'OK', 'moustafahesham-mentor-bookings' ),
        ),
    ) );

    return ob_get_clean();
});
