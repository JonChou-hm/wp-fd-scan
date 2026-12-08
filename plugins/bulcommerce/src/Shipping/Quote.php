<?php
/**
 * A shipping price, and where it came from.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class Quote {

	public const SOURCE_LIVE  = 'live';
	public const SOURCE_TABLE = 'table';

	public function __construct(
		public int $price_minor,
		public string $currency,
		public string $source,
		public string $fallback_reason = '',
		/** delivery date the courier expects (Y-m-d), when it gives one with the price */
		public string $delivery_date = ''
	) {
		if ( $price_minor < 0 ) {
			throw new \InvalidArgumentException( 'A price cannot be negative.' );
		}
	}
}
