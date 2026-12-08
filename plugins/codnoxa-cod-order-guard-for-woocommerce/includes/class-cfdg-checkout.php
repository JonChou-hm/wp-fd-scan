<?php
/**
 * Checkout protection for Classic Checkout and WooCommerce Checkout Blocks (Store API).
 *
 * Enforces duplicate cooldowns, smart COD restrictions, COD amount limits, blocklist rules,
 * and automatic per-order fraud risk scoring.
 *
 * @package CODFraudDuplicateOrderGuardForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles checkout validation, COD availability filtering, and order risk scoring.
 *
 * @since 1.0.0
 */
class CFDG_Checkout {

	/**
	 * Cached COD restriction message for the current checkout render.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $cod_restriction_notice = '';

	/**
	 * Order IDs already processed in the current request.
	 *
	 * @since 1.0.0
	 * @var array<int, bool>
	 */
	private $processed_orders = array();

	/**
	 * Whether billing_phone was supplied in the current update_order_review payload.
	 *
	 * @since 1.0.0
	 * @var bool
	 */
	private $has_posted_review_phone = false;

	/**
	 * Sanitized billing_phone from the current update_order_review payload.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $posted_review_phone = '';

	/**
	 * Whether billing_email was supplied in the current update_order_review payload.
	 *
	 * @since 1.0.0
	 * @var bool
	 */
	private $has_posted_review_email = false;

	/**
	 * Sanitized billing_email from the current update_order_review payload.
	 *
	 * @since 1.0.0
	 * @var string
	 */
	private $posted_review_email = '';

	/**
	 * Constructor. Registers checkout hooks.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_checkout_assets' ) );

		// Capture live billing phone/email during Classic Checkout AJAX review refreshes.
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'capture_order_review_contact' ), 5, 1 );

		// Smart COD availability hiding & live inline notice fragment on Classic Checkout.
		add_filter( 'woocommerce_available_payment_gateways', array( $this, 'filter_available_payment_gateways' ), 20 );
		add_action( 'woocommerce_review_order_before_payment', array( $this, 'render_cod_restriction_notice' ), 15 );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'filter_order_review_fragments' ), 20 );

		// Server-side validation (Classic Checkout & Checkout Blocks / Store API).
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_classic_checkout' ), 20, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'validate_store_api_checkout' ), 20, 2 );

		// Order risk scoring at creation (Classic & Blocks).
		add_action( 'woocommerce_checkout_order_created', array( $this, 'score_new_order' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'score_new_order' ), 20, 1 );
	}

	/**
	 * Enqueue frontend checkout CSS and JS conditionally on the Checkout page only.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function enqueue_checkout_assets() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}

		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' ) ) {
			return;
		}

		wp_enqueue_style(
			'cfdg-checkout',
			CFDG_PLUGIN_URL . 'assets/css/cfdg-checkout.css',
			array(),
			CFDG_VERSION
		);

		wp_enqueue_script(
			'cfdg-checkout',
			CFDG_PLUGIN_URL . 'assets/js/cfdg-checkout.js',
			array( 'jquery' ),
			CFDG_VERSION,
			true
		);
	}

	/**
	 * Capture freshly typed billing phone and email from WooCommerce's verified update_order_review payload.
	 *
	 * Ensures live form edits take precedence over stale WC()->customer session values.
	 *
	 * @since 1.0.0
	 * @param string $post_data Serialized checkout form query string passed by WooCommerce core.
	 * @return void
	 */
	public function capture_order_review_contact( $post_data ) {
		$parsed = array();
		wp_parse_str( (string) $post_data, $parsed );

		if ( ! is_array( $parsed ) ) {
			return;
		}

		if ( array_key_exists( 'billing_phone', $parsed ) ) {
			$this->has_posted_review_phone = true;
			$this->posted_review_phone     = sanitize_text_field( (string) $parsed['billing_phone'] );
		}

		if ( array_key_exists( 'billing_email', $parsed ) ) {
			$this->has_posted_review_email = true;
			$this->posted_review_email     = sanitize_email( (string) $parsed['billing_email'] );
		}

		$this->cod_restriction_notice = '';
	}

