<?php
/**
 * Start of Spell Checker. Whoever calls it first owns the code; a second call does nothing.
 *
 * @package Clearyvo_Spell_Checker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'cvspl_boot' ) ) {
	/**
	 * Load and start the checker.
	 *
	 * @param string $base_file Main file; assets are found next to it.
	 * @param bool   $in_core   Loaded as a module of a bundle.
	 */
	function cvspl_boot( $base_file, $in_core = false ) {
		list( $base_file, $in_core ) = wpsitechecker_boot_base( dirname( __DIR__ ), $base_file, $in_core );
		if ( defined( 'CVSPL_VERSION' ) ) {
			return;
		}
		define( 'CVSPL_VERSION', '0.4.4' );
		define( 'CVSPL_FILE', $base_file );
		define( 'CVSPL_DIR', trailingslashit( dirname( __DIR__ ) ) );
		define( 'CVSPL_URL', plugin_dir_url( $base_file ) );
		define( 'CVSPL_IN_CORE', (bool) $in_core );
		require_once __DIR__ . '/class-cvspl-store.php';
		require_once __DIR__ . '/class-cvspl-text.php';
		require_once __DIR__ . '/class-cvspl-grammar.php';   // 0.3.0: grammar rules, broken shortcodes, Elementor text
		require_once __DIR__ . '/class-cvspl-divi.php';   // 0.3.1: Divi 4 and Divi 5 text
		require_once __DIR__ . '/class-cvspl-lang.php';   // 0.4.0: other languages and names
		require_once __DIR__ . '/class-cvspl-terms.php';   // 0.4.1: web and WordPress terms
		CVSPL_Grammar::init();
		CVSPL_Divi::init();
		require_once __DIR__ . '/class-cvspl-admin.php';
		require_once __DIR__ . '/class-cvspl-abilities.php';
		CVSPL_Abilities::init();
		add_filter( 'wpsitechecker_health', array( 'CVSPL_Admin', 'health_row' ) );
		add_filter(
			'wpsitechecker_tools',
			function ( $t ) {
				$t['spell'] = array( 'url' => 'admin.php?page=' . CVSPL_Admin::SLUG, 'version' => CVSPL_VERSION );
				return $t;
			}
		);
		if ( is_admin() ) {
			CVSPL_Store::maybe_install();
			CVSPL_Admin::init();
		}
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
