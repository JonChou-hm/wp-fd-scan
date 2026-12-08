<?php
/**
 * The coupon discount on a document line, without VAT — recorded on sale
 * documents when they are issued, because the NRA audit file shows prices
 * before discount and an order can be edited later.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Nra;

use BulCommerce\Vat\Money;

final class LineDiscount {

	/**
	 * @param array{kind?:string,ref?:string,quantity?:string,net_minor?:int,gross_minor?:int} $line document line
	 */
	public static function net( array $line, \WC_Order $order, ?\BulCommerce\Vat\CurrencyConversion $fx = null ): int {
		$net   = (int) ( $line['net_minor'] ?? 0 );
		$gross = (int) ( $line['gross_minor'] ?? 0 );
		if ( 'product' !== ( $line['kind'] ?? '' ) || '' === (string) ( $line['ref'] ?? '' ) || $gross <= 0 || $net <= 0 ) {
			return 0;
		}
		$item = $order->get_item( (int) $line['ref'] );
		if ( ! $item instanceof \WC_Order_Item_Product || $item->get_quantity() <= 0 ) {
			return 0;
		}
		$discount = Money::to_minor( (float) $item->get_subtotal() + (float) $item->get_subtotal_tax() ) - Money::to_minor( (float) $item->get_total() + (float) $item->get_total_tax() );
		if ( $fx ) {
			$discount = $fx->to_eur( $discount ); // the document line is in euro
		}
		if ( $discount <= 0 ) {
			return 0;
		}
		// Scale to the quantity on the document (items refunded before it are not on it), then to net.
		$share = min( 1.0, (float) ( $line['quantity'] ?? 0 ) / $item->get_quantity() );
		return Money::div_round( (int) round( $discount * $share ) * $net, $gross );
	}
}