	/**
	 * Hide Cash on Delivery gracefully on checkout when a COD restriction rule applies.
	 *
	 * @since 1.0.0
	 * @param array<string, WC_Payment_Gateway> $available_gateways Enabled payment gateways.
	 * @return array<string, WC_Payment_Gateway>
	 */
	public function filter_available_payment_gateways( $available_gateways ) {
		if ( ! is_array( $available_gateways ) || ! isset( $available_gateways['cod'] ) ) {
			return $available_gateways;
		}

		if ( is_admin() && ! wp_doing_ajax() ) {
			return $available_gateways;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return $available_gateways;
		}

		if ( ! function_exists( 'is_checkout' ) || ( ! is_checkout() && ! ( defined( 'WOOCOMMERCE_CHECKOUT' ) && WOOCOMMERCE_CHECKOUT ) ) ) {
			return $available_gateways;
		}

		if ( did_action( 'woocommerce_before_checkout_process' ) > 0 || did_action( 'woocommerce_checkout_process' ) > 0 ) {
			return $available_gateways;
		}

		$context = $this->get_current_session_context();
		$check   = CFDG_Risk_Engine::evaluate_cod_availability( $context );

		if ( ! empty( $check['restricted'] ) ) {
			$this->cod_restriction_notice = (string) $check['message'];
			unset( $available_gateways['cod'] );
		} else {
			$this->cod_restriction_notice = '';
		}

		return $available_gateways;
	}

	/**
	 * Build the persistent wrapper markup for the inline COD restriction notice.
	 *
	 * Keeping the outer wrapper present lets WooCommerce's update_order_review fragment swap
	 * dynamically insert, update, or clear the notice without reloading the page.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	private function get_cod_restriction_notice_markup() {
		$context = $this->get_current_session_context();
		$check   = CFDG_Risk_Engine::evaluate_cod_availability( $context );
		$notice  = ! empty( $check['restricted'] ) ? trim( (string) $check['message'] ) : '';

		$this->cod_restriction_notice = $notice;

		if ( '' === $notice ) {
			return '<div class="cfdg-checkout-notice-wrap"></div>';
		}

		return sprintf(
			'<div class="cfdg-checkout-notice-wrap"><div class="cfdg-checkout-notice" role="alert">%s</div></div>',
			wp_kses_post( $notice )
		);
	}

	/**
	 * Display the inline notice wrapper above the payment methods on Classic Checkout.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function render_cod_restriction_notice() {
		$allowed_html         = wp_kses_allowed_html( 'post' );
		$allowed_html['div']  = array_merge(
			isset( $allowed_html['div'] ) && is_array( $allowed_html['div'] ) ? $allowed_html['div'] : array(),
			array(
				'class' => true,
				'role'  => true,
			)
		);

		echo wp_kses( $this->get_cod_restriction_notice_markup(), $allowed_html );
	}

	/**
	 * Refresh the inline COD restriction notice fragment during Classic Checkout AJAX updates.
	 *
	 * @since 1.0.0
	 * @param array<string, string> $fragments Existing checkout AJAX fragments.
	 * @return array<string, string>
	 */
	public function filter_order_review_fragments( $fragments ) {
		if ( ! is_array( $fragments ) ) {
			$fragments = array();
		}

		$fragments['.cfdg-checkout-notice-wrap'] = $this->get_cod_restriction_notice_markup();

		return $fragments;
	}

	/**
	 * Build checkout context from live update_order_review fields and WooCommerce session.
	 *
	 * @since 1.0.0
	 * @return array<string, mixed>
	 */
	private function get_current_session_context() {
		$phone      = '';
		$email      = '';
		$cart_total = 0.0;

		if ( function_exists( 'WC' ) && WC() ) {
			if ( WC()->customer ) {
				$phone = (string) WC()->customer->get_billing_phone();
				$email = (string) WC()->customer->get_billing_email();
			}

			if ( WC()->cart ) {
				$cart_total = (float) WC()->cart->get_total( 'edit' );
				if ( $cart_total <= 0 ) {
					$cart_total = (float) WC()->cart->get_subtotal();
				}
			}
		}

		if ( $this->has_posted_review_phone ) {
			$phone = $this->posted_review_phone;
		}

		if ( $this->has_posted_review_email ) {
			$email = $this->posted_review_email;
		}

		return array(
			'phone'      => $phone,
			'email'      => $email,
			'ip'         => CFDG_Plugin::get_client_ip(),
			'cart_total' => $cart_total,
		);
	}

