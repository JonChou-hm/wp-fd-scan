<?php
/**
 * Evaluates feed conditions (OR of AND groups).
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Feeds;

defined( 'ABSPATH' ) || exit;

/**
 * Condition evaluator.
 */
class Filter_Evaluator {

	/**
	 * Operators (id => label) for the UI.
	 *
	 * @return array<string,string>
	 */
	public static function operators() {
		return array(
			'is'              => __( 'is', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'is_not'          => __( 'is not', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'contains'        => __( 'contains', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'not_contains'    => __( 'does not contain', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'in'              => __( 'is one of (comma separated)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'not_in'          => __( 'is not one of (comma separated)', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'starts_with'     => __( 'starts with', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'not_starts_with' => __( 'does not start with', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'ends_with'       => __( 'ends with', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'not_ends_with'   => __( 'does not end with', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'gt'              => __( 'greater than', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'lt'              => __( 'less than', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'date_after'      => __( 'date is after', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'date_before'     => __( 'date is before', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'date_on'         => __( 'date is on', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'empty'           => __( 'is empty', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'not_empty'       => __( 'is not empty', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
		);
	}

	/**
	 * Evaluate.
	 *
	 * @param array         $filters Filters config.
	 * @param Context       $context Context.
	 * @param Field_Sources $sources Sources.
	 * @return array{pass:bool,details:array} Details per condition for logs.
	 */
	public static function evaluate( array $filters, Context $context, Field_Sources $sources ) {
		if ( empty( $filters['enabled'] ) || empty( $filters['groups'] ) ) {
			return array(
				'pass'    => true,
				'details' => array(),
			);
		}
		$details = array();
		$pass    = false;
		foreach ( $filters['groups'] as $gi => $group ) {
			$group_pass = true;
			foreach ( (array) $group as $cond ) {
				$source    = (string) ( $cond['source'] ?? '' );
				$actual    = 0 === strpos( $source, 'meta:' ) ? $sources->resolve_meta( substr( $source, 5 ), $context ) : $sources->resolve( $source, $context );
				$ok        = self::compare( $actual, (string) ( $cond['operator'] ?? 'is' ), (string) ( $cond['value'] ?? '' ), $source );
				$details[] = array(
					'group'    => $gi,
					'source'   => $source,
					'operator' => $cond['operator'] ?? 'is',
					'expected' => $cond['value'] ?? '',
					'actual'   => is_scalar( $actual ) ? (string) $actual : wp_json_encode( $actual ),
					'pass'     => $ok,
				);
				if ( ! $ok ) {
					$group_pass = false;
				}
			}
			if ( $group_pass ) {
				$pass = true;
			}
		}
		return array(
			'pass'    => $pass,
			'details' => $details,
		);
	}

	/**
	 * Compare one condition. String comparisons are case-insensitive.
	 *
	 * @param mixed  $actual   Actual.
	 * @param string $operator Operator.
	 * @param string $expected Expected.
	 * @param string $source   Source key (country sources accept code or name).
	 * @return bool
	 */
	public static function compare( $actual, $operator, $expected, $source = '' ) {
		if ( is_array( $actual ) ) {
			$actual = implode( ', ', array_map( 'strval', $actual ) );
		}
		$a = strtolower( trim( (string) $actual ) );
		$e = strtolower( trim( $expected ) );

		// Allow "Germany" to match DE and vice versa.
		if ( $a && $e && preg_match( '/_country$/', $source ) && in_array( $operator, array( 'is', 'is_not', 'in', 'not_in' ), true ) ) {
			$countries = array_change_key_case( array_map( 'strtolower', array_map( 'html_entity_decode', WC()->countries->get_countries() ) ), CASE_LOWER );
			$a         = isset( $countries[ $a ] ) ? $a . '|' . $countries[ $a ] : $a;
		}
		$list    = array_filter( array_map( 'trim', explode( ',', $e ) ), 'strlen' );
		$matches = static function ( $needle ) use ( $a ) {
			return in_array( $needle, explode( '|', $a ), true ) || $needle === $a;
		};

		switch ( $operator ) {
			case 'is':
				return $matches( $e );
			case 'is_not':
				return ! $matches( $e );
			case 'contains':
				return '' !== $e && false !== strpos( $a, $e );
			case 'not_contains':
				return '' === $e || false === strpos( $a, $e );
			case 'in':
				foreach ( $list as $item ) {
					if ( $matches( $item ) ) {
						return true;
					}
				}
				return false;
			case 'not_in':
				foreach ( $list as $item ) {
					if ( $matches( $item ) ) {
						return false;
					}
				}
				return true;
			case 'starts_with':
				return '' !== $e && 0 === strpos( $a, $e );
			case 'not_starts_with':
				return '' === $e || 0 !== strpos( $a, $e );
			case 'ends_with':
				return '' !== $e && substr( $a, -strlen( $e ) ) === $e;
			case 'not_ends_with':
				return '' === $e || substr( $a, -strlen( $e ) ) !== $e;
			case 'gt':
				return is_numeric( $actual ) && is_numeric( $expected ) && (float) $actual > (float) $expected;
			case 'lt':
				return is_numeric( $actual ) && is_numeric( $expected ) && (float) $actual < (float) $expected;
			case 'date_after':
			case 'date_before':
			case 'date_on':
				$ta = strtotime( (string) $actual );
				$te = strtotime( $expected );
				if ( ! $ta || ! $te ) {
					return false;
				}
				if ( 'date_on' === $operator ) {
					return wp_date( 'Y-m-d', $ta ) === wp_date( 'Y-m-d', $te );
				}
				return 'date_after' === $operator ? $ta > $te : $ta < $te;
			case 'empty':
				return '' === $a;
			case 'not_empty':
				return '' !== $a;
		}

		/**
		 * Evaluate a custom operator.
		 *
		 * @since 1.0.0
		 * @param bool   $result   Result.
		 * @param mixed  $actual   Actual value.
		 * @param string $operator Operator.
		 * @param string $expected Expected value.
		 */
		return (bool) apply_filters( 'wksfc_filter_compare', false, $actual, $operator, $expected );
	}
}
