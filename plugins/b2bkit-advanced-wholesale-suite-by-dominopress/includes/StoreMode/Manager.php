<?php
/**
 * Store Mode Manager
 *
 * @package B2BKit\StoreMode
 */

namespace B2BKit\StoreMode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Manager {

	/**
	 * Initialize hooks based on store mode.
	 */
	public function init() {
		add_action( 'template_redirect', array( $this, 'enforce_store_mode' ) );
	}

	/**
	 * Enforce B2B-only or Catalog-only modes.
	 */
	public function enforce_store_mode() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		$mode = get_option( 'b2bkit_store_mode', 'hybrid' );

		if ( 'b2b_only' === $mode ) {
			$this->enforce_b2b_only();
		} elseif ( 'catalog' === $mode ) {
			$this->enforce_catalog_only();
		}
	}

	/**
	 * Logic for B2B Only mode.
	 */
	private function enforce_b2b_only() {
		if ( ! is_user_logged_in() ) {
			// Redirect guests away from WooCommerce pages
			if ( function_exists( 'is_woocommerce' ) && ( is_woocommerce() || is_cart() || is_checkout() ) ) {
				wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
				exit;
			}

			// Hide prices and add to cart buttons globally for guests
			add_filter( 'woocommerce_get_price_html', array( $this, 'hide_price_for_guests' ), 99 );
			add_filter( 'woocommerce_is_purchasable', '__return_false' );
		}
	}

	/**
	 * Logic for Catalog Only mode.
	 */
	private function enforce_catalog_only() {
		// Hide add to cart buttons globally
		add_filter( 'woocommerce_is_purchasable', '__return_false' );
		
		// Hide prices globally
		add_filter( 'woocommerce_get_price_html', array( $this, 'hide_price_for_guests' ), 99 );
	}

	/**
	 * Output "Login to see prices" instead of price.
	 */
	public function hide_price_for_guests( $price ) {
		return '<span class="b2bkit-hidden-price">' . esc_html__( 'Login to see prices', 'b2bkit-advanced-wholesale-suite-by-dominopress' ) . '</span>';
	}
}
