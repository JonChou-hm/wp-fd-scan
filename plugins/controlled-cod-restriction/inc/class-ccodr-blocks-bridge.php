<?php
if ( ! defined( 'ABSPATH' ) ) exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

final class CCODR_Blocks_Bridge extends AbstractPaymentMethodType {
	protected $name = 'controlled_cod';

	public function initialize() {
		$this->settings = get_option( 'woocommerce_controlled_cod_settings', [] );
	}

	public function is_active() {
		return 'yes' === ( $this->settings['enabled'] ?? 'no' );
	}

	public function get_payment_method_script_handles() {
		wp_register_script(
			'ccodr-blocks-gateway',
			plugins_url( 'public/js/ccodr-blocks-gateway.js', dirname( __FILE__ ) ),
			[ 'wc-blocks-registry', 'wc-settings', 'wp-element' ],
			CCODR_VERSION,
			true
		);
		return [ 'ccodr-blocks-gateway' ];
	}

	public function get_payment_method_data() {
		return [
			'title'       => $this->settings['title'] ?? __( 'Cash on Delivery', 'controlled-cod-restriction' ),
			'description' => $this->settings['description'] ?? __( 'Pay with cash upon delivery.', 'controlled-cod-restriction' ),
			'supports'    => ['products', 'blocks'],
		];
	}
}

add_action( 'woocommerce_blocks_payment_method_type_registration', function( $registry ) {
	$registry->register( new CCODR_Blocks_Bridge() );
});
