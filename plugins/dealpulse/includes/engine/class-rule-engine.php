<?php
/**
 * Rule group evaluation.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Evaluates deal rule groups.
 */
class WPEXT_Dealpulse_Rule_Engine {

	/**
	 * OR across groups, AND within group.
	 *
	 * @param array<string, mixed> $groups Rule groups.
	 * @param array<string, mixed> $context Runtime context.
	 * @return bool
	 */
	public static function match_groups( $groups, $context = array() ) {
		if ( empty( $groups ) || ! is_array( $groups ) ) {
			return true;
		}

		/**
		 * Bypass rule engine.
		 *
		 * @param bool|null            $override Override result.
		 * @param array<string, mixed> $groups   Groups.
		 * @param array<string, mixed> $context  Context.
		 */
		$override = apply_filters( 'wpext_dealpulse_modify_rules', null, $groups, $context );
		if ( null !== $override ) {
			return (bool) $override;
		}

		foreach ( $groups as $group ) {
			if ( ! is_array( $group ) || empty( $group ) ) {
				continue;
			}

			$group_match = true;
			$rule_count  = 0;

			foreach ( $group as $rule ) {
				if ( ! is_array( $rule ) ) {
					continue;
				}

				$slug = isset( $rule['rule_type'] ) ? sanitize_key( $rule['rule_type'] ) : '';
				if ( '' === $slug ) {
					continue;
				}

				$type = WPEXT_Dealpulse_Rule_Type_Registry::get( $slug );
				if ( ! $type ) {
					continue;
				}

				++$rule_count;

				if ( ! self::match_rule( $rule, $context ) ) {
					$group_match = false;
					break;
				}
			}

			if ( 0 === $rule_count ) {
				continue;
			}

			if ( $group_match ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $rule Rule row.
	 * @param array<string, mixed> $context Context.
	 * @return bool
	 */
	public static function match_rule( $rule, $context = array() ) {
		$slug = isset( $rule['rule_type'] ) ? sanitize_key( $rule['rule_type'] ) : '';
		if ( '' === $slug ) {
			return true;
		}

		$type = WPEXT_Dealpulse_Rule_Type_Registry::get( $slug );
		if ( ! $type ) {
			return false;
		}

		$match = $type->is_match( $rule, $context );

		/**
		 * Filter individual rule match.
		 *
		 * @param bool                 $match   Result.
		 * @param array<string, mixed> $rule    Rule data.
		 * @param array<string, mixed> $context Context.
		 * @param string               $slug    Rule slug.
		 */
		return (bool) apply_filters( 'wpext_dealpulse_rule_is_match', $match, $rule, $context, $slug );
	}
}
