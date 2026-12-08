<?php
/**
 * Use plugin checkout coupon template (inner flex row for field + button).
 *
 * Classic shortcode checkout only — skipped automatically when the site
 * uses the WooCommerce Blocks checkout, which has its own coupon UI and
 * does not call wc_get_template( 'checkout/form-coupon.php' ).
 *
 * @package storzen
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return true when the site's default checkout page uses WC Blocks checkout.
 *
 * Uses the WooCommerce Blocks utility class when available (WC 8.3+).
 * Falls back to inspecting the page content for the block comment marker.
 *
 * @return bool
 */
if ( ! function_exists( 'storzen_checkout_is_blocks' ) ) :
function storzen_checkout_is_blocks(): bool {
	// WooCommerce 8.3+ official API.
	if ( class_exists( '\Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils' ) ) {
		return \Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils::is_checkout_block_default();
	}

	// Fallback: inspect post content of the checkout page for the block marker.
	$checkout_page_id = (int) get_option( 'woocommerce_checkout_page_id' );
	if ( $checkout_page_id > 0 ) {
		$post = get_post( $checkout_page_id );
		if ( $post && has_block( 'woocommerce/checkout', $post ) ) {
			return true;
		}
	}

	return false;
}
endif;

/**
 * Override the WooCommerce checkout coupon template with Storzen's horizontal
 * field + button layout. Only applies on the classic shortcode checkout.
 *
 * @param string $template      Resolved template path.
 * @param string $template_name Template name relative to /templates/.
 * @param array  $args          Template variables.
 * @param string $template_path Theme/plugin template path prefix.
 * @param string $default_path  WooCommerce core templates path.
 * @return string
 */
function storzen_wc_get_template_form_coupon( $template, $template_name, $args, $template_path, $default_path ): string {
	if ( 'checkout/form-coupon.php' !== $template_name ) {
		return $template;
	}

	// Allow themes / other plugins to opt out of the override.
	if ( ! apply_filters( 'storzen_use_checkout_form_coupon_template', true ) ) {
		return $template;
	}

	// Blocks checkout manages its own coupon UI — do not override.
	if ( storzen_checkout_is_blocks() ) {
		return $template;
	}

	$plugin_tpl = STORZEN_ROOT_PATH . 'woocommerce/checkout/form-coupon.php';
	return is_readable( $plugin_tpl ) ? $plugin_tpl : $template;
}
add_filter( 'wc_get_template', 'storzen_wc_get_template_form_coupon', 10, 5 );
