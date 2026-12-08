<?php
/**
 * When a phone's delivery history counts as risky — merchant thresholds.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Risk;

final class RiskPolicy {

	/**
	 * @param int $min_undelivered risky from this many parcels not collected …
	 * @param int $min_percent     … and at least this share of all parcels (0 = count only)
	 */
	public function __construct( public int $min_undelivered = 2, public int $min_percent = 30 ) {}

	public function is_risky( int $total, int $undelivered, int $percent ): bool {
		return $total > 0 && $undelivered >= max( 1, $this->min_undelivered ) && $percent >= max( 0, $this->min_percent );
	}
}
