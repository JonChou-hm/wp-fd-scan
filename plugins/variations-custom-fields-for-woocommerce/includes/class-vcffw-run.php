<?php
/**
 * The file that defines the core plugin class
 *
 * @since      1.0.0
 *
 * @package    Vcffw
 */

namespace VCffw;

use VCffw\Helper\Vcffw_Loader;
use VCffw\Config\Vcffw_Config;
use VCffw\Core\Vcffw_i18n;
use VCffw\Admin\Vcffw_Admin;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 *
 * @since      1.0.0
 * @package    Vcffw
 * @subpackage Vcffw/includes
 */
class Vcffw_Run {
	/**
	 * Filter and actions of the plugin
	 * the plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      Vcffw_Loader    $loader    Maintains and registers all hooks for the plugin.
	 */
	public $loader;

	/**
	 * Fired during plugin activation.
	 * the plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      Vcffw_Activator    $activator    Defines all code necessary to run during the plugin's activation.
	 */
	public $activator;

	/**
	 * Fired during plugin deactivation.
	 * the plugin.
	 *
	 * @since    1.0.0
	 * @access   public
	 * @var      Vcffw_Deactivator    $deactivator    Defines all code necessary to run during the plugin's deactivation.
	 */
	public $deactivator;

	/**
	 * The unique identifier of this plugin.
	 *
	 * @since    1.0.0
	 * @access   public
	 * @var      string    $plugin_name    The string used to uniquely identify this plugin.
	 */
	public $plugin_name = Vcffw_Config::PLUGIN_NAME;

	/**
	 * The current version of the plugin.
	 *
	 * @since    1.0.0
	 * @access   protected
	 * @var      string    $version    The current version of the plugin.
	 */
	protected $version = Vcffw_Config::PLUGIN_VERSION;
	/**
	 * Min required WC version.
	 *
	 * @var string
	 */
	private $wc_min_version = Vcffw_Config::WC_MIN_PLUGIN_VERSION;

	/**
	 * The single instance of the class.
	 *
	 * @var WC_Vcffw
	 */
	protected static $_instance = null;

	/**
	 * Tab name for settings.
	 *
	 * @var WC_Vcffw
	 */
	protected $tab_name = Vcffw_Config::WC_TAB_NAME;
	/**
	 * @var $request
	 */
	protected $request;

	/**
	 * Main WC_Vcffw instance. Ensures only one instance is loaded or can be loaded - @see 'WC_Vcffw()'.
	 *
	 * @static
	 * @return  WC_Vcffw
	 */
	public static function instance() {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}
	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 */
	public function __construct() {

		// Initialize object for actions and filters hooks.
		$this->loader = new Vcffw_Loader();
		// Initialize languages translations.
		$this->set_locale_lang();

		// Load Admin Settings.
		$admin_settings = new Vcffw_Admin();
	}
	/**
	 * Vcffw_i18n class in order to set the domain
	 *
	 * @since    1.0.0
	 * @access   private
	 */
	private function set_locale_lang() {

		$plugin_i18n = new Vcffw_i18n();

		$this->loader->add_action( 'plugins_loaded', $plugin_i18n, 'vcffw_load_plugin_textdomain' );
	}

	/**
	 * Execute all of the hooks with WordPress.
	 *
	 * @since    1.0.0
	 */
	public function run() {
		$this->loader->run();
	}
}
