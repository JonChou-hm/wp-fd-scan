<?php
/**
 * Plugin Name:       Acknowledgify
 * Plugin URI:        https://acknowledgify.com/
 * Description:       Give credit where it's due. Add credits and acknowledgments to the sites you build using humans.txt, meta tags and a footer link.
 * Version:           1.2.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Made Neat
 * Author URI:        https://madeneat.com.au
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       acknowledgify
 * Domain Path:       /languages
 *
 * @package Acknowledgify
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ACKNOWLEDGIFY_VERSION', '1.2.0' );
define( 'ACKNOWLEDGIFY_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ACKNOWLEDGIFY_PLUGIN_FILE', __FILE__ );

require_once ACKNOWLEDGIFY_PLUGIN_DIR . 'includes/init.php';

/**
 * Add a Settings link to the plugin row on the Plugins screen.
 *
 * @param string[] $links Existing action links.
 * @return string[] Action links with ours prepended.
 */
function acknowledgify_plugin_settings_link( $links ) {
	$settings_link = sprintf(
		'<a href="%1$s">%2$s</a>',
		esc_url( admin_url( 'options-general.php?page=acknowledgify' ) ),
		esc_html__( 'Settings', 'acknowledgify' )
	);

	array_unshift( $links, $settings_link );

	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'acknowledgify_plugin_settings_link' );

/**
 * Activation: register the humans.txt route, then flush once.
 *
 * Flushing is expensive and must never happen on a normal page load. The only
 * places flush_rewrite_rules() is called are here, on deactivation, and when the
 * humans.txt toggle is saved to a new value.
 *
 * @return void
 */
function acknowledgify_activation() {
	\Acknowledgify\Includes\Humans_Txt::add_rewrite_rules();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'acknowledgify_activation' );

/**
 * Deactivation: drop the humans.txt route from the stored rules.
 *
 * @return void
 */
function acknowledgify_deactivation() {
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'acknowledgify_deactivation' );
