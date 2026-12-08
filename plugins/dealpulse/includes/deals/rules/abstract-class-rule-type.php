<?php
/**
 * Abstract rule type.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base rule type.
 */
abstract class WPEXT_Dealpulse_Abstract_Rule_Type {

	/**
	 * Unique slug, e.g. general_always.
	 *
	 * @return string
	 */
	abstract public function get_slug();

	/**
	 * Human label.
	 *
	 * @return string
	 */
	abstract public function get_label();

	/**
	 * Optgroup label in rule dropdown.
	 *
	 * @return string
	 */
	abstract public function get_group();

	/**
	 * UI input type for the React frontend.
	 *
	 * Supported types: 'Text', 'Select', 'Search', 'Number', 'product_qty'.
	 *
	 * @return string
	 */
	public function get_rule_type() {
		return 'Text';
	}

	/**
	 * Possible values for 'Select' rule type.
	 * Returns array of value => label pairs.
	 *
	 * @return array<string, string>
	 */
	public function get_possible_values() {
		return array();
	}

	/**
	 * Summary.
	 * @return array<int, array<string, string>>
	 */
	public function get_operators() {
		return array(
			array(
				'value' => '==',
				'label' => __( 'is equal to', 'dealpulse' ),
			),
			array(
				'value' => '!=',
				'label' => __( 'is not equal to', 'dealpulse' ),
			),
		);
	}

	/**
	 * Extra fields for React (text, product_select, search, select, number, …).
	 *
	 * Each field can have:
	 *   'key'         => string (the rule data key, e.g. 'condition')
	 *   'type'        => string ('text', 'product_select', 'search', 'select', 'number')
	 *   'placeholder' => string
	 *   'options'     => array (for 'select' type — array of value/label pairs)
	 *   'taxonomy'    => string (for 'search' type — e.g. 'product_cat', 'product_tag')
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_fields() {
		$type  = $this->get_rule_type();
		$field = array(
			'key'  => 'condition',
			'type' => 'text',
		);

		switch ( $type ) {
			case 'Select':
				$field['type']    = 'select';
				$field['options'] = $this->format_possible_values_for_field();
				break;
			case 'Search':
				$field['type']        = 'search';
				$field['taxonomy']    = $this->get_search_taxonomy();
				$field['placeholder'] = __( 'Search…', 'dealpulse' );
				break;
			case 'Number':
				$field['type']        = 'number';
				$field['placeholder'] = __( 'Enter a number', 'dealpulse' );
				break;
			case 'product_qty':
				$field['type']        = 'product_qty';
				$field['placeholder'] = __( 'Search products…', 'dealpulse' );
				break;
			default:
				$field['placeholder'] = __( 'Enter a value', 'dealpulse' );
				break;
		}

		return array( $field );
	}

	/**
	 * Format possible values for the field options array.
	 *
	 * @return array<int, array<string, string>>
	 */
	protected function format_possible_values_for_field() {
		$values  = $this->get_possible_values();
		$options = array();
		foreach ( $values as $value => $label ) {
			$options[] = array(
				'value' => $value,
				'label' => $label,
			);
		}
		return $options;
	}

	/**
	 * Taxonomy slug for 'Search' rule type.
	 *
	 * @return string
	 */
	public function get_search_taxonomy() {
		return '';
	}

	/**
	 * Evaluate the rule against provided data.
	 * Override in subclasses for server-side matching.
	 *
	 * @param array<string, mixed> $rule_data Saved rule data (operator, condition, etc).
	 * @param array<string, mixed> $context   Optional runtime data context.
	 * @return bool
	 */
	public function is_match( $rule_data, $context = array() ) {
		return true;
	}

	/**
	 * Short help shown beside the rule row.
	 *
	 * @param array<string, mixed> $rule Saved rule row.
	 * @return string
	 */
	public function get_summary( $rule = array() ) {
		return '';
	}

	/**
	 * Summary.
	 * @return int Lower sorts first in dropdown.
	 */
	public function get_order() {
		return 50;
	}

	/**
	 * Export for REST / React.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array() {
		return array(
			'slug'      => $this->get_slug(),
			'label'     => $this->get_label(),
			'group'     => $this->get_group(),
			'operators' => $this->get_operators(),
			'fields'    => $this->get_fields(),
			'order'     => $this->get_order(),
			'summary'   => $this->get_summary(),
			'rule_type' => $this->get_rule_type(),
		);
	}
}
