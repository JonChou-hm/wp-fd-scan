<?php
/**
 * Plugin Name: FD3 Media Size Manager
 * Plugin URI: https://frankdeardurff.com/plugins/media-size-manager/
 * Description: See what's filling your media library: true disk usage per file (including every generated size), where each file is used, and controls to stop WordPress creating image sizes you don't need.
 * Version: 2.2.1
 * Author: Frank Deardurff III
 * Author URI: https://frankdeardurff.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: fd3-media-size-manager
 * Domain Path: /languages
 * Requires at least: 5.4
 * Requires PHP: 7.4
 *
 * @package FD3MediaSizeManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// Define Plugin Constants
define( 'FD3MSM_VERSION', '2.2.1' );
define( 'FD3MSM_PLUGIN_FILE', __FILE__ );
define( 'FD3MSM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FD3MSM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'FD3MSM_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Main Media Size Manager Plugin Bootstrap Class
 */
final class FD3_Media_Size_Manager {

	/**
	 * Singleton instance.
	 *
	 * @var FD3_Media_Size_Manager|null
	 */
	private static $instance = null;

	/**
	 * Settings instance.
	 *
	 * @var FD3MSM_Settings
	 */
	public $settings;

	/**
	 * Admin instance.
	 *
	 * @var FD3MSM_Admin
	 */
	public $admin;

	/**
	 * AJAX instance.
	 *
	 * @var FD3MSM_Ajax
	 */
	public $ajax;

	/**
	 * Retrieve the singleton instance.
	 *
	 * @return FD3_Media_Size_Manager
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor to enforce singleton pattern.
	 */
	private function __construct() {
		$this->load_dependencies();
		$this->init_hooks();
	}

	/**
	 * Load required class files.
	 */
	private function load_dependencies() {
		require_once FD3MSM_PLUGIN_DIR . 'includes/class-fd3msm-usage.php';
		require_once FD3MSM_PLUGIN_DIR . 'includes/class-fd3msm-media-data.php';
		require_once FD3MSM_PLUGIN_DIR . 'includes/class-fd3msm-settings.php';
		require_once FD3MSM_PLUGIN_DIR . 'includes/class-fd3msm-admin.php';
		require_once FD3MSM_PLUGIN_DIR . 'includes/class-fd3msm-ajax.php';
	}

	/**
	 * Initialize plugin hooks and instantiate components.
	 */
	private function init_hooks() {
		$this->settings = new FD3MSM_Settings();
		$this->admin    = new FD3MSM_Admin( $this->settings );
		$this->ajax     = new FD3MSM_Ajax();
	}
}

/**
 * Instantiate the plugin.
 */
function fd3msm_plugin() {
	return FD3_Media_Size_Manager::get_instance();
}

fd3msm_plugin();
