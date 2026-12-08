<?php
/**
 * robots.txt source for the status panel.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the site's robots.txt without making any network request: the physical file if there is one,
 * otherwise the text WordPress would generate, including what plugins add through the `robots_txt` filter.
 * A robots.txt produced by a CDN or the web server itself cannot be seen from here.
 */
final class Robots_Reader {

	/**
	 * Current robots.txt.
	 *
	 * @return array { source: 'file'|'virtual', blog_public: bool, text: string }
	 */
	public static function read() {
		$public = (bool) get_option( 'blog_public' );
		$file   = ABSPATH . 'robots.txt';

		if ( is_readable( $file ) && is_file( $file ) ) {
			// A local file in the WordPress root, read-only; WP_Filesystem is for writing and remote access.
			$text = file_get_contents( $file, false, null, 0, Robots_Parser::MAX_BYTES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false !== $text ) {
				return array(
					'source'      => 'file',
					'blog_public' => $public,
					'text'        => $text,
				);
			}
		}

		// Same default text as WordPress core's do_robots().
		$output = "User-agent: *\n";
		if ( $public ) {
			$path    = (string) wp_parse_url( site_url(), PHP_URL_PATH );
			$output .= 'Disallow: ' . $path . "/wp-admin/\n";
			$output .= 'Allow: ' . $path . "/wp-admin/admin-ajax.php\n";
		} else {
			$output .= "Disallow: /\n";
		}

		/** This filter is documented in wp-includes/functions.php */
		$output = apply_filters( 'robots_txt', $output, $public ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

		return array(
			'source'      => 'virtual',
			'blog_public' => $public,
			'text'        => is_string( $output ) ? $output : '',
		);
	}
}
