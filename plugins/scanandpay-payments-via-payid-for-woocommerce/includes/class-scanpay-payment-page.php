<?php
/**
 * Scan & Pay Payment Page Handler
 *
 * Handles the custom /scanpay-pay/ payment page shown after checkout.
 *
 * @package ScanAndPayWoo
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Payment page handler class.
 */
class ScanPay_Payment_Page {

	/**
	 * Initialize payment page functionality.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rule' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_payment_page' ) );
		add_filter( 'query_vars', array( __CLASS__, 'add_query_vars' ) );
		add_shortcode( 'scanpay_payment_page', array( __CLASS__, 'render_shortcode' ) );

		// Hook into woocommerce_thankyou to inject QR code when the standard template is used.
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'render_payment_page' ), 5 );

		// Flush rewrite rules on init if they are not set (one-time check).
		// This ensures /scanpay-pay/ works even after manual file updates.
		if ( ! get_option( 'scanpay_rules_flushed_v114' ) ) {
			add_action( 'init', 'flush_rewrite_rules', 20 );
			update_option( 'scanpay_rules_flushed_v114', time() );
		}
	}

	/**
	 * Render payment page content.
	 * Triggered by woocommerce_thankyou hook.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function render_payment_page( $order_id ) {
		if ( ! $order_id ) {
			return;
		}

		$order = wc_get_order( $order_id );
		if ( ! $order || 'scanpay' !== $order->get_payment_method() ) {
			return;
		}

		// Only show payment page if order is pending/on-hold.
		if ( ! in_array( $order->get_status(), array( 'pending', 'on-hold' ), true ) ) {
			return;
		}

		// Check if already paid.
		if ( $order->is_paid() ) {
			return;
		}

		echo do_shortcode( '[scanpay_payment_page order_id="' . $order_id . '"]' );
	}

	/**
	 * Get payment page heading text.
	 * Single source of truth for the heading, filterable by themes/plugins.
	 *
	 * @return string Heading text.
	 */
	private static function get_heading_text() {
		$heading = __( 'Scan & Pay', 'scan-and-pay-woo' );
		return apply_filters( 'scanpay_payment_heading', $heading );
	}

	/**
	 * Add rewrite rule for /scanpay-pay/ endpoint.
	 * Maps /scanpay-pay/ to index.php?scanpay_pay=1
	 */
	public static function add_rewrite_rule() {
		add_rewrite_rule( '^scanpay-pay/?$', 'index.php?scanpay_pay=1', 'top' );
	}

	/**
	 * Add custom query vars.
	 *
	 * @param array $vars Query vars.
	 * @return array Modified query vars.
	 */
	public static function add_query_vars( $vars ) {
		$vars[] = 'scanpay_pay';
		return $vars;
	}

	/**
	 * Handle payment page request via rewrite rule.
	 * Renders the payment page when scanpay_pay query var is set.
	 */
	public static function handle_payment_page() {
		// Check if this is a scanpay-pay request.
		// Robust check: check query var OR check request URI as fallback.
		$is_scanpay_pay = get_query_var( 'scanpay_pay' );
		if ( ! $is_scanpay_pay && isset( $_SERVER['REQUEST_URI'] ) ) {
			if ( false !== strpos( $_SERVER['REQUEST_URI'], '/scanpay-pay/' ) ) {
				$is_scanpay_pay = true;
			}
		}

		if ( ! $is_scanpay_pay ) {
			return;
		}

		// Set 200 status and prevent caching.
		status_header( 200 );
		nocache_headers();

		// Get and validate order parameters.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Order key provides security verification.
		$order_id  = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Order key provides security verification.
		$order_key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';

		if ( ! $order_id ) {
			wp_die( esc_html__( 'Invalid order ID.', 'scan-and-pay-woo' ) );
		}

		$order = wc_get_order( $order_id );

		if ( ! $order || $order->get_order_key() !== $order_key ) {
			wp_die( esc_html__( 'Order not found or invalid access key.', 'scan-and-pay-woo' ) );
		}

		// Use standard theme header and footer for full page context.
		get_header();

		echo '<div class="woocommerce scanpay-custom-payment-page" style="max-width: 1200px; width: 100%; margin: 0 auto; padding: 20px; box-sizing: border-box;">';

		// Enqueue payment assets and render payment content.
		self::enqueue_payment_assets( $order );
		self::render_payment_content( $order );

		echo '</div>';

		get_footer();
		exit;
	}

