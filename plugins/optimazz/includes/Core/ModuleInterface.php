<?php
/**
 * Contract every optimization module implements.
 *
 * @package Optimazz
 */

namespace Optimazz\Core;

defined( 'ABSPATH' ) || exit;

interface ModuleInterface {

	/**
	 * Unique module key, also the settings sub-array key (e.g. "cache").
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Human-readable module name.
	 *
	 * @return string
	 */
	public function name();

	/**
	 * Whether this module is gated behind the premium tier.
	 * Free modules return false; premium-only modules return true.
	 *
	 * @return bool
	 */
	public function is_premium();

	/**
	 * Register WordPress hooks. Only called when the module is enabled
	 * (and, for premium modules, when the license permits).
	 *
	 * @return void
	 */
	public function register();
}
