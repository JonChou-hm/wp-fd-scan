<?php
/**
 * Plugin Name:       Stewie AI Agent
 * Description:       Connects a WordPress site to Stewie and loads the Stewie AI agent.
 * Version:           1.0.1
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Stewie
 * Author URI:        https://stewie.io/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       stewie-ai-chatbot
 *
 * @package Stewie_AI_Chatbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'STEWIE_VERSION', '1.0.1' );
define( 'STEWIE_PLUGIN_FILE', __FILE__ );
define( 'STEWIE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'STEWIE_COMPANY_ID_OPTION', 'stewie_company_id' );
define( 'STEWIE_CONNECTED_AT_OPTION', 'stewie_connected_at' );
define( 'STEWIE_CONNECT_STATE_PREFIX', 'stewie_connect_state_' );
define( 'STEWIE_HEALTH_TRANSIENT_PREFIX', 'stewie_health_' );

if ( ! defined( 'STEWIE_ORIGIN' ) ) {
	define( 'STEWIE_ORIGIN', 'https://stewie.io' );
}

/**
 * Returns the Stewie service origin.
 *
 * @return string
 */
function stewie_get_origin() {
	/**
	 * Filters the Stewie service origin.
	 *
	 * Development sites can use this filter to point the plugin at another origin.
	 *
	 * @param string $origin Stewie service origin.
	 */
	return untrailingslashit( apply_filters( 'stewie_origin', STEWIE_ORIGIN ) );
}

/**
 * Returns a normalized URL origin.
 *
 * @param string $url URL to inspect.
 * @return string Empty when the URL has no usable HTTP(S) origin.
 */
function stewie_normalize_url_origin( $url ) {
	$parts = wp_parse_url( $url );

	if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return '';
	}

	if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
		return '';
	}

	$scheme = strtolower( $parts['scheme'] );
	$host   = strtolower( $parts['host'] );

	if ( 'http' !== $scheme && 'https' !== $scheme ) {
		return '';
	}

	$origin = $scheme . '://' . $host;
	$port   = isset( $parts['port'] ) ? (int) $parts['port'] : 0;

	if ( 0 !== $port && ! ( 'https' === $scheme && 443 === $port ) && ! ( 'http' === $scheme && 80 === $port ) ) {
		$origin .= ':' . $port;
	}

	return $origin;
}

/**
 * Returns the public site origin sent to Stewie.
 *
 * @return string
 */
function stewie_get_site_origin() {
	return stewie_normalize_url_origin( home_url( '/' ) );
}

/**
 * Loads Stewie plugin classes on demand.
 *
 * @param string $class_name Requested class name.
 * @return void
 */
function stewie_autoload( $class_name ) {
	if ( 0 !== strpos( $class_name, 'Stewie_' ) ) {
		return;
	}

	$class_file = 'class-' . str_replace( '_', '-', strtolower( $class_name ) ) . '.php';
	$file_path  = STEWIE_PLUGIN_DIR . 'includes/' . $class_file;

	if ( is_readable( $file_path ) ) {
		require_once $file_path;
	}
}

spl_autoload_register( 'stewie_autoload' );

/**
 * Boots the plugin.
 *
 * @return void
 */
function stewie_boot() {
	Stewie_Connect::init();
	Stewie_Admin::init();
	Stewie_Frontend::init();
	Stewie_Health::init();
}

add_action( 'plugins_loaded', 'stewie_boot' );
