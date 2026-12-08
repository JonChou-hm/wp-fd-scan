<?php
/**
 * Frontend rendering for PersoNailit.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders, on the product page, the elements configured in the admin.
 *
 * This class knows nothing about specific element types (text, image,
 * etc.) — it only knows how to read the element list saved on the
 * product and ask each one to render itself. Adding a new element type
 * requires no changes here.
 */
class PersoNailit_Frontend {

	/**
	 * Register WooCommerce hooks.
	 */
	public function __construct() {

		add_action(
			'woocommerce_before_add_to_cart_button',
			array( $this, 'render_frontend_box' )
		);

		// Out of stock: hidden message by default, placed right next to
		// WooCommerce's native button — pricing.js shows it (and
		// disables the button) whenever the chosen color/box, or the
		// active combo, is marked as sold out. Needs its own hook,
		// separate from render_frontend_box() (which runs BEFORE the
		// button), to land right after it, as required.
		add_action(
			'woocommerce_after_add_to_cart_button',
			array( $this, 'render_stock_message' )
		);
	}

	/**
	 * Renders the product's personalization box, one block per element.
	 *
	 * @return void
	 */
	public function render_frontend_box() {

		global $product;

		if ( ! $product ) {
			return;
		}

		$product_id       = $product->get_id();
		$product_elements = self::get_active_product_elements( $product_id );

		if ( empty( $product_elements ) ) {
			return;
		}

		$registry = new PersoNailit_Elements();

		$title       = PersoNailit_Settings::get_global_setting( 'box_title', __( 'Personalize this product', 'personailit' ) );
		$show_title  = 'no' !== PersoNailit_Settings::get_global_setting( 'show_box_title', 'yes' );

		// Whether the price is resolved by combination uses the same
		// PersoNailit_Combinations::is_active_for_product() check the
		// admin uses: tab on AND at least one combo generated. A
		// product with box+color but no combination generated yet
		// still shows the "simple mode" price (each color/box's
		// individual price), as it always has.
		$has_combinations = PersoNailit_Combinations::is_active_for_product( $product_id );

		echo '<div class="personailit-box"';
		echo ' style="' . esc_attr( self::build_box_inline_style( PersoNailit_Settings::get_global_settings() ) ) . '"';
		echo ' data-base-price="' . esc_attr( $product->get_price() ) . '"';
		echo ' data-decimals="' . esc_attr( wc_get_price_decimals() ) . '"';
		echo ' data-decimal-sep="' . esc_attr( wc_get_price_decimal_separator() ) . '"';
		echo ' data-thousand-sep="' . esc_attr( wc_get_price_thousand_separator() ) . '"';
		echo ' data-currency-symbol="' . esc_attr( get_woocommerce_currency_symbol() ) . '"';
		echo ' data-currency-pos="' . esc_attr( get_option( 'woocommerce_currency_pos' ) ) . '"';
		echo ' data-has-combinations="' . ( $has_combinations ? '1' : '0' ) . '"';

		if ( $has_combinations ) {
			echo ' data-combinations="' . esc_attr( wp_json_encode( self::get_combinations_payload( $product_id ) ) ) . '"';
			echo ' data-default-combination="' . esc_attr( PersoNailit_Combinations::get_default_combination_id( $product_id ) ) . '"';
		}

		echo '>';

		if ( $show_title ) {
			echo '<span class="personailit-title">' . esc_html( $title ) . '</span>';
		}

		PersoNailit_Upload::render_nonce_field();

		foreach ( $product_elements as $element ) {

			if ( empty( $element['id'] ) || empty( $element['type'] ) ) {
				continue;
			}

			$class = $registry->get_element_class( $element['type'] );

			if ( ! $class || ! class_exists( $class ) ) {
				continue;
			}

			$settings = isset( $element['settings'] ) && is_array( $element['settings'] )
				? $element['settings']
				: array();

			$instance = new $class();
			$instance->render_frontend( $element['id'], $settings );
		}

		echo '</div>';

		/**
		 * Fires right after the personalization box is printed.
		 *
		 * @param WC_Product $product          The product.
		 * @param array      $product_elements Its elements.
		 */
		do_action( 'personailit_after_frontend_box', $product, $product_elements );
	}

