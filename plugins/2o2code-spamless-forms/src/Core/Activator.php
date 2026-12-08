<?php
/**
 * Plugin activation tasks.
 *
 * @package ZeroSpamForms
 */

namespace TwoOTwoCode\ZeroSpamForms\Core;

defined( 'ABSPATH' ) || exit;

use TwoOTwoCode\ZeroSpamForms\Core\Settings\SettingsRepository;

/**
 * Handles activation for the Phase 1 scaffold.
 */
final class Activator {
	/**
	 * Install default settings without enabling anti-spam logic.
	 */
	public static function activate(): void {
		( new SettingsRepository() )->install_defaults();
	}
}
