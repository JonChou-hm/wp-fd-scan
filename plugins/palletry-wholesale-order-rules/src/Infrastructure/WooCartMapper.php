<?php
/**
 * Maps a WooCommerce cart to the domain cart.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Infrastructure;

defined( 'ABSPATH' ) || exit;

use WholesaleOrderRules\Domain\Cart;
use WholesaleOrderRules\Domain\CartLine;

/**
 * The only place that reads WC_Cart items for the rules engine.
 */
final class WooCartMapper {

	/**
	 * Builds a domain cart.
	 *
	 * Subtotals are before coupons, and include tax when the store shows cart prices with tax,
	 * so a minimum amount matches the subtotal the customer sees.
	 *
	 * @param \WC_Cart $wc_cart WooCommerce cart.
	 * @return Cart
	 */
	public function from_wc_cart( \WC_Cart $wc_cart ): Cart {
		$with_tax = $wc_cart->display_prices_including_tax();
		$lines    = array();

		foreach ( $wc_cart->get_cart() as $key => $item ) {
			$product = $item['data'] ?? null;
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}

			$product_id = (int) ( $item['product_id'] ?? $product->get_id() );
			$quantity   = (int) ( $item['quantity'] ?? 0 );
			$regular    = (float) $product->get_regular_price( 'edit' );
			if ( $regular <= 0 ) {
				$regular = (float) $product->get_price( 'edit' );
			}

			if ( isset( $item['line_subtotal'] ) ) {
				$subtotal = (float) $item['line_subtotal'] + ( $with_tax ? (float) ( $item['line_subtotal_tax'] ?? 0 ) : 0.0 );
			} else {
				$subtotal = (float) $product->get_price() * $quantity;
			}

			$categories = wc_get_product_term_ids( $product_id, 'product_cat' );

			$lines[] = new CartLine(
				(string) $key,
				$product_id,
				(int) ( $item['variation_id'] ?? 0 ),
				$quantity,
				$regular,
				$subtotal,
				is_array( $categories ) ? $categories : array(),
				// Variation names contain HTML entities ("Candle &#8211; Rose"); messages are plain text.
				html_entity_decode( wp_strip_all_tags( (string) $product->get_name() ), ENT_QUOTES, 'UTF-8' )
			);
		}//end foreach

		return new Cart( $lines );
	}
}
