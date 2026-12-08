<?php
/**
 * A refund of a FluentCart order, as the document layer sees it.
 *
 * FluentCart keeps a refund as a transaction of its own against the order, with the amount it gave
 * back and, when the merchant refunded particular lines, which lines and how much off each. That is
 * what a credit note needs: the amount it corrects, and the lines it can name.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart\Documents;

use BulCommerce\Orders\SaleRefund;

final class FluentRefund implements SaleRefund {

	/** @param object $transaction a FluentCart order transaction of type "refund" */
	public function __construct( private $transaction ) {}

	public function get_id(): int {
		return (int) $this->transaction->id;
	}

	public function get_amount(): float {
		return abs( (int) round( (float) $this->transaction->total ) ) / 100;
	}

	public function get_reason(): string {
		return trim( (string) ( $this->meta()['reason'] ?? '' ) );
	}

	public function created_date(): string {
		return FluentOrder::shop_day( $this->transaction->created_at ?? '' );
	}

	/**
	 * How much this refund took off each line, by order item id.
	 *
	 * Empty when the merchant refunded a plain amount rather than lines, which is not a lack of detail
	 * to make up for: the credit note planner spreads such a refund over the invoice itself.
	 *
	 * @return array<int,int> order item id => minor units, positive
	 */
	public function per_item(): array {
		$out = array();
		foreach ( (array) ( $this->meta()['refunded_items'] ?? array() ) as $row ) {
			$row    = (array) $row;
			$id     = (int) ( $row['id'] ?? 0 );
			$amount = (int) round( (float) ( $row['refund_amount'] ?? 0 ) );
			if ( $id > 0 && $amount > 0 ) {
				$out[ $id ] = ( $out[ $id ] ?? 0 ) + $amount;
			}
		}
		return $out;
	}

	/** How many units of a line this refund took back, or 0 when it did not count units. */
	public function units_of( int $item_id ): float {
		foreach ( (array) ( $this->meta()['refunded_items'] ?? array() ) as $row ) {
			$row = (array) $row;
			if ( (int) ( $row['id'] ?? 0 ) === $item_id ) {
				return (float) ( $row['refund_qty'] ?? 0 );
			}
		}
		return 0.0;
	}

	/** @return array<string,mixed> */
	private function meta(): array {
		$meta = $this->transaction->meta ?? array();
		return is_array( $meta ) ? $meta : array();
	}
}
