<?php
/**
 * Registers the compiled admin bundles in build/ (docs/redevelopment/PLAN.md §4.1).
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin asset registration.
 */
final class Assets {

	/**
	 * Prefix for script and style handles.
	 */
	const PREFIX = 'smart-swatches-';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'register_jsx_runtime' ), 1 );
	}

	/**
	 * The bundles use React's automatic JSX runtime (handle `react-jsx-runtime`), which WordPress
	 * ships from 6.6. On older versions (support floor 6.2) provide it from the bundled React.
	 */
	public static function register_jsx_runtime() {
		if ( wp_script_is( 'react-jsx-runtime', 'registered' ) ) {
			return;
		}
		wp_register_script( 'react-jsx-runtime', false, array( 'react' ), '18', true );
		wp_add_inline_script(
			'react-jsx-runtime',
			'window.ReactJSXRuntime=window.ReactJSXRuntime||(function(R){function jsx(t,p,k){var c=Object.assign({},p);if(k!==undefined){c.key=k;}return R.createElement(t,c);}return{jsx:jsx,jsxs:jsx,Fragment:R.Fragment};})(window.React);'
		);
	}

	/**
	 * Enqueue a compiled entry (script + style) by name, e.g. 'admin/ui-kit'.
	 *
	 * @param string $entry Entry name (path inside build/ without extension).
	 * @param array  $data  Data exposed as window.smartSwatchesAdmin.
	 * @return string|false The script handle, or false when the entry is not built.
	 */
	public static function enqueue( $entry, array $data = array() ) {
		$dir   = SMART_SWATCHES_PATH . 'build/';
		$asset = $dir . $entry . '.asset.php';
		if ( ! is_readable( $asset ) ) {
			return false;
		}
		$meta   = require $asset;
		$handle = self::PREFIX . str_replace( '/', '-', $entry );
		$url    = plugins_url( 'build/' . $entry, SMART_SWATCHES_FILE );

		wp_enqueue_script( $handle, $url . '.js', $meta['dependencies'], $meta['version'], true );
		if ( file_exists( $dir . $entry . '.css' ) ) {
			wp_enqueue_style( $handle, $url . '.css', array(), $meta['version'] );
		}
		if ( in_array( 'wp-i18n', $meta['dependencies'], true ) ) {
			wp_set_script_translations( $handle, 'smart-swatches', SMART_SWATCHES_PATH . 'languages' );
		}
		// Every admin app draws the edition (Pro badges and the upgrade dialog in the free plugin).
		$data['edition'] = Edition::bootstrap();
		wp_add_inline_script( $handle, 'window.smartSwatchesAdmin = ' . wp_json_encode( $data, JSON_HEX_TAG ) . ';', 'before' );
		return $handle;
	}
}
