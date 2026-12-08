<?php
/**
 * Cart snapshot.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable list of cart lines.
 */
final class Cart {

	/**
	 * Lines.
	 *
	 * @var CartLine[]
	 */
	private $lines;

	/**
	 * Constructor.
	 *
	 * @param CartLine[] $lines Cart lines.
	 */
	public function __construct( array $lines ) {
		$this->lines = array_values(
			array_filter(
				$lines,
				static function ( $line ) {
					return $line instanceof CartLine && $line->quantity() > 0;
				}
			)
		);
	}

	/**
	 * All lines.
	 *
	 * @return CartLine[]
	 */
	public function lines(): array {
		return $this->lines;
	}

	/**
	 * Whether the cart has no lines.
	 *
	 * @return bool
	 */
	public function is_empty(): bool {
		return array() === $this->lines;
	}

	/**
	 * Total quantity of the given lines.
	 *
	 * @param CartLine[] $lines Lines.
	 * @return int
	 */
	public static function quantity_of( array $lines ): int {
		$total = 0;
		foreach ( $lines as $line ) {
			$total += $line->quantity();
		}
		return $total;
	}

	/**
	 * Total subtotal of the given lines.
	 *
	 * @param CartLine[] $lines Lines.
	 * @return float
	 */
	public static function subtotal_of( array $lines ): float {
		$total = 0.0;
		foreach ( $lines as $line ) {
			$total += $line->subtotal();
		}
		return $total;
	}
}
