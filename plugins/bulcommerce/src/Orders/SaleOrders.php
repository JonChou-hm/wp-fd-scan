<?php
/**
 * Finding an order, whichever shop it belongs to.
 *
 * A document records which shop its order came from, because an order id is a shop's own counting and
 * the same number exists in both. Everything that starts from a document and wants the order behind it
 * comes through here.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Orders;

use BulCommerce\FluentCart\Documents\FluentOrder;
use BulCommerce\Store;

final class SaleOrders {

	/** An order of either shop as the document layer sees it; a SaleOrder is handed back as it is. */
	public static function of( $order ): ?SaleOrder {
		if ( $order instanceof SaleOrder ) {
			return $order;
		}
		// A WooCommerce refund is not a WC_Order (it extends WC_Abstract_Order), so an order here is an order.
		if ( $order instanceof \WC_Order ) {
			return new WooOrder( $order );
		}
		// And the other shop's own order object. Without this everything that is handed the order it
		// has - a waybill announcing itself, an alert naming the order it is about, the fiscal and
		// tracking screens - got nothing back and quietly did half its work on a FluentCart shop.
		if ( class_exists( '\FluentCart\App\Models\Order' ) && $order instanceof \FluentCart\App\Models\Order ) {
			return new FluentOrder( $order );
		}
		return null;
	}

	/** The order of this id in this shop, or null when it is gone. */
	public static function find( int $order_id, string $shop = Store::WOO ): ?SaleOrder {
		if ( $order_id < 1 ) {
			return null;
		}
		if ( Store::FLUENT === $shop ) {
			return class_exists( FluentOrder::class ) ? FluentOrder::find( $order_id ) : null;
		}
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
		return $order instanceof \WC_Order ? new WooOrder( $order ) : null;
	}

	/** The order a document was issued for, or null. */
	public static function for_document( \BulCommerce\Documents\Document $document ): ?SaleOrder {
		return self::find( $document->order_id, $document->shop );
	}

	/**
	 * Every state an order of this shop passes through, keyed as it is stored and named for reading.
	 *
	 * WooCommerce lists its own with their translated names, prefixed "wc-"; the prefix is cut, because
	 * that is how the plugin's own settings store a status and how an order of either shop is asked
	 * about one. A shop without WooCommerce has no such list to read, and asking for it was a fatal
	 * error on a FluentCart-only shop the moment the setup wizard saved - reported 2026-11-25. The
	 * words below are the ones a FluentCart order answers to (see FluentOrder::has_status), so a
	 * setting made against them means the same thing on either shop.
	 *
	 * The withdrawal page keeps a shorter list of its own: it offers only the states a change-of-mind
	 * window could start counting from, which is a different question from this one.
	 *
	 * @return array<string,string>
	 */
	public static function statuses(): array {
		if ( function_exists( 'wc_get_order_statuses' ) ) {
			$out = array();
			foreach ( wc_get_order_statuses() as $key => $label ) {
				$out[ (string) preg_replace( '/^wc-/', '', (string) $key ) ] = (string) $label;
			}
			return $out;
		}
		return array(
			'pending'    => __( 'Pending payment', 'bulcommerce' ),
			'processing' => __( 'Processing', 'bulcommerce' ),
			'on-hold'    => __( 'On hold', 'bulcommerce' ),
			'completed'  => __( 'Completed', 'bulcommerce' ),
			'cancelled'  => __( 'Cancelled', 'bulcommerce' ),
			'refunded'   => __( 'Refunded', 'bulcommerce' ),
			'failed'     => __( 'Failed', 'bulcommerce' ),
		);
	}

	/**
	 * The same list, with answers the shop has already given kept among them.
	 *
	 * A shop that cannot list its own statuses must not be allowed to drop the merchant's own answer:
	 * a setting holding a word this list does not know is replaced by the default the next time
	 * anything is saved, and the moment every document is issued moves without a word being said. A
	 * WooCommerce shop can list its own and so is left to - the withdrawal page draws exactly this
	 * line, for the same reason, about the moment a buyer's two weeks start.
	 *
	 * @param array<int,string> $kept words already stored that must stay on offer
	 * @return array<string,string>
	 */
	public static function statuses_with( array $kept ): array {
		$out = self::statuses();
		if ( function_exists( 'wc_get_order_statuses' ) ) {
			return $out;
		}
		foreach ( $kept as $key ) {
			$key = trim( (string) $key );
			if ( '' !== $key && ! isset( $out[ $key ] ) ) {
				$out[ $key ] = ucfirst( str_replace( '-', ' ', $key ) );
			}
		}
		return $out;
	}

	/**
	 * The shops this site sells through, in the order the plugin came to know them.
	 *
	 * @return string[]
	 */
	public static function shops(): array {
		$shops = array();
		if ( Store::has_woo() ) {
			$shops[] = Store::WOO;
		}
		if ( Store::has_fluent() && class_exists( FluentOrder::class ) ) {
			$shops[] = Store::FLUENT;
		}
		return $shops;
	}

	/**
	 * Orders of this payment method, in every shop, placed after a moment and still not paid for.
	 *
	 * @return SaleOrder[]
	 */
	public static function unpaid_since( string $payment_method, int $since, int $limit ): array {
		$out = array();
		foreach ( self::shops() as $shop ) {
			$found = Store::FLUENT === $shop
				? FluentOrder::unpaid_since( $payment_method, $since, $limit )
				: WooOrder::unpaid_since( $payment_method, $since, $limit );
			foreach ( $found as $order ) {
				$out[] = $order;
			}
		}
		return $out;
	}

	/**
	 * The order that wrote this meta value down, in whichever shop it was made.
	 *
	 * A bank sends its answer back naming only its own reference, so this is how a payment finds the
	 * order it belongs to. The shop the merchant sells through is asked first, because that is where
	 * a payment made today comes from.
	 */
	public static function find_by_meta( string $key, string $value ): ?SaleOrder {
		$shops = self::shops();
		usort( $shops, static fn( string $a, string $b ): int => ( Store::primary() === $b ? 1 : 0 ) - ( Store::primary() === $a ? 1 : 0 ) );
		foreach ( $shops as $shop ) {
			$found = Store::FLUENT === $shop ? FluentOrder::find_by_meta( $key, $value ) : WooOrder::find_by_meta( $key, $value );
			if ( $found ) {
				return $found;
			}
		}
		return null;
	}

	/**
	 * Every refund made within these days, whichever shop made it.
	 *
	 * The audit file is the company's, not a cart's: a month holds what both shops did in it.
	 *
	 * @return array<int,array{order:SaleOrder,refund:SaleRefund}>
	 */
	public static function refunds_between( string $from, string $to ): array {
		$out = array();
		foreach ( self::shops() as $shop ) {
			$found = Store::FLUENT === $shop ? FluentOrder::refunds_between( $from, $to ) : WooOrder::refunds_between( $from, $to );
			foreach ( $found as $pair ) {
				$out[] = $pair;
			}
		}
		return $out;
	}

	/**
	 * The orders of each shop whose sale falls in these days: completed in them, or paid in them and
	 * still being processed.
	 *
	 * @return array<string,array{completed:int[],paid_processing:int[]}> keyed by shop
	 */
	public static function sold_between( string $from, string $to ): array {
		$out = array();
		foreach ( self::shops() as $shop ) {
			$out[ $shop ] = Store::FLUENT === $shop
				? array(
					'completed'       => FluentOrder::completed_between( $from, $to ),
					'paid_processing' => FluentOrder::paid_processing_between( $from, $to ),
				)
				: array(
					'completed'       => WooOrder::completed_between( $from, $to ),
					'paid_processing' => WooOrder::paid_processing_between( $from, $to ),
				);
		}
		return $out;
	}
}