	/**
	 * A product's elements, only when personalization is actually
	 * active (_personailit_enable) — same pair of checks
	 * render_frontend_box() already did on its own, now also reused by
	 * render_stock_message(), so both hooks always agree on "does this
	 * product have a personalization box or not".
	 *
	 * @param int $product_id Product ID.
	 * @return array Empty when personalization isn't active/configured.
	 */
	private static function get_active_product_elements( $product_id ) {

		if ( 'yes' !== get_post_meta( $product_id, '_personailit_enable', true ) ) {
			return array();
		}

		return PersoNailit_Elements::get_product_elements( $product_id );
	}

	/**
	 * Out of stock: hidden span, right after WooCommerce's native "Add
	 * to cart" button — pricing.js writes the text and shows it (via
	 * data-text, already translated here on the server) whenever the
	 * chosen color/box, or the active combo, is sold out; hides it
	 * again as soon as the selection is no longer sold out. Never
	 * generates any HTML on its own when nothing is sold out — stays
	 * empty and hidden in that case.
	 *
	 * @return void
	 */
	public function render_stock_message() {

		global $product;

		if ( ! $product || empty( self::get_active_product_elements( $product->get_id() ) ) ) {
			return;
		}

		echo '<span class="personailit-stock-message" style="display:none;" role="alert" data-text="' . esc_attr__( 'Out of stock', 'personailit' ) . '"></span>';
	}

	/**
	 * Translates the Global Settings array into CSS custom properties
	 * for .personailit-box, to override frontend.css's hardcoded
	 * defaults (which still serve as a fallback via var(--x, default)
	 * as long as the store owner hasn't saved anything in Global
	 * Settings).
	 *
	 * Pure method (no I/O) — receives the already-read array, instead
	 * of calling PersoNailit_Settings itself, so it can be tested
	 * without get_option()/WordPress.
	 *
	 * @param array $settings PersoNailit_Settings::get_global_settings().
	 * @return string E.g. "--pi-accent:#c2185b;--pi-box-padding:22px;".
	 */
	public static function build_box_inline_style( array $settings ) {

		$property_map = array(
			'background_color'    => '--pi-surface',
			'accent_color'        => '--pi-accent',
			'box_padding'         => '--pi-box-padding',
			'border_radius'       => '--pi-radius',
			'box_title_font_size' => '--pi-title-font-size',
		);

		$pixel_keys = array( 'box_padding', 'border_radius', 'box_title_font_size' );

		$style = '';

		foreach ( $property_map as $key => $property ) {

			if ( ! isset( $settings[ $key ] ) || '' === $settings[ $key ] ) {
				continue;
			}

			$value = $settings[ $key ];

			if ( in_array( $key, $pixel_keys, true ) ) {
				$value = $value . 'px';
			}

			$style .= $property . ':' . $value . ';';
		}

		return $style;
	}

	/**
	 * Combo data, in the minimal format assets/js/pricing.js and
	 * assets/js/frontend.js need — id (to match
	 * data-default-combination), values (to match what the customer
	 * selects on the combinable elements), price/sale_price, image_url
	 * (the main image to show when this is the active combo) and
	 * stock_status (used by pricing.js to disable "Add to cart" and
	 * mark the active color/box when the chosen combo is sold out).
	 * Reference, weight and dimensions are left out for now — not
	 * needed on the frontend at this stage, and adding them to the
	 * payload would only bloat the HTML unnecessarily.
	 *
	 * @param int $product_id Product ID.
	 * @return array
	 */
	private static function get_combinations_payload( $product_id ) {

		$payload = array();

		foreach ( PersoNailit_Combinations::get_product_combinations( $product_id ) as $combination ) {

			$payload[] = array(
				'id'           => $combination['id'],
				'values'       => $combination['values'],
				'price'        => $combination['price'],
				'sale_price'   => $combination['sale_price'],
				'image_url'    => $combination['image_id'] ? wp_get_attachment_image_url( $combination['image_id'], 'large' ) : '',
				'stock_status' => $combination['stock_status'],
			);
		}

		return $payload;
	}

}
