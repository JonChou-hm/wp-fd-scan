<?php
/**
 * Lazybee Core: shared library of the Lazybee plugin family.
 *
 * Registers this copy of the library and loads the highest registered version
 * once every plugin file has been included. Consuming plugins must not call
 * into the library at plugin include time; `plugins_loaded` at the default
 * priority, or the `lazybee_core_loaded` action, is the earliest safe
 * point. Within one major version the library stays backward compatible.
 *
 * @package Lazybee\Core
 * @since   2.17.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/*
 * Version of this copy. A local variable instead of a constant, because
 * several copies of this file may run in one request and each carries its own
 * value. The version is also the cache buster of the Design System assets the
 * library enqueues, so it changes whenever those assets change.
 */
$lazybee_core_this_version = '0.3.5';

// Register this copy. The list is keyed by version, so identical copies collapse.
if ( ! isset( $GLOBALS['lazybee_core_candidates'] ) ) {
	$GLOBALS['lazybee_core_candidates'] = array();
}

$GLOBALS['lazybee_core_candidates'][ $lazybee_core_this_version ] = __DIR__;

unset( $lazybee_core_this_version );

/*
 * The resolver is a named function, defined independently of the hook
 * registration below: activation callbacks call it directly, because a plugin
 * being activated is included after plugins_loaded has fired. With mixed
 * versions installed, the copy that registers the hook may also be an older
 * one that does not define the function.
 */
if ( ! function_exists( 'lazybee_core_resolve' ) ) {

	/**
	 * Loads the highest registered copy of the library, once per request.
	 *
	 * Idempotent, so an activation callback may call it at any time.
	 *
	 * @since 2.17.0
	 */
	function lazybee_core_resolve() {

		if ( defined( 'LAZYBEE_CORE_LOADED' ) ) {
			return;
		}

		if ( empty( $GLOBALS['lazybee_core_candidates'] ) ) {
			return;
		}

		$candidates = $GLOBALS['lazybee_core_candidates'];

		uksort( $candidates, 'version_compare' );

		$dir     = end( $candidates );
		$version = key( $candidates );

		define( 'LAZYBEE_CORE_LOADED', $version );
		define( 'LAZYBEE_CORE_DIR', $dir );
		define( 'LAZYBEE_CORE_URL', plugin_dir_url( $dir . '/core.php' ) );

		require_once $dir . '/load.php';

		/**
		 * Fires once the library copy that won version resolution is loaded.
		 *
		 * This is the earliest point at which a consuming plugin may use
		 * library classes. It normally runs inside plugins_loaded at priority
		 * -10000, and earlier during a plugin activation.
		 *
		 * @since 2.17.0
		 *
		 * @param string $version Loaded library version.
		 * @param string $dir     Absolute path of the loaded copy.
		 */
		do_action( 'lazybee_core_loaded', $version, $dir );
	}
}

// Hook the resolver once, whichever copy is included first.
if ( ! defined( 'LAZYBEE_CORE_REGISTERED' ) ) {

	define( 'LAZYBEE_CORE_REGISTERED', true );

	add_action( 'plugins_loaded', 'lazybee_core_resolve', -10000 );
}
