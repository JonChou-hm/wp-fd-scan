<?php
defined( 'ABSPATH' ) || exit;

/**
 * The one place that translates between the plugin's baseline keys and real
 * filesystem locations.
 *
 * Baseline keys ("relative paths") are LOGICAL, not literal: files under the
 * plugins, mu-plugins and themes directories and the wp-content drop-ins are
 * always keyed 'wp-content/plugins/...', 'wp-content/mu-plugins/...',
 * 'wp-content/themes/...' and 'wp-content/...', and everything else is keyed
 * relative to ABSPATH. On a standard install that is exactly the path relative
 * to ABSPATH, so keys are unchanged. When a site moves one of those
 * directories (a renamed wp-content, WP_PLUGIN_DIR / WPMU_PLUGIN_DIR pointing
 * outside ABSPATH, a theme root elsewhere) the keys stay the same, so
 * classification, exclusion patterns and the update tracker keep working and no
 * key ever needs '../'.
 */
class Pivofim_Paths {

	/**
	 * Lazily built, one entry per root, keyed by name: the logical key prefix
	 * and the absolute directory (forward slashes, no trailing slash).
	 *
	 * @var array|null
	 */
	private static $roots = null;

	private static function roots() {
		if ( null === self::$roots ) {
			self::$roots = array(
				'plugins'    => array( 'prefix' => 'wp-content/plugins', 'dir' => self::clean( WP_PLUGIN_DIR ) ),
				'mu-plugins' => array( 'prefix' => 'wp-content/mu-plugins', 'dir' => self::clean( WPMU_PLUGIN_DIR ) ),
				'themes'     => array( 'prefix' => 'wp-content/themes', 'dir' => self::clean( get_theme_root() ) ),
				'content'    => array( 'prefix' => 'wp-content', 'dir' => self::clean( WP_CONTENT_DIR ) ),
				'core'       => array( 'prefix' => '', 'dir' => self::clean( ABSPATH ) ),
			);
		}

		return self::$roots;
	}

	private static function clean( $path ) {
		return untrailingslashit( wp_normalize_path( $path ) );
	}

	/**
	 * Absolute directory (no trailing slash) for one of: 'plugins',
	 * 'mu-plugins', 'themes', 'content' (wp-content, home of the drop-ins) or
	 * 'core' (ABSPATH).
	 */
	public static function dir( $root ) {
		$roots = self::roots();

		return isset( $roots[ $root ] ) ? $roots[ $root ]['dir'] : '';
	}

	/**
	 * Logical baseline key for an absolute path, or '' when the path is not
	 * inside any known root. The most specific (longest) root wins, so a
	 * plugins directory nested in wp-content is keyed as a plugin path, not as
	 * a wp-content path.
	 */
	public static function to_relative( $absolute_path ) {
		$absolute_path = wp_normalize_path( $absolute_path );
		$best          = null;
		$best_length   = -1;

		foreach ( self::roots() as $root ) {
			$dir = $root['dir'];

			if ( '' === $dir || strlen( $dir ) <= $best_length ) {
				continue;
			}

			if ( $absolute_path === $dir || 0 === strpos( $absolute_path, $dir . '/' ) ) {
				$best        = $root;
				$best_length = strlen( $dir );
			}
		}

		if ( null === $best ) {
			return '';
		}

		$rest = ltrim( substr( $absolute_path, $best_length ), '/' );

		if ( '' === $best['prefix'] ) {
			return $rest;
		}

		return '' === $rest ? $best['prefix'] : $best['prefix'] . '/' . $rest;
	}

	/**
	 * Absolute path for a logical baseline key. Callers must have passed the
	 * key through Pivofim_Scanner::is_safe_relative_path() first.
	 */
	public static function to_absolute( $relative_path ) {
		$roots = self::roots();

		foreach ( array( 'plugins', 'mu-plugins', 'themes', 'content' ) as $name ) {
			$prefix = $roots[ $name ]['prefix'] . '/';

			if ( 0 === strpos( $relative_path, $prefix ) ) {
				return $roots[ $name ]['dir'] . '/' . substr( $relative_path, strlen( $prefix ) );
			}
		}

		return $roots['core']['dir'] . '/' . $relative_path;
	}
}
