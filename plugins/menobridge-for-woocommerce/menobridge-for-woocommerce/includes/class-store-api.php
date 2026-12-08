<?php
/**
 * The basket's products, for the chat's loader: every line of the Store API's
 * cart names the product it belongs to.
 *
 * @package MenoBridge_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema;

/**
 * Adds `extensions.menobridge.product_id` to every line of the Store API's cart
 * (shop chat D3). MenoBridge lists one id per WooCommerce product, while a
 * variation's line carries the variation's own id; WooCommerce keeps the
 * product's id in the cart item's `product_id`, the parent's for a variation.
 * The bundled loader reads it on the shopper's device to decide whether to
 * show the chat; the basket is not sent to MenoBridge.
 */
final class MenoBridge_WC_Store_Api {

	const IDENTIFIER = 'menobridge';

	/**
	 * Registers the data once the Store API has loaded, or at once if it already has.
	 */
	public static function boot() {
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::register();
			return;
		}
		add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'register' ) );
	}

	/**
	 * Adds the line's product to the cart item schema.
	 */
	public static function register() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => CartItemSchema::IDENTIFIER,
				'namespace'       => self::IDENTIFIER,
				'data_callback'   => array( __CLASS__, 'data' ),
				'schema_callback' => array( __CLASS__, 'schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/**
	 * The line's product: WooCommerce's product_id, the parent's for a variation.
	 *
	 * @param array $cart_item The cart item.
	 * @return array
	 */
	public static function data( $cart_item ) {
		return array(
			'product_id' => isset( $cart_item['product_id'] ) ? (int) $cart_item['product_id'] : 0,
		);
	}

	/**
	 * The schema of that data.
	 *
	 * @return array
	 */
	public static function schema() {
		return array(
			'product_id' => array(
				'description' => 'The product the line belongs to: for a variation, its parent product.',
				'type'        => 'integer',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		);
	}
}
