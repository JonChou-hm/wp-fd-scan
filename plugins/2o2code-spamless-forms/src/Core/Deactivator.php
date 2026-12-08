<?php
/**
 * Plugin deactivation tasks.
 *
 * @package ZeroSpamForms
 */

namespace TwoOTwoCode\ZeroSpamForms\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Handles deactivation for the Phase 1 scaffold.
 */
final class Deactivator {
	/**
	 * Leave settings and event data intact on deactivation.
	 */
	public static function deactivate(): void {
		Uninstaller::clear_scheduled_hooks();
	}
}
