<?php
/**
 * Plugin Name:       Nabitrix
 * Description:       See whether AI bots crawl your site and whether visitors arrive from AI assistants. Privacy-friendly, local-only analytics.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Anabi Solutions
 * Author URI:        https://anabisolutions.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nabitrix
 * Domain Path:       /languages
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

define( 'NABITRIX_VERSION', '1.0.0' );
define( 'NABITRIX_FILE', __FILE__ );
define( 'NABITRIX_DIR', plugin_dir_path( __FILE__ ) );
define( 'NABITRIX_URL', plugin_dir_url( __FILE__ ) );

/**
 * Maps Nabitrix\Foo_Bar to includes/class-foo-bar.php and
 * Nabitrix\Rest\Foo_Bar to includes/rest/class-foo-bar.php.
 */
spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'Nabitrix\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$parts = explode( '\\', substr( $class_name, strlen( $prefix ) ) );
		$name  = array_pop( $parts );
		$dir   = $parts ? strtolower( str_replace( '_', '-', implode( '/', $parts ) ) ) . '/' : '';
		$file  = NABITRIX_DIR . 'includes/' . $dir . 'class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( __FILE__, array( Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Deactivator::class, 'deactivate' ) );

Plugin::instance()->run();
