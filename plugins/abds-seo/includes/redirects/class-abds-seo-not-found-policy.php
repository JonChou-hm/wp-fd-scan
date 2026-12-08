<?php
/**
 * Which missing addresses the 404 log records. Pure PHP, unit-tested.
 *
 * The log exists to show a site owner which dead addresses people ask for,
 * so it ignores requests that say nothing about the content: crawlers that
 * announce themselves, WordPress's own service addresses, and files nobody
 * would write a redirect for (images, scripts, stylesheets, fonts, media).
 * Ignoring them also keeps a site under bot traffic from filling the table
 * with noise; the row limit (ABDS_SEO_Not_Found_Log) is the second line of
 * defence for traffic that disguises itself.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides whether a 404 is worth a log row.
 */
class ABDS_SEO_Not_Found_Policy {

	/**
	 * Addresses that are WordPress's, not content.
	 */
	const SERVICE_PREFIXES = array(
		'/wp-admin',
		'/wp-json',
		'/wp-includes',
		'/wp-login.php',
		'/wp-cron.php',
		'/xmlrpc.php',
	);

	/**
	 * File extensions never logged: images, scripts, styles, fonts, media.
	 */
	const SKIPPED_EXTENSIONS = array(
		'jpg',
		'jpeg',
		'png',
		'gif',
		'webp',
		'avif',
		'svg',
		'ico',
		'bmp',
		'css',
		'js',
		'map',
		'woff',
		'woff2',
		'ttf',
		'otf',
		'eot',
		'mp4',
		'webm',
		'mp3',
		'ogg',
	);

	/**
	 * Longest path stored (the column is a unique key of this width).
	 */
	const MAX_PATH_LENGTH = 191;

	/**
	 * Whether a crawler or tool names itself in the user agent.
	 *
	 * @param string $user_agent User-Agent header.
	 * @return bool
	 */
	public static function is_declared_bot( string $user_agent ): bool {
		return (bool) preg_match(
			'/bot|crawl|spider|slurp|facebookexternalhit|embedly|preview|semrush|ahrefs|mj12|dotbot|petalbot|yandex|baidu|duckduck|ia_archiver|headlesschrome|lighthouse|monitor|pingdom|uptime/i',
			$user_agent
		);
	}

	/**
	 * Whether an address belongs in the log.
	 *
	 * @param string $path       Normalized request path (see ABDS_SEO_Redirect_Matcher::normalize_path()).
	 * @param string $user_agent User-Agent header.
	 * @return bool
	 */
	public static function should_log( string $path, string $user_agent ): bool {
		if ( '' === $path || strlen( $path ) > self::MAX_PATH_LENGTH || self::is_declared_bot( $user_agent ) ) {
			return false;
		}

		foreach ( self::SERVICE_PREFIXES as $prefix ) {
			if ( $path === $prefix || 0 === strpos( $path, $prefix . '/' ) ) {
				return false;
			}
		}

		// Feeds: /feed, /category/x/feed, /post/feed/atom ...
		if ( preg_match( '#(^|/)feed(/|$)#', $path ) ) {
			return false;
		}

		$extension = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );

		return ! in_array( $extension, self::SKIPPED_EXTENSIONS, true );
	}

	/**
	 * Which row is least worth keeping when the log is full: the one asked
	 * for least often, and among those the one not seen for longest.
	 *
	 * @param array<int,array{id:int,hits:int,last_seen:string}> $rows Log rows.
	 * @return int|null ID of the row to evict, null for an empty list.
	 */
	public static function eviction_candidate( array $rows ): ?int {
		if ( array() === $rows ) {
			return null;
		}

		usort(
			$rows,
			static function ( array $a, array $b ): int {
				return array( (int) $a['hits'], (string) $a['last_seen'] ) <=> array( (int) $b['hits'], (string) $b['last_seen'] );
			}
		);

		return (int) $rows[0]['id'];
	}
}
