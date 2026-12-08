<?php
/**
 * Stage 4: order-specific dispatch allocations and collection readiness.
 * Metadata is stored on WC_Order via CRUD; no new shipment table or stock changes.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class BOBSORMA_Fulfilment {
    public static function boot() {
        add_action( 'wp_ajax_bobsorma_save_fulfilment', array( __CLASS__, 'ajax_save' ) );
        add_action( 'bobsorma_tracking_shipment_extra', array( __CLASS__, 'customer_parcel_details' ) );
        add_filter( 'bobsorma_tracking_email_parcel_details', array( __CLASS__, 'email_parcel_details' ), 10, 3 );
        add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'customer_collection_details' ), 11 );
    }
    public static function items( $order ) {
        $items = array();
        if ( ! $order instanceof WC_Order ) { return $items; }
        foreach ( $order->get_items( 'line_item' ) as $item_id => $item ) {
            $product = $item->get_product();
            if ( $product && $product->is_virtual() ) { continue; }
            $qty = max( 0, (int) $item->get_quantity() + (int) $order->get_qty_refunded_for_item( $item_id ) );
            if ( $qty ) { $items[ (int) $item_id ] = array( 'name' => $item->get_name(), 'quantity' => $qty ); }
        }
        return $items;
    }
    public static function allocations( $order ) {
        $raw = $order instanceof WC_Order ? $order->get_meta( '_bobsorma_parcel_allocations', true ) : array();
        return is_array( $raw ) ? $raw : array();
    }
    public static function dispatch_dates( $order ) {
        $raw = $order instanceof WC_Order ? $order->get_meta( '_bobsorma_parcel_dispatched', true ) : array();
        return is_array( $raw ) ? $raw : array();
    }
    public static function is_collection( $order ) {
        if ( ! $order instanceof WC_Order ) { return false; }
        $manual = $order->get_meta( '_bobsorma_fulfilment_mode', true );
        if ( 'delivery' === $manual ) { return false; }
        if ( 'collection' === $manual ) { return true; }
        foreach ( $order->get_items( 'shipping' ) as $shipping ) {
            $method = (string) $shipping->get_method_id();
            if ( false !== strpos( $method, 'local_pickup' ) || 'pickup_location' === $method ) { return true; }
        }
        return false;
    }
    /** Quantities fulfilled = assigned to parcels that have been marked dispatched, not merely labels created. */
    public static function progress( $order ) {
        $items = self::items( $order );
        $allocations = self::allocations( $order );
        $dispatch = self::dispatch_dates( $order );
        // Only saved tracking parcels can contribute fulfilled quantities. Older versions
        // could retain a deleted parcel's allocation in order metadata.
        $live_parcels = array_fill_keys( array_map( 'intval', array_column( BOST_Plugin::get_shipments( $order->get_id() ), 'id' ) ), true );
        $sent = array_fill_keys( array_keys( $items ), 0 );
        foreach ( $allocations as $parcel_id => $contents ) {
            if ( ! isset( $live_parcels[ (int) $parcel_id ] ) || empty( $dispatch[ $parcel_id ] ) || ! is_array( $contents ) ) { continue; }
            foreach ( $contents as $item_id => $qty ) {
                if ( isset( $sent[ (int) $item_id ] ) ) { $sent[ (int) $item_id ] += max( 0, (int) $qty ); }
            }
        }
        $total = array_sum( array_column( $items, 'quantity' ) );
        $fulfilled = array_sum( $sent );
        return array( 'total' => $total, 'sent' => min( $total, $fulfilled ), 'pending' => max( 0, $total - $fulfilled ), 'per_item' => $sent, 'items' => $items );
    }
    /** Only numeric order-line IDs and non-negative integer quantities; no arbitrary meta keys. */
    public static function validate_allocations( $submitted, $parcel_ids, $items ) {
        if ( ! is_array( $submitted ) ) { return new WP_Error( 'invalid_allocations', 'Invalid product allocations.' ); }
        $valid = array();
        $totals = array_fill_keys( array_keys( $items ), 0 );
        foreach ( $submitted as $parcel_id => $contents ) {
            $parcel_id = absint( $parcel_id );
            if ( ! $parcel_id || ! in_array( $parcel_id, $parcel_ids, true ) || ! is_array( $contents ) ) {
                return new WP_Error( 'invalid_parcel', 'An allocated parcel is missing from the order. Refresh and try again.' );
            }
            $valid[ $parcel_id ] = array();
            foreach ( $contents as $item_id => $raw_qty ) {
                $item_id = absint( $item_id );
                if ( ! isset( $items[ $item_id ] ) || ! is_scalar( $raw_qty ) || ! preg_match( '/^\d+$/', (string) $raw_qty ) ) {
                    return new WP_Error( 'invalid_quantity', 'Enter whole-number quantities for products in this order.' );
                }
                $qty = (int) $raw_qty;
                if ( $qty > $items[ $item_id ]['quantity'] ) { return new WP_Error( 'too_many_items', 'A parcel quantity exceeds the ordered quantity.' ); }
                if ( $qty ) { $valid[ $parcel_id ][ $item_id ] = $qty; }
                $totals[ $item_id ] += $qty;
            }
        }
        foreach ( $totals as $item_id => $qty ) {
            if ( $qty > $items[ $item_id ]['quantity'] ) {
                return new WP_Error( 'over_allocated', 'The same products have been allocated to more parcels than the customer ordered.' );
            }
        }
        return $valid;
    }
    private static function send_tracking_notice( $order ) {
        $shipments = BOST_Plugin::get_shipments( $order->get_id() );
        if ( ! $shipments || ! function_exists( 'WC' ) || ! WC()->mailer() ) { return false; }
        $email = sanitize_email( $order->get_billing_email() );
        if ( ! is_email( $email ) ) { return false; }
        $preview = BOST_Plugin::prepare_tracking_email( $order, $shipments );
        if ( ! $preview ) { return false; }
        // Idempotency for Stage 4's two-request save: don't resend unchanged contents.
        $stable_shipments = array();
        foreach ( $shipments as $row ) {
            $stable_shipments[] = array_intersect_key( $row, array_flip( array( 'id', 'courier', 'tracking_number', 'status', 'status_source', 'booking_provider', 'booking_reference', 'custom_url' ) ) );
        }
        $fingerprint = hash( 'sha256', wp_json_encode( array( $stable_shipments, self::allocations( $order ) ) ) );
        if ( $fingerprint === $order->get_meta( '_bobsorma_tracking_email_fingerprint', true ) ) { return true; }
        $sent = (bool) WC()->mailer()->send( $email, $preview['subject'], $preview['html'] );
        BOBSORMA_History::email_result( $order, 'Tracking notification', $sent );
        if ( $sent ) {
            $order->update_meta_data( '_bobsorma_tracking_email_fingerprint', $fingerprint );
            $order->save();
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned shipment/document tables, live state or transactional operation; caching would risk stale records.
            $wpdb->query( $wpdb->prepare( 'UPDATE %i SET notified_at = %s WHERE order_id = %d', $wpdb->prefix . 'bost_shipments', current_time( 'mysql', true ), $order->get_id() ) );
        }
        return $sent;
    }
    private static function send_notice( $order, $type, $ids = array() ) {
        $email = sanitize_email( $order->get_billing_email() );
        if ( ! is_email( $email ) || ! function_exists( 'WC' ) || ! WC()->mailer() ) { return false; }
        $name = esc_html( get_bloginfo( 'name' ) );
        $number = esc_html( $order->get_order_number() );
        if ( 'collection' === $type ) {
            /* translators: %s: the WooCommerce order number. */
            $subject = sprintf( __( 'Your order #%s is ready for collection', 'bobs-order-manager-for-woocommerce' ), $order->get_order_number() );
            /* translators: %s: the WooCommerce order number. */
            $body = '<p>' . sprintf( esc_html__( 'Order #%s is ready for collection. Please see your order details for collection information.', 'bobs-order-manager-for-woocommerce' ), $number ) . '</p>';
            $note = (string) $order->get_meta( '_bobsorma_collection_note', true );
            if ( $note ) { $body .= '<p>' . nl2br( esc_html( $note ) ) . '</p>'; }
        } else {
            /* translators: %s: the WooCommerce order number. */
            $subject = sprintf( __( 'Your order #%s has been dispatched', 'bobs-order-manager-for-woocommerce' ), $order->get_order_number() );
            $body = '<p>' . esc_html__( 'The following parcel(s) have been marked dispatched by the shop. Please use your courier link for live delivery progress.', 'bobs-order-manager-for-woocommerce' ) . '</p>';
            foreach ( BOST_Plugin::get_shipments( $order->get_id() ) as $row ) {
                if ( ! in_array( (int) $row['id'], $ids, true ) ) { continue; }
                $body .= '<p><strong>' . esc_html( $row['tracking_number'] ) . '</strong><br />';
                $body .= esc_html( BOST_Plugin::customer_status_label( $row ) );
                $couriers = BOST_Plugin::couriers();
                $template = 'other' === $row['courier'] ? ( $row['custom_url'] ?? '' ) : ( $couriers[ $row['courier'] ]['url'] ?? '' );
                $tracking_url = BOST_Plugin::expand_tracking_template( $template, $row['tracking_number'] );
                if ( $tracking_url ) { $body .= '<br /><a href="' . esc_url( $tracking_url ) . '">' . esc_html__( 'Check latest tracking with courier', 'bobs-order-manager-for-woocommerce' ) . '</a>'; }
                $details = self::email_parcel_details( '', $row, $order );
                $body .= $details . '</p>';
            }
            $body .= '<p><a href="' . esc_url( $order->get_view_order_url() ) . '">' . esc_html__( 'View your order and courier tracking links', 'bobs-order-manager-for-woocommerce' ) . '</a></p>';
        }
        $accepted = (bool) WC()->mailer()->send( $email, $subject, WC()->mailer()->wrap_message( $name, $body ) );
        BOBSORMA_History::email_result( $order, 'collection' === $type ? 'Collection ready' : 'Dispatch notification', $accepted );
        return $accepted;
    }
    public static function ajax_save() {
        if ( ! ( current_user_can( 'edit_shop_orders' ) || current_user_can( 'manage_woocommerce' ) ) ) {
            wp_send_json_error( array( 'message' => 'You cannot manage fulfilment.' ), 403 );
        }
        $order_id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
        $nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
        if ( ! $order_id || ! wp_verify_nonce( $nonce, 'bost_save_' . $order_id ) ) {
            wp_send_json_error( array( 'message' => 'Your session expired. Refresh and try again.' ), 403 );
        }
        $order = wc_get_order( $order_id );
        if ( ! $order || 'shop_order' !== $order->get_type() ) { wp_send_json_error( array( 'message' => 'Order not found.' ), 404 ); }
        $action = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'save';
        if ( ! in_array( $action, array( 'save', 'dispatch', 'collection' ), true ) ) { wp_send_json_error( array( 'message' => 'Invalid action.' ), 400 ); }
        $mode = isset( $_POST['fulfilment_mode'] ) ? sanitize_key( wp_unslash( $_POST['fulfilment_mode'] ) ) : '';
        if ( ! in_array( $mode, array( 'delivery', 'collection' ), true ) ) { wp_send_json_error( array( 'message' => 'Choose Delivery or Collection.' ), 400 ); }
        $shipments = BOST_Plugin::get_shipments( $order_id );
        $ids = array_map( 'intval', array_column( $shipments, 'id' ) );
        $items = self::items( $order );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserve structured or exact-format input for subsequent field-specific validation; do not flatten JSON, URL tokens or credentials.
        $json = isset( $_POST['allocations_json'] ) && is_string( $_POST['allocations_json'] ) ? wp_unslash( $_POST['allocations_json'] ) : '{}';
        if ( strlen( $json ) > 120000 ) { wp_send_json_error( array( 'message' => 'Too many product allocations.' ), 400 ); }
        $raw = json_decode( $json, true );
        $valid = self::validate_allocations( $raw, $ids, $items );
        if ( is_wp_error( $valid ) ) { wp_send_json_error( array( 'message' => $valid->get_error_message() ), 400 ); }
        $old_allocations = self::allocations( $order );
        $dispatch = self::dispatch_dates( $order );
        // Once dispatched, a parcel's item quantities cannot be quietly rewritten.
        foreach ( $dispatch as $parcel_id => $date ) {
            if ( ! in_array( (int) $parcel_id, $ids, true ) ) { continue; }
            $before = isset( $old_allocations[ $parcel_id ] ) ? array_filter( (array) $old_allocations[ $parcel_id ] ) : array();
            $after = isset( $valid[ $parcel_id ] ) ? array_filter( (array) $valid[ $parcel_id ] ) : array();
            if ( $before != $after ) { wp_send_json_error( array( 'message' => 'Products on dispatched parcels cannot be changed. Contact your administrator to correct an error.' ), 409 ); }
        }
        if ( 'dispatch' === $action && 'collection' === $mode ) { wp_send_json_error( array( 'message' => 'Use Ready for Collection for collection orders.' ), 400 ); }
        if ( 'collection' === $action && 'collection' !== $mode ) { wp_send_json_error( array( 'message' => 'Set fulfilment to Collection first.' ), 400 ); }
        if ( 'dispatch' === $action && ! $shipments ) { wp_send_json_error( array( 'message' => 'Add and save a parcel before dispatching.' ), 400 ); }
        $collection_note = isset( $_POST['collection_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['collection_note'] ) ) : '';
        $collection_date = isset( $_POST['collection_date'] ) ? sanitize_text_field( wp_unslash( $_POST['collection_date'] ) ) : '';
        if ( $collection_date && ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $collection_date ) || ! self::is_valid_date( $collection_date ) ) ) { // replaced below with native date validation
            wp_send_json_error( array( 'message' => 'Invalid collection date.' ), 400 );
        }
        $new_ids = array();
        if ( 'dispatch' === $action ) {
            $selected = isset( $_POST['dispatch_ids'] ) && is_array( $_POST['dispatch_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['dispatch_ids'] ) ) : array();
            if ( ! $selected || array_diff( $selected, $ids ) ) { wp_send_json_error( array( 'message' => 'Select at least one valid parcel for dispatch.' ), 400 ); }
            foreach ( array_unique( $selected ) as $id ) {
                // A saved tracking number alone is not proof that physical products shipped.
                if ( $items && empty( $valid[ $id ] ) && empty( $dispatch[ $id ] ) ) {
                    wp_send_json_error( array( 'message' => 'Allocate at least one ordered product to each selected parcel before dispatch.' ), 400 );
                }
                if ( empty( $dispatch[ $id ] ) ) { $dispatch[ $id ] = gmdate( 'Y-m-d H:i:s' ); $new_ids[] = $id; }
            }
        }
        $was_ready = (bool) $order->get_meta( '_bobsorma_collection_ready_at', true );
        if ( $was_ready && 'delivery' === $mode ) {
            wp_send_json_error( array( 'message' => 'This order is already marked ready for collection. Its fulfilment method cannot be silently changed.' ), 409 );
        }
        $order->update_meta_data( '_bobsorma_fulfilment_mode', $mode );
        $order->update_meta_data( '_bobsorma_parcel_allocations', $valid );
        $order->update_meta_data( '_bobsorma_parcel_dispatched', array_intersect_key( $dispatch, array_fill_keys( $ids, true ) ) );
        $order->update_meta_data( '_bobsorma_collection_note', $collection_note );
        $order->update_meta_data( '_bobsorma_collection_estimate', $collection_date );
        if ( 'collection' === $action && ! $was_ready ) { $order->update_meta_data( '_bobsorma_collection_ready_at', gmdate( 'Y-m-d H:i:s' ) ); }
        $order->save();
        if ( $old_allocations != $valid ) { BOBSORMA_History::record( $order, 'allocation_changed', 'Parcel product allocations updated.' ); }
        if ( 'dispatch' === $action && $new_ids ) { foreach ( $new_ids as $parcel_id ) { BOBSORMA_History::record( $order, 'parcel_dispatched', sprintf( 'Parcel #%d marked dispatched by shop.', $parcel_id ), $parcel_id ); } }
        if ( 'collection' === $action && ! $was_ready ) { BOBSORMA_History::record( $order, 'collection_ready', 'Order marked ready for customer collection.' ); }
        if ( 'dispatch' === $action && $new_ids ) { $order->add_order_note( sprintf( 'Bobs Delivery & Tracking: %d parcel(s) marked dispatched.', count( $new_ids ) ) ); }
        if ( 'dispatch' === $action && $new_ids ) {
            do_action( 'bobsorma_mobile_parcel_dispatched', $order, $new_ids );
        }
        if ( 'collection' === $action && ! $was_ready ) { $order->add_order_note( 'Bobs Delivery & Tracking: order marked ready for collection.' ); }
        $completion = false;
        $progress = self::progress( $order );
        if ( 'dispatch' === $action && ! empty( $_POST['complete_order'] ) && $progress['total'] > 0 && 0 === $progress['pending'] && $order->is_paid() && 'processing' === $order->get_status() ) {
            $order->update_status( 'completed', 'All allocated items dispatched; completed via Bobs Delivery & Tracking.' );
            $completion = true;
        }
        $notified = false;
        $tracking_notice = 'save' === $action && ! empty( $_POST['tracking_notice'] );
        if ( $tracking_notice ) { $notified = self::send_tracking_notice( $order ); }
        elseif ( ! empty( $_POST['notify'] ) && ( ( 'dispatch' === $action && $new_ids ) || ( 'collection' === $action && ! $was_ready ) ) ) {
            $notified = self::send_notice( $order, $action, $new_ids );
        }
        $message = 'save' === $action ? 'Fulfilment and parcel allocations saved.' : ( 'dispatch' === $action ? ( $new_ids ? 'Parcel dispatch recorded.' : 'These parcels were already marked dispatched; no duplicate notification was sent.' ) : ( $was_ready ? 'Collection was already marked ready.' : 'Order marked ready for collection.' ) );
        if ( $tracking_notice || ( ! empty( $_POST['notify'] ) && ( $new_ids || ( 'collection' === $action && ! $was_ready ) ) ) ) { $message .= $notified ? ' Customer email sent.' : ' Customer email could not be sent.'; }
        if ( $completion ) { $message .= ' WooCommerce order marked Completed.'; }
        wp_send_json_success( array( 'message' => $message, 'dispatched' => $dispatch, 'ready' => (bool) $order->get_meta( '_bobsorma_collection_ready_at', true ), 'progress' => $progress ) );
    }
    private static function is_valid_date( $value ) {
        $date = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $value, wp_timezone() );
        return $date && $date->format( 'Y-m-d' ) === (string) $value;
    }
    public static function customer_parcel_details( $row ) {
        if ( ! isset( $row['order_id'], $row['id'] ) ) { return; }
        $order = wc_get_order( absint( $row['order_id'] ) );
        if ( ! $order ) { return; }
        $content = self::email_parcel_details( '', $row, $order );
        if ( $content ) { echo '<div class="bobsorma-contents">' . wp_kses_post( $content ) . '</div>'; }
    }
    public static function email_parcel_details( $content, $row, $order ) {
        if ( ! $order instanceof WC_Order ) { return $content; }
        $id = absint( $row['id'] ?? 0 );
        $alloc = self::allocations( $order );
        $dates = self::dispatch_dates( $order );
        if ( ! empty( $dates[ $id ] ) ) { $content .= '<p><strong>' . esc_html__( 'Dispatched by shop:', 'bobs-order-manager-for-woocommerce' ) . '</strong> ' . esc_html( get_date_from_gmt( $dates[ $id ], 'j M Y' ) ) . '</p>'; }
        if ( ! empty( $alloc[ $id ] ) ) {
            $content .= '<p><strong>' . esc_html__( 'Products in this parcel:', 'bobs-order-manager-for-woocommerce' ) . '</strong> ';
            $labels = array();
            $items = self::items( $order );
            foreach ( $alloc[ $id ] as $item_id => $qty ) {
                if ( isset( $items[ $item_id ] ) && $qty > 0 ) { $labels[] = esc_html( $items[ $item_id ]['name'] ) . ' &times; ' . (int) $qty; }
            }
            $content .= implode( ', ', $labels ) . '</p>';
        }
        return $content;
    }
    public static function customer_collection_details( $order ) {
        if ( ! self::is_collection( $order ) ) { return; }
        $ready = $order->get_meta( '_bobsorma_collection_ready_at', true );
        $estimate = $order->get_meta( '_bobsorma_collection_estimate', true );
        $note = $order->get_meta( '_bobsorma_collection_note', true );
        echo '<section class="bost-customer-section"><h2>' . esc_html__( 'Collection Information', 'bobs-order-manager-for-woocommerce' ) . '</h2><div class="bost-shipment">';
        echo '<strong>' . esc_html( $ready ? __( 'Ready for collection', 'bobs-order-manager-for-woocommerce' ) : __( 'Collection being prepared', 'bobs-order-manager-for-woocommerce' ) ) . '</strong>';
        /* translators: %s: estimated date the order is ready for collection. */
        if ( ! $ready && $estimate ) { echo '<p>' . esc_html( sprintf( __( 'Estimated ready date: %s', 'bobs-order-manager-for-woocommerce' ), date_i18n( get_option( 'date_format' ), strtotime( $estimate ) ) ) ) . '</p>'; }
        if ( $note ) { echo '<p>' . nl2br( esc_html( $note ) ) . '</p>'; }
        echo '</div></section>';
    }
}
