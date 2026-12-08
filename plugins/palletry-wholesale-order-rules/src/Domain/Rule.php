<?php
/**
 * A wholesale order rule.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable order-wide rule: who it is for, the minimums it enforces and the discount it gives.
 */
final class Rule {

	/**
	 * Largest minimum quantity a rule keeps. Larger values are clamped.
	 */
	const MAX_QUANTITY = 1000000;

	/**
	 * Rule ID.
	 *
	 * @var string
	 */
	private $id;

	/**
	 * Admin label.
	 *
	 * @var string
	 */
	private $name;

	/**
	 * Whether the rule is active.
	 *
	 * @var bool
	 */
	private $enabled;

	/**
	 * User roles the rule applies to.
	 *
	 * @var string[]
	 */
	private $roles;

	/**
	 * Minimum number of items in the order, 0 for none.
	 *
	 * @var int
	 */
	private $min_quantity;

	/**
	 * Minimum order subtotal, 0 for none.
	 *
	 * @var float
	 */
	private $min_amount;

	/**
	 * Percent off the regular price, 0 to 100.
	 *
	 * @var float
	 */
	private $discount;

	/**
	 * Constructor. Out-of-range minimums are clamped, so a stored rule can never block every checkout.
	 *
	 * @param string   $id           Rule ID.
	 * @param string   $name         Admin label.
	 * @param bool     $enabled      Whether the rule is active.
	 * @param string[] $roles        User roles.
	 * @param int      $min_quantity Minimum items, 0 for none.
	 * @param float    $min_amount   Minimum subtotal, 0 for none.
	 * @param float    $discount     Percent off the regular price.
	 */
	public function __construct( string $id, string $name, bool $enabled, array $roles, int $min_quantity = 0, float $min_amount = 0.0, float $discount = 0.0 ) {
		$this->id           = $id;
		$this->name         = $name;
		$this->enabled      = $enabled;
		$this->roles        = array_values( array_unique( array_map( 'strval', $roles ) ) );
		$this->min_quantity = min( max( 0, $min_quantity ), self::MAX_QUANTITY );
		$this->min_amount   = is_finite( $min_amount ) ? max( 0.0, $min_amount ) : 0.0;
		// An out-of-range discount is dropped, not clamped: clamping 250 to 100 would give products away.
		$this->discount = is_finite( $discount ) && $discount >= 0 && $discount <= 100 ? $discount : 0.0;
	}

	/**
	 * Rule ID.
	 *
	 * @return string
	 */
	public function id(): string {
		return $this->id;
	}

	/**
	 * Admin label.
	 *
	 * @return string
	 */
	public function name(): string {
		return $this->name;
	}

	/**
	 * Whether the rule is active.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->enabled;
	}

	/**
	 * User roles.
	 *
	 * @return string[]
	 */
	public function roles(): array {
		return $this->roles;
	}

	/**
	 * Minimum items, 0 for none.
	 *
	 * @return int
	 */
	public function min_quantity(): int {
		return $this->min_quantity;
	}

	/**
	 * Minimum subtotal, 0 for none.
	 *
	 * @return float
	 */
	public function min_amount(): float {
		return $this->min_amount;
	}

	/**
	 * Percent off the regular price.
	 *
	 * @return float
	 */
	public function discount(): float {
		return $this->discount;
	}

	/**
	 * Whether the rule applies to any of the given roles.
	 *
	 * @param string[] $roles Customer roles.
	 * @return bool
	 */
	public function applies_to_any_role( array $roles ): bool {
		return array() !== array_intersect( $this->roles, $roles );
	}

	/**
	 * Wholesale unit price for a regular price.
	 *
	 * @param float $regular_price Regular unit price.
	 * @return float
	 */
	public function price_for( float $regular_price ): float {
		return max( 0.0, $regular_price * ( 1 - $this->discount / 100 ) );
	}
}
