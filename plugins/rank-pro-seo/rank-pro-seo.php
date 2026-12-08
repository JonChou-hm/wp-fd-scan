<?php
/**
 * Plugin Name: Rank Pro SEO
 * Plugin URI: https://rankwppro.com/docs.html
 * Description: Unlimited Keywords. Complete WordPress SEO. Professional Suite. Free.
 * Version: 3.2.3
 * Requires at least: 6.4
 * Requires PHP: 8.0
 * Author: Rank Pro SEO
 * Author URI: https://rankwppro.com/


 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package RankProSEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RANK_PRO_SEO_VERSION', '3.2.3' );
define( 'RANK_PRO_SEO_FILE', __FILE__ );
define( 'RANK_PRO_SEO_PATH', plugin_dir_path( __FILE__ ) );
define( 'RANK_PRO_SEO_URL', plugin_dir_url( __FILE__ ) );
define( 'RANK_PRO_SEO_BASENAME', plugin_basename( __FILE__ ) );

spl_autoload_register(
	static function ( $class ) {
		if ( 0 !== strpos( $class, 'RankProSEO\\' ) ) {
			return;
		}

		$relative = str_replace( 'RankProSEO\\', '', $class );
		$relative = str_replace( '\\', DIRECTORY_SEPARATOR, $relative );
		$file     = RANK_PRO_SEO_PATH . 'includes' . DIRECTORY_SEPARATOR . $relative . '.php';

		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
);

require_once RANK_PRO_SEO_PATH . 'includes/Helpers/functions.php';
require_once RANK_PRO_SEO_PATH . 'includes/Core/Plugin.php';

register_activation_hook( __FILE__, array( 'RankProSEO\\Core\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'RankProSEO\\Core\\Plugin', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		\RankProSEO\Core\Plugin::instance()->run();
	}
);

