<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

// Log Order Status Changes
add_action( 'woocommerce_order_status_changed', 'nexoy_ot_log_status_change', 10, 4 );
function nexoy_ot_log_status_change( $order_id, $old_status, $new_status, $order ) {
    if ( ! $order ) $order = wc_get_order( $order_id );
    if ( ! $order ) return;

    $history = $order->get_meta( '_nexoy_ot_activity_log', true );
    if ( ! is_array( $history ) ) $history = array();

    $history[] = array(
        'event_type' => 'status_change',
        'old_status' => $old_status,
        'new_status' => $new_status,
        'timestamp'  => current_time( 'timestamp' )
    );

    $order->update_meta_data( '_nexoy_ot_activity_log', $history );
    $order->save_meta_data();
}

// Add Custom Meta Box
add_action( 'add_meta_boxes', 'nexoy_ot_add_order_meta_box' );
function nexoy_ot_add_order_meta_box() {
    $screen = class_exists( '\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController' ) && wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class )->custom_orders_table_usage_is_enabled() ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
    add_meta_box( 'nexoy_ot_tracker_meta_box', __( 'Nexoy Order Tracker', 'nexoy-order-tracker-for-woocommerce' ), 'nexoy_ot_tracker_meta_box_callback', $screen, 'side', 'default' );
}

function nexoy_ot_tracker_meta_box_callback( $post_or_order_object ) {
    $order = ( $post_or_order_object instanceof WP_Post ) ? wc_get_order( $post_or_order_object->ID ) : $post_or_order_object;
    if ( ! $order ) return;

    $courier_name = $order->get_meta( '_nexoy_ot_courier_name', true );
    $tracking_url = $order->get_meta( '_nexoy_ot_tracking_url', true );
    $history      = $order->get_meta( '_nexoy_ot_activity_log', true );

    wp_nonce_field( 'nexoy_ot_save_meta_box', 'nexoy_ot_meta_box_nonce' );

    echo '<p><strong>' . esc_html__( 'Courier Name:', 'nexoy-order-tracker-for-woocommerce' ) . '</strong><br><input type="text" name="nexoy_ot_courier_name" value="' . esc_attr( $courier_name ) . '" style="width:100%;" placeholder="' . esc_attr__( 'e.g. FedEx, DHL', 'nexoy-order-tracker-for-woocommerce' ) . '" /></p>';
    echo '<p><strong>' . esc_html__( 'Tracking URL:', 'nexoy-order-tracker-for-woocommerce' ) . '</strong><br><input type="url" name="nexoy_ot_tracking_url" value="' . esc_attr( $tracking_url ) . '" style="width:100%;" placeholder="https://..." /></p>';

    echo '<hr><p><strong>' . esc_html__( 'Activity Log:', 'nexoy-order-tracker-for-woocommerce' ) . '</strong></p>';
    if ( is_array( $history ) && ! empty( $history ) ) {
        echo '<ul style="margin:0; padding-left:15px; font-size:12px;">';
        foreach ( $history as $log ) {
            if ( isset( $log['event_type'] ) && 'status_change' === $log['event_type'] ) {
                $time = date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $log['timestamp'] );
                $status_name = wc_get_order_status_name( $log['new_status'] );
                echo '<li>' . esc_html( $status_name ) . ' - <em>' . esc_html( $time ) . '</em></li>';
            }
        }
        echo '</ul>';
    } else {
        echo '<p style="color:#777;">' . esc_html__( 'No activity recorded yet.', 'nexoy-order-tracker-for-woocommerce' ) . '</p>';
    }
}

// Save Meta Box Data
add_action( 'woocommerce_process_shop_order_meta', 'nexoy_ot_save_meta_box_data' );

function nexoy_ot_save_meta_box_data( $order_id ) {
    // FIXED: Added wp_unslash() and sanitize_text_field() for the nonce to pass WPCS
    if ( ! isset( $_POST['nexoy_ot_meta_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nexoy_ot_meta_box_nonce'] ) ), 'nexoy_ot_save_meta_box' ) ) {
        return;
    }

    $order = wc_get_order( $order_id );
    if ( ! $order ) return;

    if ( isset( $_POST['nexoy_ot_courier_name'] ) ) {
        $order->update_meta_data( '_nexoy_ot_courier_name', sanitize_text_field( wp_unslash( $_POST['nexoy_ot_courier_name'] ) ) );
    }

    if ( isset( $_POST['nexoy_ot_tracking_url'] ) ) {
        $order->update_meta_data( '_nexoy_ot_tracking_url', esc_url_raw( wp_unslash( $_POST['nexoy_ot_tracking_url'] ) ) );
    }

    $order->save_meta_data();
}