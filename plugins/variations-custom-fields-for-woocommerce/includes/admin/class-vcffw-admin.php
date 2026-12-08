<?php
/**
 * The admin-specific functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    VCffw
 * @subpackage VCffw/admin
 */

namespace VCffw\Admin;

use VCffw\Config\Vcffw_Config;
use VCffw\Helper\Vcffw_Loader;
use VCffw\Admin\Vcffw_Settings;

/**
 * The admin-specific code functionality of the plugin.
 *
 * @since      1.0.0
 *
 * @package    VCffw
 * @subpackage VCffw\Admin
 */
class Vcffw_Admin {

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name = Vcffw_Config::PLUGIN_NAME;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version = Vcffw_Config::PLUGIN_VERSION;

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
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 */
	public function __construct() {
		// Initialize object for actions and filters hooks.
		$this->loader = new Vcffw_Loader();
		$this->loader->run();
		$this->loader = new Vcffw_Settings();
	}
}
