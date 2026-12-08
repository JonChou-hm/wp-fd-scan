<?php
/**
 * Base Anthropic tool (name + input_schema + execute).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Tool_Abstract
 */
abstract class Kinedio_Tool_Abstract {

	/**
	 * Tool name (snake_case).
	 *
	 * @return string
	 */
	abstract public function get_name();

	/**
	 * Description for the model.
	 *
	 * @return string
	 */
	abstract public function get_description();

	/**
	 * JSON Schema object (type object, properties, ...).
	 *
	 * @return array
	 */
	abstract public function get_input_schema();

	/**
	 * Tool execution.
	 *
	 * @param array $input Decoded input.
	 * @return array JSON-serializable data for tool_result.
	 */
	abstract public function execute( array $input );

	/**
	 * Anthropic API definition.
	 *
	 * @return array
	 */
	public function get_definition() {
		return array(
			'name'         => $this->get_name(),
			'description'  => $this->get_description(),
			'input_schema' => $this->get_input_schema(),
		);
	}
}
