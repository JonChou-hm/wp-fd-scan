<?php
/**
 * Day of week rule type.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Date/Time → Day of week.
 */
class WPEXT_Dealpulse_Rule_Type_Day extends WPEXT_Dealpulse_Abstract_Rule_Type {

	/**
	 * Get slug.
	 */
	public function get_slug() {
		return 'rule_day';
	}

	/**
	 * Get label.
	 */
	public function get_label() {
		return __( 'Day of week', 'dealpulse' );
	}

	/**
	 * Get group.
	 */
	public function get_group() {
		return __( 'Date / Time', 'dealpulse' );
	}

	/**
	 * Get rule type.
	 */
	public function get_rule_type() {
		return 'Select';
	}

	/**
	 * Get possible values.
	 */
	public function get_possible_values() {
		return array(
			'mon' => __( 'Monday', 'dealpulse' ),
			'tue' => __( 'Tuesday', 'dealpulse' ),
			'wed' => __( 'Wednesday', 'dealpulse' ),
			'thu' => __( 'Thursday', 'dealpulse' ),
			'fri' => __( 'Friday', 'dealpulse' ),
			'sat' => __( 'Saturday', 'dealpulse' ),
			'sun' => __( 'Sunday', 'dealpulse' ),
		);
	}

	/**
	 * Get operators.
	 */
	public function get_operators() {
		return array(
			array(
				'value' => 'any',
				'label' => __( 'matches any of', 'dealpulse' ),
			),
			array(
				'value' => 'none',
				'label' => __( 'matches none of', 'dealpulse' ),
			),
		);
	}

	/**
	 * Get fields.
	 */
	public function get_fields() {
		$options = array();
		foreach ( $this->get_possible_values() as $value => $label ) {
			$options[ $value ] = $label;
		}

		return array(
			array(
				'key'         => 'condition',
				'type'        => 'options_select',
				'options'     => $options,
				'placeholder' => __( 'Select days…', 'dealpulse' ),
			),
		);
	}

	/**
	 * Get order.
	 */
	public function get_order() {
		return 40;
	}

	/**
	 * Get summary.
	 */
	public function get_summary( $rule = array() ) {
		$condition = isset( $rule['condition'] ) ? trim( (string) $rule['condition'] ) : '';
		if ( '' === $condition ) {
			return __( 'Any day', 'dealpulse' );
		}

		$days  = $this->get_possible_values();
		$codes = array_filter( array_map( 'trim', explode( ',', $condition ) ) );
		$names = array();
		foreach ( $codes as $code ) {
			$names[] = isset( $days[ $code ] ) ? $days[ $code ] : $code;
		}

		return implode( ', ', $names );
	}

	/**
	 * Check if rule matches.
	 */
	public function is_match( $rule_data, $context = array() ) {
		$condition = isset( $rule_data['condition'] ) ? trim( (string) $rule_data['condition'] ) : '';
		$map       = array( 'sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat' );
		$today     = $map[ (int) current_time( 'w' ) ]; // Site timezone, not UTC.

		// Backward compat: single value with default operators.
		if ( '' === $condition ) {
			return true;
		}

		// If no comma, legacy single-value format — check directly.
		if ( false === strpos( $condition, ',' ) && ! preg_match( '/^(any|none|all)$/', $condition ) ) {
			$operator = $rule_data['operator'] ?? '==';
			$match    = $today === sanitize_key( $condition );
			return '!=' === $operator ? ! $match : $match;
		}

		$selected = array_filter( array_map( 'trim', explode( ',', $condition ) ) );
		if ( empty( $selected ) ) {
			return true;
		}

		$operator = $rule_data['operator'] ?? 'any';
		if ( '==' === $operator ) {
			$operator = 'any'; } elseif ( '!=' === $operator ) {
			$operator = 'none'; }

			$match = in_array( $today, $selected, true );

			if ( 'none' === $operator || 'all' === $operator ) {
				return 'none' === $operator ? ! $match : $match;
			}

			return $match;
	}
}
