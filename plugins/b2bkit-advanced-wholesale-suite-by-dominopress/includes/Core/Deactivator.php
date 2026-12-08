<?php
/**
 * Plugin Deactivator
 *
 * @package B2BKit\Core
 */

namespace B2BKit\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Deactivator {

	/**
	 * Run the deactivation routines.
	 */
	public static function deactivate() {
		// Do NOT delete roles or database tables here to prevent data loss.
		// That should be done in uninstall.php if the user explicitly confirms deletion.
		flush_rewrite_rules();
	}
}
