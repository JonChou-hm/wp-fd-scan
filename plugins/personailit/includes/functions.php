<?php
/**
 * Public template functions — the supported way for themes, page builders
 * and other plugins to use PersoNailit output in their own markup.
 *
 * Loaded unconditionally (outside plugins_loaded), so function_exists()
 * checks from other code give a stable answer; each function degrades to
 * an empty result when WooCommerce or the module it relies on isn't
 * running.
 *
 * @package PersoNailit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'personailit_get_listing_swatches_html' ) ) {

	/**
	 * The shop listing swatches for one product card — the same markup
	 * PersoNailit prints on `woocommerce_after_shop_loop_item` (classic
	 * themes) and after the Product Price block (block themes).
	 *
	 * Use it in product cards that don't fire those hooks (custom loops,
	 * page-builder product widgets). Print it inside the element that wraps
	 * the card, outside the card's own <a> (the swatches are buttons), and
	 * point the script at your markup with the
	 * `personailit_shop_swatches_selectors` filter if your card doesn't use
	 * WooCommerce's usual classes. Don't call it in a card that also fires
	 * `woocommerce_after_shop_loop_item`, or the swatches print twice.
	 *
	 * Returns '' when shop swatches are disabled (Global Settings), the
	 * product has nothing to preview, or WooCommerce isn't active. Enqueues
	 * the swatches script when it returns markup, so call it before
	 * wp_footer (i.e. while rendering the page, not from an AJAX handler).
	 *
	 * @param WC_Product|int $product Product object or ID.
	 * @return string Escaped HTML.
	 */
	function personailit_get_listing_swatches_html( $product ) {

		if ( ! function_exists( 'wc_get_product' ) || ! class_exists( 'PersoNailit_Shop_Swatches_Frontend' ) ) {
			return '';
		}

		if ( ! $product instanceof WC_Product ) {
			$product = wc_get_product( $product );
		}

		if ( ! $product ) {
			return '';
		}

		$renderer = PersoNailit_Shop_Swatches_Frontend::get_instance();

		return $renderer ? $renderer->get_html( $product ) : '';
	}
}
