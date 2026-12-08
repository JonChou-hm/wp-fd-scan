<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'wp_ajax_nexoy_ot_search_order', 'nexoy_ot_search_order_handler' );
add_action( 'wp_ajax_nopriv_nexoy_ot_search_order', 'nexoy_ot_search_order_handler' );

/**
 * Rate limit: max failed lookups per visitor IP within the window.
 */
define( 'NEXOY_OT_MAX_ATTEMPTS', 10 );
define( 'NEXOY_OT_ATTEMPT_WINDOW', 15 * MINUTE_IN_SECONDS );

function nexoy_ot_attempts_key() {
    $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
    return 'nexoy_ot_fail_' . md5( $ip );
}

function nexoy_ot_register_failed_attempt() {
    $key      = nexoy_ot_attempts_key();
    $attempts = (int) get_transient( $key );
    set_transient( $key, $attempts + 1, NEXOY_OT_ATTEMPT_WINDOW );
}

function nexoy_ot_search_order_handler() {
    check_ajax_referer( 'nexoy_ot_search_nonce', 'security' );

    if ( (int) get_transient( nexoy_ot_attempts_key() ) >= NEXOY_OT_MAX_ATTEMPTS ) {
        wp_send_json_error( array( 'message' => __( 'Too many attempts. Please try again in a few minutes.', 'nexoy-order-tracker-for-woocommerce' ) ) );
    }

    $order_id      = isset( $_POST['order_id'] ) ? absint( wp_unslash( $_POST['order_id'] ) ) : 0;
    $tracker_type  = isset( $_POST['tracker_type'] ) ? sanitize_text_field( wp_unslash( $_POST['tracker_type'] ) ) : 'email';
    $billing_email = isset( $_POST['billing_email'] ) ? sanitize_email( wp_unslash( $_POST['billing_email'] ) ) : '';
    $billing_phone = isset( $_POST['billing_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_phone'] ) ) : '';

    if ( ! $order_id ) wp_send_json_error( array( 'message' => __( 'Please provide a valid Order ID.', 'nexoy-order-tracker-for-woocommerce' ) ) );

    // Same message for "not found" and "no match", so order IDs cannot be probed
    $no_match = __( 'Order ID and credentials do not match.', 'nexoy-order-tracker-for-woocommerce' );

    $order = wc_get_order( $order_id );
    if ( ! $order || $order->get_id() !== $order_id ) {
        nexoy_ot_register_failed_attempt();
        wp_send_json_error( array( 'message' => $no_match ) );
    }

    $is_valid_user = false;
    if ( 'email' === $tracker_type ) {
        if ( ! empty( $billing_email ) && strtolower( $order->get_billing_email() ) === strtolower( $billing_email ) ) $is_valid_user = true;
    } else {
        $saved_phone    = preg_replace( '/[^0-9]/', '', $order->get_billing_phone() );
        $provided_phone = preg_replace( '/[^0-9]/', '', $billing_phone );
        if ( ! empty( $provided_phone ) && $saved_phone === $provided_phone ) $is_valid_user = true;
    }

    if ( ! $is_valid_user ) {
        nexoy_ot_register_failed_attempt();
        wp_send_json_error( array( 'message' => $no_match ) );
    }

    $history      = $order->get_meta( '_nexoy_ot_activity_log', true );
    $courier_name = $order->get_meta( '_nexoy_ot_courier_name', true );
    $tracking_url = $order->get_meta( '_nexoy_ot_tracking_url', true );

    // Send ready-to-display labels and dates (site timezone, site date format)
    $timeline = array();
    if ( is_array( $history ) ) {
        foreach ( $history as $log ) {
            if ( ! isset( $log['event_type'], $log['new_status'], $log['timestamp'] ) || 'status_change' !== $log['event_type'] ) {
                continue;
            }
            $timeline[] = array(
                'status' => wc_get_order_status_name( $log['new_status'] ),
                'date'   => date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $log['timestamp'] ),
            );
        }
    }

    $response_data = array(
        'order_status' => wc_get_order_status_name( $order->get_status() ),
        'history'      => array_reverse( $timeline ),
        'courier'      => array(
            'name' => $courier_name,
            'url'  => $tracking_url ? esc_url( $tracking_url, array( 'http', 'https' ) ) : '',
        ),
    );

    wp_send_json_success( $response_data );
}
