<?php
/**
 * Scan & Pay Payment Gateway Class
 *
 * Implements WooCommerce payment gateway for classic and Blocks checkout.
 *
 * @package ScanAndPayWoo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main gateway class.
 */
class ScanPay_Gateway extends WC_Payment_Gateway {

	/**
	 * Scan & Pay API base URL.
	 *
	 * @var string
	 */
	private $api_base;

	/**
	 * Merchant ID.
	 *
	 * @var string
	 */
	private $merchant_id;

	/**
	 * Webhook secret for HMAC verification.
	 *
	 * @var string
	 */
	private $webhook_secret;

	/**
	 * API shared secret for authenticating WooCommerce → Scan & Pay calls.
	 *
	 * @var string
	 */
	private $api_secret;

	/**
	 * Debug mode.
	 *
	 * @var bool
	 */
	private $debug_mode;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'scanpay';
		$this->method_title       = __( 'Scan & Pay', 'scan-and-pay-woo' );
		$this->method_description = __( 'Accept PayID payments with real-time verification via QR code.', 'scan-and-pay-woo' );
		$this->has_fields         = false;

		// Supported features.
		$this->supports = array(
			'products',
		);

		// Load settings.
		$this->init_form_fields();
		$this->init_settings();

		// Get setting values.
		$this->enabled        = $this->get_option( 'enabled' );
		$this->title          = $this->get_option( 'title' );
		$this->description    = $this->get_option( 'description' );
		$this->api_base       = untrailingslashit( $this->get_option( 'api_base' ) );
		$this->merchant_id    = $this->get_option( 'merchant_id' );
		$this->webhook_secret = $this->get_option( 'webhook_secret' );
		$this->api_secret     = $this->get_option( 'api_secret' );
		$this->debug_mode     = 'yes' === $this->get_option( 'debug_mode' );

