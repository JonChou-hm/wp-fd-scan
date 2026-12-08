<?php
/**
 * Plugin Name: Moustafahesham Mentor Bookings
 * Description: Bring mentors and clients together — one booking at a time. With Moustafahesham Mentor Bookings, each mentor gets their own schedule, complete with available time slots shown on a sleek calendar. Clients simply pick a time, book a session, and it's all handled behind the scenes. Easy for mentors. Even easier for clients.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Moustafa Hesham
 * Author URI: https://github.com/Moustafa-H
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: moustafahesham-mentor-bookings
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) exit;

define( 'MHMB_VERSION', '1.0.0' );
define( 'MHMB_PLUGIN_FILE', __FILE__ );
define( 'MHMB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MHMB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once MHMB_PLUGIN_DIR . 'includes/helpers.php';
require_once MHMB_PLUGIN_DIR . 'includes/data/class-mhmb-mentor.php';
require_once MHMB_PLUGIN_DIR . 'includes/data/class-mhmb-booking.php';
require_once MHMB_PLUGIN_DIR . 'includes/data/meta-boxes-mentor.php';
require_once MHMB_PLUGIN_DIR . 'includes/data/meta-boxes-booking.php';
require_once MHMB_PLUGIN_DIR . 'includes/assets.php';
require_once MHMB_PLUGIN_DIR . 'includes/shortcodes/update-mentor-calendar.php';
require_once MHMB_PLUGIN_DIR . 'includes/shortcodes/display-mentor-calendar.php';
require_once MHMB_PLUGIN_DIR . 'includes/shortcodes/display-mentor-bookings.php';
require_once MHMB_PLUGIN_DIR . 'includes/shortcodes/mentor-insights.php';
require_once MHMB_PLUGIN_DIR . 'includes/ajax-handlers.php';
require_once MHMB_PLUGIN_DIR . 'includes/cpts.php';
require_once MHMB_PLUGIN_DIR . 'includes/menu.php';

// Add a custom column for booking status field
add_filter('manage_mhmb_booking_posts_columns', 'mhmb_add_booking_status_column');
function mhmb_add_booking_status_column($columns) {
    // Create a new array with custom column inserted after the title
    $new_columns = array();

    foreach($columns as $key => $value) {
        $new_columns[$key] = $value;

        // After the title column, add custom column
        if($key === 'title') {
            $new_columns['booking_status'] = __( 'Status', 'moustafahesham-mentor-bookings' );
        }
    }

    return $new_columns;
}

// Display the booking status in the custom column
add_action('manage_mhmb_booking_posts_custom_column', 'mhmb_display_booking_status_column', 10, 2);
function mhmb_display_booking_status_column($column_name, $post_id) {
    if($column_name === 'booking_status') {
        $booking = MHMB_Booking::get_booking($post_id);
        $status = $booking ? $booking->get_status() : '';

        $status_labels = array(
            'pending'   => array( '⏳', __( 'Pending', 'moustafahesham-mentor-bookings' ), '#d6a209' ),
            'payment'   => array( '💸', __( 'Payment', 'moustafahesham-mentor-bookings' ), '#0a64c4' ),
            'confirmed' => array( '✔️', __( 'Confirmed', 'moustafahesham-mentor-bookings' ), '#0a9174' ),
            'cancelled' => array( '❌', __( 'Cancelled', 'moustafahesham-mentor-bookings' ), '#cc1b2b' ),
            'completed' => array( '✅', __( 'Completed', 'moustafahesham-mentor-bookings' ), '#15b339' ),
        );

        if ( $status && isset( $status_labels[ $status ] ) ) {
            list( $icon, $label, $color ) = $status_labels[ $status ];
            echo '<span style="color: ' . esc_attr( $color ) . ';">' . esc_html( $icon . ' ' . $label ) . '</span>';
        } else {
            echo '-'; // Display a dash if no value exists
        }
    }
}

// Add a custom dropdown filter for booking status
add_action('restrict_manage_posts', 'mhmb_add_booking_status_filter');
function mhmb_add_booking_status_filter() {
    global $typenow;

    // Only add filter to booking post type
    if ($typenow != 'mhmb_booking') {
        return;
    }

    // Get the current filter value if set
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Used for display/filtering only
    $current_status = isset($_GET['booking_status']) ? sanitize_text_field(wp_unslash($_GET['booking_status'])) : '';

    // Create the dropdown options
    $statuses = array(
        ''          => __( 'All Statuses', 'moustafahesham-mentor-bookings' ),
        'pending'   => __( 'Pending', 'moustafahesham-mentor-bookings' ),
        'payment'   => __( 'Payment', 'moustafahesham-mentor-bookings' ),
        'confirmed' => __( 'Confirmed', 'moustafahesham-mentor-bookings' ),
        'cancelled' => __( 'Cancelled', 'moustafahesham-mentor-bookings' ),
        'completed' => __( 'Completed', 'moustafahesham-mentor-bookings' ),
    );

    // Output the dropdown
    echo '<select name="booking_status">';
    foreach ($statuses as $value => $label) {
        printf(
            '<option value="%s" %s>%s</option>',
            esc_attr($value),
            selected($current_status, $value, false),
            esc_html($label)
        );
    }
    echo '</select>';
}

// Modify query to filter by booking status
add_filter('parse_query', 'mhmb_filter_booking_by_status');
function mhmb_filter_booking_by_status($query) {
    global $pagenow;

    // Only run on the admin booking list page
    if (!is_admin() || $pagenow != 'edit.php' || !isset($query->query['post_type']) || $query->query['post_type'] != 'mhmb_booking') {
        return $query;
    }

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Used for filtering query only
    $requested_status = isset($_GET['booking_status']) ? sanitize_text_field(wp_unslash($_GET['booking_status'])) : '';

    if ($requested_status !== '') {
        // Add meta query to filter by booking status
        $query->query_vars['meta_query'][] = array(
            'key' => '_mhmb_status',
            'value' => $requested_status,
            'compare' => '='
        );
    }

    return $query;
}

// Helper function to convert 12-hour time to 24-hour format
function mhmb_convert_time_to_24h( $time ) {
	if ( empty( $time ) ) {
		return '';
	}

	// If already in 24-hour format, return as is
	if ( strpos( $time, ':' ) !== false && ! preg_match( '/am|pm/i', $time ) ) {
		return $time;
	}

	// Convert from 12-hour to 24-hour
	$datetime = DateTime::createFromFormat( 'g:i a', $time );
	if ( ! $datetime ) {
		$datetime = DateTime::createFromFormat( 'h:i a', $time );
	}

	if ( $datetime ) {
		return $datetime->format( 'H:i' );
	}

	return $time;
}

// Helper function to convert 24-hour time to 12-hour format
function mhmb_convert_time_to_12h( $time ) {
	if ( empty( $time ) ) {
		return '';
	}

	// If already in 12-hour format, return as is
	if ( preg_match( '/am|pm/i', $time ) ) {
		return $time;
	}

	// Convert from 24-hour to 12-hour
	$datetime = DateTime::createFromFormat( 'H:i', $time );
	if ( ! $datetime ) {
		$datetime = DateTime::createFromFormat( 'H:i:s', $time );
	}

	if ( $datetime ) {
		return $datetime->format( 'g:i a' );
	}

	return $time;
}

// Helper function to format currency based on settings
function mhmb_format_currency($amount) {
    $options = get_option('mhmb_settings');
    $symbol = $options['mhmb_currency_symbol'] ?? '';
    $placement = $options['mhmb_currency_placement'] ?? 'after_space';

    switch ($placement) {
        case 'before_space':
            return $symbol . ' ' . $amount;
        case 'after_space':
            return $amount . ' ' . $symbol;
        case 'before_no_space':
            return $symbol . $amount;
        case 'after_no_space':
            return $amount . $symbol;
        default:
            return $amount . ' ' . $symbol;
    }
}
