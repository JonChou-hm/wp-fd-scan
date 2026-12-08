<?php
/**
 * Money given back on an order, as the document layer needs to see it.
 *
 * A credit note corrects an invoice by the amount that was returned, so this is all a refund has to
 * be able to say: which one it is, how much, and why. Where the shop keeps it, and whether it is a
 * record of its own or a column on the order, is the shop's business.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Orders;

interface SaleRefund {

	/** The shop's own id of this refund; it goes on the credit note and must stay stable. */
	public function get_id(): int;

	/** How much was given back, a positive amount in the order currency. */
	public function get_amount(): float;

	/** What the merchant said when refunding, or '' when nothing was said. */
	public function get_reason(): string;

	/** Y-m-d the money was given back, in the shop's own time; the audit file reports refunds by day. */
	public function created_date(): string;
}
