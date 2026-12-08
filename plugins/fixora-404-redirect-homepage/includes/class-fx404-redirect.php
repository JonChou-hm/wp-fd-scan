<?php
/**
 * Front-end 404 redirect handler.
 *
 * @package Fixora404RedirectHomepage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles 404 redirects when the feature is enabled.
 */
class FX404_Redirect {

	/**
	 * Singleton instance.
	 *
	 * @var FX404_Redirect|null
	 */
	private static $instance = null;

	/**
	 * File extensions that should remain plain 404 responses.
	 *
	 * @var string[]
	 */
	private static $static_extensions = array(
		'png',
		'jpg',
		'jpeg',
		'gif',
		'webp',
		'avif',
		'svg',
		'ico',
		'css',
		'js',
		'map',
		'woff',
		'woff2',
		'ttf',
		'eot',
		'pdf',
		'zip',
		'xml',
		'txt',
	);

	/**
	 * Get singleton instance.
	 *
	 * @return FX404_Redirect
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'template_redirect', array( $this, 'maybe_redirect_404' ), 1 );
	}

	/**
	 * Whether redirect-on-404 is enabled.
	 *
	 * @return bool
	 */
	public function is_enabled() {
		$mode = get_option( 'fx404_redirect_mode', fx404_default_redirect_mode() );
		return 'on' === $mode;
	}

	/**
	 * Resolved redirect destination URL.
	 *
	 * @return string
	 */
	public function get_destination_url() {
		$destination = get_option( 'fx404_redirect_destination', 'home' );
		if ( 'page' === $destination ) {
			$page_id = absint( get_option( 'fx404_redirect_page_id', 0 ) );
			if ( $page_id > 0 ) {
				$permalink = get_permalink( $page_id );
				if ( is_string( $permalink ) && '' !== $permalink ) {
					return $permalink;
				}
			}
		}
		return home_url( '/' );
	}

	/**
	 * HTTP status code for redirects (301 or 302).
	 *
	 * @return int
	 */
	public function get_redirect_status() {
		$type = get_option( 'fx404_redirect_type', '302' );
		if ( '301' === $type ) {
			return 301;
		}
		return 302;
	}

	/**
	 * Redirect missing front-end URLs when allowed.
	 */
	public function maybe_redirect_404() {
		if ( ! is_404() ) {
			return;
		}

		if ( ! $this->is_enabled() ) {
			return;
		}

		if ( $this->should_skip_redirect() ) {
			return;
		}

		$destination = $this->get_destination_url();

		if ( $this->is_current_request_destination( $destination ) ) {
			return;
		}

		$this->maybe_log_redirect();

		wp_safe_redirect( $destination, $this->get_redirect_status() );
		exit;
	}

	/**
	 * Contexts where we must not redirect.
	 *
	 * @return bool
	 */
	private function should_skip_redirect() {
		if ( is_admin() ) {
			return true;
		}

		if ( wp_doing_ajax() ) {
			return true;
		}

		if ( wp_doing_cron() ) {
			return true;
		}

		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}

		if ( is_preview() ) {
			return true;
		}

		if ( is_feed() ) {
			return true;
		}

		if ( $this->is_login_request() ) {
			return true;
		}

		if ( $this->is_static_asset_request() ) {
			return true;
		}

