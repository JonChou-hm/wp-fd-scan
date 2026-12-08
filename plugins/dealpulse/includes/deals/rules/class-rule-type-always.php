<?php
/**
 * Always rule (lite).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * General → Always.
 */
class WPEXT_Dealpulse_Rule_Type_Always extends WPEXT_Dealpulse_Abstract_Rule_Type {

	/**
	 * Get slug.
	 */
	public function get_slug() {
		return 'general_always';
	}

	/**
	 * Get label.
	 */
	public function get_label() {
		return __( 'Always', 'dealpulse' );
	}

	/**
	 * Get group.
	 */
	public function get_group() {
		return __( 'General', 'dealpulse' );
	}

	/**
	 * Get fields.
	 */
	public function get_fields() {
		return array();
	}

	/**
	 * Get operators.
	 */
	public function get_operators() {
		return array();
	}

	/**
	 * Get summary.
	 */
	public function get_summary( $rule = array() ) {
		return __( 'Deal will always display for all visitors on your site.', 'dealpulse' );
	}

	/**
	 * Get order.
	 */
	public function get_order() {
		return 1;
	}

	/**
	 * Check if rule matches.
	 */
	public function is_match( $rule_data, $context = array() ) {
		return true;
	}
}
