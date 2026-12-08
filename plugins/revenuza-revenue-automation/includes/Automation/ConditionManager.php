<?php
/**
 * Condition evaluator for automation rules.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Automation;

use Revenuza\RevenueAutomation\Support\Logger;
use WC_Order;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Class ConditionManager
 */
class ConditionManager {

	/**
	 * Evaluate all conditions for a given context.
	 *
	 * Returns true if ALL conditions evaluate to true (AND logic), or if conditions array is empty.
	 *
	 * @param array<int, array<string, mixed>>                      $conditions Array of condition definitions.
	 * @param AutomationEvaluationContext|WC_Order|array<string, mixed>|null $context Context object.
	 * @return bool
	 */
	public function evaluate( array $conditions, $context ): bool {
		if ( empty( $conditions ) ) {
			return true;
		}

		$eval_context = AutomationEvaluationContext::wrap( $context );

		foreach ( $conditions as $condition ) {
			if ( ! is_array( $condition ) ) {
				continue;
			}

			if ( ! $this->evaluate_single( $condition, $eval_context ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Evaluate a single condition definition.
	 *
	 * @param array<string, mixed>                                  $condition Condition definition.
	 * @param AutomationEvaluationContext|WC_Order|array<string, mixed>|null $context Context object.
	 * @return bool
	 */
	public function evaluate_single( array $condition, $context ): bool {
		try {
			$eval_context = AutomationEvaluationContext::wrap( $context );

			/**
			 * Filter custom condition evaluation.
			 *
			 * @param bool|null                          $custom_result Filtered result or null to use built-in evaluation.
			 * @param array<string, mixed>               $condition     Condition definition.
			 * @param AutomationEvaluationContext        $eval_context  Wrapped evaluation context.
			 */
			$custom_result = apply_filters(
				'revenuza_evaluate_custom_condition',
				null,
				$condition,
				$eval_context
			);

			if ( is_bool( $custom_result ) ) {
				return $custom_result;
			}

			$field    = sanitize_key( (string) ( $condition['field'] ?? '' ) );
			$operator = (string) ( $condition['operator'] ?? '==' );
			$target   = $condition['value'] ?? '';

			switch ( $field ) {
				case 'customer_order_count':
					$actual = $eval_context->get_customer_order_count();
					break;

				case 'customer_total_spent':
					$actual = $eval_context->get_customer_total_spent();
					break;

				case 'product_ids_in_order':
				case 'product_ids_in_cart':
					$actual = $eval_context->get_product_ids();
					break;

				case 'product_categories_in_order':
				case 'product_categories_in_cart':
					$actual = $eval_context->get_category_ids();
					break;

				case 'coupon_used':
					$actual = $eval_context->get_coupon_codes();
					break;

				default:
					$raw_obj = $eval_context->get_raw_context();
					$actual  = $this->extract_field_value( $field, $raw_obj );
					break;
			}

			return $this->compare( $actual, $operator, $target );
		} catch ( Throwable $e ) {
			Logger::log(
				'error',
				'Automation condition evaluation exception safely caught.',
				array(
					'message' => $e->getMessage(),
					'field'   => $condition['field'] ?? 'unknown',
				)
			);
			return false;
		}
	}

	/**
	 * Extract field value from context.
	 *
	 * @param string                             $field   Field name.
	 * @param WC_Order|array<string, mixed>|null $context Context object.
	 * @return mixed
	 */
	public function extract_field_value( string $field, $context ) {
		if ( $context instanceof WC_Order ) {
			switch ( $field ) {
				case 'order_total':
					return floatval( $context->get_total() );

				case 'order_status':
					return sanitize_key( (string) $context->get_status() );

				case 'payment_method':
					return sanitize_key( (string) $context->get_payment_method() );

				case 'shipping_country':
					return (string) $context->get_shipping_country();

				case 'billing_country':
					return (string) $context->get_billing_country();

				case 'customer_role':
					$user_id = $context->get_customer_id();
					if ( $user_id > 0 ) {
						$user = get_userdata( $user_id );
						return $user ? (array) $user->roles : array( 'guest' );
					}
					return array( 'guest' );

				default:
					return '';
			}
		}

		if ( is_array( $context ) ) {
			switch ( $field ) {
				case 'cart_total':
					return floatval( $context['cart_total'] ?? 0 );

				case 'cart_item_count':
					$items = is_array( $context['cart_data'] ?? null ) ? $context['cart_data'] : array();
					$count = 0;
					foreach ( $items as $item ) {
						$count += absint( $item['quantity'] ?? 1 );
					}
					return $count;

				default:
					return '';
			}
		}

		return '';
	}

	/**
	 * Compare actual value against target using operator.
	 *
	 * @param mixed  $actual   Actual value.
	 * @param string $operator Comparison operator.
	 * @param mixed  $target   Target comparison value.
	 * @return bool
	 */
	public function compare( $actual, string $operator, $target ): bool {
		switch ( $operator ) {
			case '>':
				return floatval( $actual ) > floatval( $target );

			case '>=':
				return floatval( $actual ) >= floatval( $target );

			case '<':
				return floatval( $actual ) < floatval( $target );

			case '<=':
				return floatval( $actual ) <= floatval( $target );

			case '==':
			case 'equals':
				if ( is_array( $actual ) ) {
					$actual_norm = array_map( 'strtolower', array_map( 'strval', $actual ) );
					$target_norm = strtolower( trim( (string) $target ) );
					return in_array( $target_norm, $actual_norm, true );
				}
				return strtolower( trim( (string) $actual ) ) === strtolower( trim( (string) $target ) );

			case '!=':
			case 'not_equals':
				if ( is_array( $actual ) ) {
					$actual_norm = array_map( 'strtolower', array_map( 'strval', $actual ) );
					$target_norm = strtolower( trim( (string) $target ) );
					return ! in_array( $target_norm, $actual_norm, true );
				}
				return strtolower( trim( (string) $actual ) ) !== strtolower( trim( (string) $target ) );

			case 'in':
				$list = is_array( $target ) ? $target : array_map( 'trim', explode( ',', (string) $target ) );
				$list = array_map( 'strtolower', array_map( 'strval', $list ) );
				if ( is_array( $actual ) ) {
					return count( array_intersect( array_map( 'strtolower', array_map( 'strval', $actual ) ), $list ) ) > 0;
				}
				return in_array( strtolower( (string) $actual ), $list, true );

			case 'not_in':
				$list = is_array( $target ) ? $target : array_map( 'trim', explode( ',', (string) $target ) );
				$list = array_map( 'strtolower', array_map( 'strval', $list ) );
				if ( is_array( $actual ) ) {
					return count( array_intersect( array_map( 'strtolower', array_map( 'strval', $actual ) ), $list ) ) === 0;
				}
				return ! in_array( strtolower( (string) $actual ), $list, true );

			case 'contains':
				if ( is_array( $actual ) ) {
					foreach ( $actual as $item ) {
						if ( false !== stripos( (string) $item, (string) $target ) ) {
							return true;
						}
					}
					return false;
				}
				return false !== stripos( (string) $actual, (string) $target );

			case 'not_contains':
				if ( is_array( $actual ) ) {
					foreach ( $actual as $item ) {
						if ( false !== stripos( (string) $item, (string) $target ) ) {
							return false;
						}
					}
					return true;
				}
				return false === stripos( (string) $actual, (string) $target );

			default:
				return false;
		}
	}
}
