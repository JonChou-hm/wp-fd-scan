<?php
/**
 * The plugin bootstrap file
 *
 * @link              zypento.com
 * @since             1.0.0
 * @package           zypento
 *
 * @wordpress-plugin
 * Plugin Name:       Zypento Abandoned Cart Recovery
 * Plugin URI:
 * Description:       Abandoned cart recovery Ai agent for WooCommerce.
 * Version:           1.0.3
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * Author:            zypento
 * Author URI:        https://zypento.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Requires Plugins:  woocommerce
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Autoloader
 */
require_once 'vendor/autoload.php';

/**
 * Currently plugin version.
 * Start at version 1.0.0 and use SemVer - https://semver.org
 * Rename this for your plugin and update it as you release new versions.
 */
define( 'ZYPENTO_AC_NAME', 'zypento-abandoned-cart-recovery' );
define( 'ZYPENTO_AC_VERSION', '1.0.0' );
define( 'ZYPENTO_AC_NAMESPACE', 'zypento/v1' );
define( 'ZYPENTO_AC_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'ZYPENTO_AC_PLUGIN_URL', plugins_url( '', __FILE__ ) );
define( 'ZYPENTO_AC_API_BASE', 'https://dev5.zypento.com/api/' );

$zypento_ac_objects = array();

register_activation_hook(
	__FILE__,
	function() {
		\Zypento_Abandoned_Cart\Plugin::activate();
	}
);
register_deactivation_hook(
	__FILE__,
	function() {
		\Zypento_Abandoned_Cart\Plugin::deactivate();
	}
);

/**
 * Begins execution of the plugin.
 */
new \Zypento_Abandoned_Cart\Plugin();

