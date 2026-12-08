<?php
/**
 * Converts rules to and from stored arrays.
 *
 * @package WholesaleOrderRules
 */

namespace WholesaleOrderRules\Application;

defined( 'ABSPATH' ) || exit;

use WholesaleOrderRules\Domain\Rule;

/**
 * Validates untrusted arrays (stored options, form posts) into rules and back.
 */
final class RuleSerializer {

	/**
	 * Builds a rule from an array, or null when the data is not a usable rule.
	 *
	 * @param mixed $data Raw data.
	 * @return Rule|null
	 */
	public function from_array( $data ): ?Rule {
		if ( ! is_array( $data ) ) {
			return null;
		}

		$roles = array_values( array_filter( array_map( 'strval', (array) ( $data['roles'] ?? array() ) ), 'strlen' ) );
		if ( array() === $roles ) {
			return null;
		}

		$id = (string) ( $data['id'] ?? '' );

		return new Rule(
			'' !== $id ? $id : self::new_id(),
			(string) ( $data['name'] ?? '' ),
			! empty( $data['enabled'] ),
			$roles,
			(int) ( $data['min_quantity'] ?? 0 ),
			(float) ( $data['min_amount'] ?? 0 ),
			(float) ( $data['discount'] ?? 0 )
		);
	}

	/**
	 * Converts a rule to an array for storage.
	 *
	 * @param Rule $rule Rule.
	 * @return array<string, mixed>
	 */
	public function to_array( Rule $rule ): array {
		return array(
			'id'           => $rule->id(),
			'name'         => $rule->name(),
			'enabled'      => $rule->is_enabled(),
			'roles'        => $rule->roles(),
			'min_quantity' => $rule->min_quantity(),
			'min_amount'   => $rule->min_amount(),
			'discount'     => $rule->discount(),
		);
	}

	/**
	 * Builds rules from a list of arrays, skipping invalid ones.
	 *
	 * @param mixed $rows Raw rows.
	 * @return Rule[]
	 */
	public function many_from_array( $rows ): array {
		return array_values( array_filter( array_map( array( $this, 'from_array' ), is_array( $rows ) ? $rows : array() ) ) );
	}

	/**
	 * New random rule ID.
	 *
	 * @return string
	 */
	private static function new_id(): string {
		return 'r' . bin2hex( random_bytes( 6 ) );
	}
}
