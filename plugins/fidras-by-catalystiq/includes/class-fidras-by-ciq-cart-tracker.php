<?php
/**
 * Fidras by CatalystIQ Cart Tracker - Track cart activity and detect abandoned carts
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Fidras_By_CIQ_Cart_Tracker {

    // Minutes of inactivity before cart is considered abandoned
    const ABANDONMENT_THRESHOLD = 60;

    public function __construct() {
        // Track cart updates
        add_action( 'woocommerce_add_to_cart', array( $this, 'on_cart_updated' ), 10, 0 );
        add_action( 'woocommerce_cart_item_removed', array( $this, 'on_cart_updated' ), 10, 0 );
        add_action( 'woocommerce_cart_item_restored', array( $this, 'on_cart_updated' ), 10, 0 );
        add_action( 'woocommerce_after_cart_item_quantity_update', array( $this, 'on_cart_updated' ), 10, 0 );

        // Track when checkout completes (cart recovered)
        add_action( 'woocommerce_checkout_order_processed', array( $this, 'on_checkout_complete' ), 10, 1 );

        // Cron job to check for abandoned carts
        add_action( 'fidras_by_ciq_check_abandoned_carts', array( $this, 'check_abandoned_carts' ) );
    }

    /**
     * Called when cart is updated
     */
    public function on_cart_updated() {
        if ( ! WC()->cart || WC()->cart->is_empty() ) {
            $this->clear_cart_tracking();
            return;
        }

        $session_id = $this->get_session_id();
        if ( ! $session_id ) {
            return;
        }

        // Get customer info if available
        $customer_email = '';
        $customer_id    = '';

        if ( is_user_logged_in() ) {
            $user           = wp_get_current_user();
            $customer_email = $user->user_email;
            $customer_id    = (string) $user->ID;
        } elseif ( WC()->session ) {
            $customer_email = WC()->session->get( 'billing_email', '' );
        }

        // Build cart data
        $cart_items = array();
        foreach ( WC()->cart->get_cart() as $cart_item ) {
            $product      = $cart_item['data'];
            $cart_items[] = array(
                'productId'   => (string) $cart_item['product_id'],
                'variationId' => (string) ( isset( $cart_item['variation_id'] ) ? $cart_item['variation_id'] : 0 ),
                'title'       => $product->get_name(),
                'quantity'    => $cart_item['quantity'],
                'price'       => (float) $product->get_price(),
                'lineTotal'   => (float) $cart_item['line_total'],
            );
        }

        $cart_data = array(
            'sessionId'     => $session_id,
            'customerId'    => $customer_id,
            'customerEmail' => $customer_email,
            'items'         => $cart_items,
            'cartTotal'     => (float) WC()->cart->get_cart_contents_total(),
            'currency'      => get_woocommerce_currency(),
            'updatedAt'     => current_time( 'c' ),
        );

        // Store in transient for abandonment detection
        set_transient( 'fidras_by_ciq_cart_' . $session_id, $cart_data, 24 * HOUR_IN_SECONDS );

        // Track active cart session
        $active_carts               = get_option( 'fidras_by_ciq_active_carts', array() );
        $active_carts[ $session_id ] = time();
        update_option( 'fidras_by_ciq_active_carts', $active_carts, false );
    }

    /**
     * When checkout completes, notify Fidras that cart was recovered
     */
    public function on_checkout_complete( $order_id ) {
        $session_id = $this->get_session_id();
        if ( ! $session_id ) {
            return;
        }

        $cart_data = get_transient( 'fidras_by_ciq_cart_' . $session_id );
        if ( ! $cart_data ) {
            return;
        }

        // Notify Fidras server that the cart was converted
        $this->send_to_fidras( 'cart_recovered', array_merge( $cart_data, array(
            'orderId' => (string) $order_id,
            'event'   => 'cart_recovered',
        ) ) );

        // Clean up
        $this->clear_cart_tracking( $session_id );
    }

    /**
     * Cron: Check for abandoned carts
     */
    public function check_abandoned_carts() {
        $active_carts = get_option( 'fidras_by_ciq_active_carts', array() );
        $threshold    = time() - ( self::ABANDONMENT_THRESHOLD * 60 );
        $updated      = false;

        foreach ( $active_carts as $session_id => $last_active ) {
            if ( $last_active < $threshold ) {
                // Cart is abandoned
                $cart_data = get_transient( 'fidras_by_ciq_cart_' . $session_id );

                if ( $cart_data && ! empty( $cart_data['items'] ) ) {
                    // Send abandonment notification to Fidras
                    $this->send_to_fidras( 'cart_abandoned', array_merge( $cart_data, array(
                        'event'       => 'cart_abandoned',
                        'abandonedAt' => current_time( 'c' ),
                    ) ) );
                }

                // Remove from active carts
                unset( $active_carts[ $session_id ] );
                delete_transient( 'fidras_by_ciq_cart_' . $session_id );
                $updated = true;
            }
        }

        if ( $updated ) {
            update_option( 'fidras_by_ciq_active_carts', $active_carts, false );
        }
    }

    /**
     * Send cart event to Fidras server
     */
    private function send_to_fidras( $event_type, $data ) {
        $webhook_secret = get_option( 'fidras_by_ciq_webhook_secret', '' );

        if ( empty( $webhook_secret ) ) {
            return;
        }

        $body      = wp_json_encode( $data );
        $signature = base64_encode( hash_hmac( 'sha256', $body, $webhook_secret, true ) );

        $response = wp_remote_post( FIDRAS_BY_CIQ_SERVER_URL . '/webhooks/wc/cart', array(
            'timeout' => 15,
            'headers' => array(
                'Content-Type'           => 'application/json',
                'X-WC-Webhook-Signature' => $signature,
                'X-WC-Webhook-Source'    => get_site_url(),
                'X-WC-Webhook-Topic'     => 'cart.' . $event_type,
            ),
            'body' => $body,
        ) );

        if ( is_wp_error( $response ) ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( 'Fidras by CatalystIQ: Failed to send cart event: ' . $response->get_error_message() );
            }
        }
    }

    /**
     * Get current session ID
     */
    private function get_session_id() {
        if ( ! WC()->session ) {
            return null;
        }

        $session_id = WC()->session->get_customer_id();
        return $session_id ? $session_id : null;
    }

    /**
     * Clear cart tracking for a session
     */
    private function clear_cart_tracking( $session_id = null ) {
        if ( ! $session_id ) {
            $session_id = $this->get_session_id();
        }

        if ( $session_id ) {
            delete_transient( 'fidras_by_ciq_cart_' . $session_id );

            $active_carts = get_option( 'fidras_by_ciq_active_carts', array() );
            if ( isset( $active_carts[ $session_id ] ) ) {
                unset( $active_carts[ $session_id ] );
                update_option( 'fidras_by_ciq_active_carts', $active_carts, false );
            }
        }
    }
}
