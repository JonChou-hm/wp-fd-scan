<?php
/**
 * Enhances the "price table" textareas (a method's price tiers, and store delivery prices) into a small
 * table of rows with an add / remove button. Progressive enhancement only: the script hides the textarea
 * and keeps rewriting its value, so WooCommerce still saves and validates exactly the same text, and the
 * plain textarea remains the fallback. Loaded where such a field can appear: the WooCommerce shipping
 * settings (incl. the method modal) and the plugin's own screens.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Admin;

use BulCommerce\Admin\AdminApp;

final class PriceTableField {

	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function assets(): void {
		if ( ! $this->on_a_relevant_screen() ) {
			return;
		}
		wp_enqueue_script( 'bulcom-pricetable', BULCOMMERCE_URL . 'assets/js/pricetable.js', array(), BULCOMMERCE_VERSION, true );
		wp_localize_script(
			'bulcom-pricetable',
			'bulcomPriceTable',
			array(
				'upTo'   => __( 'Up to (kg)', 'bulcommerce' ),
				'price'  => __( 'Price', 'bulcommerce' ),
				'add'    => __( '+ Add row', 'bulcommerce' ),
				'remove' => __( 'Remove', 'bulcommerce' ),
			)
		);
		// The packagings table (name = L x W x H + weight) lives on the plugin's own courier screen only.
		if ( AdminApp::is_app_page() ) {
			wp_enqueue_script( 'bulcom-packtable', BULCOMMERCE_URL . 'assets/js/packtable.js', array(), BULCOMMERCE_VERSION, true );
			wp_localize_script(
				'bulcom-packtable',
				'bulcomPackTable',
				array(
					'name'   => __( 'Name', 'bulcommerce' ),
					'l'      => __( 'Length', 'bulcommerce' ),
					'w'      => __( 'Width', 'bulcommerce' ),
					'h'      => __( 'Height', 'bulcommerce' ),
					'tare'   => __( 'Weight (kg)', 'bulcommerce' ),
					'add'    => __( '+ Add row', 'bulcommerce' ),
					'remove' => __( 'Remove', 'bulcommerce' ),
				)
			);
		}
	}

	private function on_a_relevant_screen(): bool {
		if ( AdminApp::is_app_page() ) {
			return true; // the plugin's own screens (e.g. store pickup delivery prices)
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		// The WooCommerce shipping settings, where a courier method's price table is edited (modal included).
		return $screen && 'woocommerce_page_wc-settings' === $screen->id
			&& 'shipping' === sanitize_key( wp_unslash( $_GET['tab'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks whether to load an asset.
	}
}
