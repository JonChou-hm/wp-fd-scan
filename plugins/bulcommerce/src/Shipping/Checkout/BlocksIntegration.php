<?php
/**
 * Registers the courier picker script with the block checkout.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;

final class BlocksIntegration implements IntegrationInterface {

	public function get_name() {
		return BlocksDeliveryFields::NAMESPACE;
	}

	public function initialize() {
		wp_register_script(
			'bulcom-courier-blocks',
			BULCOMMERCE_URL . 'assets/js/courier-blocks.js',
			array_merge( array( 'wp-element', 'wp-plugins', 'wp-data', 'wp-api-fetch', 'wp-url', 'wc-blocks-checkout', 'wc-blocks-registry', 'wc-settings', 'wc-price-format' ), MapScript::deps() ),
			BULCOMMERCE_VERSION,
			true
		);
	}

	public function get_script_handles() {
		return array( 'bulcom-courier-blocks' );
	}

	public function get_editor_script_handles() {
		return array();
	}

	public function get_script_data() {
		return BlocksDeliveryFields::script_data();
	}
}
