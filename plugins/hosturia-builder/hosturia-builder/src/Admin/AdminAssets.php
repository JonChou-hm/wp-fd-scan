<?php
/**
 * Loads the admin app (Tools) on its own screens only.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Admin;

use Hosturia\Builder\Core\Config;

defined( 'ABSPATH' ) || exit;

/**
 * One small helper so every admin screen enqueues the bundle the same way.
 */
final class AdminAssets {

	public const HANDLE = 'hosturia-builder-admin';

	/**
	 * Enqueue the admin bundle with boot data.
	 *
	 * @param array<string, mixed> $boot Data for the app (mode, ...).
	 */
	public static function enqueue( array $boot ): void {
		$build   = HOSTURIA_BUILDER_URL . 'assets/build/';
		$version = self::version();

		wp_enqueue_style( self::HANDLE, $build . 'admin.css', array(), $version );
		wp_enqueue_script( self::HANDLE, $build . 'admin.js', array( 'wp-element', 'wp-i18n', 'wp-api-fetch' ), $version, true );
		wp_set_script_translations( self::HANDLE, 'hosturia-builder' );
		ScriptTranslations::register();

		$boot += array(
			'restBase'    => '/' . Config::get( 'rest.namespace' ),
			'prefix'      => Config::get( 'tailwind.prefix' ),
			'breakpoints' => Config::get( 'breakpoints' ),
			'isRtl'       => is_rtl(),
		);

		wp_add_inline_script(
			self::HANDLE,
			'window.hosturiaBuilderAdmin = ' . wp_json_encode( $boot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . ';',
			'before'
		);
	}

	/**
	 * Build version written by the build script.
	 */
	private static function version(): string {
		$file = HOSTURIA_BUILDER_PATH . 'assets/build/admin.asset.php';
		$info = is_readable( $file ) ? require $file : array();

		return is_array( $info ) && isset( $info['version'] ) ? (string) $info['version'] : HOSTURIA_BUILDER_VERSION;
	}
}
