<?php
/**
 * Plugin bootstrap.
 *
 * @package UPGeoSEO
 */

namespace UPGeoSEO;

use UPGeoSEO\Admin\GoogleColumn;
use UPGeoSEO\Admin\Onboarding;
use UPGeoSEO\Admin\PostsList;
use UPGeoSEO\Admin\SettingsPage;
use UPGeoSEO\Cli\Command;
use UPGeoSEO\Cli\GoogleCommand;
use UPGeoSEO\Cli\VisibilityCommand;
use UPGeoSEO\Google\Connect;
use UPGeoSEO\Google\Inventory;
use UPGeoSEO\Google\Sync;
use UPGeoSEO\IndexNow\Hooks;
use UPGeoSEO\IndexNow\Key;
use UPGeoSEO\IndexNow\Queue;
use UPGeoSEO\Rest\AlertsController;
use UPGeoSEO\Rest\GoogleController;
use UPGeoSEO\Rest\IndexNowController;
use UPGeoSEO\Rest\VisibilityController;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin into WordPress. On the front end only the IndexNow key file answers, and only at its own URL.
 */
final class Plugin {

	/**
	 * Registers the plugin's hooks. Runs on plugins_loaded.
	 */
	public static function boot(): void {
		add_action( 'admin_init', array( Settings::class, 'register' ) );
		add_action( 'rest_api_init', array( Settings::class, 'register' ) );
		add_action( 'rest_api_init', array( IndexNowController::class, 'register' ) );
		add_action( 'rest_api_init', array( GoogleController::class, 'register' ) );
		add_action( 'rest_api_init', array( VisibilityController::class, 'register' ) );
		add_action( 'rest_api_init', array( AlertsController::class, 'register' ) );
		add_action( 'admin_menu', array( SettingsPage::class, 'register' ) );
		Key::register();
		Queue::register();
		Hooks::register();
		PostsList::register();
		Onboarding::register();
		Connect::register();
		Inventory::register();
		Sync::register();
		GoogleColumn::register();
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Command::register();
			GoogleCommand::register();
			VisibilityCommand::register();
		}
	}
}
