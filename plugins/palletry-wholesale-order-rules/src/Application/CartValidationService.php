<?php
/**
 * Validates a customer's cart against their minimums.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Application;

defined( 'ABSPATH' ) || exit;

use WholesaleOrderRules\Domain\Cart;
use WholesaleOrderRules\Domain\MinimumsEvaluator;

/**
 * Turns unmet minimums into customer-facing messages.
 */
final class CartValidationService {

	/**
	 * Rule resolver.
	 *
	 * @var RuleResolver
	 */
	private $resolver;

	/**
	 * Evaluator.
	 *
	 * @var MinimumsEvaluator
	 */
	private $evaluator;

	/**
	 * Message formatter.
	 *
	 * @var MessageFormatter
	 */
	private $formatter;

	/**
	 * Constructor.
	 *
	 * @param RuleResolver      $resolver  Rule resolver.
	 * @param MinimumsEvaluator $evaluator Evaluator.
	 * @param MessageFormatter  $formatter Message formatter.
	 */
	public function __construct( RuleResolver $resolver, MinimumsEvaluator $evaluator, MessageFormatter $formatter ) {
		$this->resolver  = $resolver;
		$this->evaluator = $evaluator;
		$this->formatter = $formatter;
	}

	/**
	 * Whether any rule applies to these roles, so callers can skip reading the cart.
	 *
	 * @param string[] $roles User roles.
	 * @return bool
	 */
	public function has_rules_for( array $roles ): bool {
		return array() !== $this->resolver->for_roles( $roles );
	}

	/**
	 * Error messages for the cart; empty when the cart is valid.
	 *
	 * @param string[] $roles User roles.
	 * @param Cart     $cart  Cart.
	 * @return string[]
	 */
	public function errors( array $roles, Cart $cart ): array {
		if ( $cart->is_empty() ) {
			return array();
		}

		$rules = $this->resolver->for_roles( $roles );
		if ( array() === $rules ) {
			return array();
		}

		return array_values(
			array_unique( array_map( array( $this->formatter, 'format' ), $this->evaluator->evaluate( $rules, $cart ) ) )
		);
	}
}
