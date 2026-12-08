<?php
/**
 * Date rule type.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Date/Time → Date.
 */
class WPEXT_Dealpulse_Rule_Type_Date extends WPEXT_Dealpulse_Abstract_Rule_Type {

	/**
	 * Get slug.
	 */
	public function get_slug() {
		return 'rule_date';
	}

	/**
	 * Get label.
	 */
	public function get_label() {
		return __( 'Date', 'dealpulse' );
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
		return 'Text';
	}

	/**
	 * Get operators.
	 */
	public function get_operators() {
		return array(
			array(
				'value' => '==',
				'label' => __( 'is', 'dealpulse' ),
			),
			array(
				'value' => '!=',
				'label' => __( 'is not', 'dealpulse' ),
			),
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
	 * Get fields.
	 */
	public function get_fields() {
		return array(
			array(
				'key'         => 'condition',
				'type'        => 'text',
				'placeholder' => 'YYYY-MM-DD',
			),
		);
	}

	/**
	 * Get order.
	 */
	public function get_order() {
		return 41;
	}

	/**
	 * Check if rule matches.
	 */
	public function is_match( $rule_data, $context = array() ) {
		$today    = current_time( 'Y-m-d' );
		$expected = (string) ( $rule_data['condition'] ?? '' );
		$operator = $rule_data['operator'] ?? '==';
		return WPEXT_Dealpulse_Rule_Helpers::compare( $today, $expected, $operator );
	}
}
