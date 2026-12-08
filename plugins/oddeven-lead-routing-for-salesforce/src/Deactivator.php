<?php
/**
 * Deactivation routine.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting;

defined( 'ABSPATH' ) || exit;

/**
 * Runs once when the plugin is deactivated.
 *
 * Deactivation is not uninstallation. Tables, options, queued submissions and the
 * custom capability are all preserved, so that deactivating to debug a site conflict
 * cannot lose a lead or drop a capability an administrator granted to another role.
 *
 * Once the dispatch layer exists, this is where its recurring Action Scheduler
 * actions are unhooked. There are none yet, so the routine intentionally does
 * nothing.
 */
final class Deactivator {

	/**
	 * Deactivate the plugin.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		/**
		 * Fires while the plugin is being deactivated.
		 *
		 * Nothing is torn down by default. Data removal happens in uninstall.php,
		 * and only when the site has opted in.
		 */
		do_action( 'lbsf_deactivated' );
	}
}