	/**
	 * Enforce server-side fraud and duplicate order checks on Classic Checkout submission.
	 *
	 * @since 1.0.0
	 * @param array<string, mixed> $data   Posted checkout data.
	 * @param WP_Error             $errors Checkout validation error object.
	 * @return void
	 */
	public function validate_classic_checkout( $data, $errors ) {
		if ( ! is_object( $errors ) || ! method_exists( $errors, 'add' ) ) {
			return;
		}

		$cart_total = ( function_exists( 'WC' ) && WC() && WC()->cart ) ? (float) WC()->cart->get_total( 'edit' ) : 0.0;

		$context = array(
			'phone'          => isset( $data['billing_phone'] ) ? sanitize_text_field( (string) $data['billing_phone'] ) : '',
			'email'          => isset( $data['billing_email'] ) ? sanitize_email( (string) $data['billing_email'] ) : '',
			'ip'             => CFDG_Plugin::get_client_ip(),
			'payment_method' => isset( $data['payment_method'] ) ? sanitize_key( (string) $data['payment_method'] ) : '',
			'cart_total'     => $cart_total,
		);

		$result = CFDG_Risk_Engine::evaluate_checkout( $context );

		if ( empty( $result['allowed'] ) ) {
			CFDG_Plugin::add_log_entry(
				array(
					'rule'       => $result['rule'],
					'action'     => $result['action'],
					'phone'      => $context['phone'],
					'email'      => $context['email'],
					'ip'         => $context['ip'],
					'cart_total' => $context['cart_total'],
					'reason'     => $result['reason'],
				)
			);

			$message = '' !== trim( (string) $result['message'] )
				? wp_strip_all_tags( (string) $result['message'] )
				: __( 'This order cannot be completed with the selected payment method. Please review your details or choose another payment option.', 'codnoxa-cod-order-guard-for-woocommerce' );

			$errors->add( 'cfdg_' . sanitize_key( (string) $result['rule'] ), $message );
		}
	}

	/**
	 * Enforce server-side fraud and duplicate order checks on WooCommerce Checkout Blocks / Store API.
	 *
	 * @since 1.0.0
	 * @param WC_Order        $order   Order being created/updated by Store API.
	 * @param WP_REST_Request $request REST API request object.
	 * @return void
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When blocked by a guard rule.
	 */
	public function validate_store_api_checkout( $order, $request ) {
		if ( ! class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) || ! is_a( $order, 'WC_Order' ) ) {
			return;
		}

		$payment_method = ( is_object( $request ) && method_exists( $request, 'get_param' ) && $request->get_param( 'payment_method' ) )
			? sanitize_key( (string) $request->get_param( 'payment_method' ) )
			: sanitize_key( (string) $order->get_payment_method() );

		$context = array(
			'phone'            => (string) $order->get_billing_phone(),
			'email'            => (string) $order->get_billing_email(),
			'ip'               => '' !== (string) $order->get_customer_ip_address() ? (string) $order->get_customer_ip_address() : CFDG_Plugin::get_client_ip(),
			'payment_method'   => $payment_method,
			'cart_total'       => (float) $order->get_total(),
			'exclude_order_id' => $order->get_id(),
		);

		$result = CFDG_Risk_Engine::evaluate_checkout( $context );

		if ( empty( $result['allowed'] ) ) {
			CFDG_Plugin::add_log_entry(
				array(
					'rule'       => $result['rule'],
					'action'     => $result['action'],
					'phone'      => $context['phone'],
					'email'      => $context['email'],
					'ip'         => $context['ip'],
					'cart_total' => $context['cart_total'],
					'reason'     => $result['reason'],
				)
			);

			$message = '' !== trim( (string) $result['message'] )
				? wp_strip_all_tags( (string) $result['message'] )
				: __( 'This order cannot be completed with the selected payment method. Please choose another payment option.', 'codnoxa-cod-order-guard-for-woocommerce' );

			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
				'cfdg_' . sanitize_key( (string) $result['rule'] ),
				esc_html( $message ),
				400
			);
		}
	}

	/**
	 * Record cooldown lock, index normalized phone, and score a newly placed order once.
	 *
	 * @since 1.0.0
	 * @param WC_Order $order Newly created WooCommerce order.
	 * @return void
	 */
	public function score_new_order( $order ) {
		if ( ! is_a( $order, 'WC_Order' ) ) {
			return;
		}

		$order_id = absint( $order->get_id() );
		if ( $order_id > 0 && isset( $this->processed_orders[ $order_id ] ) ) {
			return;
		}
		if ( $order_id > 0 ) {
			$this->processed_orders[ $order_id ] = true;
		}

		CFDG_Risk_Engine::record_cooldown_fingerprint( $order );
		CFDG_Plugin::index_order_phone( $order );

		$settings = CFDG_Plugin::get_settings();
		if ( empty( $settings['enable_risk_scoring'] ) ) {
			return;
		}

		if ( 'yes' === $order->get_meta( '_cfdg_risk_scored', true ) ) {
			return;
		}

		CFDG_Risk_Engine::score_and_save_order( $order );
	}
}
