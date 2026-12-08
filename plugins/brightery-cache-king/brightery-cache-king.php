<?php
/**
 * Plugin Name: Brightery Cache King
 * Description: Creates safe static HTML page caches and serves them before WordPress fully loads.
 * Version:     1.1.2
 * Author:      Brightery
 * Author URI:  https://www.brightery.com/en/
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: brightery-cache-king
 * Requires at least: 6.9
 * Requires PHP: 7.4
 */

defined( 'ABSPATH' ) || exit;

define( 'BRIGHTERY_CACHE_KING_VERSION', '1.1.2' );
define( 'BRIGHTERY_CACHE_KING_FILE', __FILE__ );
define( 'BRIGHTERY_CACHE_KING_DIR', plugin_dir_path( __FILE__ ) );
define( 'BRIGHTERY_CACHE_KING_URL', plugin_dir_url( __FILE__ ) );

require_once BRIGHTERY_CACHE_KING_DIR . 'includes/class-brightery-cache-king-utils.php';
require_once BRIGHTERY_CACHE_KING_DIR . 'includes/class-brightery-cache-king-warmer.php';
require_once BRIGHTERY_CACHE_KING_DIR . 'includes/class-brightery-cache-king-installer.php';
require_once BRIGHTERY_CACHE_KING_DIR . 'includes/class-brightery-cache-king-cache.php';
require_once BRIGHTERY_CACHE_KING_DIR . 'includes/class-brightery-cache-king-admin.php';
require_once BRIGHTERY_CACHE_KING_DIR . 'includes/class-brightery-cache-king-plugin.php';

register_activation_hook( __FILE__, array( 'BRIGHTERY_CACHE_KING_Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'BRIGHTERY_CACHE_KING_Installer', 'deactivate' ) );

BRIGHTERY_CACHE_KING_Plugin::instance();
