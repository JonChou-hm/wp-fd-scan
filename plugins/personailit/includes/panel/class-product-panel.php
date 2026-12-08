<?php
/**
 * Mobile product panel.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides whether the product panel is used and loads its script only on
 * products that print a box. The panel itself: assets/js/panel/product-panel.js.
 */
class PersoNailit_Product_Panel {

	/**
	 * Script/style handle.
	 */
	const HANDLE = 'personailit-product-panel';

	/**
	 * Products added to the cart during this request.
	 *
	 * @var int[]
	 */
	private $added = array();

	/**
	 * Register hooks.
	 */
	public function __construct() {

		add_action(
			'personailit_after_frontend_box',
			array( $this, 'enqueue_script' )
		);

		add_action(
			'woocommerce_add_to_cart',
			array( $this, 'remember_added' ),
			10,
			2
		);
	}

	/**
	 * Remembers products added in this request (classic "Add to cart").
	 *
	 * @param string $cart_item_key Cart item key (unused).
	 * @param int    $product_id    Product id (the parent, for a variation).
	 * @return void
	 */
	public function remember_added( $cart_item_key, $product_id ) {
		$this->added[] = (int) $product_id;
	}

	/**
	 * Global Settings → "Mobile Product Panel".
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return 'yes' === PersoNailit_Settings::get_global_setting( 'product_dock', 'no' );
	}

	/**
	 * Loads the panel once the box is printed, and tells it when this
	 * product was just added (green tick on the cart button).
	 *
	 * @param WC_Product|null $product The product whose box was printed.
	 * @return void
	 */
	public function enqueue_script( $product = null ) {

		if ( ! self::is_enabled() || ! wp_script_is( self::HANDLE, 'registered' ) ) {
			return;
		}

		wp_enqueue_script( self::HANDLE );

		if ( $product && is_callable( array( $product, 'get_id' ) ) && in_array( (int) $product->get_id(), $this->added, true ) ) {
			wp_add_inline_script( self::HANDLE, 'window.PersoNailitProductPanel = Object.assign( window.PersoNailitProductPanel || {}, { added: true } );', 'before' );
		}
	}
}
