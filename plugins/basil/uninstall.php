<?php
/**
 * Basil uninstall entry point.
 *
 * @package BasilCache
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CONTENT_DIR' ) ) {
	return;
}

if ( defined( 'BASIL_CACHE_DIR' ) && BASIL_CACHE_DIR !== __DIR__ ) {
	return;
}

if ( ! defined( 'BASIL_CACHE_DIR' ) ) {
	define( 'BASIL_CACHE_DIR', untrailingslashit( plugin_dir_path( __FILE__ ) ) );
}

$basil_cache_autoloader = BASIL_CACHE_DIR . '/vendor/autoload.php';
if ( ! is_readable( $basil_cache_autoloader ) ) {
	return;
}

$basil_cache_loaded = include_once $basil_cache_autoloader;
if ( false === $basil_cache_loaded || ! class_exists( BasilCache\Plugin::class ) ) {
	return;
}

( new BasilCache\Plugin() )->uninstall();
