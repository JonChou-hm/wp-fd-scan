<?php
/**
 * Plugin Name:       AKAVA ScrollTop – Back to Top, Reading Progress & Smart Positioning
 * Plugin URI:        https://akava.site/back-to-top
 * Description:       Accessible back-to-top button with reading progress, RTL support, and collision-aware positioning for WordPress.
 * Version:           1.1.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            AKAVA
 * Author URI:        https://akava.site/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       akava-back-to-top
 * Domain Path:       /languages
 *
 * @package AkavaBackToTop
 */

defined( 'ABSPATH' ) || exit;

// Prevent a renamed duplicate copy from loading the same product twice.
if ( defined( 'AKAVA_BTT_VERSION' ) ) {
	return;
}

define( 'AKAVA_BTT_VERSION', '1.1.0' );
define( 'AKAVA_BTT_FILE', __FILE__ );
define( 'AKAVA_BTT_DIR', plugin_dir_path( __FILE__ ) );
define( 'AKAVA_BTT_URL', plugin_dir_url( __FILE__ ) );

require_once AKAVA_BTT_DIR . 'src/Autoloader.php';
\Akava\BackToTop\Autoloader::register();

register_activation_hook( __FILE__, array( '\Akava\BackToTop\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\Akava\BackToTop\Deactivator', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		\Akava\BackToTop\Plugin::instance()->boot();
	}
);
