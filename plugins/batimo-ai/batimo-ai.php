<?php
/**
 * Plugin Name: Batimo – AI Chatbot & Automation
 * Description: Embed AI-powered chatbots on your site. Automate sales, support, and lead capture across WhatsApp, Instagram, and your website with Batimo's conversational AI.
 * Version:     1.1.2
 * Author:      rezaplus
 * Author URI:  https://batimo.ai
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: batimo-ai
 * Domain Path: /languages
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BATIMO_CONNECTOR_VERSION', '1.0.1' );
define( 'BATIMO_CONNECTOR_FILE', __FILE__ );
define( 'BATIMO_CONNECTOR_DIR', plugin_dir_path( __FILE__ ) );
define( 'BATIMO_CONNECTOR_URL', plugin_dir_url( __FILE__ ) );
define( 'BATIMO_API_BASE', 'https://api.batimo.ai/api' );

require_once BATIMO_CONNECTOR_DIR . 'includes/class-logger.php';
require_once BATIMO_CONNECTOR_DIR . 'includes/class-auth.php';
require_once BATIMO_CONNECTOR_DIR . 'includes/class-api.php';
require_once BATIMO_CONNECTOR_DIR . 'includes/class-connection.php';
require_once BATIMO_CONNECTOR_DIR . 'includes/class-webchat.php';
require_once BATIMO_CONNECTOR_DIR . 'includes/class-rest.php';
require_once BATIMO_CONNECTOR_DIR . 'includes/class-admin.php';

/**
 * Main plugin class.
 */
final class Batimo_Connector {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Get plugin instance.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		// Handle batimo_checkout links (add items to cart → redirect to checkout).
		add_action( 'template_redirect', array( $this, 'handle_checkout_link' ) );

		// Admin.
		if ( is_admin() ) {
			new Batimo_Admin();
		}

		// Webchat frontend injection.
		new Batimo_Webchat();

		// REST API endpoints.
		new Batimo_Rest();
	}

	/**
	 * Handle batimo_checkout links on the frontend.
	 *
	 * Verifies the HMAC signature, checks expiry, adds items to the
	 * visitor's browser cart, applies coupons, and redirects to checkout.
	 */
	public function handle_checkout_link() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['batimo_checkout'] ) || empty( $_GET['sig'] ) ) {
			return;
		}

		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'WC' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$payload = sanitize_text_field( wp_unslash( $_GET['batimo_checkout'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sig     = sanitize_text_field( wp_unslash( $_GET['sig'] ) );

		// Verify HMAC signature.
		$secret       = get_option( 'batimo_api_key', '' );
		$expected_sig = hash_hmac( 'sha256', $payload, $secret );

		if ( ! hash_equals( $expected_sig, $sig ) ) {
			wp_die(
				esc_html__( 'Invalid or tampered checkout link.', 'batimo-ai' ),
				esc_html__( 'Checkout Error', 'batimo-ai' ),
				array( 'response' => 403 )
			);
			return;
		}

		// Decode payload.
		$data = json_decode( base64_decode( $payload ), true );

		if ( ! is_array( $data ) || empty( $data['items'] ) ) {
			wp_die(
				esc_html__( 'Invalid checkout link data.', 'batimo-ai' ),
				esc_html__( 'Checkout Error', 'batimo-ai' ),
				array( 'response' => 400 )
			);
			return;
		}

		// Check expiry.
		if ( ! empty( $data['exp'] ) && time() > intval( $data['exp'] ) ) {
			wp_die(
				esc_html__( 'This checkout link has expired. Please request a new one.', 'batimo-ai' ),
				esc_html__( 'Link Expired', 'batimo-ai' ),
				array( 'response' => 410 )
			);
			return;
		}

		// Empty cart first to avoid mixing with old items.
		WC()->cart->empty_cart();

		// Add items to cart.
		foreach ( $data['items'] as $item ) {
			$product_id = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
			$quantity   = isset( $item['qty'] ) ? max( 1, absint( $item['qty'] ) ) : 1;

			if ( $product_id > 0 ) {
				WC()->cart->add_to_cart( $product_id, $quantity );
			}
		}

		// Apply coupons.
		if ( ! empty( $data['coupons'] ) && is_array( $data['coupons'] ) ) {
			foreach ( $data['coupons'] as $coupon_code ) {
				$coupon_code = sanitize_text_field( $coupon_code );
				if ( ! empty( $coupon_code ) ) {
					WC()->cart->apply_coupon( $coupon_code );
				}
			}
		}

		// Redirect to checkout.
		wp_safe_redirect( wc_get_checkout_url() );
		exit;
	}

	/**
	 * Run on activation.
	 */
	public static function activate() {
		// Nothing special needed for now.
	}

	/**
	 * Run on deactivation.
	 */
	public static function deactivate() {
		delete_transient( 'batimo_channel_list' );
		delete_transient( 'batimo_webchat_script' );
	}
}

register_activation_hook( BATIMO_CONNECTOR_FILE, array( 'Batimo_Connector', 'activate' ) );
register_deactivation_hook( BATIMO_CONNECTOR_FILE, array( 'Batimo_Connector', 'deactivate' ) );

Batimo_Connector::instance();
