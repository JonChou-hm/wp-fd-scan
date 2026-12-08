<?php
namespace ChileShippingFW;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use Automattic\WooCommerce\StoreApi\SchemaController;
use Automattic\WooCommerce\StoreApi\StoreApi;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Verify the reviewed cart and the order that WooCommerce will pass to payment. */
final class Confirmed_Quote {
    private const METHOD = 'chileshippingfw_commune_shipping';
    private const NAMESPACE = 'chile-shipping-quote';
    private const SESSION_EPOCH = 'chileshippingfw_quote_epoch';
    private const CLASSIC_FIELD = 'chileshippingfw_confirmed_quote';
    private const ERROR = 'chileshippingfw_quote_changed';

    private static $asset;
    private static $confirmed;
    private static $lock;
    private static $order_id;
    private static $payment_conflict = false;

    public static function init( $asset ) {
        if ( self::$asset ) {
            return;
        }
        self::$asset = $asset;

        add_action( 'woocommerce_review_order_after_submit', array( __CLASS__, 'render_classic' ) );
        add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_classic' ), PHP_INT_MAX, 2 );
        add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'validate_classic_order' ), PHP_INT_MAX );
        add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'validate_classic_payment' ), PHP_INT_MAX, 3 );
        add_filter( 'woocommerce_available_payment_gateways', array( __CLASS__, 'validate_gateway_order' ), PHP_INT_MAX );
        add_filter( 'woocommerce_payment_successful_result', array( __CLASS__, 'record_classic_success' ), 10, 2 );
        add_filter( 'woocommerce_checkout_no_payment_needed_redirect', array( __CLASS__, 'record_classic_no_payment' ), 10, 2 );

        if ( did_action( 'woocommerce_blocks_loaded' ) ) {
            self::register_store_api();
        } else {
            add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'register_store_api' ) );
        }
        add_filter( 'render_block_woocommerce/checkout', array( __CLASS__, 'enqueue_blocks' ) );
        add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'validate_blocks' ), PHP_INT_MAX, 2 );
        add_action( 'woocommerce_checkout_validate_order_before_payment', array( __CLASS__, 'validate_blocks_order' ), PHP_INT_MAX, 2 );
        add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'validate_blocks_payment' ), PHP_INT_MAX );
        // WooCommerce 8.9–10.8 calls the legacy gateway bridge at priority 999.
        add_action( 'woocommerce_rest_checkout_process_payment_with_context', array( __CLASS__, 'validate_payment_context' ), 998 );
        add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'finish_blocks_response' ), 10, 3 );
        add_action( 'woocommerce_cart_emptied', array( __CLASS__, 'reset_cart_epoch' ) );
    }

    public static function render_classic() {
        printf( '<input type="hidden" name="%s" value="%s">', esc_attr( self::CLASSIC_FIELD ), esc_attr( self::issue( 'classic' ) ) );
    }

    public static function enqueue_blocks( $markup ) {
        wp_enqueue_script( 'chileshippingfw-confirmed-quote', self::$asset, array( 'wc-blocks-data-store', 'wp-data' ), CHILESHIPPINGFW_VERSION, true );
        return $markup;
    }

    public static function register_store_api() {
        if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
            return;
        }
        foreach ( array( CartSchema::IDENTIFIER, CheckoutSchema::IDENTIFIER ) as $endpoint ) {
            woocommerce_store_api_register_endpoint_data(
                array(
                    'endpoint'        => $endpoint,
                    'namespace'       => self::NAMESPACE,
                    'data_callback'   => CartSchema::IDENTIFIER === $endpoint ? array( __CLASS__, 'blocks_data' ) : '__return_empty_array',
                    'schema_callback' => array( __CLASS__, 'blocks_schema' ),
                    'schema_type'     => ARRAY_A,
                )
            );
        }
    }

    public static function blocks_data() {
        return array( 'quote' => self::issue( 'blocks' ) );
    }

    public static function blocks_schema() {
        return array(
            'quote' => array(
                'description' => __( 'Referencia de la cotización de despacho revisada.', 'chile-shipping-for-woocommerce' ),
                'type'        => 'string',
                'context'     => array( 'view', 'edit' ),
            ),
        );
    }

    public static function validate_classic( $data, $errors ) {
        if ( $errors->has_errors() ) {
            return;
        }
        // Core has verified the checkout nonce before firing this validation action.
        $quote = isset( $_POST[ self::CLASSIC_FIELD ] ) && is_string( $_POST[ self::CLASSIC_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::CLASSIC_FIELD ] ) ) : '';
        $error = self::validate( 'classic', $quote );
        if ( $error ) {
            WC()->session->set( 'refresh_totals', true );
            $errors->add( self::ERROR, esc_html( $error ) );
        }
    }

    public static function validate_classic_order( $order ) {
        if ( ! self::order_matches( $order, 'classic' ) ) {
            WC()->session->set( 'refresh_totals', true );
            throw new \Exception( esc_html( self::changed_message() ) );
        }
    }

    public static function validate_classic_payment( $id, $data, $order ) {
        // Classic legacy payment gateways receive the ID and load the persisted order.
        $saved = self::$confirmed ? wc_get_order( $id ) : $order;
        if ( ! $saved || ! self::order_matches( $saved, 'classic' ) ) {
            if ( $saved && $saved->has_status( 'pending' ) && ! $saved->is_paid() ) {
                $saved->update_status( 'cancelled' );
            }
            WC()->session->set( 'refresh_totals', true );
            throw new \Exception( esc_html( self::changed_message() ) );
        }
        self::$order_id = $id;
    }

    public static function validate_blocks( $order, $request ) {
        if ( 'POST' !== $request->get_method() || '/wc/store/v1/checkout' !== untrailingslashit( $request->get_route() ) ) {
            return;
        }
        $extensions = $request->get_param( 'extensions' );
        $quote = $extensions[ self::NAMESPACE ]['quote'] ?? '';
        $error = self::validate( 'blocks', is_string( $quote ) ? $quote : '' );
        if ( $error ) {
            throw new RouteException( self::ERROR, $error, 409 );
        }
        if ( ! self::order_matches( $order, 'blocks' ) ) {
            throw new RouteException( self::ERROR, self::changed_message(), 409 );
        }
    }

    public static function validate_blocks_order( $order, $errors ) {
        if ( ! self::order_matches( $order, 'blocks' ) ) {
            $errors->add( self::ERROR, self::changed_message() );
        }
    }

    public static function validate_blocks_payment( $order ) {
        if ( ! self::order_matches( $order, 'blocks' ) ) {
            if ( $order->has_status( 'pending' ) && ! $order->is_paid() ) {
                $order->update_status( 'checkout-draft' );
            }
            throw new RouteException( self::ERROR, self::changed_message(), 409 );
        }
        self::$order_id = $order->get_id();
    }

    public static function validate_gateway_order( $gateways ) {
        if ( ! self::$order_id || ! self::$confirmed ) {
            return $gateways;
        }
        $order = wc_get_order( self::$order_id );
        if ( ! $order || ! self::order_matches( $order, self::$confirmed['channel'] ) ) {
            self::reject_gateway_attempt( $order );
        }
        return $gateways;
    }

    public static function validate_payment_context( $context ) {
        $order = $context->order;
        if ( ! self::$order_id || ! self::$confirmed || 'blocks' !== self::$confirmed['channel']
            || ! $order || (int) $order->get_id() !== (int) self::$order_id ) {
            return;
        }
        if ( ! self::order_matches( $order, 'blocks' ) ) {
            self::reject_gateway_attempt( wc_get_order( self::$order_id ) );
        }
    }

    private static function reject_gateway_attempt( $order ) {
        $classic = 'classic' === self::$confirmed['channel'];
        // Order status transitions and Store API cart responses can query available gateways again.
        self::$order_id = null;
        if ( $order && $order->has_status( 'pending' ) && ! $order->is_paid() ) {
            $order->update_status( $classic ? 'cancelled' : 'checkout-draft' );
        }
        if ( $classic ) {
            WC()->session->set( 'refresh_totals', true );
        } else {
            self::$payment_conflict = true;
        }
        throw new \Exception( $classic ? esc_html( self::changed_message() ) : self::changed_message() );
    }

    public static function record_classic_success( $result, $id ) {
        self::record_success( 'classic', $id );
        return $result;
    }

    public static function record_classic_no_payment( $url, $order ) {
        self::record_success( 'classic', $order->get_id() );
        return $url;
    }

    public static function finish_blocks_response( $response, $handler, $request ) {
        if ( self::$payment_conflict && $response instanceof \WP_REST_Response && $response->get_status() >= 400
            && 'POST' === $request->get_method() && '/wc/store/v1/checkout' === untrailingslashit( $request->get_route() ) ) {
            // Core wraps payment-hook exceptions in HTTP 400. Preserve its nonce headers and recover as a cart conflict.
            $catalog = StoreApi::container()->get( SchemaController::class );
            $cart = $catalog->get( CartSchema::IDENTIFIER )->get_item_response( WC()->cart );
            $response->set_status( 409 );
            $response->set_data(
                array(
                    'code'    => self::ERROR,
                    'message' => self::changed_message(),
                    'data'    => array( 'status' => 409, 'cart' => $cart ),
                )
            );
            return $response;
        }
        if ( self::$confirmed && 'blocks' === self::$confirmed['channel'] && $response instanceof \WP_REST_Response && $response->get_status() < 300 ) {
            $data    = (array) $response->get_data();
            $payment = (array) ( $data['payment_result'] ?? array() );
            if ( 'success' === ( $payment['payment_status'] ?? '' ) ) {
                self::record_success( 'blocks', (int) ( $data['order_id'] ?? 0 ) );
            }
        }
        return $response;
    }

    public static function reset_cart_epoch() {
        if ( WC()->session ) {
            WC()->session->__unset( self::SESSION_EPOCH );
        }
    }

    private static function issue( $channel ) {
        $state = self::cart_state();
        if ( ! $state || ! $state['protected'] ) {
            return '';
        }
        $epoch = WC()->session->get( self::SESSION_EPOCH );
        if ( ! $epoch ) {
            $epoch = wp_generate_uuid4();
            WC()->session->set( self::SESSION_EPOCH, $epoch );
        }
        return self::sign( $channel, $epoch, $state );
    }

    private static function validate( $channel, $quote ) {
        $state = self::cart_state();
        if ( '' === $quote && ( ! $state || ! $state['protected'] ) ) {
            return '';
        }
        $epoch = WC()->session->get( self::SESSION_EPOCH );
        if ( ! $epoch || ! $state || ! hash_equals( self::sign( $channel, $epoch, $state ), $quote ) ) {
            return self::changed_message();
        }
        if ( ! self::acquire_lock() ) {
            return __( 'Ya se está procesando un intento de compra. Espera su resultado antes de volver a intentarlo.', 'chile-shipping-for-woocommerce' );
        }
        // The receipt is independent of the cart session read before acquiring the lock.
        $receipt = 'csp_quote_paid_' . self::digest( array( self::session_id(), $epoch, $state['items'] ) );
        if ( get_transient( $receipt ) ) {
            return __( 'Este carrito ya se procesó. Revisa la confirmación del pedido antes de volver a intentarlo.', 'chile-shipping-for-woocommerce' );
        }
        self::$confirmed = array( 'channel' => $channel, 'receipt' => $receipt, 'order' => $state['order'] );
        return '';
    }

    private static function sign( $channel, $epoch, $state ) {
        return self::digest( array( 'quote-v1', self::session_id(), $epoch, $channel, $state ) );
    }

    private static function digest( $data ) {
        return hash_hmac( 'sha256', wp_json_encode( $data ), wp_salt( 'auth' ) );
    }

    private static function session_id() {
        return (string) WC()->session->get_customer_id();
    }

    private static function acquire_lock() {
        global $wpdb;
        if ( self::$lock ) {
            return true;
        }
        $lock = 'csp_quote_' . substr( self::digest( array( $wpdb->prefix, self::session_id() ) ), 0, 48 );
        // Connection-scoped lock serializes Classic and Blocks for this Woo session.
        if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
            return false;
        }
        self::$lock = $lock;
        add_action( 'shutdown', array( __CLASS__, 'release_lock' ), PHP_INT_MAX );
        return true;
    }

    public static function release_lock() {
        global $wpdb;
        $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::$lock ) );
        self::$lock = null;
    }

    private static function record_success( $channel, $id ) {
        if ( self::$confirmed && $channel === self::$confirmed['channel'] && $id && (int) $id === (int) self::$order_id ) {
            set_transient( self::$confirmed['receipt'], $id, DAY_IN_SECONDS );
        }
    }

    private static function money( $amount ) {
        return wc_format_decimal( $amount, wc_get_price_decimals() );
    }

    private static function tax_amounts( $amounts ) {
        ksort( $amounts );
        return array_map( array( __CLASS__, 'money' ), $amounts );
    }

    private static function destination( $address ) {
        $locale  = WC()->countries->get_country_locale();
        $country = strtoupper( (string) ( $address['country'] ?? '' ) );
        // Blocks omits a field hidden by the country locale when submitting its form.
        // Compare the effective rates and taxes even when that field is hidden.
        if ( ! empty( $locale[ $country ]['postcode']['hidden'] ) ) {
            $address['postcode'] = '';
        }
        $values = array();
        foreach ( array( 'country', 'state', 'postcode', 'city' ) as $key ) {
            $values[] = wc_strtolower( trim( (string) ( $address[ $key ] ?? '' ) ) );
        }
        return $values;
    }

    private static function cart_state() {
        $cart = WC()->cart;
        if ( ! $cart || ! WC()->session || ! WC()->customer || ! $cart->needs_shipping() ) {
            return null;
        }

        $protected = false;
        $packages = array();
        $lines     = array();
        $chosen    = (array) WC()->session->get( 'chosen_shipping_methods', array() );

        foreach ( WC()->shipping()->get_packages() as $index => $package ) {
            $rate = $package['rates'][ $chosen[ $index ] ?? '' ] ?? null;
            $contents = array_keys( $package['contents'] ?? array() );
            sort( $contents );
            $packages[ $index ] = array( self::destination( $package['destination'] ?? array() ), $contents );

            if ( $rate ) {
                $protected = $protected || self::METHOD === $rate->get_method_id();
                $packages[ $index ][] = array( $rate->get_id(), self::money( $rate->get_cost() ), self::tax_amounts( $rate->get_taxes() ) );
                $lines[] = array( $rate->get_method_id(), (int) $rate->get_instance_id() );
            }
        }
        ksort( $packages );
        sort( $lines );
        $items = wp_list_pluck( $cart->get_cart(), 'quantity' );
        ksort( $items );
        $coupons = $cart->get_applied_coupons();
        sort( $coupons );

        return array(
            'protected'   => $protected,
            'precision'   => wc_get_price_decimals(),
            'items'       => $items,
            'coupons'     => $coupons,
            'packages'    => $packages,
            'tax_address' => self::destination( array_combine( array( 'country', 'state', 'postcode', 'city' ), WC()->customer->get_taxable_address() ) ),
            'taxes'       => array( self::tax_amounts( $cart->get_cart_contents_taxes() ), self::tax_amounts( $cart->get_fee_taxes() ) ),
            'order'       => array(
                get_woocommerce_currency(),
                self::money( $cart->get_total( 'edit' ) ),
                self::money( $cart->get_shipping_total() ),
                self::money( $cart->get_shipping_tax() ),
                self::money( $cart->get_total_tax() ),
                $lines,
            ),
        );
    }

    private static function order_matches( $order, $channel ) {
        if ( ! self::$confirmed || $channel !== self::$confirmed['channel'] ) {
            return true;
        }

        $lines = array();
        foreach ( $order->get_items( 'shipping' ) as $item ) {
            $lines[] = array( $item->get_method_id(), (int) $item->get_instance_id() );
        }
        sort( $lines );

        $details = array(
            $order->get_currency(),
            self::money( $order->get_total() ),
            self::money( $order->get_shipping_total() ),
            self::money( $order->get_shipping_tax() ),
            self::money( $order->get_total_tax() ),
            $lines,
        );
        return self::$confirmed['order'] === $details;
    }

    private static function changed_message() {
        return __( 'El importe del pedido se actualizó. Revisa el nuevo total y vuelve a pulsar el botón para finalizar la compra.', 'chile-shipping-for-woocommerce' );
    }
}

