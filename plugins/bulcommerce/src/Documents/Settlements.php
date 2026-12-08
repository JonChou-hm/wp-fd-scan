<?php
/**
 * What an order was settled with besides the money it is charged.
 *
 * A voucher for multiple uses is not a discount: the VAT falls due when it is redeemed, on the whole
 * value of the order, and the voucher itself is a means of payment for part of it. So the document
 * must be for the full amount and say that part of it was paid with the voucher - which means the
 * document can no longer be reconciled against what the shop charged the card.
 *
 * The free edition settles nothing: it reads the voucher as a line that takes its amount off the
 * order, documents what was actually charged, and this class answers with an empty list, so every
 * total here is the order's own. The paid edition answers the filter below for a shop whose vouchers
 * are for multiple uses, and the whole of that treatment lives in pro/.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Documents;

use BulCommerce\Orders\SaleOrder;
use BulCommerce\Orders\WooOrder;
use BulCommerce\Vat\Money;

final class Settlements {

	/**
	 * The order, as WooCommerce's own object, or null for a shop that is not WooCommerce.
	 *
	 * @param SaleOrder|\WC_Order $order
	 */
	private static function native( $order ): ?\WC_Order {
		$native = $order instanceof WooOrder ? $order->native() : $order;
		return $native instanceof \WC_Order ? $native : null;
	}

	/**
	 * Amounts that settled part of this order without being charged to the buyer, each a positive
	 * amount in minor units, with the order item ids it comes from (those lines are then not read
	 * into the document: they are a payment, not something sold).
	 *
	 * @param SaleOrder|\WC_Order $order
	 * @return array<int,array{label:string,amount_minor:int,items:int[]}>
	 */
	public static function rows( $order ): array {
		$native = self::native( $order );
		if ( ! $native || ! function_exists( 'apply_filters' ) ) {
			return array();
		}
		/**
		 * Parts of the order settled otherwise than by the money it is charged.
		 *
		 * @param array<int,array{label:string,amount_minor:int,items?:int[]}> $rows
		 * @param \WC_Order                                                    $order
		 */
		$rows = (array) apply_filters( 'bulcommerce_order_settlements', array(), $native );
		$out  = array();
		foreach ( $rows as $row ) {
			$row    = (array) $row;
			$label  = trim( (string) ( $row['label'] ?? '' ) );
			$amount = (int) ( $row['amount_minor'] ?? 0 );
			if ( '' === $label || $amount <= 0 ) {
				continue;
			}
			$out[] = array(
				'label'        => $label,
				'amount_minor' => $amount,
				'items'        => array_values( array_filter( array_map( 'intval', (array) ( $row['items'] ?? array() ) ) ) ),
			);
		}
		return $out;
	}

	/**
	 * @param SaleOrder|\WC_Order $order
	 */
	public static function total( $order ): int {
		return array_sum( array_column( self::rows( $order ), 'amount_minor' ) );
	}

	/**
	 * The order item ids that are a payment and not something sold.
	 *
	 * @param SaleOrder|\WC_Order $order
	 * @return int[]
	 */
	public static function item_ids( $order ): array {
		$ids = array();
		foreach ( self::rows( $order ) as $row ) {
			foreach ( $row['items'] as $id ) {
				$ids[] = $id;
			}
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * What a document for the whole of this order must add up to: the money the order is charged,
	 * plus whatever else settled it. Without a settlement this is the order total itself, which is
	 * what the free edition always sees.
	 *
	 * @param SaleOrder|\WC_Order $order
	 */
	public static function charged_minor( $order ): int {
		return Money::to_minor( (float) $order->get_total() ) + self::total( $order );
	}

	/** Whether part of this document's amount was met with something other than money. */
	public static function settled( array $payload ): bool {
		return array() !== self::payment_rows( $payload );
	}

	/**
	 * The rows printed under the amount of the document: what was settled with something other than
	 * money, and what is left to pay. Nothing at all when nothing was settled, which is every
	 * document the free edition issues.
	 *
	 * @return array<int,array{0:string,1:int}>
	 */
	public static function payment_rows( array $payload ): array {
		$rows   = array();
		$settled = 0;
		foreach ( (array) ( $payload['settlements'] ?? array() ) as $row ) {
			$row    = (array) $row;
			$label  = trim( (string) ( $row['label'] ?? '' ) );
			$amount = (int) ( $row['amount_minor'] ?? 0 );
			if ( '' === $label || $amount <= 0 ) {
				continue;
			}
			$rows[]   = array( $label, $amount );
			$settled += $amount;
		}
		if ( ! $rows ) {
			return array();
		}
		$rows[] = array( 'За плащане', (int) ( $payload['gross_minor'] ?? 0 ) - $settled );
		return $rows;
	}
}
