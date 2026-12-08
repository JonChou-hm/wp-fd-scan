<?php
/**
 * Plugin Name: AlertHub
 * Plugin URI: https://thealerthub.com/docs/integrations/sources/wordpress
 * Description: Integrates WordPress sites with AlertHub to send notifications and manage custom alerts.
 * Version: 1.1.5
 * Author: AlertHub
 * Author URI: https://thealerthub.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: alerthub
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// Define plugin constants
define( 'ALERTHUB_VERSION', '1.1.5' );
define( 'ALERTHUB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ALERTHUB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * The core plugin class.
 */
class AlertHub {

	/**
	 * Unique identifier for the plugin.
	 */
	protected $plugin_name;

	/**
	 * Current version of the plugin.
	 */
	protected $version;

	/**
	 * Instance of this class.
	 */
	protected static $instance = null;

	/**
	 * Initialize the plugin.
	 */
	private function __construct() {
		$this->plugin_name = 'alerthub';
		$this->version     = ALERTHUB_VERSION;

		$this->load_dependencies();
		$this->set_locale();
		$this->define_admin_hooks();
		$this->define_public_hooks();
	}

	/**
	 * Return an instance of this class.
	 */
	public static function get_instance() {
		if ( null == self::$instance ) {
			self::$instance = new self;
		}
		return self::$instance;
	}

	/**
	 * Load the required dependencies for this plugin.
	 */
	private function load_dependencies() {
		// Include the class that handles the settings page
		require_once ALERTHUB_PLUGIN_DIR . 'includes/class-alerthub-settings.php';
		// Include the class that handles the alerts management
		require_once ALERTHUB_PLUGIN_DIR . 'includes/class-alerthub-alerts.php';
		// Include the class that handles the logs
		require_once ALERTHUB_PLUGIN_DIR . 'includes/class-alerthub-logs.php';
		// Include the class that handles the API requests
		require_once ALERTHUB_PLUGIN_DIR . 'includes/class-alerthub-api.php';
		// Include the class that handles the hooks (Watchers)
		require_once ALERTHUB_PLUGIN_DIR . 'includes/class-alerthub-watcher.php';
	}

	/**
	 * Define the locale for this plugin for internationalization.
	 */
	private function set_locale() {
		// WordPress automatically loads translations for plugins hosted on the repo.
		// load_plugin_textdomain is not required.
	}

	/**
	 * Register all of the hooks related to the admin area functionality.
	 */
	private function define_admin_hooks() {
		$plugin_settings = new AlertHub_Settings( $this->get_plugin_name(), $this->get_version() );
		// We still instantiate Alerts to handle save/delete actions
		$plugin_alerts   = new AlertHub_Alerts( $this->get_plugin_name(), $this->get_version() );

		// Only one main menu
		add_action( 'admin_menu', array( $plugin_settings, 'add_plugin_admin_menu' ) );
		
		add_action( 'admin_init', array( $plugin_settings, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	public function enqueue_admin_assets() {
		wp_enqueue_style( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'assets/css/admin.css', array(), $this->version, 'all' );
		wp_enqueue_script( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'assets/js/admin.js', array(), $this->version, true );
	}

	/**
	 * Register all of the hooks related to the public-facing or general functionality.
	 */
	private function define_public_hooks() {
		// Instantiate the watcher to register all dynamic custom alerts
		new AlertHub_Watcher( $this->get_plugin_name(), $this->get_version() );
	}

	/**
	 * Get the plugin name.
	 */
	public function get_plugin_name() {
		return $this->plugin_name;
	}

	/**
	 * Get the plugin version.
	 */
	public function get_version() {
		return $this->version;
	}

}

/**
 * Begins execution of the plugin.
 */
function alerthub_run() {
	$plugin = AlertHub::get_instance();
}
alerthub_run();

/**
 * Create database table on activation.
 */
register_activation_hook( __FILE__, 'alerthub_activate_plugin' );

function alerthub_activate_plugin() {
    global $wpdb;
    $table_name = $wpdb->prefix . 'alerthub_logs';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        created_at datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
        alert_id varchar(50) DEFAULT '' NOT NULL,
        title tinytext NOT NULL,
        description text NOT NULL,
        level varchar(20) NOT NULL,
        PRIMARY KEY  (id)
    ) $charset_collate;";

    require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
    dbDelta( $sql );
}
