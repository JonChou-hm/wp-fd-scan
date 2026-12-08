<?php
/**
 * Core plugin coordinator.
 *
 * @package KeyideasUniversalFilterSearch
 */

namespace KeyideasUniversalFilterSearch\Core;

use KeyideasUniversalFilterSearch\Admin\AdminMenu;
use KeyideasUniversalFilterSearch\Frontend\FrontendController;

defined( 'ABSPATH' ) || exit;

/**
 * Registers plugin hooks.
 */
class Plugin {

	/**
	 * Register hooks for the current request.
	 *
	 * @return void
	 */
	public function run() {
		$this->maybe_upgrade_database();

		if ( is_admin() ) {
			$admin_menu = new AdminMenu();
			$admin_menu->register();
		} else {
			$frontend = new FrontendController();
			$frontend->register();
		}
	}

	/**
	 * Keep existing installs aligned with the current database schema.
	 *
	 * @return void
	 */
	private function maybe_upgrade_database() {
		$installed_db_version = (string) get_option( 'kufs_db_version', '' );

		if ( KUFS_DB_VERSION === $installed_db_version ) {
			return;
		}

		Installer::install();
	}
}
