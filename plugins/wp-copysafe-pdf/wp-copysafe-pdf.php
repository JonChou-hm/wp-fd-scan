<?php
/*
  Plugin Name: CopySafe PDF Protection
  Plugin URI: https://artistscope.com/copysafe_pdf_protection_wordpress_plugin.asp
  Description: Add copy protected PDF to WordPress pages with encryption and domain lock. Click here for the <a href="https://youtu.be/7cLup37p6wg" target="_blank">Usage Video</a> and the <a href="https://artistscope.com/docs/CopySafePDF_WordPress_Installation.pdf" target="_blank">Setup Guide</a>.
  Author: ArtistScope
  Text Domain: wp-copysafe-pdf
  Version: 2.0
  License: GPLv2
  Author URI: https://artistscope.com/

  Copyright 2026 ArtistScope Pty Limited


  This program is free software: you can redistribute it and/or modify
  it under the terms of the GNU General Public License as published by
  the Free Software Foundation, either version 3 of the License, or
  any later version.

  This program is distributed in the hope that it will be useful,
  but WITHOUT ANY WARRANTY; without even the implied warranty of
  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
  GNU General Public License for more details.

  You should have received a copy of the GNU General Public License
  along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

// ================================================================================ //
//                                                                                  //
//  WARNING : DON'T CHANGE ANYTHING BELOW IF YOU DONT KNOW WHAT YOU ARE DOING        //
//                                                                                  //
// ================================================================================ //

if (!defined('ABSPATH')) {
  exit;
} // Exit if accessed directly

define('WPCSP_ASSET_VERSION', 1.05);
define('WPCSP_WINDOWS_BROWSER_VERSION', '35.3');
define('WPCSP_MAC_MIN_BROWSER_VERSION', '35.0');
define('WPCSP_ANDROID_MIN_BROWSER_VERSION', '35.0');
define('WPCSP_IOS_MIN_BROWSER_VERSION', '35.0');
define('WPCSP_LINUX_MIN_BROWSER_VERSION', '35.0');
define('WPCSP_DOWNLOAD_URL', 'https://artisbrowser.com/download/');
define('WPCSP_DIR', __DIR__);
define('WPCSP_PLUGIN_PATH', str_replace("\\", "/", plugin_dir_path(__FILE__))); //use for include files to other files
define('WPCSP_PLUGIN_URL', plugins_url('/', __FILE__));

class WPCSP_Main {

	public static ?WPCSP_Main $instance = null;

	public Object
		$cache,
		$common,
		$settings,
		$data,
		$frontend,
		$backend,
		$backend_media,
		$backend_ajax,
		$page_file_list,
		$page_settings,
		$shortcode,
		$gutenberg,
		$elementor;
	
	protected function __construct()
	{
		require_once WPCSP_DIR . '/includes/cache.php';
		require_once WPCSP_DIR . '/includes/common.php';
		require_once WPCSP_DIR . '/includes/settings.php';
		require_once WPCSP_DIR . '/includes/data.php';
		require_once WPCSP_DIR . '/includes/backend.php';
		require_once WPCSP_DIR . '/includes/backend-media.php';
		require_once WPCSP_DIR . '/includes/backend-ajax.php';
		require_once WPCSP_DIR . '/includes/page-file-list.php';
		require_once WPCSP_DIR . '/includes/page-settings.php';
		require_once WPCSP_DIR . '/includes/frontend.php';
		require_once WPCSP_DIR . '/includes/shortcode.php';
		require_once WPCSP_DIR . '/includes/gutenberg/gutenberg.php';
		require_once WPCSP_DIR . '/includes/elementor/elementor.php';

		$this->cache = new WPCSP_Cache;
		$this->common = new WPCSP_Common;
		$this->settings = new WPCSP_Settings;
		$this->data = new WPCSP_Data;
		$this->backend = new WPCSP_Backend;
		$this->backend_media = new WPCSP_Backend_Media;
		$this->backend_ajax = new WPCSP_Backend_Ajax;
		$this->page_file_list = new WPCSP_Page_File_List;
		$this->page_settings = new WPCSP_Page_Settings;
		$this->frontend = new WPCSP_Frontend;
		$this->shortcode = new WPCSP_Shortcode;
		$this->gutenberg = new WPCSP_Gutenberg;
		$this->elementor = new WPCSP_Elementor;
	}

	public static function instance()
	{
		if(self::$instance == null)
		{
			$class_name = __CLASS__;
			self::$instance = new $class_name();
		}

		return self::$instance;
	}

	private function __clone() { }

	public function __wakeup() {
		throw new Exception('Cannot unserialize a singleton.');
	}
}

function wpcsp_instance() {
	return WPCSP_Main::instance();
}

wpcsp_instance();

// ============================================================================================================================
# delete file options
function wpcsp_delete_file_options($file_name) {
	$file_name = trim($file_name);
	$wpcsp_options = get_option('wpcsp_settings');

	if(isset($wpcsp_options["classsetting"]) && is_array($wpcsp_options["classsetting"]))
	{
		foreach ($wpcsp_options["classsetting"] as $k => $arr)
		{
			if (@$wpcsp_options["classsetting"][$k][$file_name]) {
				unset($wpcsp_options["classsetting"][$k][$file_name]);
				if (!count($wpcsp_options["classsetting"][$k])) {
					unset($wpcsp_options["classsetting"][$k]);
				}
			}
		}
	}
	update_option('wpcsp_settings', $wpcsp_options);
}

// ============================================================================================================================
# setup plugin
function wpcsp_setup()
{
	//----add codding----
	$options = get_option("wpcsp_settings");

	$wp_upload_dir = wp_upload_dir();

	$wp_upload_dir_path = str_replace("\\", "/", $wp_upload_dir['basedir']);
	$upload_path = $wp_upload_dir_path . '/' . $options["settings"]["upload_path"];
	define('WPCSP_UPLOAD_PATH', $upload_path); //use for include files to other files

	$wp_upload_dir_url = str_replace("\\", "/", $wp_upload_dir['baseurl']);
	$upload_url = $wp_upload_dir_url . '/' . $options["settings"]["upload_path"];
	define('WPCSP_UPLOAD_URL', $upload_url);

	//Sanitize the GET input variables
	$pagename = !empty($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
	$cspfilename = !empty($_GET['cspfilename']) ? sanitize_file_name(wp_unslash($_GET['cspfilename'])) : '';
	$action = !empty($_GET['action']) ? sanitize_key(wp_unslash($_GET['action'])) : '';
	$cspdel_nonce = !empty($_GET['cspdel_nonce']) ? sanitize_key(wp_unslash($_GET['cspdel_nonce'])) : '';

	if ($pagename == 'wpcsp_list' && $cspfilename != '' && $action == 'cspdel')
	{
		//check that nonce is valid and user is administrator
		if (current_user_can('administrator') && wp_verify_nonce($cspdel_nonce, 'cspdel'))
		{
			echo esc_html(__("Nonce has been verified", "wp-copysafe-pdf"));
			wpcsp_delete_file_options($cspfilename);
			if (file_exists(WPCSP_UPLOAD_PATH . $cspfilename))
			{
				wp_delete_file(WPCSP_UPLOAD_PATH . $cspfilename);
			}
			wp_safe_redirect('admin.php?page=wpcsp_list');
		}
		else {
			wp_nonce_ays('');
		}
	}

	if (isset($_GET['wpcsp-popup']) && $_GET["wpcsp-popup"] == "file_upload" && current_user_can('edit_posts')) {
		require_once(WPCSP_PLUGIN_PATH . "popup_load.php");
		exit();
	}
}

// ============================================================================================================================
# runs when plugin activated
function wpcsp_activate() {
	// if this is first activation, setup plugin options
	if( ! get_option('wpcsp_settings'))
	{
		$wp_upload_dir = wp_upload_dir();
		$wp_upload_dir_path = str_replace("\\", "/", $wp_upload_dir['basedir']);

		// set plugin folder
		$upload_dir = 'copysafe-pdf/';
		$upload_path = $wp_upload_dir_path . '/' . $upload_dir;

		// set default options
		$wpcsp_options['settings'] = [
			'upload_path' => $upload_dir,
			'mode' => "demo",
			'language' => "",
			'background' => "EEEEEE",
		];

		update_option('wpcsp_settings', $wpcsp_options);

		if( ! is_dir($upload_path))
		{
			wp_mkdir_p($upload_path, 0, TRUE);
		}
		// create upload directory if it is not exist
	}
}

// ============================================================================================================================
# runs when plugin deactivated
function wpcsp_deactivate() {
	// remove text editor short code
	remove_shortcode('copysafepdf');
}

// ============================================================================================================================
# runs when plugin deleted.
function wpcsp_uninstall()
{
	global $wp_filesystem;

	require_once ABSPATH . 'wp-admin/includes/file.php';
	WP_Filesystem();

	// delete all uploaded files
	$wp_upload_dir = wp_upload_dir();
	$wp_upload_dir_path = str_replace("\\", "/", $wp_upload_dir['basedir']);

	$default_upload_dir = $wp_upload_dir_path . '/copysafe-pdf/';

	if (is_dir($default_upload_dir))
	{
		$dir = scandir($default_upload_dir);
		foreach ($dir as $file)
		{
			if ($file != '.' || $file != '..')
			{
				wp_delete_file($default_upload_dir . $file);
			}
		}

		$wp_filesystem->rmdir($default_upload_dir);
	}

	// delete upload directory
	$options = get_option("wpcsp_settings");

	if ($options["settings"]["upload_path"])
	{
		$upload_path = $wp_upload_dir_path . '/' . $options["settings"]["upload_path"];
		if (is_dir($upload_path))
		{
			$dir = scandir($upload_path);
			foreach ($dir as $file)
			{
				if ($file != '.' || $file != '..')
				{
					wp_delete_file($upload_path . '/' . $file);
				}
			}

			// delete upload directory
			$wp_filesystem->rmdir($upload_path);
		}
	}

	// delete plugin options
	delete_option('wpcsp_settings');

	// unregister short code
	remove_shortcode('copysafepdf');

	// delete short code from post content
	wpcsp_instance()->shortcode->delete();
}

// ============================================================================================================================
# register plugin hooks
register_activation_hook(__FILE__, 'wpcsp_activate'); // run when activated
register_deactivation_hook(__FILE__, 'wpcsp_deactivate'); // run when deactivated
register_uninstall_hook(__FILE__, 'wpcsp_uninstall'); // run when uninstalled

add_action('init', 'wpcsp_setup');