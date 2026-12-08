<?php
/**
 * Base class for modules — wires up Settings access.
 *
 * @package Optimazz
 */

namespace Optimazz\Core;

defined( 'ABSPATH' ) || exit;

abstract class AbstractModule implements ModuleInterface {

	/**
	 * @var Settings
	 */
	protected $settings;

	/**
	 * @param Settings $settings Shared settings store.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Premium gating defaults to false (free). Override in premium modules.
	 *
	 * @return bool
	 */
	public function is_premium() {
		return false;
	}

	/**
	 * Whether this module's "enabled" toggle is on.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		return (bool) $this->settings->get( $this->id() . '.enabled', false );
	}

	/**
	 * Convenience getter for this module's own settings.
	 *
	 * @param string $key     Key within the module sub-array.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	protected function option( $key, $default = null ) {
		return $this->settings->get( $this->id() . '.' . $key, $default );
	}
}
