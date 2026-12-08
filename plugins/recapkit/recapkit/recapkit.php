<?php
/**
 * Plugin Name:       RecapKit – Client & Website Reports for Agencies
 * Plugin URI:        https://github.com/ethicaladitya/recapkit
 * Description:       Build report templates from simple blocks, fill them in for each client and send a branded PDF.
 * Version:           1.1.3
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Aditya Shah
 * Author URI:        https://github.com/ethicaladitya
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       recapkit
 * Domain Path:       /languages
 *
 * @package RecapKit
 */

defined( 'ABSPATH' ) || exit;

define( 'RECAPKIT_VERSION', '1.1.3' );
define( 'RECAPKIT_FILE', __FILE__ );
define( 'RECAPKIT_PATH', plugin_dir_path( __FILE__ ) );
define( 'RECAPKIT_URL', plugin_dir_url( __FILE__ ) );

require_once RECAPKIT_PATH . 'includes/class-recapkit-plugin.php';

register_activation_hook( __FILE__, array( 'RecapKit_Plugin', 'activate' ) );

RecapKit_Plugin::init();
