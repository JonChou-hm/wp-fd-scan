<?php
/**
 * Plugin deactivation behavior.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Handles deactivation.
 */
class Deactivator {

	/**
	 * Reserved for future shutdown cleanup.
	 *
	 * @return void
	 */
	public static function deactivate() {
		/**
		 * Fires when Keyideas Universal Filter & Search is deactivated.
		 */
		do_action( 'kufs_deactivated' );
	}
}
