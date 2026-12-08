<?php
/**
 * Plugin Name:       Basil
 * Plugin URI:        https://basilcache.com/
 * Description:       Rule-driven static page caching for WordPress power users.
 * Version:           0.1.5
 * Author:            Basil Cache
 * Requires at least: 6.9
 * Requires PHP:      8.1
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       basil
 *
 * @package BasilCache
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if (
	defined( 'BASIL_CACHE_VERSION' )
	|| defined( 'BASIL_CACHE_FILE' )
	|| defined( 'BASIL_CACHE_DIR' )
) {
	return;
}

define( 'BASIL_CACHE_VERSION', '0.1.5' );
define( 'BASIL_CACHE_FILE', __FILE__ );
define( 'BASIL_CACHE_DIR', untrailingslashit( plugin_dir_path( __FILE__ ) ) );

$basil_cache_autoloader = BASIL_CACHE_DIR . '/vendor/autoload.php';

if ( ! is_readable( $basil_cache_autoloader ) ) {
	return;
}

$basil_cache_loaded = include_once $basil_cache_autoloader;
if ( false === $basil_cache_loaded || ! class_exists( BasilCache\Plugin::class ) ) {
	return;
}

$basil_cache_plugin = new BasilCache\Plugin();
$basil_cache_plugin->register();

if ( function_exists( 'register_activation_hook' ) ) {
	register_activation_hook(
		BASIL_CACHE_FILE,
		array( $basil_cache_plugin, 'activate' )
	);
}

if ( function_exists( 'register_deactivation_hook' ) ) {
	register_deactivation_hook(
		BASIL_CACHE_FILE,
		array( $basil_cache_plugin, 'deactivate' )
	);
}
