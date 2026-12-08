<?php
/**
 * Checkout Blocks registration for the isolated manual payment gateways.
 *
 * @package VerifiedPayPalVenmoZelleCashAppCheckout
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;

abstract class VVZC_Manual_Blocks_Payment_Method extends AbstractPaymentMethodType {

	/**
	 * Load the matching WooCommerce gateway settings.
	 *
	 * @return void
	 */
	public function initialize() {
		$this->settings = VVZC_Manual_Payments::settings( $this->name );
	}

	/**
	 * The gateway instance (gives us form-field defaults for unsaved settings).
	 *
	 * @return WC_Payment_Gateway|null
	 */
	private function gateway() {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return null;
		}
		$gateways = WC()->payment_gateways()->payment_gateways();
		return isset( $gateways[ $this->name ] ) ? $gateways[ $this->name ] : null;
	}

	/**
	 * Active when enabled and configured with a valid receiving account in a store
	 * using the method's currency (USD, or CAD for Interac e-Transfer).
	 * Min/max totals are enforced client-side in canMakePayment and server-side in is_available().
	 *
	 * @return bool
	 */
	public function is_active() {
		if ( 'yes' !== $this->get_setting( 'enabled', 'no' ) ) {
			return false;
		}
		if ( ! VVZC_Manual_Payments::is_valid_identifier( $this->name, VVZC_Manual_Payments::recipient( $this->name ) ) ) {
			return false;
		}
		if ( ! VVZC_Manual_Payments::currency_ok( $this->name ) ) {
			return false;
		}
		if ( VVZC_Manual_Payments::INTERAC_ID === $this->name && ! VVZC_Manual_Payments::interac_autodeposit() && ! VVZC_Manual_Payments::interac_security() ) {
			return false;
		}
		return true;
	}

	/**
	 * Register the shared, no-build-step Blocks script.
	 *
	 * @return string[]
	 */
	public function get_payment_method_script_handles() {
		$plugin_root = plugin_dir_path( VVZC_PLUGIN_FILE );
		$script_path = $plugin_root . 'assets/js/vccp-manual-payment-blocks.js';
		$script_url  = plugin_dir_url( VVZC_PLUGIN_FILE ) . 'assets/js/vccp-manual-payment-blocks.js';
		$style_path  = $plugin_root . 'assets/css/vccp-manual-payments.css';

		wp_register_script(
			'vccp-manual-payment-blocks',
			$script_url,
			array( 'wc-blocks-registry', 'wc-settings', 'wp-element' ),
			file_exists( $script_path ) ? (string) filemtime( $script_path ) : VVZC_PLUGIN_VERSION,
			true
		);
		if ( ! wp_style_is( 'vccp-manual-payments', 'registered' ) ) {
			wp_register_style(
				'vccp-manual-payments',
				plugin_dir_url( VVZC_PLUGIN_FILE ) . 'assets/css/vccp-manual-payments.css',
				array(),
				file_exists( $style_path ) ? (string) filemtime( $style_path ) : VVZC_PLUGIN_VERSION
			);
		}
		wp_enqueue_style( 'vccp-manual-payments' );
		return array( 'vccp-manual-payment-blocks' );
	}

	/**
	 * Data made available as {gateway_id}_data in wcSettings.
	 *
	 * @return array
	 */
	public function get_payment_method_data() {
		$gateway = $this->gateway();
		$svc     = VVZC_Manual_Payments::service( $this->name );
		$title   = $gateway ? $gateway->get_title() : $this->get_setting( 'title', $svc['name'] );
		$desc    = $gateway ? $gateway->get_description() : $this->get_setting( 'description', '' );
		$option  = function ( $key, $default ) use ( $gateway ) {
			return $gateway ? $gateway->get_option( $key, $default ) : $this->get_setting( $key, $default );
		};

		return array(
			'id'                        => $this->name,
			'service'                   => $svc['name'],
			'title'                     => wp_strip_all_tags( (string) $title ),
			'description'               => wp_strip_all_tags( (string) $desc ),
			'sender_label'              => $svc['sender_label'],
			'sender_help'               => $svc['sender_help'],
			'sender_placeholder'        => VVZC_Manual_Payments::CASH_APP_ID === $this->name ? '$YourCashtag' : ( VVZC_Manual_Payments::VENMO_ID === $this->name ? '@your-username' : ( VVZC_Manual_Payments::PAYPAL_ID === $this->name ? 'you@example.com' : ( VVZC_Manual_Payments::INTERAC_ID === $this->name ? 'you@example.ca' : '' ) ) ),
			'sender_kind'               => VVZC_Manual_Payments::CASH_APP_ID === $this->name ? 'cashtag' : ( VVZC_Manual_Payments::VENMO_ID === $this->name ? 'venmo' : ( VVZC_Manual_Payments::PAYPAL_ID === $this->name ? 'paypal' : 'zelle' ) ),
			'field_prefix'              => $svc['field_prefix'],
			'require_sender_identifier' => 'yes' === $option( 'require_sender_identifier', VVZC_Manual_Payments::INTERAC_ID === $this->name ? 'no' : 'yes' ),
			'require_acknowledgement'   => 'yes' === $option( 'require_acknowledgement', 'yes' ),
			'min_amount'                => (float) wc_format_decimal( $option( 'min_amount', '' ) ),
			'max_amount'                => (float) wc_format_decimal( $option( 'max_amount', '' ) ),
			'checkout_note'             => __( 'After you place the order you’ll get the exact amount, where to send it, and a unique payment memo. Please don’t send money before you have that memo.', 'verified-manual-transfer-checkout' ),
			'payer_label'               => __( 'Name on the account you’re paying from', 'verified-manual-transfer-checkout' ),
			'acknowledgement_label'     => __( 'I understand my order isn’t paid until the store confirms my payment arrived.', 'verified-manual-transfer-checkout' ),
			'error_payer'               => __( 'Enter the name on the account you’ll pay from.', 'verified-manual-transfer-checkout' ),
			'error_identifier'          => $svc['sender_error'],
			'error_acknowledgement'     => __( 'Please tick the box to confirm you understand this is a manual payment.', 'verified-manual-transfer-checkout' ),
			'supports'                  => array( 'products' ),
		);
	}
}

