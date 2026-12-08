<?php
/**
 * Plugin Name:       AskFalco
 * Plugin URI:        https://askfalco.com/
 * Description:       Connects your WordPress site to Falco, the AI newsroom by Kaimakiweb. One click to connect, a dashboard widget with your newsroom status, and llms.txt served at your site root.
 * Version:           1.0.2
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            Kaimakiweb
 * Author URI:        https://kaimakiweb.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       askfalco
 *
 * Everything editorial (authors, topics, sources, schedules, languages)
 * is configured in the Falco panel at app.askfalco.com. This plugin is the
 * bridge only: it connects the site, shows the newsroom status in the
 * dashboard and serves llms.txt at the root.
 *
 * External service: after the site owner presses "Connect to Falco", the
 * plugin receives two keys from app.askfalco.com and, from then on,
 * requests the newsroom status from the same service. See readme.txt.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FALCO_VERSION', '1.0.2' );
// Where a user can leave a review of the plugin on WordPress.org.
define( 'FALCO_REVIEW_URL', 'https://wordpress.org/support/plugin/askfalco/reviews/#new-post' );
define( 'FALCO_PLUGIN_FILE', __FILE__ );
define( 'FALCO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
// Overridable from wp-config.php, for a staging or test Falco panel.
if ( ! defined( 'FALCO_PANEL_URL' ) ) {
	define( 'FALCO_PANEL_URL', 'https://app.askfalco.com' );
}
if ( ! defined( 'FALCO_API_URL' ) ) {
	define( 'FALCO_API_URL', 'https://app.askfalco.com/api' );
}

require_once FALCO_PLUGIN_DIR . 'includes/class-falco-connection.php';
require_once FALCO_PLUGIN_DIR . 'includes/class-falco-admin.php';
require_once FALCO_PLUGIN_DIR . 'includes/class-falco-dashboard.php';
require_once FALCO_PLUGIN_DIR . 'includes/class-falco-llms.php';

// Falco's content key and its limits, before any authentication.
Falco_Connection::guard();

add_action( 'plugins_loaded', function () {
	Falco_Connection::init();
	Falco_Admin::init();
	Falco_Dashboard::init();
	Falco_Llms::init();
} );

register_activation_hook( __FILE__, function () {
	if ( get_option( 'falco_llms_enabled', null ) === null ) {
		add_option( 'falco_llms_enabled', '1' );
	}
	// The llms.txt rewrite needs fresh rules.
	Falco_Llms::add_rewrite();
	flush_rewrite_rules();
} );

register_deactivation_hook( __FILE__, function ( $network_wide ) {
	// Deactivating disconnects. Falco's content key is checked by this plugin
	// only, so it opens nothing once the plugin is off. Every site is cleaned
	// first (local work only) and Falco is told after that: a slow network
	// cannot interrupt the cleanup.
	// flush_rewrite_rules() here would write the llms.txt rules back: the
	// plugin's init hook already added them in this request. Deleting the
	// option makes WordPress rebuild the rules, without ours, on the next load.
	$falco_keys = array();
	if ( is_multisite() && $network_wide ) {
		foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $falco_site ) {
			switch_to_blog( (int) $falco_site );
			$falco_keys[] = Falco_Connection::forget();
			delete_option( 'rewrite_rules' );
			restore_current_blog();
		}
	} else {
		$falco_keys[] = Falco_Connection::forget();
		delete_option( 'rewrite_rules' );
	}
	Falco_Connection::notify_disconnected( array_filter( $falco_keys ) );
} );

/** Settings link next to "Deactivate" in the plugins list. */
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	$url = esc_url( admin_url( 'admin.php?page=falco' ) );
	array_unshift( $links, '<a href="' . $url . '">' . esc_html__( 'Settings', 'askfalco' ) . '</a>' );
	return $links;
} );

/** A review link in the plugin's row of the plugins list (description column). */
add_filter( 'plugin_row_meta', function ( $meta, $file ) {
	if ( plugin_basename( __FILE__ ) === $file ) {
		$meta[] = '<a href="' . esc_url( FALCO_REVIEW_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Leave a review', 'askfalco' ) . '</a>';
	}
	return $meta;
}, 10, 2 );
