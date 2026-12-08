<?php
/** Stage 5: bounded HPOS-safe per-order tracking, fulfilment and email activity. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class BOBSORMA_History {
    const META = '_bobsorma_activity_history';
    const LIMIT = 100;

    public static function boot() {
        add_action( 'wp_ajax_bobsorma_resend_tracking_email', array( __CLASS__, 'resend_email' ) );
        add_action( 'woocommerce_email_sent', array( __CLASS__, 'completed_email_result' ), 20, 3 );
    }
    /** Keep only limited metadata, never addresses, email bodies, tokens, or tracking numbers. */
    public static function record( $order, $event, $message, $parcel_id = 0, $source = 'shop' ) {
        if ( ! $order instanceof WC_Order ) { return; }
        $events = $order->get_meta( self::META, true );
        if ( ! is_array( $events ) ) { $events = array(); }
        $events[] = array(
            'at' => gmdate( 'Y-m-d H:i:s' ),
            'event' => sanitize_key( $event ),
            'message' => sanitize_text_field( $message ),
            'parcel' => absint( $parcel_id ),
            'source' => sanitize_key( $source ),
            'actor' => get_current_user_id(),
        );
        $order->update_meta_data( self::META, array_slice( $events, -self::LIMIT ) );
        $order->save_meta_data();
    }
    public static function events( $order ) {
        if ( ! $order instanceof WC_Order ) { return array(); }
        $rows = $order->get_meta( self::META, true );
        return is_array( $rows ) ? array_reverse( $rows ) : array();
    }
    public static function shipment_changes( $order, $before, $after, $source = 'shop' ) {
        $old = array(); $new = array();
        foreach ( (array) $before as $r ) { $old[ (int) $r['id'] ] = $r; }
        foreach ( (array) $after as $r ) { $new[ (int) $r['id'] ] = $r; }
        foreach ( $new as $id => $row ) {
            if ( ! isset( $old[ $id ] ) ) {
                self::record( $order, 'tracking_added', sprintf( 'Parcel #%d: tracking added.', $id ), $id, $source );
                continue;
            }
            if ( (string) $row['status'] !== (string) $old[ $id ]['status'] || (string) ( $row['status_source'] ?? '' ) !== (string) ( $old[ $id ]['status_source'] ?? '' ) ) {
                self::record( $order, 'status_changed', sprintf( 'Parcel #%d: status updated to %s (%s).', $id, $row['status'], $row['status_source'] ?? 'shop' ), $id, $source );
            }
            $fields = array( 'courier', 'tracking_hash', 'booking_provider', 'booking_reference', 'custom_url', 'custom_courier' );
            foreach ( $fields as $field ) {
                if ( (string) ( $row[ $field ] ?? '' ) !== (string) ( $old[ $id ][ $field ] ?? '' ) ) {
                    self::record( $order, 'tracking_edited', sprintf( 'Parcel #%d: tracking details changed.', $id ), $id, $source );
                    break;
                }
            }
        }
        foreach ( $old as $id => $row ) {
            if ( ! isset( $new[ $id ] ) ) { self::record( $order, 'tracking_removed', sprintf( 'Parcel #%d removed.', $id ), $id, $source ); }
        }
    }
    public static function courier_status( $order_id, $parcel_id, $old, $new, $source ) {
        if ( (string) $old === (string) $new ) { return; }
        $order = wc_get_order( absint( $order_id ) );
        if ( $order ) {
            self::record( $order, 'courier_status', sprintf( 'Parcel #%d: courier status changed from %s to %s.', absint( $parcel_id ), sanitize_key( $old ), sanitize_key( $new ) ), $parcel_id, $source );
        }
    }

    /** Capture only completed-order emails that actually contain our Pro tracking block. */
    public static function completed_email_result( $accepted, $id, $email ) {
        if ( 'customer_completed_order' !== $id || ! class_exists( 'BOBSORMA_Pro' ) || ! is_object( $email ) ) { return; }
        if ( ! is_callable( array( 'BOBSORMA_Pro', 'options' ) ) || 'yes' !== BOBSORMA_Pro::options()['completed_enabled'] ) { return; }
        $order = isset( $email->object ) && $email->object instanceof WC_Order ? $email->object : null;
        if ( $order && BOST_Plugin::get_shipments( $order->get_id() ) ) {
            self::email_result( $order, 'WooCommerce completed-order tracking section', (bool) $accepted );
        }
    }
    public static function email_result( $order, $type, $accepted ) {
        self::record( $order, $accepted ? 'email_accepted' : 'email_failed', sprintf( '%s email: %s.', sanitize_text_field( $type ), $accepted ? 'accepted by the website mailer' : 'mailer reported an error' ) );
    }
    public static function admin_panel( $order ) {
        if ( ! $order instanceof WC_Order ) { return; }
        $rows = array_slice( self::events( $order ), 0, 20 );
        echo '<div class="bobsorma-history-panel" style="margin:18px 0;padding:16px;border:1px solid #c3c4c7;border-radius:6px;background:white">';
        echo '<h3 style="margin:0 0 8px">' . esc_html__( 'Tracking & email history', 'bobs-order-manager-for-woocommerce' ) . '</h3>';
        echo '<p class="description">' . esc_html__( 'Recent tracking, dispatch and notification activity. “Email accepted” means the website mailer accepted the message; it does not confirm delivery to the inbox. Latest 20 shown; last 100 retained per order.', 'bobs-order-manager-for-woocommerce' ) . '</p>';
        echo '<p><button type="button" class="button" id="bobsorma-history-refresh">' . esc_html__( 'Refresh history', 'bobs-order-manager-for-woocommerce' ) . '</button> <span class="description">' . esc_html__( 'Refresh after saving to show the newest events.', 'bobs-order-manager-for-woocommerce' ) . '</span></p>';
        echo '<p><button type="button" class="button" id="bobsorma-resend-email">' . esc_html__( 'Resend tracking email', 'bobs-order-manager-for-woocommerce' ) . '</button> <span id="bobsorma-resend-feedback" role="status" aria-live="polite"></span></p>';
        if ( ! $rows ) { echo '<p>' . esc_html__( 'No recorded activity yet. New changes will appear here after refreshing the order.', 'bobs-order-manager-for-woocommerce' ) . '</p>'; }
        else {
            echo '<table class="widefat striped"><thead><tr><th>Date</th><th>Activity</th><th>Source</th></tr></thead><tbody>';
            foreach ( $rows as $row ) {
                $date = ! empty( $row['at'] ) ? get_date_from_gmt( $row['at'], 'j M Y H:i' ) : '—';
                $actor = absint( $row['actor'] ?? 0 );
                $user = $actor ? get_userdata( $actor ) : null;
                $who = $user ? $user->display_name : ( $actor ? 'Former user' : 'System' );
                echo '<tr><td>' . esc_html( $date ) . '</td><td>' . esc_html( $row['message'] ?? '' ) . '</td><td>' . esc_html( $who ) . ' (' . esc_html( $row['source'] ?? 'shop' ) . ')</td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '</div>';
    }
    public static function resend_email() {
        if ( ! ( current_user_can( 'edit_shop_orders' ) || current_user_can( 'manage_woocommerce' ) ) ) {
            wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
        }
        $id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! $id || ! wp_verify_nonce( $nonce, 'bost_save_' . $id ) ) { wp_send_json_error( array( 'message' => 'Session expired. Refresh the order.' ), 403 ); }
        $order = wc_get_order( $id );
        if ( ! $order || 'shop_order' !== $order->get_type() ) { wp_send_json_error( array( 'message' => 'Order not found.' ), 404 ); }
        if ( BOBSORMA_Fulfilment::is_collection( $order ) ) { wp_send_json_error( array( 'message' => 'This is a collection order; use its collection notice instead.' ), 400 ); }
        $rows = BOST_Plugin::get_shipments( $id );
        if ( ! $rows ) { wp_send_json_error( array( 'message' => 'Add tracking details before sending an email.' ), 400 ); }
        $email = sanitize_email( $order->get_billing_email() );
        if ( ! is_email( $email ) ) { wp_send_json_error( array( 'message' => 'Order does not have a valid billing email.' ), 400 ); }
        $key = 'bobsorma_resend_' . $id;
        if ( get_transient( $key ) ) { wp_send_json_error( array( 'message' => 'Please allow at least 60 seconds between resends.' ), 429 ); }
        if ( ! function_exists( 'WC' ) || ! WC()->mailer() ) { wp_send_json_error( array( 'message' => 'WooCommerce mailer unavailable.' ), 500 ); }
        $prepared = BOST_Plugin::prepare_tracking_email( $order, $rows );
        if ( empty( $prepared['html'] ) ) { wp_send_json_error( array( 'message' => 'Email could not be prepared.' ), 500 ); }
        // Lock before sending to discourage double-clicks and concurrent requests.
        set_transient( $key, 1, MINUTE_IN_SECONDS );
        $sent = (bool) WC()->mailer()->send( $email, $prepared['subject'], $prepared['html'] );
        self::email_result( $order, 'Tracking resend', $sent );
        if ( ! $sent ) { delete_transient( $key ); wp_send_json_error( array( 'message' => 'Mailer reported an error. No successful resend recorded.' ), 500 ); }
        wp_send_json_success( array( 'message' => 'Tracking email accepted by the website mailer. Inbox delivery is not guaranteed.' ) );
    }
}
