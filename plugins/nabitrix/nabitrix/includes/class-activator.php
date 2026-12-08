<?php
/**
 * Activation routine.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Runs once when the plugin is activated.
 */
final class Activator {

	/**
	 * Creates the tables and seeds default settings (existing settings are kept).
	 *
	 * @return void
	 */
	public static function activate() {
		Schema::install();
		// Autoloaded on purpose: the tracker reads the settings on every front-end request, and an
		// option that is not autoloaded would cost one database query each time.
		add_option( Settings::OPTION, Settings::defaults(), '', true );
		Retention::schedule();
	}
}
