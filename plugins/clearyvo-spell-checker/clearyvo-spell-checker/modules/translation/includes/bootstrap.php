<?php
/**
 * Shared start of Translation Checker: used by the separate plugin clearyvo-translation-checker and by the Site Toolkit module.
 * Whoever calls it first owns the code; a second call does nothing.
 *
 * @package CVTR
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'cvtr_boot' ) ) {
	/**
	 * Load and start the checker.
	 *
	 * @param string $base_file Main file (plugin main file or module.php).
	 * @param bool   $in_core   Loaded as a Site Toolkit module.
	 */
	function cvtr_boot( $base_file, $in_core = false ) {
		list( $base_file, $in_core ) = wpsitechecker_boot_base( dirname( __DIR__ ), $base_file, $in_core );   // always this copy's own files
		if ( defined( 'CVTR_VERSION' ) ) {
			return;
		}
		// Site Toolkit up to 0.17 ships this checker as a module of its own (class CVSC_Translation, not a shared copy) and
		// runs it while the module is switched on: loading this copy as well would show the page twice. This copy stays
		// idle then (settings and results are shared) until Site Toolkit is updated or the module is switched off.
		if ( ! $in_core && cvtr_old_toolkit_runs() ) {
			$GLOBALS['wpsitechecker_idle'][] = 'Translation Checker';
			if ( function_exists( 'wpsitechecker_idle_notice' ) && ! has_action( 'admin_notices', 'wpsitechecker_idle_notice' ) ) {
				add_action( 'admin_notices', 'wpsitechecker_idle_notice' );
			}
			return;
		}
		define( 'CVTR_VERSION', '1.0.5' );
		define( 'CVTR_FILE', $base_file );
		define( 'CVTR_IN_CORE', (bool) $in_core );
		require_once __DIR__ . '/class-cvtr-translation.php';
		add_filter(
			'wpsitechecker_tools',
			function ( $t ) {
				$t['translation'] = array( 'url' => 'admin.php?page=' . CVTR_Translation::PAGE, 'version' => CVTR_VERSION );
				return $t;
			}
		);
		CVTR_Translation::init();
	}

	/**
	 * Is an active Site Toolkit running its own, older copy of this checker? Site Toolkit up to 0.17 ships the module
	 * without registering it in the family's copies registry; such a Toolkit loads it itself while it is switched on.
	 *
	 * @return bool
	 */
	function cvtr_old_toolkit_runs() {
		if ( ! defined( 'CVSC_DIR' ) || ! class_exists( 'CVSC_Modules', false ) || ! method_exists( 'CVSC_Modules', 'enabled' ) || ! is_file( CVSC_DIR . 'modules/translation/module.php' ) ) {
			return false;
		}
		$copies = isset( $GLOBALS['wpsitechecker_copies']['translation'] ) ? (array) $GLOBALS['wpsitechecker_copies']['translation'] : array();
		foreach ( $copies as $c ) {
			if ( is_array( $c ) && ! empty( $c['in_core'] ) && ! empty( $c['main'] ) && 0 === strpos( wp_normalize_path( (string) $c['main'] ), wp_normalize_path( CVSC_DIR ) ) ) {
				return false;   // a newer Site Toolkit: the copies registry picks the newest copy
			}
		}
		return in_array( 'translation', (array) CVSC_Modules::enabled(), true );
	}
}

if ( ! function_exists( 'wpsitechecker_boot_base' ) ) {
	/**
	 * Every copy of a checker (the separate plugin, the Site Toolkit module, an older or newer version) has the same
	 * boot function name, and the copy that is loaded first defines it. These two helpers make sure the files that
	 * start always belong to the copy that owns the boot function, so code of two versions is never mixed.
	 *
	 * @param string $own       Root folder of the copy (the folder with includes/).
	 * @param string $base_file Main file the caller passed.
	 * @param bool   $in_core   Mode the caller passed.
	 * @return array [main file of that copy, loaded as a Site Toolkit module]
	 */
	function wpsitechecker_boot_base( $own, $base_file, $in_core ) {
		if ( '' === $own || wp_normalize_path( dirname( $base_file ) ) === wp_normalize_path( $own ) ) {
			return array( $base_file, $in_core );
		}
		if ( is_file( $own . '/module.php' ) ) {
			return array( $own . '/module.php', true );
		}
		$main = $own . '/' . basename( $own ) . '.php';
		if ( ! is_file( $main ) ) {
			foreach ( (array) glob( $own . '/*.php' ) as $f ) {
				if ( preg_match( '/^\s*\*?\s*Plugin Name:/mi', (string) file_get_contents( $f, false, null, 0, 4096 ) ) ) {
					$main = $f;
					break;
				}
			}
		}
		return array( $main, false );
	}

	/**
	 * Arguments for a checker's boot function: the main file and mode of the copy that defined it.
	 *
	 * @param string $fn        Boot function name.
	 * @param string $base_file Main file of the caller.
	 * @param bool   $in_core   Mode of the caller.
	 * @return array
	 */
	function wpsitechecker_boot_args( $fn, $base_file, $in_core ) {
		$own = '';
		if ( function_exists( $fn ) ) {
			$r   = new ReflectionFunction( $fn );
			$own = untrailingslashit( plugin_dir_path( dirname( (string) $r->getFileName() ) ) );   // the plugin folder (<plugin>/includes/bootstrap.php)
		}
		return wpsitechecker_boot_base( $own, $base_file, $in_core );
	}
}
