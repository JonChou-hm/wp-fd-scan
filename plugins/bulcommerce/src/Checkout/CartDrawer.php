<?php
/**
 * Side cart: a panel that opens when a product is added (or from a floating
 * cart button), showing the cart with quantity changes, removal, subtotal and
 * the way to the cart and checkout — without leaving the page.
 *
 * Works with classic and block themes: plain JavaScript on WooCommerce's Store
 * API; product forms fall back to their normal submit if the API refuses.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Checkout;

use BulCommerce\Settings;

final class CartDrawer {

	public static function enabled(): bool {
		return Settings::yes( 'cart_drawer' );
	}

	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ), 30 );
	}

	public function assets(): void {
		if ( ! self::enabled() || is_admin() || ! function_exists( 'is_cart' ) || is_cart() || is_checkout() || has_block( 'woocommerce/checkout' ) || has_block( 'woocommerce/cart' ) ) {
			return;
		}
		$s     = CartDrawerSettings::all();
		$texts = CartDrawerSettings::texts( $s );
		wp_enqueue_style( 'bulcom-cart-drawer', BULCOMMERCE_URL . 'assets/css/cart-drawer.css', array(), BULCOMMERCE_VERSION );
		wp_add_inline_style(
			'bulcom-cart-drawer',
			':root{--bulcom-drawer-accent:' . $s['accent'] . ';--bulcom-drawer-on-accent:' . $s['accent_text'] . ';--bulcom-drawer-radius:' . CartDrawerSettings::radius( $s['radius'] ) . ';}'
		);
		wp_enqueue_script( 'bulcom-cart-drawer', BULCOMMERCE_URL . 'assets/js/cart-drawer.js', array(), BULCOMMERCE_VERSION, true );
		wp_localize_script(
			'bulcom-cart-drawer',
			'bulcomCartDrawer',
			array(
				'api'         => esc_url_raw( rest_url( 'wc/store/v1/' ) ),
				'nonce'       => wp_create_nonce( 'wc_store_api' ),
				'cartUrl'     => wc_get_cart_url(),
				'checkoutUrl' => wc_get_checkout_url(),
				'taxDisplay'  => wc_tax_enabled() ? (string) get_option( 'woocommerce_tax_display_cart', 'incl' ) : 'incl',
				'placeholder' => function_exists( 'wc_placeholder_img_src' ) ? wc_placeholder_img_src( 'woocommerce_thumbnail' ) : '',
				'side'        => $s['side'],
				'openOnAdd'   => 'yes' === $s['open_on_add'],
				'button'      => 'yes' === $s['floating_button'],
				'showCart'    => 'yes' === $s['show_cart_link'],
				'suggestions' => CartDrawerSettings::SUGGEST_NONE === $s['suggest'] && CartDrawerSettings::OFFER_OFF === $s['offer'] ? '' : esc_url_raw( rest_url( 'bulcom/v1/cart-suggestions' ) ),
				'coupon'      => 'yes' === $s['coupon'],
				// How far the cart is from free delivery, so the panel can say it before the checkout
				// does. null when no free-shipping-over-amount method is enabled: then nothing is drawn.
				'freeShip'    => 'yes' === $s['freeship'] ? FreeShipping::minimum_minor() : null,
				// Whether that threshold is measured before the discount, as its own method is set to.
				// WooCommerce subtracts a coupon first unless the method says to ignore discounts.
				// Asked only when the bar is on: the answer walks every shipping zone, and a shop that
				// switched the bar off should not pay for it on every page.
				'freeShipGross' => 'yes' === $s['freeship'] && FreeShipping::ignores_discounts(),
				'i18n'        => array(
					'title'     => $texts['title'],
					'close'     => __( 'Close', 'bulcommerce' ),
					'open'      => __( 'Open the cart', 'bulcommerce' ),
					'empty'     => $texts['empty'],
					'subtotal'  => __( 'Subtotal', 'bulcommerce' ),
					'shipping'  => $texts['note'],
					'viewCart'  => $texts['cart_label'],
					'checkout'  => $texts['checkout_label'],
					'suggest'   => $texts['suggest_title'],
					'add'       => $texts['suggest_button'],
					'coupon'    => $texts['coupon_label'],
					'freeShip'  => $texts['freeship_text'],
					'freeDone'  => $texts['freeship_done'],
					'apply'     => $texts['coupon_button'],
					'offer'     => $texts['offer_title'],
					'discount'  => __( 'Discount', 'bulcommerce' ),
					'couponOff' => __( 'Remove the code', 'bulcommerce' ),
					'remove'    => __( 'Remove', 'bulcommerce' ),
					'less'      => __( 'One less', 'bulcommerce' ),
					'more'      => __( 'One more', 'bulcommerce' ),
					'quantity'  => __( 'Quantity', 'bulcommerce' ),
					'added'     => __( 'Added to the cart.', 'bulcommerce' ),
					'error'     => __( 'The cart could not be updated. Please try again.', 'bulcommerce' ),
					/* translators: %d: number of items */
					'items'     => __( '%d items in the cart', 'bulcommerce' ),
				),
			)
		);
	}
}
