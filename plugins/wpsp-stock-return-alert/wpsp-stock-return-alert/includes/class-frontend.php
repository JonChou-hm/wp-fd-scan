<?php
/**
 * Front-end rendering and the AJAX opt-in handler.
 *
 * @package WPSPStockReturnAlert
 */

declare(strict_types=1);

namespace WPSPStockReturnAlert;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the "Notify me" form on out-of-stock WooCommerce product pages
 * and handles the opt-in AJAX submission.
 *
 * @since 1.0.0
 */
class Frontend {

	/**
	 * Action name of the opt-in nonce.
	 *
	 * @since 1.4.2
	 * @var   string
	 */
	const NONCE_ACTION = 'wpsp_stock_return_alert_optin';

	/**
	 * Registers hooks.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function init_hooks(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'woocommerce_single_product_summary', array( $this, 'render_form' ), 31 );
		add_action( 'wp_ajax_wpsp_stock_return_alert_optin', array( $this, 'ajax_handle_optin' ) );
		add_action( 'wp_ajax_nopriv_wpsp_stock_return_alert_optin', array( $this, 'ajax_handle_optin' ) );
		add_action( 'wp_ajax_wpsp_stock_return_alert_nonce', array( $this, 'ajax_fresh_nonce' ) );
		add_action( 'wp_ajax_nopriv_wpsp_stock_return_alert_nonce', array( $this, 'ajax_fresh_nonce' ) );
	}

	/**
	 * Whether the form should render/enqueue for the current request — only
	 * on a single out-of-stock WooCommerce product page, with the feature enabled.
	 *
	 * @since  1.0.0
	 * @return bool
	 */
	private function should_render(): bool {
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'is_product' ) || ! is_product() ) {
			return false;
		}

		$settings = wp_parse_args( get_option( Config::OPTION_SETTINGS, array() ), Config::get_defaults() );
		if ( empty( $settings['enabled'] ) ) {
			return false;
		}

		$product = $this->get_current_product();

		return $product && ! $product->is_in_stock();
	}

	/**
	 * Resolves the product for the current request.
	 *
	 * WooCommerce's global $product isn't set yet when wp_enqueue_scripts
	 * fires, so the queried object is used instead.
	 *
	 * @since  1.0.0
	 * @return \WC_Product|null
	 */
	private function get_current_product(): ?\WC_Product {
		$product = wc_get_product( get_queried_object_id() );

		return $product instanceof \WC_Product ? $product : null;
	}

	/**
	 * Enqueues front-end CSS/JS on out-of-stock product pages only.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function enqueue_assets(): void {
		if ( ! $this->should_render() ) {
			return;
		}

		wp_enqueue_style( 'wpsp-stock-return-alert', plugins_url( 'assets/css/wpsp-stock-return-alert.css', WPSP_STOCK_RETURN_ALERT_FILE ), array(), WPSP_STOCK_RETURN_ALERT_VERSION );

		wp_enqueue_script( 'wpsp-stock-return-alert', plugins_url( 'assets/js/wpsp-stock-return-alert.js', WPSP_STOCK_RETURN_ALERT_FILE ), array(), WPSP_STOCK_RETURN_ALERT_VERSION, true );

		$product = $this->get_current_product();

		wp_add_inline_script(
			'wpsp-stock-return-alert',
			'window.WPSPStockReturnAlert = ' . wp_json_encode(
				array(
					'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
					'nonce'     => wp_create_nonce( self::NONCE_ACTION ),
					'productId' => $product->get_id(),
					'i18n'      => array(
						'invalidEmail' => esc_html__( 'Please enter a valid email address.', 'wpsp-stock-return-alert' ),
						'genericError' => esc_html__( 'Something went wrong. Please try again.', 'wpsp-stock-return-alert' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Renders the "Notify me" form.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function render_form(): void {
		if ( ! $this->should_render() ) {
			return;
		}

		$settings = wp_parse_args( get_option( Config::OPTION_SETTINGS, array() ), Config::get_defaults() );

		include plugin_dir_path( WPSP_STOCK_RETURN_ALERT_FILE ) . 'includes/views/notify-form.php';
	}

	/**
	 * Returns a fresh opt-in nonce for the requester's own cookies and session.
	 *
	 * The nonce printed in the page can stop matching the request: a page kept by a cache, a login or
	 * WooCommerce session that changed after the page loaded, a tab left open for a day. The script then asks
	 * for a new one and sends the opt-in again once, instead of showing a dead end.
	 *
	 * @since  1.4.2
	 * @return void
	 */
	public function ajax_fresh_nonce(): void {
		nocache_headers();
		wp_send_json_success( array( 'nonce' => wp_create_nonce( self::NONCE_ACTION ) ) );
	}

	/**
	 * Handles the AJAX opt-in submission.
	 *
	 * The endpoint is open to logged-out visitors, so the nonce is the check that the request comes from the
	 * form on this site's own page (and the script recovers from a stale one, see ajax_fresh_nonce()). The
	 * honeypot, the per-visitor limit and the per-address confirmation limit are what keep bots out.
	 *
	 * @since  1.0.0
	 * @since  1.4.2 Verifies a nonce.
	 * @return void
	 */
	public function ajax_handle_optin(): void {
		if (
			! isset( $_POST['nonce'] ) ||
			! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nonce'] ) ), self::NONCE_ACTION )
		) {
			wp_send_json_error(
				array(
					'message' => esc_html__( 'Security check failed. Please refresh the page and try again.', 'wpsp-stock-return-alert' ),
					'code'    => 'bad_nonce',
				),
				403
			);
		}

		$settings = wp_parse_args( get_option( Config::OPTION_SETTINGS, array() ), Config::get_defaults() );

		// A bot filled the hidden field: answer as if it worked, but store nothing.
		if ( Abuse_Guard::honeypot_filled( $_POST ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified above; only the presence of the field is read.
			wp_send_json_success( array( 'message' => $settings['double_optin'] ? $settings['confirm_message'] : $settings['success_message'] ) );
		}

		if ( Abuse_Guard::is_rate_limited() ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Too many requests. Please try again in a little while.', 'wpsp-stock-return-alert' ) ), 429 );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is verified at the top of this method.
		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$email      = Validator::validate_email( sanitize_email( wp_unslash( $_POST['email'] ?? '' ) ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! self::is_requestable( $product_id ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Invalid product.', 'wpsp-stock-return-alert' ) ), 400 );
		}

		if ( '' === $email ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Please enter a valid email address.', 'wpsp-stock-return-alert' ) ), 400 );
		}

		// A logged-in customer using their own account email has already proven the address.
		$current_user  = wp_get_current_user();
		$verified      = $current_user->exists() && 0 === strcasecmp( (string) $current_user->user_email, $email );
		$needs_confirm = ! empty( $settings['double_optin'] ) && ! $verified;

		// Everyone else gets the same answer whether or not the address is already listed, so the list cannot be probed.
		$neutral = $needs_confirm ? $settings['confirm_message'] : $settings['success_message'];

		$result = Subscription::add_request( $product_id, $email, $needs_confirm, $settings );

		if ( 'mail_error' === $result ) {
			wp_send_json_error( array( 'message' => esc_html__( 'We could not send the confirmation email. Please try again later.', 'wpsp-stock-return-alert' ) ), 500 );
		}

		if ( 'error' === $result ) {
			wp_send_json_error( array( 'message' => esc_html__( 'We could not save your address. Please try again.', 'wpsp-stock-return-alert' ) ), 500 );
		}

		wp_send_json_success( array( 'message' => ( 'already' === $result && $verified ) ? $settings['already_subscribed_message'] : $neutral ) );
	}

	/**
	 * Whether visitors may ask to be told about this product.
	 *
	 * The product has to be a real, published, public product and not a variation. Without this a request
	 * could name a draft product (and get its name emailed to a stranger in the confirmation) or a
	 * variation, which is never announced on its own here.
	 *
	 * @since  1.4.1
	 * @param  int $product_id Product ID from the request.
	 * @return bool
	 */
	public static function is_requestable( int $product_id ): bool {
		if ( ! $product_id || ! function_exists( 'wc_get_product' ) ) {
			return false;
		}

		$product = wc_get_product( $product_id );

		return $product instanceof \WC_Product && ! $product instanceof \WC_Product_Variation && 'publish' === $product->get_status() && ! post_password_required( $product_id );
	}
}
