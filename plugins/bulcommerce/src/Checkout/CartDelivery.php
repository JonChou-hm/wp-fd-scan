<?php
/**
 * Hide the delivery choice in the cart. Some shops would rather the cart show only the goods and the
 * total, and let the buyer choose the delivery at the checkout, where the courier office or locality
 * is picked anyway. Switched on, the shipping methods, the "ship to…" line and the address calculator
 * are all taken out of the cart - on the classic cart and the block cart alike - so the cart shows the
 * goods and the total and nothing else. The checkout is not touched; the delivery is chosen there.
 *
 * The classic cart is told not to work out shipping in the cart at all (so the cart total does not
 * carry it either), and the calculator is switched off with it, by its filter and by the option that
 * WooCommerce's own fallback row reads. The block cart builds its totals from the Store API, which
 * does not read that signal, so there its shipping block is hidden with a short stylesheet, on the
 * cart page only.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Checkout;

use BulCommerce\Settings;

final class CartDelivery {

	public static function enabled(): bool {
		return Settings::yes( 'hide_cart_shipping' );
	}

	public function register(): void {
		add_filter( 'woocommerce_cart_ready_to_calc_shipping', array( $this, 'calc_shipping' ), 20 );
		add_filter( 'woocommerce_shipping_show_shipping_calculator', array( $this, 'show_calculator' ), 20 );
		add_filter( 'option_woocommerce_enable_shipping_calc', array( $this, 'enable_calculator_option' ), 20 );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ), 20 );
	}

	/**
	 * Whether this request is the cart page, or the cart's own AJAX refresh (mini-cart fragments, coupon
	 * on the cart) where is_cart() is false. The checkout is never matched: its full load is is_checkout()
	 * and its AJAX is update_order_review.
	 */
	private static function on_cart(): bool {
		if ( ! self::enabled() ) {
			return false;
		}
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return in_array(
				sanitize_key( wp_unslash( $_GET['wc-ajax'] ?? $_REQUEST['wc-ajax'] ?? '' ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only to detect the cart's own AJAX context.
				array( 'get_refreshed_fragments', 'apply_coupon', 'remove_coupon' ),
				true
			);
		}
		return ! is_admin() && function_exists( 'is_cart' ) && is_cart() && ! is_checkout();
	}

	/**
	 * The classic cart asks whether to work out shipping; on the cart page, with the option on, the
	 * answer is no. The checkout still gets its shipping (this only fires on the cart page).
	 *
	 * @param mixed $ready
	 * @return mixed
	 */
	public function calc_shipping( $ready ) {
		return self::on_cart() ? false : $ready;
	}

	/**
	 * The address calculator, where the shipping row does get drawn (a theme with its own cart template
	 * may draw it whatever the cart says), is off too: with no delivery to choose, an address to work it
	 * out from is just as much noise.
	 *
	 * @param mixed $show
	 * @return mixed
	 */
	public function show_calculator( $show ) {
		return self::on_cart() ? false : $show;
	}

	/**
	 * With the methods taken out, WooCommerce's own cart-totals.php falls back to a "Shipping" row holding
	 * nothing but that calculator - a branch keyed to this option, not to any filter of ours, which is why
	 * the row survived the two above. On the cart page the option reads as off, so the row is dropped with
	 * it. Everywhere else, the admin screen included, the shop's real setting is returned untouched.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	public function enable_calculator_option( $value ) {
		return self::on_cart() ? 'no' : $value;
	}

	/** The block cart keeps its shipping block; on the cart page it is hidden with the option on. */
	public function assets(): void {
		// The same exclusion the filters above make: on a page that is both cart and checkout the delivery
		// is being chosen, so hiding the shipping block there would blank a charge the buyer still pays.
		if ( ! self::enabled() || is_admin() || ! function_exists( 'is_cart' ) || ! is_cart() || is_checkout() ) {
			return;
		}
		wp_register_style( 'bulcom-cart-delivery', false, array(), BULCOMMERCE_VERSION );
		wp_enqueue_style( 'bulcom-cart-delivery' );
		// The shipping totals block (its label, the chosen rate and the rate picker) in the block cart summary.
		wp_add_inline_style(
			'bulcom-cart-delivery',
			'.wc-block-components-totals-shipping,.wp-block-woocommerce-cart-order-summary-shipping-block,.woocommerce-shipping-totals.shipping,.wc-block-components-shipping-rates-control{display:none!important}'
		);
	}
}
