<?php
/**
 * Kristinapay123_Gateway_Authnet
 *
 * Extends WC_Payment_Gateway_CC to register 'authnet' as a WooCommerce
 * payment method. Free version handles:
 *   - Settings form (login ID, transaction key, client key, sandbox mode, etc.)
 *   - Accept.js frontend tokenization (nonce → POST fields)
 *   - process_payment() — charges the full order total immediately and
 *     synchronously via process_auth_capture() below. There is no CIM
 *     vault, delayed capture, or async delegation in this version.
 *   - process_refund() — stub only; refunds are a Pro feature
 *   - SSL / credential admin notices
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Kristinapay123_Gateway_Authnet extends WC_Payment_Gateway_CC {

    const ACCEPT_JS_LIVE    = 'https://js.authorize.net/v1/Accept.js';
    const ACCEPT_JS_SANDBOX = 'https://jstest.authorize.net/v1/Accept.js';
    const LIVE_URL          = 'https://api.authorize.net/xml/v1/request.api';
    const SANDBOX_URL       = 'https://apitest.authorize.net/xml/v1/request.api';

    public $testmode;
    public $login_id;
    public $transaction_key;
    public $client_key;
    public $capture_mode;
    public $allowed_card_types;

    public function __construct() {
        $this->id                 = 'authnet';
        $this->method_title       = __( 'Authorize.net', 'kristinapay-gateway-authorize-net' );
        $this->method_description = __( 'Accept credit cards via Authorize.net. Charges are processed immediately at checkout. Upgrade to Pro for auth-only checkout with manual capture, card vaulting, and refund support.', 'kristinapay-gateway-authorize-net' );
        $this->has_fields         = true;
        $this->supports           = array( 'products' );

        // Subscription support — added conditionally once WC Subscriptions is confirmed active
        // (done in init_subscription_support() called from constructor end)

        // Load settings
        $this->init_form_fields();
        $this->init_settings();

        $this->title             = $this->get_option( 'title' );
        $this->description       = $this->get_option( 'description' );
        $this->enabled           = $this->get_option( 'enabled' );
        $this->testmode          = $this->get_option( 'testmode' ) === 'yes';
        $this->login_id          = $this->get_option( 'login_id' );
        $this->transaction_key   = $this->get_option( 'transaction_key' );
        $this->client_key        = $this->get_option( 'client_key' );
        $this->capture_mode      = 'auth_capture'; // Free version: immediate charge only. Auth-only + manual capture is a Pro feature.
        $this->allowed_card_types= $this->get_option( 'allowed_card_types', array( 'visa', 'mastercard', 'amex', 'discover' ) );

        if ( $this->testmode ) {
            $this->description .= "\n\n<strong>TEST MODE ENABLED</strong>\nUse card 4111111111111111 with any CVV and a future expiry date.";
        }

        // Add subscription supports if WC Subscriptions is active
        $this->init_subscription_support();

        // Hooks
        add_action( 'admin_notices', array( $this, 'admin_notices' ) );
        add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'payment_scripts' ) );
    }

    // -----------------------------------------------------------------------
    // Subscription support — declare capabilities if WC Subscriptions active
    // -----------------------------------------------------------------------
    private function init_subscription_support() {
        if ( ! class_exists( 'WC_Subscriptions' ) ) {
            return;
        }

        $this->supports = array_merge( $this->supports, array(
            'subscriptions',
            'subscription_cancellation',
            'subscription_suspension',
            'subscription_reactivation',
            'subscription_amount_changes',
            'subscription_date_changes',
            'subscription_payment_method_change',
            'subscription_payment_method_change_customer',
            'subscription_payment_method_change_admin',
            'multiple_subscriptions',
            'tokenization',
        ) );
    }

    // -----------------------------------------------------------------------
    // Settings fields
    // -----------------------------------------------------------------------
    public function init_form_fields() {
        $this->form_fields = array(
            'enabled' => array(
                'title'   => __( 'Enable / Disable', 'kristinapay-gateway-authorize-net' ),
                'label'   => __( 'Enable Authorize.net', 'kristinapay-gateway-authorize-net' ),
                'type'    => 'checkbox',
                'default' => 'no',
            ),
            'title' => array(
                'title'       => __( 'Title', 'kristinapay-gateway-authorize-net' ),
                'type'        => 'text',
                'description' => __( 'Payment method title shown to customers at checkout.', 'kristinapay-gateway-authorize-net' ),
                'default'     => __( 'Credit Card (Authorize.net)', 'kristinapay-gateway-authorize-net' ),
                'desc_tip'    => true,
            ),
            'description' => array(
                'title'       => __( 'Description', 'kristinapay-gateway-authorize-net' ),
                'type'        => 'textarea',
                'description' => __( 'Description shown to customers at checkout.', 'kristinapay-gateway-authorize-net' ),
                'default'     => __( 'Pay securely with your credit or debit card.', 'kristinapay-gateway-authorize-net' ),
                'desc_tip'    => true,
            ),
            'testmode' => array(
                'title'       => __( 'Sandbox Mode', 'kristinapay-gateway-authorize-net' ),
                'label'       => __( 'Enable Sandbox / Test Mode', 'kristinapay-gateway-authorize-net' ),
                'type'        => 'checkbox',
                'description' => __( 'Use the Authorize.net sandbox environment. Never enable on a live store.', 'kristinapay-gateway-authorize-net' ),
                'default'     => 'yes',
                'desc_tip'    => true,
            ),
            'login_id' => array(
                'title'       => __( 'API Login ID', 'kristinapay-gateway-authorize-net' ),
                'type'        => 'text',
                'description' => __( 'Found in Account → Security Settings → API Credentials & Keys.', 'kristinapay-gateway-authorize-net' ),
                'default'     => '',
                'desc_tip'    => true,
            ),
            'transaction_key' => array(
                'title'       => __( 'Transaction Key', 'kristinapay-gateway-authorize-net' ),
                'type'        => 'text',
                'description' => __( 'Found in Account → Security Settings → API Credentials & Keys.', 'kristinapay-gateway-authorize-net' ),
                'default'     => '',
                'desc_tip'    => true,
            ),
            'client_key' => array(
                'title'       => __( 'Public Client Key', 'kristinapay-gateway-authorize-net' ),
                'type'        => 'text',
                'description' => __( 'Found in Account → Security Settings → Manage Public Client Key. Required for Accept.js tokenization.', 'kristinapay-gateway-authorize-net' ),
                'default'     => '',
                'desc_tip'    => true,
            ),
            'capture_mode_notice' => array(
                'title'       => __( 'Capture Mode', 'kristinapay-gateway-authorize-net' ),
                'type'        => 'title',
                'description' => __( 'Free version charges immediately at checkout. Upgrade to Pro for auth-only checkout with manual capture (verify now, charge when you ship).', 'kristinapay-gateway-authorize-net' ),
            ),
            'allowed_card_types' => array(
                'title'       => __( 'Accepted Card Types', 'kristinapay-gateway-authorize-net' ),
                'class'       => 'wc-enhanced-select',
                'type'        => 'multiselect',
                'description' => __( 'Select which card networks to accept.', 'kristinapay-gateway-authorize-net' ),
                'options'     => array(
                    'visa'        => 'Visa',
                    'mastercard'  => 'Mastercard',
                    'amex'        => 'American Express',
                    'discover'    => 'Discover',
                    'jcb'         => 'JCB',
                    'diners-club' => 'Diners Club',
                ),
                'default'     => array( 'visa', 'mastercard', 'amex', 'discover' ),
                'desc_tip'    => true,
            ),
        );
    }

    // -----------------------------------------------------------------------
    // Gateway availability check
    // -----------------------------------------------------------------------
    public function is_available() {
        if ( $this->enabled !== 'yes' ) {
            return false;
        }
        if ( ! $this->login_id || ! $this->transaction_key || ! $this->client_key ) {
            return false;
        }
        return true;
    }

    // -----------------------------------------------------------------------
    // Admin notices — missing credentials, no SSL
    // -----------------------------------------------------------------------
    public function admin_notices() {
        if ( $this->enabled !== 'yes' ) {
            return;
        }

        if ( ! $this->login_id ) {
            echo '<div class="error"><p>' . sprintf(
                /* translators: %s: linked label reading "API Login ID" pointing to the gateway settings page */
                esc_html__( 'Authorize.net: Please enter your %s.', 'kristinapay-gateway-authorize-net' ),
                '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=authnet' ) ) . '">' . esc_html__( 'API Login ID', 'kristinapay-gateway-authorize-net' ) . '</a>'
            ) . '</p></div>';
        } elseif ( ! $this->transaction_key ) {
            echo '<div class="error"><p>' . sprintf(
                /* translators: %s: linked label reading "Transaction Key" pointing to the gateway settings page */
                esc_html__( 'Authorize.net: Please enter your %s.', 'kristinapay-gateway-authorize-net' ),
                '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=authnet' ) ) . '">' . esc_html__( 'Transaction Key', 'kristinapay-gateway-authorize-net' ) . '</a>'
            ) . '</p></div>';
        } elseif ( ! $this->client_key ) {
            echo '<div class="notice notice-warning"><p>' . sprintf(
                /* translators: %s: linked label reading "Public Client Key" pointing to the gateway settings page */
                esc_html__( 'Authorize.net: A %s is required for Accept.js tokenization.', 'kristinapay-gateway-authorize-net' ),
                '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=authnet' ) ) . '">' . esc_html__( 'Public Client Key', 'kristinapay-gateway-authorize-net' ) . '</a>'
            ) . '</p></div>';
        }

        if ( ! wc_checkout_is_https() && ! $this->testmode ) {
            echo '<div class="notice notice-warning"><p>' . esc_html__( 'Authorize.net: No SSL certificate detected. Your checkout may not be secure.', 'kristinapay-gateway-authorize-net' ) . '</p></div>';
        }
    }

    // -----------------------------------------------------------------------
    // Enqueue Accept.js + our tokenization script on checkout / pay pages
    // -----------------------------------------------------------------------
    public function payment_scripts() {
        if ( ! $this->client_key ) {
            return;
        }

        if ( ! is_cart() && ! is_checkout() && ! is_add_payment_method_page() && ! $this->is_valid_pay_for_order_endpoint() ) {
            return;
        }

        $js_url = $this->testmode ? self::ACCEPT_JS_SANDBOX : self::ACCEPT_JS_LIVE;

        // Authorize.net's Accept.js — must load in footer, must NOT be deferred
        wp_enqueue_script( 'authnet-accept', $js_url, array(), null, true );

        // Our tokenization script
        wp_enqueue_script(
            'kristinapay123-checkout',
            KRISTINAPAY123_PLUGIN_URL . 'assets/js/checkout.js',
            array( 'jquery', 'authnet-accept' ),
            KRISTINAPAY123_VERSION,
            true
        );

        // Pass config to JS
        $params = array(
            'login_id'           => $this->login_id,
            'client_key'         => $this->client_key,
            'testmode'           => $this->testmode ? 'yes' : 'no',
            'allowed_card_types' => $this->allowed_card_types,
            'accept_js_url'      => $js_url,
            // i18n strings for validation errors
            'i18n_no_number'     => __( 'Please enter a card number.', 'kristinapay-gateway-authorize-net' ),
            'i18n_no_expiry'     => __( 'Please enter an expiry date.', 'kristinapay-gateway-authorize-net' ),
            'i18n_no_cvv'        => __( 'Please enter your card security code.', 'kristinapay-gateway-authorize-net' ),
            'i18n_invalid_number'=> __( 'Invalid card number.', 'kristinapay-gateway-authorize-net' ),
            'i18n_invalid_expiry'=> __( 'Invalid expiry date.', 'kristinapay-gateway-authorize-net' ),
            'i18n_card_disallowed'=> __( 'That card type is not accepted.', 'kristinapay-gateway-authorize-net' ),
            'i18n_tokenize_error'=> __( 'Payment tokenization failed. Please try again.', 'kristinapay-gateway-authorize-net' ),
        );

        // If on the pay-for-order page, also pass billing address for the form
        if ( $this->is_valid_pay_for_order_endpoint() ) {
            $order_id                        = absint( get_query_var( 'order-pay' ) );
            $order                           = wc_get_order( $order_id );
            $params['billing_first_name']    = $order->get_billing_first_name();
            $params['billing_last_name']     = $order->get_billing_last_name();
        }

        wp_localize_script( 'kristinapay123-checkout', 'kristinapay123_params', $params );
    }

    private function is_valid_pay_for_order_endpoint() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only isset() check on the URL to detect page context; the value itself is never read or acted upon here.
        return ( is_wc_endpoint_url( 'order-pay' ) && isset( $_GET['key'] ) );
    }

    // -----------------------------------------------------------------------
    // Render the payment form on the checkout page
    // -----------------------------------------------------------------------
    public function payment_fields() {
        if ( $this->description ) {
            echo wp_kses_post( wpautop( $this->description ) );
        }
        if ( $this->testmode ) {
            echo '<p class="kristinapay123-test-notice" style="padding:8px;background:#fff8e1;border-left:3px solid #ffc107;margin-bottom:12px;font-size:13px;"><strong>Test mode:</strong> Use card 4111111111111111, any CVV, any future expiry.</p>';
        }

        // Free version has no saved-card vault (Pro feature) — always show
        // the plain new-card form.
        echo '<div id="kristinapay123-new-card-fields">';

        // WC renders the standard CC form
        $this->form();

        echo '</div>';

        // Hidden fields populated by JS
        echo '<input type="hidden" id="authnet_nonce"           name="authnet_nonce"           value="" />';
        echo '<input type="hidden" id="authnet_data_descriptor" name="authnet_data_descriptor" value="" />';
    }

    // -----------------------------------------------------------------------
    // Card icons
    // -----------------------------------------------------------------------
    public function get_icon() {
        $icon      = '';
        $icon_base = WC()->plugin_url() . '/assets/images/icons/credit-cards/';
        $map       = array(
            'visa'        => array( 'src' => 'visa.svg',       'alt' => 'Visa' ),
            'mastercard'  => array( 'src' => 'mastercard.svg', 'alt' => 'Mastercard' ),
            'amex'        => array( 'src' => 'amex.svg',       'alt' => 'Amex' ),
            'discover'    => array( 'src' => 'discover.svg',   'alt' => 'Discover' ),
            'jcb'         => array( 'src' => 'jcb.svg',        'alt' => 'JCB' ),
            'diners-club' => array( 'src' => 'diners.svg',     'alt' => 'Diners Club' ),
        );
        foreach ( $this->allowed_card_types as $type ) {
            if ( isset( $map[ $type ] ) ) {
                $icon .= '<img style="margin-left:4px;" src="' . WC_HTTPS::force_https_url( $icon_base . $map[ $type ]['src'] ) . '" alt="' . esc_attr( $map[ $type ]['alt'] ) . '" width="32" />';
            }
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- this is WooCommerce core's own standard 'woocommerce_gateway_icon' filter, which every payment gateway extension calls; it is not a custom hook defined by this plugin.
        return apply_filters( 'woocommerce_gateway_icon', $icon, $this->id );
    }

    // -----------------------------------------------------------------------
    // process_payment() — called by WooCommerce at checkout form submission.
    //
    // Free version: always charges immediately via process_auth_capture()
    // below. There is no saved-card vault in Free, so $selected_profile is
    // never populated and the transaction always runs synchronously here.
    // -----------------------------------------------------------------------
    public function process_payment( $order_id ) {
        $order = wc_get_order( $order_id );

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce core verifies its own 'woocommerce-process-checkout-nonce' in WC_Checkout::process_checkout() before any gateway's process_payment() is called; this method only runs after that check has already passed.
        $nonce            = isset( $_POST['authnet_nonce'] )               ? sanitize_text_field( wp_unslash( $_POST['authnet_nonce'] ) )               : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see note above; same checkout flow, already verified by WooCommerce core.
        $data_descriptor  = isset( $_POST['authnet_data_descriptor'] )     ? sanitize_text_field( wp_unslash( $_POST['authnet_data_descriptor'] ) )     : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- see note above; same checkout flow, already verified by WooCommerce core.
        $selected_profile = isset( $_POST['authnet_selected_profile_id'] ) ? sanitize_text_field( wp_unslash( $_POST['authnet_selected_profile_id'] ) ) : '';

        // Must have a fresh nonce from Accept.js — Free has no saved-card
        // vault, so $selected_profile is never populated; that check exists
        // only for parity with the shared checkout.js used by both versions.
        if ( empty( $selected_profile ) && empty( $nonce ) ) {
            wc_add_notice( __( 'Please select a saved card or enter your card details.', 'kristinapay-gateway-authorize-net' ), 'error' );
            return array( 'result' => 'fail' );
        }

        // Free version always charges immediately — capture_mode is
        // hardcoded to 'auth_capture' above, and there is no saved-card
        // vault, so this is the only real path.
        return $this->process_auth_capture( $order, $nonce, $data_descriptor );
    }

    // -----------------------------------------------------------------------
    // Auth + Capture (immediate charge) — used when capture_mode = auth_capture
    // -----------------------------------------------------------------------
    private function process_auth_capture( $order, $nonce, $data_descriptor ) {
        $order_id  = $order->get_id();
        $api_url   = $this->testmode ? self::SANDBOX_URL : self::LIVE_URL;

        $request_data = array(
            'createTransactionRequest' => array(
                'merchantAuthentication' => array(
                    'name'           => $this->login_id,
                    'transactionKey' => $this->transaction_key,
                ),
                'transactionRequest' => array(
                    'transactionType' => 'authCaptureTransaction',
                    'amount'          => $order->get_total(),
                    'payment'         => array(
                        'opaqueData' => array(
                            'dataDescriptor' => $data_descriptor,
                            'dataValue'      => $nonce,
                        ),
                    ),
                    'order' => array(
                        'invoiceNumber' => $order_id,
                        'description'   => 'Order #' . $order_id,
                    ),
                    'billTo' => array(
                        'firstName' => substr( $order->get_billing_first_name(), 0, 50 ),
                        'lastName'  => substr( $order->get_billing_last_name(), 0, 50 ),
                        'address'   => substr( trim( $order->get_billing_address_1() . ' ' . $order->get_billing_address_2() ), 0, 60 ),
                        'city'      => substr( $order->get_billing_city(), 0, 40 ),
                        'state'     => substr( $order->get_billing_state(), 0, 40 ),
                        'zip'       => substr( $order->get_billing_postcode(), 0, 20 ),
                        'country'   => substr( $order->get_billing_country(), 0, 60 ),
                        'email'     => $order->get_billing_email(),
                    ),
                ),
            ),
        );

        $response_raw = wp_remote_post( $api_url, array(
            'headers' => array( 'Content-Type' => 'application/json' ),
            'body'    => json_encode( $request_data ),
            'timeout' => 45,
        ) );

        if ( is_wp_error( $response_raw ) ) {
            wc_add_notice( $response_raw->get_error_message(), 'error' );
            $order->update_status( 'failed', 'API error: ' . $response_raw->get_error_message() );
            return array( 'result' => 'fail' );
        }

        $raw_body = wp_remote_retrieve_body( $response_raw );
        // Strip the actual 3-byte UTF-8 BOM sequence Authorize.net sometimes
        // sends, and control characters only — NOT the 0x80-0xFF range, which
        // corrupts legitimate UTF-8 (e.g. accented characters in AVS messages).
        $body     = preg_replace( '/^\xEF\xBB\xBF/', '', $raw_body );
        $body     = preg_replace( '/[\x00-\x1F]/', '', $body );
        $response = json_decode( $body, true );

        if ( isset( $response['transactionResponse']['transId'] ) &&
             isset( $response['transactionResponse']['responseCode'] ) &&
             $response['transactionResponse']['responseCode'] == '1' ) {

            $trans_id = $response['transactionResponse']['transId'];
            $order->update_meta_data( '_authnet_charge_captured', 'yes' );
            $order->set_transaction_id( $trans_id );
            $order->payment_complete( $trans_id );
            $order->add_order_note( sprintf( 'Authorize.net charge completed — $%s (Transaction ID: %s)', $order->get_total(), $trans_id ) );
            $order->save();

            WC()->cart->empty_cart();

            return array(
                'result'   => 'success',
                'redirect' => $this->get_return_url( $order ),
            );
        }

        $error_msg = isset( $response['transactionResponse']['errors'][0]['errorText'] )
            ? $response['transactionResponse']['errors'][0]['errorText']
            : ( isset( $response['messages']['message'][0]['text'] ) ? $response['messages']['message'][0]['text'] : 'Transaction failed' );

        wc_add_notice( $error_msg, 'error' );
        $order->update_status( 'failed', 'Payment declined: ' . $error_msg );
        return array( 'result' => 'fail' );
    }

    // -----------------------------------------------------------------------
    // Refunds are a Pro feature. Free version does not declare 'refunds' in
    // $this->supports, so WooCommerce won't show the refund button for this
    // gateway — this stub exists only as a safety net if called directly.
    // -----------------------------------------------------------------------
    public function process_refund( $order_id, $amount = null, $reason = '' ) {
        return new WP_Error( 'not_supported', __( 'Automatic refunds are not supported by this gateway. Please refund manually in your Authorize.net dashboard.', 'kristinapay-gateway-authorize-net' ) );
    }
}