	/**
	 * Shortcode handler for [scanpay_payment_page].
	 * Can be used in a WP page or called directly via template_redirect.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Payment page HTML.
	 */
	public static function render_shortcode( $atts = array() ) {
		// Get order ID from attributes or URL.
		$atts = shortcode_atts( array(
			'order_id' => 0,
		), $atts );

		$order_id = absint( $atts['order_id'] );

		if ( ! $order_id ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Order key provides security verification.
			$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Order key provides security verification.
		$order_key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';

		if ( ! $order_id ) {
			return '<div class="woocommerce"><p class="woocommerce-error">' . esc_html__( 'Invalid order ID.', 'scan-and-pay-woo' ) . '</p></div>';
		}

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return '<div class="woocommerce"><p class="woocommerce-error">' . esc_html__( 'Order not found.', 'scan-and-pay-woo' ) . '</p></div>';
		}

		// Verify order key only if it's provided (security for URL-based access).
		if ( ! empty( $order_key ) && $order->get_order_key() !== $order_key ) {
			return '<div class="woocommerce"><p class="woocommerce-error">' . esc_html__( 'Invalid order key.', 'scan-and-pay-woo' ) . '</p></div>';
		}

		// Verify payment method.
		if ( 'scanpay' !== $order->get_payment_method() ) {
			return '<div class="woocommerce"><p class="woocommerce-error">' . esc_html__( 'Invalid payment method.', 'scan-and-pay-woo' ) . '</p></div>';
		}

		// Check if order is already paid.
		if ( $order->is_paid() ) {
			$thank_you_url = $order->get_checkout_order_received_url();
			return '<div class="woocommerce"><p class="woocommerce-info">' .
				esc_html__( 'This order has already been paid.', 'scan-and-pay-woo' ) .
				' <a href="' . esc_url( $thank_you_url ) . '">' .
				esc_html__( 'View order details', 'scan-and-pay-woo' ) .
				'</a></p></div>';
		}

		// Only show payment page if order is pending/on-hold.
		if ( ! in_array( $order->get_status(), array( 'pending', 'on-hold' ), true ) ) {
			return '<div class="woocommerce"><p class="woocommerce-info">' . esc_html__( 'Order status has changed. Please check your order details.', 'scan-and-pay-woo' ) . '</p></div>';
		}

		// Enqueue required scripts and styles.
		self::enqueue_payment_assets( $order );

		// Buffer the payment page output.
		ob_start();
		self::render_payment_content( $order );
		return ob_get_clean();
	}

	/**
	 * Enqueue payment page assets.
	 *
	 * @param WC_Order $order Order object.
	 */
	private static function enqueue_payment_assets( $order ) {
		$order_id = $order->get_id();

		wp_enqueue_script( 'jquery' );

		// Enqueue polling script for real-time updates.
		wp_enqueue_script(
			'scanpay-woo-payment-poll',
			SCANPAY_WOO_PLUGIN_URL . 'assets/js/payment-poll.js',
			array( 'jquery' ),
			SCANPAY_WOO_VERSION,
			true
		);

		wp_localize_script(
			'scanpay-woo-payment-poll',
			'ScanPayPayment',
			array(
				'ajax_url'      => admin_url( 'admin-ajax.php' ),
				'order_id'      => $order_id,
				'order_key'     => $order->get_order_key(),
				'nonce'         => wp_create_nonce( 'scanpay_check_status_' . $order_id ),
				'interval'      => 3000,
				'redirect_url'  => $order->get_checkout_order_received_url(),
			)
		);

		// Enqueue QR code fetching script.
		wp_enqueue_script(
			'scanpay-woo-payment-qr',
			SCANPAY_WOO_PLUGIN_URL . 'assets/js/thankyou-qr.js',
			array( 'jquery', 'scanpay-woo-payment-poll' ),
			SCANPAY_WOO_VERSION,
			true
		);

		wp_localize_script(
			'scanpay-woo-payment-qr',
			'ScanPayThankYouQr',
			array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'order_id' => $order_id,
				'nonce'    => wp_create_nonce( 'scanpay_get_qr_' . $order_id ),
			)
		);

