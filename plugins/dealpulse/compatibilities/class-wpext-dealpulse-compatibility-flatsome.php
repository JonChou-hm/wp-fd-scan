<?php
/**
 * Flatsome theme compatibility.
 *
 * Theme: Flatsome (UX Themes)
 * URL:   https://themeforest.net/item/flatsome-multipurpose-responsive-woocommerce-theme/5484319
 *
 * When Flatsome renders the product quick view
 * (`content-single-product-lightbox.php`, loaded over AJAX), resolve the
 * product's deal up front so prices and deal data are ready for the
 * lightbox. Loaded on `after_setup_theme` because theme code is not
 * available on `plugins_loaded`.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Flatsome compatibility.
 */
class WPEXT_Dealpulse_Compatibility_Flatsome extends WPEXT_Dealpulse_Compatibility {

	/**
	 * {@inheritDoc}
	 */
	public function get_load_action(): string {
		return 'after_setup_theme';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return class_exists( 'Flatsome_Option' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function init(): void {
		add_action( 'woocommerce_before_template_part', array( $this, 'prepare_quick_view' ), 99, 1 );
	}

	/**
	 * Resolve the deal for the quick view product.
	 *
	 * @param string $template_name Template name.
	 * @return void
	 */
	public function prepare_quick_view( $template_name ) {
		global $product;

		if ( 'content-single-product-lightbox.php' !== $template_name || ! $product instanceof WC_Product || ! class_exists( 'WPEXT_Dealpulse_Deal_Engine' ) ) {
			return;
		}

		$parent_id = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
		WPEXT_Dealpulse_Deal_Engine::get_matched_deal_for_product( $parent_id );
	}
}
