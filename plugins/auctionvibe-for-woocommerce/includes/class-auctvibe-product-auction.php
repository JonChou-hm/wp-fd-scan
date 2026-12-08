<?php
/**
 * WooCommerce Auction Product Type
 *
 * @package    AuctionVibe
 * @subpackage AuctionVibe/includes
 */

namespace Auctvibe;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Custom WooCommerce Product Type: Auction
 */
class AUCTVIBE_Product_Auction extends \WC_Product {


	/**
	 * Initialize auction product.
	 *
	 * @param mixed $product Product data.
	 */
	public function __construct( $product = 0 ) {
		$this->supports[] = 'ajax_add_to_cart';
		parent::__construct( $product );
	}

	/**
	 * Get internal type.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'auction';
	}

	/**
	 * Check if product is of a specific type.
	 *
	 * @param  string $type Product type to check.
	 * @return bool
	 */
	public function is_type( $type ): bool {
		return 'auction' === $type || parent::is_type( $type );
	}

	/**
	 * Auctions are a single unique item: never more than one unit. Forcing
	 * "sold individually" removes the quantity input, caps the cart at one
	 * unit, and blocks repeated add-to-cart calls from increasing the quantity
	 * (including the refresh-re-adds a checkout URL can trigger).
	 *
	 * @return bool
	 */
	public function is_sold_individually() {
		return true;
	}

	/**
	 * Auction purchasability. A closed auction is purchasable ONLY by the
	 * winner, and ONLY until they have placed an order for it. Once an order
	 * exists the item is fulfilled and can never be purchased again (the
	 * winner then views their existing order instead). Open auctions are never
	 * cart-purchasable — they are bid on via the bidding form, which also
	 * blocks direct `?add-to-cart=ID` attempts at the base price.
	 *
	 * @return bool
	 */
	public function is_purchasable() {
		if ( 'yes' !== $this->get_meta( '_auctvibe_auction_closed' ) ) {
			return false;
		}

		// Already ordered → fulfilled, not purchasable anymore.
		if ( $this->get_meta( '_auctvibe_auction_winner_order_id' ) ) {
			return false;
		}

		$winner_id = (int) $this->get_meta( '_auctvibe_auction_winner_user_id' );
		return ( $winner_id > 0 && (int) get_current_user_id() === $winner_id );
	}
}
