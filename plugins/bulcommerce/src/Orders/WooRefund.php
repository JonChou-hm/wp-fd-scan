<?php
/**
 * A WooCommerce refund, as the document layer sees it.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Orders;

final class WooRefund implements SaleRefund {

	public function __construct( private \WC_Order_Refund $refund ) {}

	public function refund(): \WC_Order_Refund {
		return $this->refund;
	}

	public function get_id(): int {
		return $this->refund->get_id();
	}

	/** WooCommerce keeps a refund as a negative order and its amount as a positive number. */
	public function get_amount(): float {
		return (float) $this->refund->get_amount();
	}

	public function get_reason(): string {
		return trim( (string) $this->refund->get_reason() );
	}

	public function created_date(): string {
		$date = $this->refund->get_date_created();
		return $date ? $date->date( 'Y-m-d' ) : '';
	}
}
