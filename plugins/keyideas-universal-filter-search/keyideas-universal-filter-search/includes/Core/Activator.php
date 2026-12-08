<?php
/**
 * Plugin activation behavior.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Handles activation.
 */
class Activator {

	/**
	 * Store initial plugin version metadata.
	 *
	 * @return void
	 */
	public static function activate() {
		Installer::install();

		update_option( 'kufs_version', KUFS_VERSION, false );
self::maybe_queue_setup_wizard_redirect();
	}

	
	
	/**
	 * Queue a one-time redirect into the Setup Wizard on a true fresh
	 * install (not a reactivation of a site that already ran setup).
	 *
	 * @return void
	 */
	private static function maybe_queue_setup_wizard_redirect() {
		if ( false === get_option( 'kufs_setup_wizard', false ) ) {
			set_transient( 'kufs_setup_wizard_redirect', 1, 30 );
		}
	}
}
