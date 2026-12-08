<?php
/**
 * Storefront additions.
 *
 * @package MultiVendo
 */

defined( 'ABSPATH' ) || exit;

/**
 * "Sold by {store}" on products that belong to a seller. MultiVendo writes the
 * seller's store name into the product's `multivendo_store_name` meta; the
 * merchant's own products carry none.
 */
class MultiVendo_Storefront {

	const META_STORE_NAME = 'multivendo_store_name';

	public static function init() {
		if ( ! self::settings()['show_sold_by'] ) {
			return;
		}

		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'single_sold_by' ), 6 );
		add_action( 'woocommerce_after_shop_loop_item_title', array( __CLASS__, 'loop_sold_by' ), 4 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'cart_sold_by' ), 10, 2 );
	}

	/**
	 * @return array{show_sold_by: bool}
	 */
	public static function settings() {
		$settings = get_option( 'multivendo_settings', array() );

		return array(
			'show_sold_by' => ! is_array( $settings ) || ! array_key_exists( 'show_sold_by', $settings ) || (bool) $settings['show_sold_by'],
		);
	}

	/**
	 * @param WC_Product|null $product Product.
	 */
	public static function store_name( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return '';
		}

		$parent = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : $product;

		return $parent ? trim( (string) $parent->get_meta( self::META_STORE_NAME ) ) : '';
	}

	public static function single_sold_by() {
		global $product;

		$name = self::store_name( $product );

		if ( '' !== $name ) {
			/* translators: %s: seller store name. */
			echo '<p class="multivendo-sold-by">' . esc_html( sprintf( __( 'Sold by %s', 'multivendo' ), $name ) ) . '</p>';
		}
	}

	public static function loop_sold_by() {
		global $product;

		$name = self::store_name( $product );

		if ( '' !== $name ) {
			echo '<span class="multivendo-sold-by" style="display:block;font-size:.85em;opacity:.75;">' . esc_html( $name ) . '</span>';
		}
	}

	/**
	 * @param array<int, array<string, string>> $data      Item data.
	 * @param array<string, mixed>              $cart_item Cart item.
	 * @return array<int, array<string, string>>
	 */
	public static function cart_sold_by( $data, $cart_item ) {
		$name = self::store_name( isset( $cart_item['data'] ) ? $cart_item['data'] : null );

		if ( '' !== $name ) {
			$data[] = array(
				'key'   => __( 'Sold by', 'multivendo' ),
				'value' => esc_html( $name ),
			);
		}

		return $data;
	}
}
