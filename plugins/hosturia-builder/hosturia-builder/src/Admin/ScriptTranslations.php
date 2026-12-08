<?php
/**
 * Translations of the editor and admin scripts.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * translate.wordpress.org reads the strings from the readable sources in
 * assets/src and names each JSON file after that source path, but WordPress
 * looks for the file of the built bundle (assets/build/editor.js, admin.js).
 * This maps the bundle back to its sources so the translations load.
 */
final class ScriptTranslations {

	// Built bundle => the source files it is made from (relative to the plugin).
	private const SOURCES = array(
		'assets/build/editor.js' => 'assets/src/editor/',
		'assets/build/admin.js'  => 'assets/src/admin/',
	);

	/**
	 * Hook once.
	 */
	public static function register(): void {
		if ( ! has_filter( 'pre_load_script_translations', array( self::class, 'load' ) ) ) {
			add_filter( 'pre_load_script_translations', array( self::class, 'load' ), 10, 4 );
		}
	}

	/**
	 * Merge the JSON translations of every source file of a bundle.
	 *
	 * @param string|false|null $translations Translations already found.
	 * @param string|false      $file         Path of the JSON file WordPress would read.
	 * @param string            $handle       Script handle.
	 * @param string            $domain       Text domain.
	 * @return string|false|null JSON, or the value unchanged.
	 */
	public static function load( $translations, $file, $handle, $domain ) {
		if ( null !== $translations || 'hosturia-builder' !== $domain ) {
			return $translations;
		}

		$script = wp_scripts()->query( (string) $handle );
		$prefix = $script ? self::source_prefix( (string) $script->src ) : '';
		if ( '' === $prefix ) {
			return $translations;
		}

		$folder = trailingslashit( WP_LANG_DIR ) . 'plugins/hosturia-builder-' . determine_locale() . '-';
		$merged = null;

		// WordPress names each JSON file after the md5 of the source file's path in the plugin.
		foreach ( self::source_files( $prefix ) as $source ) {
			$json = $folder . md5( $source ) . '.json';
			$data = is_readable( $json ) ? json_decode( (string) file_get_contents( $json ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local translation file.
			if ( ! is_array( $data ) ) {
				continue;
			}
			if ( null === $merged ) {
				$merged = $data;
				continue;
			}
			$merged['locale_data']['messages'] = array_merge( (array) ( $data['locale_data']['messages'] ?? array() ), (array) ( $merged['locale_data']['messages'] ?? array() ) );
		}

		return null === $merged ? $translations : (string) wp_json_encode( $merged );
	}

	/**
	 * Paths (relative to the plugin) of the JavaScript sources in a folder.
	 *
	 * @param string $prefix Source folder, e.g. assets/src/editor/.
	 * @return string[]
	 */
	private static function source_files( string $prefix ): array {
		$base  = plugin_dir_path( HOSTURIA_BUILDER_FILE );
		$files = array();
		$items = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $base . $prefix, \FilesystemIterator::SKIP_DOTS ) );

		foreach ( $items as $item ) {
			if ( 'js' === $item->getExtension() ) {
				$files[] = $prefix . ltrim( str_replace( '\\', '/', substr( $item->getPathname(), strlen( $base . $prefix ) ) ), '/' );
			}
		}
		return $files;
	}

	/**
	 * Source folder of a built bundle, or '' when it is not one of ours.
	 *
	 * @param string $src Script URL.
	 */
	private static function source_prefix( string $src ): string {
		$path = (string) wp_parse_url( $src, PHP_URL_PATH );
		foreach ( self::SOURCES as $bundle => $sources ) {
			if ( str_ends_with( $path, '/hosturia-builder/' . $bundle ) ) {
				return $sources;
			}
		}
		return '';
	}
}
