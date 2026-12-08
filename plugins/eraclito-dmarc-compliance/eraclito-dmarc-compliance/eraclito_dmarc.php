<?php
/**
 * Plugin Name: Eraclito DMARC Compliance
 * Description: Signs outgoing WordPress emails with DKIM and checks your SPF, DKIM and DMARC DNS records, with step-by-step suggestions to fix them.
 * Version:     3.2.1
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author:      Alessio Rosi
 * Author URI:  https://www.eraclito.it
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: eraclito-dmarc-compliance
 * Domain Path: /languages
 *
 * @package Eraclito_DMARC
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

define( 'ERACLITO_DCP_VERSION', '3.2.1' );
define( 'ERACLITO_DCP_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'ERACLITO_DCP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once ERACLITO_DCP_PLUGIN_PATH . 'classes/class-eraclito-dmarc.php';
require_once ERACLITO_DCP_PLUGIN_PATH . 'classes/class-eraclito-dmarc-admin.php';
require_once ERACLITO_DCP_PLUGIN_PATH . 'classes/class-eraclito-dmarc-dkim-handler.php';
require_once ERACLITO_DCP_PLUGIN_PATH . 'classes/class-eraclito-dmarc-dns-checker.php';
require_once ERACLITO_DCP_PLUGIN_PATH . 'classes/class-eraclito-dmarc-dns-suggestions.php';

/**
 * Initialize the plugin.
 */
function eraclito_dmarc_init() {
	Eraclito_DMARC::get_instance();
}
add_action( 'plugins_loaded', 'eraclito_dmarc_init' );
