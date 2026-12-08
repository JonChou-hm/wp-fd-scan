<?php
/**
 * Module contract.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contract implemented by every feature module (Free, Pro, and Woo Add-on).
 *
 * A module wires its own hooks in register(); the framework only discovers
 * and boots it. Modules must not require a separate activation workflow —
 * their ON/OFF toggle is an ordinary setting and their settings UI is
 * always visible (see the project brief, section 7).
 */
interface ModuleInterface {

	/**
	 * Stable unique identifier (snake_case), e.g. 'username_updater'.
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Wire the module's WordPress hooks. Called once on `init` (priority 0).
	 *
	 * @return void
	 */
	public function register(): void;
}
