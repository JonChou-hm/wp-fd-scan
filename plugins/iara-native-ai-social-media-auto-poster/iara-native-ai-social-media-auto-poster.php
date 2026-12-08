<?php
/**
 * Plugin Name: Iara Native AI Social Media Auto Poster – Cross-Platform Sharing, Captions and Image Generation
 * Description: Automatically share WordPress posts on eight social networks with a reliable queue, custom templates and optional AI captions and images.
 * Version:     1.1.0
 * Requires at least: 7.0
 * Requires PHP: 7.4
 * Author:      Rede Piabanha
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: iara-native-ai-social-media-auto-poster
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'INAISMAP_VERSION', '1.1.0' );
define( 'INAISMAP_FILE', __FILE__ );
define( 'INAISMAP_DIR', plugin_dir_path( __FILE__ ) );

require_once INAISMAP_DIR . 'src/Autoloader.php';
\IaraNativeAISocialMediaAutoPoster\Autoloader::register();

register_activation_hook( __FILE__, array( \IaraNativeAISocialMediaAutoPoster\Install\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \IaraNativeAISocialMediaAutoPoster\Install\Installer::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		\IaraNativeAISocialMediaAutoPoster\Plugin::instance()->boot();
	}
);
