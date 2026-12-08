<?php
/**
* Plugin Name: GWT Google Webmaster Tools
* Description: Add Google Webmaster Meta Tag.
* Author: webdeveloperphp6
* Plugin URI: https://sitefreelancing.com/product/google-webmaster-tools-gwt/
* Author URI: https://sitefreelancing.com/
* Version: 2.0.0
**/
namespace GWT\GSC\META_TAG;

defined('ABSPATH') or die();

define( 'GWT_DIR', plugin_dir_path( __FILE__ ) );

class GWT_GOOGLE_WEBMASTER_TOOLS {

	function __construct() {
		register_activation_hook(__FILE__, array($this, 'gwt_activate_webmaster_tools')); // Register activation hook
		register_deactivation_hook(__FILE__, array($this, 'gwt_deactivate_webmaster_tools')); // Register deactivation hook
		$this->gwt_admin_set();
	}

	// Plugin activation hook
	function gwt_activate_webmaster_tools() {
		
	}

	// Plugin deactivation hook
	function gwt_deactivate_webmaster_tools() {
		delete_option('gwt_setting');
	}

	// Register the setting
	function gwt_admin_init_webmaster_tools() {
		register_setting('gwt_webmaster_tools', 'gwt_setting');
	}

	// Options page
	function gwt_admin_menu_options_page() {
		if ( ! current_user_can('manage_options') )
			return;
		add_options_page(__('Google Webmaster Tools (GWT)', 'gwt-tools'), __('Google Webmaster Tools (GWT)', 'gwt-tools'), 'manage_options', 'gwt_webmaster_tools', array($this, 'gwt_options_page_webmaster_tools'));
	}
	
	// Options page content
	function gwt_options_page_webmaster_tools() {
		include_once ( GWT_DIR . '/includes/gwt-options.php' );		
	}

	// Google Webmaster Tools (GWT) in action
	function gwt_webmaster_tools() {
		$gwt_masters_code = get_option('gwt_setting');
		?>

		<!-- Google Webmaster Tools (GWT) plugin for WordPress -->
		<?php echo $gwt_masters_code; ?>

		<?php
	}

	function gwt_plugin_action_links( $gwt_links ) {
	   $gwt_links[] = '<a href="'. esc_url( get_admin_url(null, 'options-general.php?page=gwt_webmaster_tools') ) .'">Settings</a>';
	   return $gwt_links;
	}
	// Initial setup
	function gwt_admin_set() {
		if ( is_admin() ) {
			add_action( 'admin_init', array($this, 'gwt_admin_init_webmaster_tools') ); // Register settings hook
			add_action( 'admin_menu', array($this, 'gwt_admin_menu_options_page') ); // Option menu page's hook
			add_filter( 'plugin_action_links_' . plugin_basename(__FILE__), array($this, 'gwt_plugin_action_links') );
		}

		if ( ! is_admin() ) {
			add_action('wp_head', array($this, 'gwt_webmaster_tools')); // Display Meta Tag code
		}
	}
}
// Class initialization
global $gwt;
if ( ! ( $gwt instanceof \GWT\GSC\META_TAG\GWT_GOOGLE_WEBMASTER_TOOLS ) )
    $gwt = new \GWT\GSC\META_TAG\GWT_GOOGLE_WEBMASTER_TOOLS();
?>