final class VVZC_Manual_Blocks_Zelle extends VVZC_Manual_Blocks_Payment_Method {
	protected $name = VVZC_Manual_Payments::ZELLE_ID;
}

final class VVZC_Manual_Blocks_Cash_App extends VVZC_Manual_Blocks_Payment_Method {
	protected $name = VVZC_Manual_Payments::CASH_APP_ID;
}

final class VVZC_Manual_Blocks_Venmo extends VVZC_Manual_Blocks_Payment_Method {
	protected $name = VVZC_Manual_Payments::VENMO_ID;
}

final class VVZC_Manual_Blocks_PayPal extends VVZC_Manual_Blocks_Payment_Method {
	protected $name = VVZC_Manual_Payments::PAYPAL_ID;
}

final class VVZC_Manual_Blocks_Interac extends VVZC_Manual_Blocks_Payment_Method {
	protected $name = VVZC_Manual_Payments::INTERAC_ID;
}

add_action(
	'woocommerce_blocks_payment_method_type_registration',
	function( PaymentMethodRegistry $payment_method_registry ) {
		$payment_method_registry->register( new VVZC_Manual_Blocks_Zelle() );
		$payment_method_registry->register( new VVZC_Manual_Blocks_Cash_App() );
		$payment_method_registry->register( new VVZC_Manual_Blocks_Venmo() );
		$payment_method_registry->register( new VVZC_Manual_Blocks_PayPal() );
		$payment_method_registry->register( new VVZC_Manual_Blocks_Interac() );
	}
);
