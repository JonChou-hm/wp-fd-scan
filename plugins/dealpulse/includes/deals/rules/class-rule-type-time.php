<?php
/**
 * Time of day rule type.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Date/Time → Time.
 */
class WPEXT_Dealpulse_Rule_Type_Time extends WPEXT_Dealpulse_Abstract_Rule_Type {

	/**
	 * Get slug.
	 */
	public function get_slug() {
		return 'rule_time';
	}

	/**
	 * Get label.
	 */
	public function get_label() {
		return __( 'Time', 'dealpulse' );
	}

	/**
	 * Get group.
	 */
	public function get_group() {
		return __( 'Date / Time', 'dealpulse' );
	}

	/**
	 * Get fields.
	 */
	public function get_fields() {
		return array(
			array(
				'key'         => 'condition',
				'type'        => 'text',
				'placeholder' => 'HH:MM',
			),
		);
	}

	/**
	 * Get operators.
	 */
	public function get_operators() {
		return array(
			array(
				'value' => '>',
				'label' => __( 'is after', 'dealpulse' ),
			),
			array(
				'value' => '<',
				'label' => __( 'is before', 'dealpulse' ),
			),
		);
	}

	/**
	 * Get order.
	 */
	public function get_order() {
		return 42;
	}

	/**
	 * Check if rule matches.
	 */
	public function is_match( $rule_data, $context = array() ) {
		$now      = current_time( 'H:i' );
		$expected = (string) ( $rule_data['condition'] ?? '' );
		$operator = $rule_data['operator'] ?? '>';
		return WPEXT_Dealpulse_Rule_Helpers::compare( $now, $expected, $operator );
	}
}
