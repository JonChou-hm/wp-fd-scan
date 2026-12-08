<?php
/**
 * Plugin Name:       Brigade Social Share Buttons – Floating Share Bar & Share Analytics
 * Plugin URI:        https://brigadethemes.com/plugins/brigade-social-share/
 * Description:       Fast, accessible social share buttons: inline, floating sidebar, 14 networks, presets and privacy-friendly click analytics. No jQuery, no third-party scripts.
 * Version:           1.0.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            BrigadeThemes
 * Author URI:        https://brigadethemes.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       brigade-social-share
 * Domain Path:       /languages
 *
 * @package BrigadeThemes\SocialShare
 */

defined( 'ABSPATH' ) || exit;

define( 'BRIGADE_SHARE_VERSION', '1.0.1' );
define( 'BRIGADE_SHARE_FILE', __FILE__ );
define( 'BRIGADE_SHARE_DIR', plugin_dir_path( __FILE__ ) );
define( 'BRIGADE_SHARE_URL', plugin_dir_url( __FILE__ ) );

/**
 * PSR-4-ish autoloader: BrigadeThemes\SocialShare\Post_Meta → includes/class-post-meta.php.
 */
spl_autoload_register(
	static function ( $class ) {
		$prefix = 'BrigadeThemes\\SocialShare\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$name = strtolower( str_replace( '_', '-', substr( $class, strlen( $prefix ) ) ) );
		$file = BRIGADE_SHARE_DIR . 'includes/class-' . $name . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'BrigadeThemes\\SocialShare\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'BrigadeThemes\\SocialShare\\Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'BrigadeThemes\\SocialShare\\Plugin', 'instance' ) );
