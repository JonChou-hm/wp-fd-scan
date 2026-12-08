<?php
/**
 * Plugin Name:       Exero Cache Pro – IMG, CSS & JS
 * Description:       Page cache, safe CSS, JS and HTML minification, and image optimization. Simple, professional and 100% free, with no ads.
 * Version:           1.2.0
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            Exero Estudios
 * Author URI:        https://exero.ar
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       exero-cache-pro
 * Domain Path:       /languages
 *
 * @package ExeroCache
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'EXERO_CACHE_VERSION', '1.2.0' );
define( 'EXERO_CACHE_FILE', __FILE__ );
define( 'EXERO_CACHE_DIR', plugin_dir_path( __FILE__ ) );
define( 'EXERO_CACHE_URL', plugin_dir_url( __FILE__ ) );

require_once EXERO_CACHE_DIR . 'includes/cache-key.php';
require_once EXERO_CACHE_DIR . 'includes/serve.php';

// Compatible mode: when advanced-cache.php could not be installed, the cached
// page is served from here (a little later, but it still skips building it).
if ( ! is_admin() ) {
	exero_cache_serve();
}

require_once EXERO_CACHE_DIR . 'includes/class-exero-cache-settings.php';
require_once EXERO_CACHE_DIR . 'includes/class-exero-cache-page.php';
require_once EXERO_CACHE_DIR . 'includes/class-exero-cache-minify.php';
require_once EXERO_CACHE_DIR . 'includes/class-exero-cache-images.php';
require_once EXERO_CACHE_DIR . 'includes/class-exero-cache-setup.php';
require_once EXERO_CACHE_DIR . 'includes/class-exero-cache-admin.php';

register_activation_hook( __FILE__, array( 'Exero_Cache_Setup', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Exero_Cache_Setup', 'deactivate' ) );

add_action( 'plugins_loaded', 'exero_cache_boot' );

/**
 * Starts the plugin.
 */
function exero_cache_boot() {
	Exero_Cache_Page::init();
	Exero_Cache_Minify::init();
	Exero_Cache_Images::init();
	Exero_Cache_Admin::init();

	// After a plugin update: rewrite its files and clear the cache.
	if ( is_admin() && ! wp_doing_ajax() ) {
		add_action( 'admin_init', array( 'Exero_Cache_Setup', 'maybe_upgrade' ) );
	}
}
