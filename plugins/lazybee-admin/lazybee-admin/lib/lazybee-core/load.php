<?php
/**
 * Lazybee Core: autoloader and bootstrap of the loaded library copy.
 *
 * Required exactly once, by core.php, from the copy that won version
 * resolution. The library brings its own PSR-4 autoloader, so it does not
 * depend on the Composer setup of any consuming plugin.
 *
 * @package Lazybee\Core
 * @since   2.17.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

spl_autoload_register(
	/**
	 * Loads a class of the Lazybee\Core namespace from src/.
	 *
	 * @since 2.17.0
	 *
	 * @param string $class Fully qualified class name.
	 */
	static function ( $class ) {

		$prefix = 'Lazybee\\Core\\';
		$length = strlen( $prefix );

		if ( 0 !== strncmp( $prefix, $class, $length ) ) {
			return;
		}

		$relative = substr( $class, $length );
		$path     = LAZYBEE_CORE_DIR . '/src/' . str_replace( '\\', '/', $relative ) . '.php';

		// The class name is untrusted input: only a file that resolves inside
		// src/ is loaded.
		$real = realpath( $path );
		$root = realpath( LAZYBEE_CORE_DIR . '/src' );

		if ( false === $real || false === $root || 0 !== strncmp( $real, $root . DIRECTORY_SEPARATOR, strlen( $root ) + 1 ) ) {
			return;
		}

		require_once $real;
	}
);

/*
 * Backward-compatible global aliases for the three classes that used to be
 * global. A plugin written against the older names keeps working; the alias
 * is resolved through the autoloader above only when it is first used.
 */
foreach (
	array(
		'Lazybee_Menu'          => 'Lazybee\\Core\\Menu',
	) as $lazybee_core_legacy => $lazybee_core_target
) {
	// A real global class that another plugin has already loaded is never
	// shadowed, hence the check without autoloading.
	if ( class_exists( $lazybee_core_legacy, false ) ) {
		continue;
	}

	// An edition that does not ship the target class gets no alias, because
	// class_alias() would raise a warning.
	if ( ! class_exists( $lazybee_core_target ) ) {
		continue;
	}

	class_alias( $lazybee_core_target, $lazybee_core_legacy );
}

unset( $lazybee_core_legacy, $lazybee_core_target );

// Boot the library. Exactly one copy is loaded, so this runs once per request.
Lazybee\Core\Menu::boot();

if ( is_admin() ) {
	Lazybee\Core\Admin\Screens::boot();
}

/*
 * An edition may ship more of the library than this file names. Those parts
 * register themselves on the hooks the screens fire.
 */
if ( is_file( LAZYBEE_CORE_DIR . '/extension.php' ) ) {
	require_once LAZYBEE_CORE_DIR . '/extension.php';
}