		// Hooks.
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_admin_field_scanpay_connection_button', array( $this, 'render_connection_button' ) );
		add_action( 'woocommerce_admin_field_scanpay_installation_video', array( $this, 'render_installation_video' ) );
	}

	/**
	 * Get payment gateway icon with clean text display.
	 *
	 * Layout: [Radio Button] → [Text: "Scan & Pay"]
	 *
	 * @return string HTML markup for gateway icon.
	 */
	public function get_icon() {
		$label = esc_html__( 'Scan & Pay', 'scan-and-pay-woo' );

		$html = sprintf(
			'<span class="scanpay-gateway-container"><span class="scanpay-gateway-text">%s</span></span>',
			$label
		);

		return apply_filters( 'woocommerce_gateway_icon', $html, $this->id );
	}

	/**
	 * Initialize form fields for gateway settings.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'installation_section'   => array(
				'title'       => __( 'Installation Guide', 'scan-and-pay-woo' ),
				'type'        => 'title',
				'description' => __( 'Watch the video below to learn how to install and configure Scan & Pay.', 'scan-and-pay-woo' ),
			),
			'installation_video_url' => array(
				'title'       => __( 'Installation Video', 'scan-and-pay-woo' ),
				'type'        => 'text',
				'default'     => 'https://www.youtube.com/watch?v=xw1xEp2M2tc',
				'custom_attributes' => array(
					'readonly' => 'readonly',
				),
			),
			'installation_video'     => array(
				'type' => 'scanpay_installation_video',
			),
			'enabled'                => array(
				'title'   => __( 'Enable/Disable', 'scan-and-pay-woo' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable Scan & Pay Gateway', 'scan-and-pay-woo' ),
				'default' => 'no',
			),
			'title'                  => array(
				'title'       => __( 'Title', 'scan-and-pay-woo' ),
				'type'        => 'text',
				'description' => __( 'Payment method title that the customer sees at checkout.', 'scan-and-pay-woo' ),
				'default'     => __( 'Scan & Pay', 'scan-and-pay-woo' ),
				'desc_tip'    => true,
			),
			'description'            => array(
				'title'       => __( 'Description', 'scan-and-pay-woo' ),
				'type'        => 'textarea',
				'description' => __( 'Description that the customer sees during checkout.', 'scan-and-pay-woo' ),
				'default'     => __( 'Pay securely via Scan & Pay. You will see a QR code after placing your order.', 'scan-and-pay-woo' ),
				'desc_tip'    => true,
			),
			'connection_section'     => array(
				'title'       => __( 'API Connection', 'scan-and-pay-woo' ),
				'type'        => 'title',
				'description' => __( 'Configure your Scan & Pay API connection.', 'scan-and-pay-woo' ),
			),
			'api_base'               => array(
				'title'       => __( 'API Base URL', 'scan-and-pay-woo' ),
				'type'        => 'text',
				'description' => __( 'Your Scan & Pay API endpoint (e.g., https://api.scanandpay.com.au)', 'scan-and-pay-woo' ),
				'default'     => '',
				'desc_tip'    => true,
				'placeholder' => 'https://api.scanandpay.com.au',
			),
			'merchant_id'            => array(
				'title'       => __( 'Merchant ID', 'scan-and-pay-woo' ),
				'type'        => 'text',
				'description' => __( 'Your unique Scan & Pay merchant identifier.', 'scan-and-pay-woo' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'merchant_name'          => array(
				'title'       => __( 'Merchant Name', 'scan-and-pay-woo' ),
				'type'        => 'text',
				'description' => __( 'Your business name, sent with each payment.', 'scan-and-pay-woo' ),
				'default'     => get_bloginfo( 'name' ),
				'desc_tip'    => true,
			),
			'api_secret'             => array(
				'title'       => __( 'API Shared Secret', 'scan-and-pay-woo' ),
				'type'        => 'password',
				'description' => __( 'Shared secret for authenticating API calls between WooCommerce and Scan & Pay. Must start with <code>sp_api_</code>.', 'scan-and-pay-woo' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'webhook_secret'         => array(
				'title'       => __( 'Webhook Secret', 'scan-and-pay-woo' ),
				'type'        => 'password',
				'description' => __( 'Shared secret for HMAC verification of payment webhooks from Scan & Pay.', 'scan-and-pay-woo' ),
				'default'     => '',
				'desc_tip'    => true,
			),
			'connection_test_button' => array(
				'title' => __( 'Connection Test', 'scan-and-pay-woo' ),
				'type'  => 'scanpay_connection_button',
			),
			'advanced_section'       => array(
				'title'       => __( 'Advanced Settings', 'scan-and-pay-woo' ),
				'type'        => 'title',
				'description' => __( 'Additional configuration options.', 'scan-and-pay-woo' ),
			),
			'debug_mode'             => array(
				'title'       => __( 'Debug Mode', 'scan-and-pay-woo' ),
				'type'        => 'checkbox',
				'label'       => __( 'Enable verbose logging for troubleshooting', 'scan-and-pay-woo' ),
				'description' => __( 'Logs will be available in WooCommerce > Status > Logs. Only enable for debugging.', 'scan-and-pay-woo' ),
				'default'     => 'no',
				'desc_tip'    => true,
			),
			'webhook_url_display'    => array(
				'title'       => __( 'Webhook URL', 'scan-and-pay-woo' ),
				'type'        => 'title',
				'description' => sprintf(
					'<code>%s</code><br><small>%s</small>',
					esc_url( rest_url( 'scanpay/v1/payment-confirmed' ) ),
					esc_html__( 'Configure this URL in your Scan & Pay merchant dashboard to receive payment confirmations.', 'scan-and-pay-woo' )
				),
			),
		);
	}

	/**
	 * Check if gateway is available for use.
	 *
	 * @return bool
	 */
	public function is_available() {
		if ( 'yes' !== $this->enabled ) {
			return false;
		}

		// Check required settings.
		if ( empty( $this->api_base ) || empty( $this->merchant_id ) || empty( $this->api_secret ) || empty( $this->webhook_secret ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Render custom connection test button field.
	 */
	public function render_connection_button() {
		echo '<tr valign="top">';
		echo '<th scope="row" class="titledesc">';
		echo esc_html__( 'Connection Test', 'scan-and-pay-woo' );
		echo '</th>';
		echo '<td class="forminp">';
		echo '<button type="button" class="button button-secondary" id="scanpay-test-connection">';
		echo esc_html__( 'Test Connection', 'scan-and-pay-woo' );
		echo '</button>';
		echo '<div id="scanpay-test-output" style="margin-top:10px;"></div>';
		echo '</td>';
		echo '</tr>';
	}

	/**
	 * Render installation video iframe.
	 */
	public function render_installation_video() {
		// Use official installation video
		$embed_url = 'https://www.youtube.com/embed/xw1xEp2M2tc?vq=hd720';

		echo '<tr valign="top">';
		echo '<td colspan="2" style="padding: 0;">';
		echo '<div style="position: relative; padding-bottom: 56.25%; height: 0; overflow: hidden; max-width: 100%; background: #000;">';
		echo '<iframe src="' . esc_url( $embed_url ) . '" ';
		echo 'style="position: absolute; top: 0; left: 0; width: 100%; height: 100%;" ';
		echo 'frameborder="0" ';
		echo 'allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" ';
		echo 'allowfullscreen>';
		echo '</iframe>';
		echo '</div>';
		echo '</td>';
		echo '</tr>';
	}

	/**
	 * Process payment for an order.
	 *
	 * @param int $order_id Order ID.
	 * @return array Redirect result.
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			ScanPay_Logger::error( 'process_payment: Invalid order', array( 'order_id' => $order_id ) );
			wc_add_notice( __( 'Order not found. Please try again.', 'scan-and-pay-woo' ), 'error' );
			return array( 'result' => 'failure' );
		}

		ScanPay_Logger::debug(
			'Processing payment',
			array(
				'order_id' => $order_id,
				'total'    => $order->get_total(),
				'currency' => $order->get_currency(),
			)
		);

		// Get API client.
		$client = scanpay_woo_get_api_client();
		if ( is_wp_error( $client ) ) {
			wc_add_notice( $client->get_error_message(), 'error' );
			return array( 'result' => 'failure' );
		}

		try {
			// Call SDK to create payment session.
			$session = $client->sessions->create(
				(int) round( (float) $order->get_total() * 100 ),
				(string) $order_id,
				null, // No merchant PayID is needed.
				$this->get_option( 'merchant_name' ),
				sprintf( 'Order #%s', $order->get_order_number() ),
				'woocommerce',
				$order->get_currency()
			);

			$payment_session_id = $session->sessionId;
			$qr_url             = $session->qrUrl;

			ScanPay_Logger::debug( 'Session created via SDK', array( 'sessionId' => $payment_session_id ) );

		} catch ( \Exception $e ) {
			ScanPay_Logger::error(
				'createPaymentSession failed',
				array(
					'error_message' => $e->getMessage(),
					'order_id'      => $order_id,
				)
			);

			wc_add_notice(
				sprintf(
					/* translators: %s: Error message from SDK */
					__( 'Payment initialization failed: %s.', 'scan-and-pay-woo' ),
					$e->getMessage()
				),
				'error'
			);

			return array(
				'result'   => 'failure',
				'redirect' => '',
			);
		}

		// Store session metadata.
		$order->update_meta_data( '_scanpay_session_id', $payment_session_id );
		$order->update_meta_data( '_scanpay_qr_url', $qr_url );
		$order->update_meta_data( '_scanpay_created_at', time() );
		$order->save();

		// Set order to pending payment.
		// Using 'pending' instead of 'on-hold' ensures proper stock reduction.
		$order->update_status(
			'pending',
			__( 'Awaiting Scan & Pay payment confirmation.', 'scan-and-pay-woo' )
		);

		ScanPay_Logger::info(
			'Payment session created',
			array(
				'order_id'           => $order_id,
				'payment_session_id' => $payment_session_id,
			)
		);

		// Reduce stock levels (WooCommerce handles this automatically for 'pending' status).
		wc_reduce_stock_levels( $order_id );

		// Empty cart.
		WC()->cart->empty_cart();

		// Redirect to custom payment page (not thank-you page).
		$payment_url = add_query_arg(
			array(
				'order_id' => $order_id,
				'key'      => $order->get_order_key(),
			),
			home_url( '/scanpay-pay/' )
		);

		return array(
			'result'   => 'success',
			'redirect' => $payment_url,
		);
	}

	/**
	 * Get gateway setting value.
	 *
	 * @param string $key Setting key.
	 * @return mixed Setting value.
	 */
	public function get_gateway_setting( $key ) {
		return $this->get_option( $key );
	}
}
