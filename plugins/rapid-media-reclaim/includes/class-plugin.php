<?php
/**
 * Plugin bootstrap.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Plugin service. */
final class Plugin {

	/**
	 * Initialize the plugin services.
	 */
	public static function boot(): void {
		Installer::maybe_upgrade();
		add_action( 'wp_initialize_site', array( Installer::class, 'new_site' ), 200, 1 );
		Scan_Runner::init();
		Status_Index::init();
		Quarantine::init();
		Merge::init();
		Request_Watcher::init();
		Recovery_Export::init();
		Recovery_Import::init();
		Csv_Export::init();
		Discovery_Jobs::init();
		Discovery_Csv::init();
		File_Epoch::init();
		File_Archive::init();
		Rest\File_Controller::init();
		Maintenance::init();
		Deferred_Index::init();
		Server_Watch::init();
		Routing_Window::init();
		Rest\Tools_Controller::init();
		Rest\Recovery_Controller::init();
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Cli::init();
		}

		if ( class_exists( Scan\Incremental::class ) ) {
			( new Scan\Incremental() )->init();
		}
		if ( class_exists( Rest\Controller::class ) ) {
			( new Rest\Controller() )->init();
		}
		if ( is_admin() && class_exists( Admin\Admin::class ) ) {
			( new Admin\Admin() )->init();
		}
	}

	/**
	 * Capability needed for every Rapid Media Reclaim screen and endpoint.
	 */
	public static function capability(): string {
		return (string) apply_filters( 'safe_media_cleaner_capability', 'manage_options' );
	}
}
