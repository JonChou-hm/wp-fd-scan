<?php
/**
 * DS Mobile Menu — WooCommerce Cart Badge
 *
 * Provides live cart count updates via WooCommerce's AJAX cart fragment
 * system. When the cart changes, WooCommerce automatically refreshes all
 * registered fragments — our badge HTML is one of them.
 *
 * The fragment key (span.dsmm-cart-count) must match the selector
 * queried by WooCommerce's fragment refresh script.
 *
 * @package DSMobileMenu\WooCommerce
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace DSMobileMenu\WooCommerce;

defined( 'ABSPATH' ) || exit;

/**
 * Live cart badge via WooCommerce fragments.
 *
 * @package DSMobileMenu\WooCommerce
 * @since   1.0.0
 */
class CartBadge {

	/**
	 * Add the cart count badge HTML to the WooCommerce fragment response.
	 *
	 * Hooked to woocommerce_add_to_cart_fragments.
	 *
	 * @since 1.0.0
	 *
	 * @param  array<string, mixed> $fragments Existing cart fragments.
	 * @return array<string, mixed>
	 */
	public function add_fragment( array $fragments ): array {
		$wc_settings = (array) get_option( 'dsmm_wc_settings', array() );

		if ( empty( $wc_settings['show_cart_count'] ) ) {
			return $fragments;
		}

		$count = WC()->cart ? (int) WC()->cart->get_cart_contents_count() : 0;

		$fragments['span.dsmm-cart-count'] = $this->build_badge_html( $count );

		return $fragments;
	}

	/**
	 * Handle an AJAX request for the current cart count.
	 *
	 * Used as a non-fragment fallback for themes that disable WC fragments.
	 * Available to both logged-in and guest users.
	 *
	 * @since 1.0.0
	 */
	public function ajax_cart_count(): void {
		$count = WC()->cart ? (int) WC()->cart->get_cart_contents_count() : 0;

		wp_send_json_success( array( 'count' => $count ) );
	}

	/**
	 * Build the badge HTML string.
	 *
	 * @since  1.0.0
	 *
	 * @param  int $count Cart item count.
	 * @return string Escaped HTML.
	 */
	private function build_badge_html( int $count ): string {
		$hidden     = $count === 0 ? ' dsmm-badge--hidden' : '';
		$display    = $count > 0 ? esc_html( (string) min( $count, 99 ) . ( $count > 99 ? '+' : '' ) ) : '';
		$aria_label = sprintf(
			/* translators: %d: number of items in the cart. */
			esc_attr( _n( '%d item in cart', '%d items in cart', $count, 'devstack-mobile-menu' ) ),
			$count
		);

		$html = sprintf(
			'<span class="dsmm-cart-count dsmm-badge%s" data-count="%d" aria-label="%s">%s</span>',
			esc_attr( $hidden ),
			$count,
			$aria_label,
			$display
		);

		/**
		 * Filter the WooCommerce cart badge HTML.
		 *
		 * @since 1.0.0
		 *
		 * @param string $html  The generated HTML.
		 * @param int    $count The cart item count.
		 */
		return (string) apply_filters( 'dsmm_cart_badge_html', $html, $count );
	}
}

