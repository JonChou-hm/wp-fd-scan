<?php
/**
 * Plugin Name:       Astrowave Simple LLMO
 * Description:       Outputs structured data (JSON-LD) and llms.txt for pages and blog posts so that AI services and search engines can read your site correctly. No dashboards, no extras.
 * Version:           1.1.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            サイガモ
 * Author URI:        https://neo.astrowave.jp/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       astrowave-simple-llmo
 *
 * @package Simple_LLMO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SIMPLE_LLMO_VERSION', '1.1.1' );
define( 'SIMPLE_LLMO_FILE', __FILE__ );
define( 'SIMPLE_LLMO_DIR', plugin_dir_path( __FILE__ ) );

require_once SIMPLE_LLMO_DIR . 'includes/faq.php';
require_once SIMPLE_LLMO_DIR . 'includes/schema.php';
require_once SIMPLE_LLMO_DIR . 'includes/llms-txt.php';

/**
 * On activation: rebuild the rewrite rules on the next request, so /llms.txt works.
 */
function simple_llmo_activate() {
	delete_option( 'simple_llmo_rewrite_version' );
}
register_activation_hook( __FILE__, 'simple_llmo_activate' );

/**
 * On deactivation: drop the /llms.txt rule. WordPress rebuilds the rules on the next request.
 */
function simple_llmo_deactivate() {
	delete_option( 'simple_llmo_rewrite_version' );
	delete_option( 'rewrite_rules' );
}
register_deactivation_hook( __FILE__, 'simple_llmo_deactivate' );

if ( is_admin() ) {
	require_once SIMPLE_LLMO_DIR . 'includes/admin-settings.php';
	require_once SIMPLE_LLMO_DIR . 'includes/admin-metabox.php';
}

/**
 * Adds a "Settings" link on the Plugins screen.
 *
 * @param string[] $links Action links.
 * @return string[]
 */
function simple_llmo_action_links( $links ) {
	$url = admin_url( 'options-general.php?page=simple-llmo' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'astrowave-simple-llmo' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'simple_llmo_action_links' );
