<?php
/**
 * Loads the compiled admin scripts (build/).
 *
 * @package TagDuck
 */

namespace TagDuck\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Each entry `build/<name>.js` comes with `<name>.asset.php` (dependencies and version) and
 * optionally a stylesheet (`style-<name>.css` for the entry that imports `style.css`, else
 * `<name>.css`), all produced by `npm run build`.
 */
final class Assets {

	/**
	 * Enqueues an entry and its translations.
	 *
	 * @param string      $name       Entry name (`index`, `media`).
	 * @param string[]    $styles_dep Style handles to load first.
	 * @param string|null $dir        Plugin directory with trailing slash (tests).
	 * @param string|null $url        Plugin URL with trailing slash (tests).
	 * @return bool Whether the build exists.
	 */
	public static function enqueue( string $name, array $styles_dep = array(), ?string $dir = null, ?string $url = null ): bool {
		$dir        = $dir ?? TAGDUCK_DIR;
		$url        = $url ?? TAGDUCK_URL;
		$asset_file = $dir . 'build/' . $name . '.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			return false;
		}
		$asset  = include $asset_file;
		$deps   = is_array( $asset ) && isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? $asset['dependencies'] : array();
		$ver    = is_array( $asset ) && isset( $asset['version'] ) && is_string( $asset['version'] ) ? $asset['version'] : TAGDUCK_VERSION;
		$handle = 'tagduck-' . $name;

		foreach ( $styles_dep as $style ) {
			wp_enqueue_style( $style );
		}
		foreach ( array( 'style-' . $name . '.css', $name . '.css' ) as $sheet ) {
			if ( is_readable( $dir . 'build/' . $sheet ) ) {
				wp_enqueue_style( $handle, $url . 'build/' . $sheet, $styles_dep, $ver );
				break;
			}
		}
		wp_enqueue_script( $handle, $url . 'build/' . $name . '.js', $deps, $ver, true );
		wp_set_script_translations( $handle, 'tagduck', $dir . 'languages' );

		return true;
	}
}
