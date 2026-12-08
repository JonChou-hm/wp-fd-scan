<?php
/**
 * WooCommerce Cache Handler compatibility.
 *
 * Plugin: WooCommerce Cache Handler
 * URL:    https://wordpress.org/plugins/woocommerce-cache-handler/
 *
 * The plugin refreshes cached prices with an AJAX call
 * (`woocommerce_cache_handler_ajax` / `get_product_prices_html`); resolve
 * the deals of those products first so the returned price HTML includes
 * the deal discount.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce Cache Handler compatibility.
 */
class WPEXT_Dealpulse_Compatibility_WC_Cache_Handler extends WPEXT_Dealpulse_Compatibility {

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return class_exists( 'Cache_Handler_RequirementsChecks' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function init(): void {
		add_action( 'init', array( $this, 'maybe_preload_deal_data' ), 30 );
	}

	/**
	 * Resolve deals for the products in the cache handler AJAX request.
	 *
	 * @return void
	 */
	public function maybe_preload_deal_data() {
		if ( ! wp_doing_ajax() || ! class_exists( 'WPEXT_Dealpulse_Deal_Engine' ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Read-only price preload for a third-party AJAX action; no state is changed.
		$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
		$exec   = isset( $_POST['exec'] ) ? sanitize_key( wp_unslash( $_POST['exec'] ) ) : '';
		if ( 'woocommerce_cache_handler_ajax' !== $action || 'get_product_prices_html' !== $exec ) {
			return;
		}

		$post_ids = isset( $_POST['product_ids'] ) ? array_filter( array_map( 'absint', (array) wp_unslash( $_POST['product_ids'] ) ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		foreach ( $post_ids as $id ) {
			$product   = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : false;
			$parent_id = ( $product && $product->get_parent_id() ) ? $product->get_parent_id() : $id;

			WPEXT_Dealpulse_Deal_Engine::get_matched_deal_for_product( $parent_id );
		}
	}
}
