<?php
/**
 * Where this store found the plugin, sent with the connect so DisputeGuard can credit the sign-up
 * to it (for example WordPress.org's plugin directory) and never to the store itself.
 *
 * Worked out once, when the plugin is activated, from how it was activated: WP-CLI, another
 * plugin, theme or must-use plugin on the call stack, a zip upload, or the plugin directory in
 * wp-admin. Kept in the `disputeguard_install_source` option (not autoloaded).
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Install source detection and storage.
 */
final class InstallSource {

	const OPTION = 'disputeguard_install_source';

	/**
	 * Note how the plugin got here, on activation. The first answer wins; later activations keep it.
	 */
	public static function record(): void {
		if ( is_array( get_option( self::OPTION ) ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read only to classify the request, never stored raw.
		$request = array(
			'action'  => isset( $_REQUEST['action'] ) ? (string) wp_unslash( $_REQUEST['action'] ) : '',
			'referer' => isset( $_SERVER['HTTP_REFERER'] ) ? (string) wp_unslash( $_SERVER['HTTP_REFERER'] ) : '',
			'wp_cli'  => defined( 'WP_CLI' ) && WP_CLI,
		);
		// phpcs:enable

		$found = self::detect( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ), $request, self::places() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- the call stack is the signal.
		if ( null !== $found ) {
			update_option( self::OPTION, $found + array( 'at' => time() ), false );
		}
	}

	/**
	 * Classify an activation.
	 *
	 * @param array                                                $trace   debug_backtrace() frames.
	 * @param array{action: string, referer: string, wp_cli: bool} $request The activating request.
	 * @param array<int, array{0: string, 1: string, 2: string}>   $places  Directories to look for a caller in: dir, medium, fixed source name ('' to use the folder name).
	 * @return array{source: string, medium: string}|null
	 */
	public static function detect( array $trace, array $request, array $places ): ?array {
		if ( ! empty( $request['wp_cli'] ) ) {
			return array(
				'source' => 'wp-cli',
				'medium' => 'hosting',
			);
		}

		$caller = self::caller( $trace, $places, basename( dirname( __DIR__, 2 ) ) );
		if ( null !== $caller ) {
			return $caller;
		}

		$referer = (string) $request['referer'];
		$action  = (string) $request['action'];

		if ( 'upload-plugin' === $action || false !== strpos( $referer, 'action=upload-plugin' ) ) {
			return array(
				'source' => 'zip-upload',
				'medium' => 'upload',
			);
		}

		if ( 'install-plugin' === $action || false !== strpos( $referer, 'plugin-install.php' ) || false !== strpos( $referer, 'action=install-plugin' ) ) {
			return array(
				'source' => 'wordpress.org',
				'medium' => 'plugin-directory',
			);
		}

		return null;
	}

	/**
	 * Another plugin, a theme or a must-use plugin on the call stack: its folder name is the source.
	 *
	 * @param array                                              $trace  debug_backtrace() frames.
	 * @param array<int, array{0: string, 1: string, 2: string}> $places Directory, medium, fixed name.
	 * @param string                                             $own    This plugin's folder name.
	 * @return array{source: string, medium: string}|null
	 */
	public static function caller( array $trace, array $places, string $own ): ?array {
		foreach ( $trace as $frame ) {
			$file = isset( $frame['file'] ) ? wp_normalize_path( (string) $frame['file'] ) : '';
			if ( '' === $file ) {
				continue;
			}
			foreach ( $places as list( $dir, $medium, $name ) ) {
				$dir = '' === $dir ? '' : trailingslashit( wp_normalize_path( $dir ) );
				if ( '' === $dir || 0 !== strpos( $file, $dir ) ) {
					continue;
				}
				$folder = strtolower( (string) strtok( substr( $file, strlen( $dir ) ), '/' ) );
				if ( 'partner' === $medium && strtolower( $own ) === $folder ) {
					break;
				}
				if ( '' !== $name || 1 === preg_match( '/^[a-z0-9][a-z0-9._-]{0,63}$/', $folder ) ) {
					return array(
						'source' => '' !== $name ? $name : $folder,
						'medium' => $medium,
					);
				}
			}
		}

		return null;
	}

	/**
	 * The directories a caller can live in on this site.
	 *
	 * @return array<int, array{0: string, 1: string, 2: string}>
	 */
	private static function places(): array {
		return array(
			array( defined( 'WPMU_PLUGIN_DIR' ) ? (string) WPMU_PLUGIN_DIR : '', 'hosting', 'mu-plugin' ),
			array( defined( 'WP_PLUGIN_DIR' ) ? (string) WP_PLUGIN_DIR : '', 'partner', '' ),
			array( function_exists( 'get_theme_root' ) ? (string) get_theme_root() : '', 'theme', '' ),
		);
	}

	/**
	 * Query args for the connect URL: utm_source and utm_medium, or none when the source is unknown.
	 *
	 * @return array<string, string>
	 */
	public static function utm_params(): array {
		$known = get_option( self::OPTION );
		if ( ! is_array( $known ) ) {
			return array();
		}

		$params = array(
			'utm_source' => isset( $known['source'] ) ? (string) $known['source'] : '',
			'utm_medium' => isset( $known['medium'] ) ? (string) $known['medium'] : '',
		);

		return array_filter(
			$params,
			static function ( string $value ): bool {
				return '' !== $value;
			}
		);
	}
}
