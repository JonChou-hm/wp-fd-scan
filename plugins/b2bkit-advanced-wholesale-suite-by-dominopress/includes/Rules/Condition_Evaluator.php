<?php
/**
 * Condition Evaluator
 *
 * @package B2BKit\Rules
 */

namespace B2BKit\Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Condition_Evaluator {

	/**
	 * Evaluate if a rule's conditions match the given context.
	 *
	 * @param object  $rule    The rule database record.
	 * @param Context $context The current context.
	 * @return bool True if conditions are met, false otherwise.
	 */
	public function evaluate( $rule, Context $context ) {
		$conditions = $this->get_conditions( $rule->id );

		if ( empty( $conditions ) ) {
			return true; // No conditions mean rule applies universally.
		}

		foreach ( $conditions as $condition ) {
			$matched = $this->evaluate_condition( $condition, $context );
			if ( ! $matched ) {
				// We assume AND logic for now. If one fails, the rule fails.
				return false;
			}
		}

		return true;
	}

	private function evaluate_condition( $condition, Context $context ) {
		switch ( $condition->type ) {
			case 'customer_group':
				return $this->compare( $context->get_group_id(), $condition->operator, $condition->value );
			case 'cart_subtotal':
				return $this->compare( $context->get_cart_subtotal(), $condition->operator, $condition->value );
			// Add more conditions here
			default:
				return false;
		}
	}

	private function compare( $left, $operator, $right ) {
		switch ( $operator ) {
			case 'equals':
				return $left == $right;
			case 'not_equals':
				return $left != $right;
			case 'greater_than':
				return $left > $right;
			case 'less_than':
				return $left < $right;
			default:
				return false;
		}
	}

	private function get_conditions( $rule_id ) {
		// MOCK: Empty conditions means it always evaluates to true
		return array();
	}
}
