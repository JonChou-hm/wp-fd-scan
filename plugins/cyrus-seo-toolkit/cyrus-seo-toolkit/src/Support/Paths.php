<?php
/**
 * Maps addresses of this site's files to folders on disk.
 *
 * @package Seooptimierung\Toolkit
 */

declare(strict_types=1);

namespace Seooptimierung\Toolkit\Support;

use Seooptimierung\Toolkit\Performance\AssetTools;

/**
 * Where the files behind this site's addresses live, worked out from the
 * locations WordPress itself reports (uploads, content, plugins, themes,
 * the WordPress folder and the folder of the home address) instead of
 * assuming that every address maps onto ABSPATH.
 */
final class Paths {

	/**
	 * Address prefix => folder pairs, per request.
	 *
	 * @var array<string,string>|null
	 */
	private static ?array $bases = null;

	/**
	 * Allowed folders (resolved), per request.
	 *
	 * @var string[]|null
	 */
	private static ?array $roots = null;

	/**
	 * The folder of the site's home address (where its .htaccess lives):
	 * the WordPress folder, or its parent when WordPress is installed in
	 * a subdirectory. Ends with a slash.
	 */
	public static function home_path(): string {
		if ( ! function_exists( 'get_home_path' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		return trailingslashit( get_home_path() );
	}

	/**
	 * Address prefix => folder (without trailing slash), longest prefix
	 * wins when an address is mapped.
	 *
	 * @return array<string,string>
	 */
	public static function bases(): array {
		if ( null !== self::$bases ) {
			return self::$bases;
		}

		$bases = array(
			content_url()        => untrailingslashit( WP_CONTENT_DIR ),
			includes_url()       => untrailingslashit( ABSPATH . WPINC ),
			plugins_url()        => untrailingslashit( WP_PLUGIN_DIR ),
			get_theme_root_uri() => untrailingslashit( get_theme_root() ),
			site_url( '/' )      => untrailingslashit( ABSPATH ),
			home_url( '/' )      => untrailingslashit( self::home_path() ),
		);

		$uploads = wp_upload_dir( null, false );
		if ( empty( $uploads['error'] ) ) {
			$bases[ $uploads['baseurl'] ] = untrailingslashit( $uploads['basedir'] );
		}

		self::$bases = $bases;

		return $bases;
	}

	/**
	 * The folders a file of this site may be read from.
	 *
	 * @return string[]
	 */
	public static function roots(): array {
		if ( null !== self::$roots ) {
			return self::$roots;
		}

		$roots = array();
		foreach ( self::bases() as $folder ) {
			$real = realpath( $folder );
			if ( false !== $real ) {
				$roots[] = $real;
			}
		}

		self::$roots = array_values( array_unique( $roots ) );

		return self::$roots;
	}

	/**
	 * The file on disk behind an address of this site, when it is an
	 * existing file inside one of the allowed folders; otherwise ''.
	 *
	 * @param string $url Address, with or without query string.
	 */
	public static function file_for_url( string $url ): string {
		$path = AssetTools::url_to_path( $url, self::bases() );
		if ( '' === $path ) {
			return '';
		}

		$real = realpath( $path );
		if ( false === $real || ! is_file( $real ) ) {
			return '';
		}

		foreach ( self::roots() as $root ) {
			if ( 0 === strpos( $real, $root . DIRECTORY_SEPARATOR ) ) {
				return $real;
			}
		}

		return '';
	}
}
