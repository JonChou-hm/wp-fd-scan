<?php
/**
 * Plugin Name:       Modir20 Smart Chat
 * Plugin URI:        https://modir20.ir
 * Description:       چت زنده حرفه‌ای پشتیبانی با مدیریت کامل گفتگوها، اعلان ایمیلی، اتصال پیام‌رسان بله و اعلان در نوار ابزار وردپرس.
 * Version:           2.5.7
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Modir20
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       modir20-smart-chat
 * Domain Path:       /languages
 *
 * @package Modir20_Smart_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

define( 'M20SC_VERSION', '2.5.7' );
define( 'M20SC_PLUGIN_FILE', __FILE__ );
define( 'M20SC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'M20SC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'M20SC_DB_VERSION', '2.3.0' );
define( 'M20SC_TEXTDOMAIN', 'modir20-smart-chat' );

/**
 * Core classes.
 *
 * Loaded explicitly (no autoloader) so that the plugin stays compatible with
 * hosts that block spl_autoload_register and with opcache preloading setups.
 */
require_once M20SC_PLUGIN_DIR . 'includes/class-settings.php';
require_once M20SC_PLUGIN_DIR . 'includes/class-security.php';
require_once M20SC_PLUGIN_DIR . 'includes/class-db.php';
require_once M20SC_PLUGIN_DIR . 'includes/class-text.php';
require_once M20SC_PLUGIN_DIR . 'includes/class-conversations.php';
require_once M20SC_PLUGIN_DIR . 'includes/class-notifications.php';
require_once M20SC_PLUGIN_DIR . 'includes/class-bale.php';
require_once M20SC_PLUGIN_DIR . 'includes/class-bale-bridge.php';
require_once M20SC_PLUGIN_DIR . 'includes/class-display-rules.php';
require_once M20SC_PLUGIN_DIR . 'includes/class-frontend.php';
require_once M20SC_PLUGIN_DIR . 'includes/class-rest.php';
require_once M20SC_PLUGIN_DIR . 'includes/class-cron.php';
require_once M20SC_PLUGIN_DIR . 'includes/class-admin-bar.php';

if ( is_admin() ) {
	require_once M20SC_PLUGIN_DIR . 'includes/admin/class-admin.php';
	require_once M20SC_PLUGIN_DIR . 'includes/admin/class-admin-dashboard.php';
	require_once M20SC_PLUGIN_DIR . 'includes/admin/class-admin-conversations.php';
	require_once M20SC_PLUGIN_DIR . 'includes/admin/class-admin-bale.php';
	require_once M20SC_PLUGIN_DIR . 'includes/admin/class-admin-settings-pages.php';
}

/**
 * Main plugin controller.
 */
final class Modir20_Smart_Chat {

	/**
	 * Singleton instance.
	 *
	 * @var Modir20_Smart_Chat|null
	 */
	private static $instance = null;

	/**
	 * Retrieve the singleton.
	 *
	 * @return Modir20_Smart_Chat
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor: register lifecycle hooks only.
	 */
	private function __construct() {
		register_activation_hook( M20SC_PLUGIN_FILE, array( __CLASS__, 'activate' ) );
		register_deactivation_hook( M20SC_PLUGIN_FILE, array( __CLASS__, 'deactivate' ) );

		add_action( 'plugins_loaded', array( $this, 'boot' ), 5 );
		// Translations load from wp-content/languages: WordPress 4.6+ picks them
		// up automatically, so no load_plugin_textdomain() call is needed.
	}

	/**
	 * Boot modules after all plugins are loaded.
	 *
	 * @return void
	 */
	public function boot() {
		Modir20_SC_DB::maybe_upgrade();
		Modir20_SC_Cron::init();
		Modir20_SC_Bale_Bridge::init();
		Modir20_SC_REST::init();
		Modir20_SC_Frontend::init();
		Modir20_SC_Admin_Bar::init();

		if ( is_admin() ) {
			Modir20_SC_Admin::init();
		}
	}

	/**
	 * Activation routine.
	 *
	 * @return void
	 */
	public static function activate() {
		Modir20_SC_DB::create_tables();
		Modir20_SC_Settings::install_defaults();
		Modir20_SC_Cron::schedule();
		update_option( 'm20sc_db_version', M20SC_DB_VERSION, false );
		update_option( 'm20sc_plugin_version', M20SC_VERSION, false );
	}

	/**
	 * Deactivation routine: remove scheduled events only, never user data.
	 *
	 * @return void
	 */
	public static function deactivate() {
		Modir20_SC_Cron::unschedule();
	}
}

Modir20_Smart_Chat::instance();