		// Enqueue frontend CSS.
		wp_enqueue_style(
			'scanpay-woo-frontend',
			SCANPAY_WOO_PLUGIN_URL . 'assets/css/frontend.css',
			array(),
			SCANPAY_WOO_VERSION
		);
	}

	/**
	 * Render payment content (HTML only).
	 * Assets should be enqueued before calling this.
	 *
	 * @param WC_Order $order Order object.
	 */
	private static function render_payment_content( $order ) {
		$qr_url     = $order->get_meta( '_scanpay_qr_url', true );
		$session_id = $order->get_meta( '_scanpay_session_id', true );

		// The amount and currency above the QR Pass: the order's total and currency,
		// which is what the payment session was created for.
		$amount   = number_format( (float) $order->get_total(), 2 );
		$currency = strtoupper( (string) $order->get_currency() );
		?>

		<?php
		// The PayTo | PayID rail on the white QR card: the black artwork, bundled
		// with the plugin (docs/design/qr-card-spec.md).
		$payto_logo = esc_url( SCANPAY_WOO_PLUGIN_URL . 'assets/images/PayTo_wordmark-Black-WEB.png' );
		$payid_logo = esc_url( SCANPAY_WOO_PLUGIN_URL . 'assets/images/PayID_wordmark-Black.png' );
		?>
		<section class="woocommerce-order-details scanpay-thankyou scanpay-qr-pass" style="max-width: 400px; margin: 6cm auto 20px; padding: 0; background: transparent; border: 0; border-radius: 0; font-family: Outfit, system-ui, -apple-system, sans-serif; color: #0A0118; text-align: center;">
			<style>
				@keyframes scanpay-spin { to { transform: rotate(360deg); } }
				.scanpay-qr-pass .scanpay-qr-card .scanpay-qr-image { width: 240px !important; height: auto !important; aspect-ratio: 1 / 1; max-width: 100%; margin: 0; padding: 0; border: 0; border-radius: 0; background: transparent; box-shadow: none; }
				.scanpay-qr-pass .scanpay-status-block:not(.failed):not(.success) { margin: 0; padding: 0; background: transparent; border-left: 0; border-radius: 0; text-align: center; }
				.scanpay-qr-pass .scanpay-status-block:not(.failed):not(.success) .scanpay-status-title { display: flex; align-items: center; justify-content: center; gap: 10px; margin: 0; font-size: 14px; font-weight: 500; color: inherit; }
				.scanpay-qr-pass .scanpay-status-text:empty { display: none; }
			</style>

			<!-- Amount and currency, above the QR Pass -->
			<div class="scanpay-amount" style="margin-bottom: 20px;">
				<div class="scanpay-amount-value" style="font-size: 36px; font-weight: 800;"><?php echo esc_html( '$' . $amount ); ?></div>
				<div class="scanpay-amount-currency" style="font-size: 14px; font-weight: 600; opacity: 0.5;"><?php echo esc_html( $currency ); ?></div>
			</div>

			<div class="scanpay-qr-wrapper" style="margin: 0;">
				<?php if ( ! empty( $qr_url ) && strpos( $qr_url, 'data:image/png;base64,' ) === 0 ) : ?>
					<!-- White QR card: the PayTo | PayID rail above the QR, then the caption under the card. -->
					<div class="scanpay-qr-card" style="background: #ffffff; padding: 20px; border-radius: 16px; display: inline-flex; flex-direction: column; align-items: center; gap: 16px; margin-bottom: 20px; border: 1px solid #eeeeee; box-shadow: 0 12px 24px rgba(0,0,0,0.10);">
						<div class="scanpay-rail" style="display: flex; align-items: center; justify-content: center; gap: 14px;">
							<img src="<?php echo $payto_logo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_url'd above. ?>"
								 alt="PayTo"
								 style="height: 22px; width: auto; display: block;" loading="eager" decoding="sync" />
							<span aria-hidden="true" style="height: 20px; width: 1px; background: #d1d5db;"></span>
							<img src="<?php echo $payid_logo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_url'd above. ?>"
								 alt="PayID"
								 style="height: 22px; width: auto; display: block;" loading="eager" decoding="sync" />
						</div>
						<img src="<?php echo $qr_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Data URI. ?>"
							 class="scanpay-qr-image"
							 alt="<?php esc_attr_e( 'QR Pass — scan, then confirm with your passkey to pay with PayTo PayID', 'scan-and-pay-woo' ); ?>"
							 style="display: block; width: 240px; height: 240px; image-rendering: pixelated;" />
					</div>

					<div class="scanpay-caption" style="font-size: 14px; font-weight: 700; letter-spacing: 0.5px; opacity: 0.75; text-align: center; margin-bottom: 20px;"><?php esc_html_e( 'Scan → Passkey → Paid', 'scan-and-pay-woo' ); ?></div>
				<?php else : ?>
					<p class="scanpay-loading"><?php esc_html_e( 'QR code is loading. Please wait...', 'scan-and-pay-woo' ); ?></p>
				<?php endif; ?>
			</div>

			<!-- Payment status message -->
			<div class="scanpay-status-block">
				<div class="scanpay-status-title"><span class="scanpay-spinner" style="width: 18px; height: 18px; border: 2px solid #008080; border-top-color: transparent; border-radius: 50%; animation: scanpay-spin 0.8s linear infinite;"></span><?php esc_html_e( 'Waiting for payment…', 'scan-and-pay-woo' ); ?></div>
				<p class="scanpay-status-text"></p>
			</div>

			<!-- Fallback payment link -->
			<div class="scanpay-fallback-link" style="margin-top: 20px; padding: 15px; background: #e8f4f8; border: 1px solid #b8d4e3; border-radius: 8px; text-align: center;">
				<p style="margin: 0 0 10px 0; color: #2c5282; font-size: 14px;">
					<?php esc_html_e( "Can't scan the QR code? Tap the button below to continue.", 'scan-and-pay-woo' ); ?>
				</p>
				<a href="<?php echo ! empty( $session_id ) ? esc_url( 'https://pay.scanandpay.com.au/p/' . $session_id ) : '#'; ?>" 
				   id="scanpay-fallback-url" 
				   class="scanpay-fallback-link-url" 
				   style="display: inline-block; color: #2b6cb0; font-weight: 600; text-decoration: underline; font-size: 14px;" 
				   target="_blank">
					<?php esc_html_e( 'Continue to payment', 'scan-and-pay-woo' ); ?>
				</a>
			</div>

			<div class="scanpay-status-message" style="display:none;"></div>
		</section>
		<?php
	}
}
