<?php
/**
 * Plugin Name:       DisputeCraft – Credit Dispute Letter Generator
 * Description:       Add a free, private credit report dispute letter generator to any page. Visitors build bureau-ready letters in English or Spanish, then print or download them. No data is stored.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            MD5TO
 * Author URI:        https://md5to.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       disputecraft
 *
 * @package DisputeCraft
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DISPUTECRAFT_VERSION', '1.0.0' );
define( 'DISPUTECRAFT_FILE', __FILE__ );
define( 'DISPUTECRAFT_DIR', plugin_dir_path( __FILE__ ) );
define( 'DISPUTECRAFT_URL', plugin_dir_url( __FILE__ ) );

require_once DISPUTECRAFT_DIR . 'includes/class-disputecraft-settings.php';
require_once DISPUTECRAFT_DIR . 'includes/class-disputecraft-frontend.php';

DisputeCraft_Settings::init();
DisputeCraft_Frontend::init();

register_activation_hook( __FILE__, array( 'DisputeCraft_Settings', 'activate' ) );

/**
 * Add a Settings link on the Plugins screen.
 *
 * @param array $links Existing links.
 * @return array
 */
function disputecraft_action_links( $links ) {
	$url = admin_url( 'options-general.php?page=disputecraft' );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'disputecraft' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'disputecraft_action_links' );
