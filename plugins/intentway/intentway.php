<?php
/**
 * Plugin Name: IntentWay
 * Description: Intent-based pre-contact routing for WhatsApp in WordPress.
 * Version: 0.3.13
 * Author: IntentWay
 * Text Domain: intentway
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'INTENTWAY_VERSION', '0.3.13' );
define( 'INTENTWAY_FILE', __FILE__ );
define( 'INTENTWAY_DIR', plugin_dir_path( __FILE__ ) );
define( 'INTENTWAY_URL', plugin_dir_url( __FILE__ ) );

require_once INTENTWAY_DIR . 'includes/class-intentway.php';

function intentway_run() {
    $plugin = new IntentWay();
    $plugin->run();
}
intentway_run();

/**
 * Adds a direct Settings link on the Plugins screen.
 *
 * @param array $links Existing plugin action links.
 * @return array
 */
function intentway_plugin_action_links( $links ) {
    $settings_link = sprintf(
        '<a href="%1$s">%2$s</a>',
        esc_url( admin_url( 'options-general.php?page=intentway' ) ),
        esc_html__( 'Settings', 'intentway' )
    );

    array_unshift( $links, $settings_link );
    return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( INTENTWAY_FILE ), 'intentway_plugin_action_links' );
