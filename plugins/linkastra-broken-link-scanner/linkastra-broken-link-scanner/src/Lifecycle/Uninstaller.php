<?php
/**
 * Uninstall: remove every trace of the plugin from every site.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Lifecycle;

use Linkastra\BrokenLinkScanner\Database\Installer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Called from uninstall.php.
 */
final class Uninstaller {

	/**
	 * Remove tables, options, transients and cron events.
	 *
	 * On multisite the plugin may have been activated per site, so every site
	 * is cleaned regardless of how it was activated.
	 *
	 * @return int Number of sites cleaned.
	 */
	public function uninstall() {
		$sites = Sites::each( array( __CLASS__, 'uninstall_current_site' ), true );

		// Per-user screen preference (results per page). User meta is network-wide and
		// holds no scan data, so it is always removed.
		if ( function_exists( 'delete_metadata' ) ) {
			delete_metadata( 'user', 0, \Linkastra\BrokenLinkScanner\Admin\AdminPage::PER_PAGE_OPTION, '', true );
		}

		return $sites;
	}

	/**
	 * Remove all plugin data for the current site.
	 *
	 * @return void
	 */
	public static function uninstall_current_site() {
		Deactivator::stop_current_site();

		// The site owner can choose to keep scan data (e.g. when reinstalling).
		if ( ! \Linkastra\BrokenLinkScanner\Settings::get( 'delete_data_on_uninstall' ) ) {
			return;
		}

		( new Installer() )->drop_tables();
		Cleanup::delete_options();
	}
}
