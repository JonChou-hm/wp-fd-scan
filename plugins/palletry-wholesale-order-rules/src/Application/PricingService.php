<?php
/**
 * Wholesale prices for a customer's cart.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Application;

defined( 'ABSPATH' ) || exit;

use WholesaleOrderRules\Domain\Cart;

/**
 * Applies the discount of the customer's rules to each cart line. The lowest price wins.
 */
final class PricingService {

	/**
	 * Resolver.
	 *
	 * @var RuleResolver
	 */
	private $resolver;

	/**
	 * Constructor.
	 *
	 * @param RuleResolver $resolver Resolver.
	 */
	public function __construct( RuleResolver $resolver ) {
		$this->resolver = $resolver;
	}

	/**
	 * Whether any rule applies to the roles.
	 *
	 * @param string[] $roles Customer roles.
	 * @return bool
	 */
	public function has_rules_for( array $roles ): bool {
		return array() !== $this->resolver->for_roles( $roles );
	}

	/**
	 * Unit prices keyed by cart item key, for lines a rule discounts.
	 *
	 * @param string[] $roles Customer roles.
	 * @param Cart     $cart  Cart.
	 * @return array<string, float>
	 */
	public function prices( array $roles, Cart $cart ): array {
		$prices = array();

		foreach ( $this->resolver->for_roles( $roles ) as $rule ) {
			if ( $rule->discount() <= 0 ) {
				continue;
			}
			foreach ( $cart->lines() as $line ) {
				$price = $rule->price_for( $line->regular_price() );
				if ( ! isset( $prices[ $line->key() ] ) || $price < $prices[ $line->key() ] ) {
					$prices[ $line->key() ] = $price;
				}
			}
		}

		return $prices;
	}
}
