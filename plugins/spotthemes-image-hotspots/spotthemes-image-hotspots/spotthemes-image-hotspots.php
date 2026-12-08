<?php
/**
 * Plugin Name:       SpotThemes Image Hotspots
 * Plugin URI:        https://spotthemes.com/hotspots/?ref=wporg
 * Description:       Clickable dots on any image with clean popups. Product features, rooms, team photos.
 * Version:           1.0.1
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            SpotThemes
 * Author URI:        https://spotthemes.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       spotthemes-image-hotspots
 *
 * @package SpotThemes\Hotspots
 */

defined( 'ABSPATH' ) || exit;

define( 'SPOTTHEMES_HS_VERSION', '1.0.1' );
define( 'SPOTTHEMES_HS_FILE', __FILE__ );
define( 'SPOTTHEMES_HS_DIR', plugin_dir_path( __FILE__ ) );
define( 'SPOTTHEMES_HS_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class ) {
		$base = 'SpotThemes\\Hotspots\\';
		if ( 0 !== strpos( $class, $base ) ) {
			return;
		}
		$path = SPOTTHEMES_HS_DIR . 'src/' . substr( $class, strlen( $base ) ) . '.php';
		if ( is_readable( $path ) ) {
			require $path;
		}
	}
);

add_action( 'plugins_loaded', array( 'SpotThemes\\Hotspots\\Plugin', 'boot' ) );
register_activation_hook( __FILE__, array( 'SpotThemes\\Hotspots\\Plugin', 'activate' ) );
