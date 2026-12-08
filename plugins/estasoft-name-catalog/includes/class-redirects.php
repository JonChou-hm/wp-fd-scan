<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A small 301-redirect map for pages this plugin retires: a merged
 * category, or a name that was pointed elsewhere before being trashed.
 * Without this, a visitor (or a search engine that already indexed the
 * page) hits a 404 with no way back, and any ranking the old page had
 * is simply lost.
 *
 * Stored as one option - a plain array of path => target URL - since a
 * site retires at most a handful of pages at a time; nowhere near
 * enough entries to need a database table. Paths are kept relative
 * (never including the domain), so the map survives moving the site
 * between http/https or staging/production.
 */
class WPNED_Redirects {

	private static $instance = null;

	const OPTION   = 'wpned_redirects';
	const MAX_ROWS = 1000;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'template_redirect', array( $this, 'maybe_redirect' ) );
	}

	/**
	 * @param string $url An absolute or relative URL.
	 * @return string The path only: no scheme, host, query string or fragment, always with a leading slash.
	 */
	public static function normalize_path( $url ) {
		$url  = trim( (string) $url );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( '' === $path ) {
			return '';
		}
		return '/' . ltrim( $path, '/' );
	}

	/**
	 * Records a redirect from $old_url to $target_url.
	 *
	 * If $target_url is itself the OLD side of an existing redirect, the
	 * new entry points straight at that redirect's final destination
	 * instead - so a visitor is never bounced through two redirects, and
	 * a chain can't quietly form as things are retired one after another.
	 *
	 * @param string $old_url
	 * @param string $target_url
	 * @return bool True if a redirect was stored.
	 */
	public static function add_redirect( $old_url, $target_url ) {
		$old_path = self::normalize_path( $old_url );
		if ( '' === $old_path || '' === trim( (string) $target_url ) ) {
			return false;
		}

		$target_url = esc_url_raw( trim( $target_url ) );
		if ( '' === $target_url || ! preg_match( '#^https?://#i', $target_url ) ) {
			return false;
		}

		// Never point a page at itself.
		if ( self::normalize_path( $target_url ) === $old_path ) {
			return false;
		}

		$rows = self::all();

		// Chain-collapse: if the target is itself a redirect's old path, use ITS target instead.
		$target_path = self::normalize_path( $target_url );
		if ( isset( $rows[ $target_path ] ) ) {
			$target_url = $rows[ $target_path ];
		}

		$rows[ $old_path ] = $target_url;

		// Anything that now redirects to $old_path would otherwise form a chain the moment this
		// entry is added; repoint those straight at the new target instead.
		foreach ( $rows as $path => $dest ) {
			if ( self::normalize_path( $dest ) === $old_path ) {
				$rows[ $path ] = $target_url;
			}
		}

		if ( count( $rows ) > self::MAX_ROWS ) {
			// Oldest entries first (insertion order), so the map self-trims rather than growing forever.
			$rows = array_slice( $rows, -self::MAX_ROWS, null, true );
		}

		return (bool) update_option( self::OPTION, $rows, false );
	}

	public static function remove_redirect( $old_url ) {
		$path = self::normalize_path( $old_url );
		$rows = self::all();
		if ( '' === $path || ! isset( $rows[ $path ] ) ) {
			return false;
		}
		unset( $rows[ $path ] );
		return (bool) update_option( self::OPTION, $rows, false );
	}

	/**
	 * @return array<string,string> path => target URL.
	 */
	public static function all() {
		$rows = get_option( self::OPTION, array() );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * @param string $path
	 * @return string '' if there is no redirect for this path.
	 */
	public static function get_target( $path ) {
		$rows = self::all();
		$path = self::normalize_path( $path );
		return isset( $rows[ $path ] ) ? $rows[ $path ] : '';
	}

	public function maybe_redirect() {
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		$target = self::get_target( isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );
		if ( '' === $target ) {
			return;
		}

		wp_safe_redirect( $target, 301 );
		exit;
	}
}
