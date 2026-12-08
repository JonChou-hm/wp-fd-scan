<?php
/**
 * Checks a cart against rule minimums.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Pure minimum-order checks on the whole cart: minimum quantity and minimum subtotal.
 */
final class MinimumsEvaluator {

	/**
	 * Evaluates rules against a cart.
	 *
	 * @param Rule[] $rules Rules that apply to the customer.
	 * @param Cart   $cart  Cart.
	 * @return Violation[]
	 */
	public function evaluate( array $rules, Cart $cart ): array {
		$violations = array();
		$lines      = $cart->lines();
		$quantity   = Cart::quantity_of( $lines );
		$amount     = Cart::subtotal_of( $lines );

		foreach ( $rules as $rule ) {
			if ( ! $rule->is_enabled() || $cart->is_empty() ) {
				continue;
			}

			if ( $rule->min_quantity() > 0 && $quantity < $rule->min_quantity() ) {
				$violations[] = new Violation( Violation::MIN_QUANTITY, $rule, $rule->min_quantity(), $quantity );
			}

			if ( $rule->min_amount() > 0 && self::less_than( $amount, $rule->min_amount() ) ) {
				$violations[] = new Violation( Violation::MIN_AMOUNT, $rule, $rule->min_amount(), $amount );
			}
		}

		return $violations;
	}

	/**
	 * Float comparison that ignores rounding noise below a thousandth.
	 *
	 * @param float $value   Value.
	 * @param float $minimum Minimum.
	 * @return bool
	 */
	private static function less_than( float $value, float $minimum ): bool {
		return $minimum - $value > 0.0005;
	}
}
