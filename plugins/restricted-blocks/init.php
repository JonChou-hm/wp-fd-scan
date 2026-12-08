<?php
/**
 * Plugin Name: Restricted Blocks
 * Description: Restricts access to Gutenberg blocks based on a great variety of conditions. (Lite Version)
 * Version: 1.13
 * Author: DAEXT
 * Author URI: https://daext.com
 * Text Domain: restricted-blocks
 * License: GPLv3
 *
 * @package restricted-blocks
 */

// Prevent direct access to this file.
if ( ! defined( 'WPINC' ) ) {
	die();
}

// Set constants.
const DAEXTREBL_EDITION = 'FREE';

// Shared across public and admin.
require_once plugin_dir_path( __FILE__ ) . 'shared/class-daextrebl-shared.php';
require_once plugin_dir_path( __FILE__ ) . '/vendor/autoload.php';

require_once plugin_dir_path( __FILE__ ) . 'public/class-daextrebl-public.php';
add_action( 'plugins_loaded', array( 'Daextrebl_Public', 'get_instance' ) );

// Rest API.
require_once plugin_dir_path( __FILE__ ) . 'inc/class-daextrebl-rest.php';
add_action( 'plugins_loaded', array( 'Daextrebl_Rest', 'get_instance' ) );

// Perform the Gutenberg related activities only if Gutenberg is present.
if ( function_exists( 'register_block_type' ) ) {
	require_once plugin_dir_path( __FILE__ ) . 'blocks/src/init.php';
}

// Admin.
require_once plugin_dir_path( __FILE__ ) . 'admin/class-daextrebl-admin.php';

// If it's the admin area and this is not an AJAX request, create a new singleton instance of the admin class.
if ( is_admin() && ( ! defined( 'DOING_AJAX' ) || ! DOING_AJAX ) ) {
	add_action( 'plugins_loaded', array( 'Daextrebl_Admin', 'get_instance' ) );
}

// Activate.
register_activation_hook( __FILE__, array( Daextrebl_Admin::get_instance(), 'ac_activate' ) );

// Update the plugin db tables and options if they are not up-to-date.
Daextrebl_Admin::ac_create_database_tables();
Daextrebl_Admin::ac_initialize_options();

// Ajax.
if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {

	// Admin.
	require_once plugin_dir_path( __FILE__ ) . 'class-daextrebl-ajax.php';
	add_action( 'plugins_loaded', array( 'daextrebl_Ajax', 'get_instance' ) );

}

/**
 * Customize the action links in the "Plugins" menu.
 *
 * @param array $actions An array of plugin action links.
 *
 * @return mixed
 */
function daextrebl_customize_action_links( $actions ) {
	$actions[] = '<a href="https://daext.com/restricted-blocks/" target="_blank">' . esc_html__( 'Buy the Pro Version', 'restricted-blocks' ) . '</a>';
	return $actions;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'daextrebl_customize_action_links' );

/**
 * Load the plugin text domain for translation.
 *
 * @return void
 */
function daextrebl_load_plugin_textdomain() {
	load_plugin_textdomain( 'restricted-blocks', false, 'restricted-blocks/lang/' );
}

add_action( 'init', 'daextrebl_load_plugin_textdomain' );
