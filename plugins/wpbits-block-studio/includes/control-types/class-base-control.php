<?php
/**
 * Base Control Type
 *
 * Abstract base class for all control types.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */

namespace WPBitsBlockStudio\Control_Types;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base Control Type Class
 *
 * Abstract base class that all control types must extend.
 */
abstract class Base_Control {
	/**
	 * Control key/name.
	 *
	 * @var string
	 */
	protected $key;

	/**
	 * Control attributes.
	 *
	 * @var array
	 */
	protected $attr;

	/**
	 * Block namespace.
	 *
	 * @var string
	 */
	protected $namespace;

	/**
	 * Constructor.
	 *
	 * @param string $key             Control key/name.
	 * @param array  $attr            Control attributes.
	 * @param string $block_namespace Block namespace.
	 */
	public function __construct( $key, $attr, $block_namespace ) {
		$this->key       = $key;
		$this->attr      = $attr;
		$this->namespace = $block_namespace;
	}

	/**
	 * Render the control.
	 *
	 * @return string The rendered control code.
	 */
	abstract public function render();
}
