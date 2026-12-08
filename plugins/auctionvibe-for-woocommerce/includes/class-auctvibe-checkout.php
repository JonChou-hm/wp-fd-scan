<?php
/**
 * Auction checkout / fulfillment handling.
 *
 * When a winner places an order for their won auction, this records the order
 * against the auction product so the item is marked fulfilled: it can no longer
 * be purchased again, and every customer-facing surface switches from
 * "Add to Cart & Pay" to "View Your Order".
 *
 * @package    AuctionVibe
 * @subpackage AuctionVibe/includes
 */

namespace Auctvibe;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records auction fulfillment when a winner's order is created, and guards the
 * cart against adding an auction that is not purchasable by the current user.
 */
class AUCTVIBE_Checkout {

	/**
	 * Record the order id on any auction product it contains, so the auction is
	 * marked fulfilled the moment the order is created — regardless of payment
	 * method (COD, cheque, or any gateway). Fires for both classic and
	 * block-based (Store API) checkout.
	 *
	 * @param int|\WC_Order $order Order id (classic checkout) or order object (Store API checkout).
	 */
	public function record_winner_order( $order ) {
		// The classic hook passes an order id; the Store API (block) hook passes
		// the order object. wc_get_order() normalizes both — then we always
		// persist the integer id, never the object.
		$order = wc_get_order( $order );
		if ( ! $order ) {
			return;
		}
		$order_id = $order->get_id();

		foreach ( $order->get_items() as $item ) {
			$product = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
			if ( ! $product || 'auction' !== $product->get_type() ) {
				continue;
			}

			// Do not overwrite an id already set (e.g. an auto-created winner order).
			if ( $product->get_meta( '_auctvibe_auction_winner_order_id' ) ) {
				continue;
			}

			$product->update_meta_data( '_auctvibe_auction_winner_order_id', $order_id );
			$product->update_meta_data( '_auctvibe_auction_closed', 'yes' );
			$product->save();
		}
	}

	/**
	 * Block adding an auction to the cart when the current user cannot purchase
	 * it (open auction, not the winner, or already fulfilled). This backstops
	 * the front-end buttons against direct `?add-to-cart=ID` URLs.
	 *
	 * @param  bool $passed     Whether validation passed so far.
	 * @param  int  $product_id The product being added.
	 * @return bool
	 */
	public function validate_add_to_cart( $passed, $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product || 'auction' !== $product->get_type() ) {
			return $passed;
		}

		if ( ! $product->is_purchasable() ) {
			wc_add_notice(
				__( 'This auction is not available for purchase.', 'auctionvibe-for-woocommerce' ),
				'error'
			);
			return false;
		}

		return $passed;
	}
}