		return false;
	}

	/**
	 * Whether the request targets a static file by extension.
	 *
	 * @return bool
	 */
	private function is_static_asset_request() {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( ! is_string( $request_uri ) || '' === $request_uri ) {
			return false;
		}

		$path = wp_parse_url( $request_uri, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path ) {
			return false;
		}

		$extension = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( '' === $extension ) {
			return false;
		}

		return in_array( $extension, self::$static_extensions, true );
	}

	/**
	 * Detect wp-login.php and related auth endpoints.
	 *
	 * @return bool
	 */
	private function is_login_request() {
		if ( isset( $GLOBALS['pagenow'] ) && 'wp-login.php' === $GLOBALS['pagenow'] ) {
			return true;
		}

		$script = isset( $_SERVER['PHP_SELF'] ) ? sanitize_text_field( wp_unslash( $_SERVER['PHP_SELF'] ) ) : '';
		if ( is_string( $script ) && false !== strpos( $script, 'wp-login.php' ) ) {
			return true;
		}

		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( is_string( $uri ) && false !== strpos( $uri, 'wp-login.php' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Avoid redirect loops when the request already matches the destination URL.
	 *
	 * Compares path and query string; a 404 with any query that does not match
	 * the destination is still redirected.
	 *
	 * @param string $destination_url Destination URL.
	 * @return bool
	 */
	private function is_current_request_destination( $destination_url ) {
		$request_key = $this->normalize_url_for_compare( $this->get_current_request_url() );
		$dest_key    = $this->normalize_url_for_compare( $destination_url );

		return $request_key === $dest_key;
	}

	/**
	 * Full current request URL (scheme + host + path + query).
	 *
	 * @return string
	 */
	private function get_current_request_url() {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( ! is_string( $request_uri ) ) {
			$request_uri = '';
		}

		$scheme = is_ssl() ? 'https' : 'http';
		$host   = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';

		if ( '' === $host ) {
			return home_url( $request_uri );
		}

		return $scheme . '://' . $host . $request_uri;
	}

	/**
	 * Normalize a URL to path + sorted query for comparison.
	 *
	 * @param string $url URL to normalize.
	 * @return string
	 */
	private function normalize_url_for_compare( $url ) {
		if ( ! is_string( $url ) || '' === $url ) {
			return '';
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) ) {
			return '';
		}

		$path = isset( $parts['path'] ) ? $parts['path'] : '';
		$path = $this->normalize_path_for_compare( $path );

		$query = '';
		if ( ! empty( $parts['query'] ) && is_string( $parts['query'] ) ) {
			parse_str( $parts['query'], $query_args );
			if ( is_array( $query_args ) && ! empty( $query_args ) ) {
				ksort( $query_args );
				$query = http_build_query( $query_args, '', '&', PHP_QUERY_RFC3986 );
			}
		}

		if ( '' === $query ) {
			return $path;
		}

		return $path . '?' . $query;
	}

	/**
	 * Normalize URL paths for comparison.
	 *
	 * @param string|null $path Path segment.
	 * @return string
	 */
	private function normalize_path_for_compare( $path ) {
		if ( ! is_string( $path ) || '' === $path ) {
			return '';
		}
		$path = untrailingslashit( $path );
		return ( '' === $path || '/' === $path ) ? '' : $path;
	}

	/**
	 * Append this 404 to the redirect log when logging is enabled.
	 */
	private function maybe_log_redirect() {
		$logging = get_option( 'fx404_log_enabled', 'on' );
		if ( 'off' === $logging ) {
			return;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( ! is_string( $request_uri ) ) {
			$request_uri = '';
		}

		$requested = $this->truncate_log_string( $request_uri, 500 );

		$referer = '';
		if ( isset( $_SERVER['HTTP_REFERER'] ) ) {
			$referer = esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
			if ( ! is_string( $referer ) ) {
				$referer = '';
			}
		}
		$referer = $this->truncate_log_string( $referer, 500 );

		$entry = array(
			'date'      => current_time( 'mysql' ),
			'requested' => $requested,
			'referer'   => $referer,
		);

		$log = get_option( 'fx404_404_log', array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}

		array_unshift( $log, $entry );
		$log = array_slice( $log, 0, 50 );

		update_option( 'fx404_404_log', $log, false );
	}

	/**
	 * Truncate a log field safely.
	 *
	 * @param string $value   Raw value.
	 * @param int    $max_len Max length.
	 * @return string
	 */
	private function truncate_log_string( $value, $max_len ) {
		$value = is_string( $value ) ? $value : '';
		if ( strlen( $value ) > $max_len ) {
			return substr( $value, 0, $max_len );
		}
		return $value;
	}
}
