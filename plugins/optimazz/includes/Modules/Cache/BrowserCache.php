<?php
/**
 * Browser cache headers — adds Expires / Cache-Control rules to the root
 * .htaccess so repeat visits load static assets from the browser cache.
 *
 * Honored by Apache and LiteSpeed/OpenLiteSpeed (.htaccess). Ignored by Nginx,
 * where the equivalent must be configured in the server block.
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Cache;

defined( 'ABSPATH' ) || exit;

class BrowserCache {

	const MARKER = 'Optimazz Browser Cache';

	/**
	 * Write or remove the browser-cache rules in the root .htaccess.
	 *
	 * @param bool $enabled Whether browser caching is on.
	 * @return bool True on success.
	 */
	public static function apply( $enabled ) {
		if ( $enabled && ! \Optimazz\Core\Settings::server_features_allowed() ) {
			$enabled = false; // One .htaccess serves the whole network — never written from a subsite.
		}
		$htaccess = ABSPATH . '.htaccess';

		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}

		if ( $enabled ) {
			if ( file_exists( $htaccess ) ) {
				if ( ! is_writable( $htaccess ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
					return false;
				}
			} elseif ( ! is_writable( ABSPATH ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				return false;
			}
			return insert_with_markers( $htaccess, self::MARKER, self::rules() );
		}

		// Disabled — strip our block (markers and all) if present.
		$fs = self::filesystem();
		if ( $fs && $fs->exists( $htaccess ) && $fs->is_writable( $htaccess ) ) {
			$ht = $fs->get_contents( $htaccess );
			if ( false !== $ht && false !== strpos( $ht, '# BEGIN ' . self::MARKER ) ) {
				$ht = preg_replace( '/\R?# BEGIN ' . preg_quote( self::MARKER, '/' ) . '.*?# END ' . preg_quote( self::MARKER, '/' ) . '\R?/s', '', $ht );
				return $fs->put_contents( $htaccess, $ht );
			}
		}
		return true;
	}

	/**
	 * Initialize and return the WP_Filesystem instance (direct method).
	 *
	 * @return \WP_Filesystem_Base|null
	 */
	private static function filesystem() {
		global $wp_filesystem;
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! $wp_filesystem ) {
			WP_Filesystem();
		}
		return $wp_filesystem instanceof \WP_Filesystem_Base ? $wp_filesystem : null;
	}

	/**
	 * The .htaccess rule lines.
	 *
	 * @return string[]
	 */
	private static function rules() {
		return array(
			'<IfModule mod_expires.c>',
			'ExpiresActive On',
			'ExpiresByType text/css "access plus 1 month"',
			'ExpiresByType application/javascript "access plus 1 month"',
			'ExpiresByType text/javascript "access plus 1 month"',
			'ExpiresByType image/jpeg "access plus 1 year"',
			'ExpiresByType image/png "access plus 1 year"',
			'ExpiresByType image/gif "access plus 1 year"',
			'ExpiresByType image/webp "access plus 1 year"',
			'ExpiresByType image/avif "access plus 1 year"',
			'ExpiresByType image/svg+xml "access plus 1 year"',
			'ExpiresByType image/x-icon "access plus 1 year"',
			'ExpiresByType font/woff "access plus 1 year"',
			'ExpiresByType font/woff2 "access plus 1 year"',
			'ExpiresByType application/font-woff "access plus 1 year"',
			'ExpiresByType application/vnd.ms-fontobject "access plus 1 year"',
			'ExpiresByType font/ttf "access plus 1 year"',
			'ExpiresByType font/otf "access plus 1 year"',
			'ExpiresByType video/mp4 "access plus 1 year"',
			'ExpiresByType text/html "access plus 0 seconds"',
			'</IfModule>',
			'<IfModule mod_headers.c>',
			'<FilesMatch "\.(css|js|jpe?g|png|gif|webp|avif|svg|ico|woff2?|ttf|otf|eot|mp4)$">',
			'Header set Cache-Control "public, max-age=31536000"',
			'</FilesMatch>',
			'</IfModule>',
		);
	}
}
