<?php

namespace WPPilot;

defined( 'ABSPATH' ) || exit;

/**
 * GET /wppilot/v1/public-page?url= — one of this site's own public pages, as
 * an anonymous visitor gets it.
 *
 * WPPilot reads a page the way a visitor does: it requests the public URL. A
 * CDN or firewall in front of the site (Cloudflare, StackCDN, Sucuri, Imperva,
 * a host's own bot protection) may answer that request with a bot check, a
 * 403, a 429 or a 503 instead of the page. WPPilot never tries to solve or get
 * past such a check. It asks this plugin instead: the site requests its own
 * page and hands back the HTML.
 *
 * How the page is read — a loopback request to the site's own home URL:
 *
 *   - It is the request WordPress core already makes of itself (WP-Cron's
 *     spawn, Site Health's loopback test, the plugin and theme editor's
 *     sandbox check), so hosts and CDNs that front WordPress let it through
 *     or core itself breaks; it is made with WordPress's own User-Agent, no
 *     cookies and no credentials, so it gets exactly what an anonymous
 *     visitor gets and nothing more.
 *   - Rejected: rendering the page inside this REST request. That would run
 *     the theme with the connected administrator still set as the current
 *     user, in a REST context, after headers are sent — not a faithful public
 *     render, and able to include markup only an administrator sees.
 *   - Rejected: pinning the request to the origin's IP address. Without
 *     cURL-specific options (which WordPress.org asks plugins not to use) the
 *     TLS name would not match, and the server's own address is often an
 *     internal load balancer.
 *   If the host refuses the loopback too, that is reported as it happened
 *   (the status, and no body), never retried around.
 *
 * What it will read — only a public page of THIS site:
 *
 *   - the host (and port) of `home_url()`, under its path, over http(s);
 *   - never wp-admin, wp-login.php, the REST API, XML-RPC, cron, feeds,
 *     trackbacks, embeds, wp-content/wp-includes files or any other PHP file;
 *   - no query string beyond the permalink arguments a plain-permalink site
 *     uses (`p`, `page_id`, `paged`, `page`, `lang`), so never a preview, a
 *     search or a REST route;
 *   - when the URL resolves to a post, only a published, viewable,
 *     non-password-protected one;
 *   - redirects are followed only to URLs that pass the same checks.
 *
 * Bounded: 15 seconds, 4 MB, three redirects, and 30 reads a minute.
 *
 * Authentication is the backend callback token (Rest_Controller::
 * callback_token_permission_check), like every other backend route. No
 * capability check beyond it: what is returned is, by construction, what any
 * visitor may read.
 */
class Public_Page {

	public const MAX_BYTES     = 4194304;
	public const TIMEOUT       = 15;
	public const MAX_REDIRECTS = 3;
	public const RATE_LIMIT    = 30;
	public const RATE_WINDOW   = 60;
	public const MAX_URL       = 2048;
	private const RATE_KEY     = 'wppilot_public_page_rate';

	/** Query arguments a plain-permalink URL to a public page may carry. */
	public const ALLOWED_QUERY_ARGS = array( 'p', 'page_id', 'paged', 'page', 'lang' );

	/** Path segments that are never a public page. Compared lower-case. */
	public const DENIED_SEGMENTS = array(
		'wp-admin',
		'wp-login.php',
		'wp-json',
		'wp-content',
		'wp-includes',
		'feed',
		'trackback',
		'embed',
	);

	private Logger $logger;

	public function __construct( Logger $logger ) {
		$this->logger = $logger;
	}

	/**
	 * Register the route under wppilot/v1.
	 *
	 * @param callable $permission The backend callback-token check.
	 */
	public function register_routes( callable $permission ): void {
		register_rest_route(
			'wppilot/v1',
			'/public-page',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => $permission,
				'args'                => array(
					'url' => array(
						'required'          => true,
						'validate_callback' => static fn( $value ): bool => is_string( $value ) && '' !== trim( $value ) && strlen( $value ) <= self::MAX_URL,
					),
				),
			)
		);
	}

	/**
	 * GET /public-page — read one public page of this site through a loopback.
	 *
	 * Refusals of the URL itself are 4xx `WP_Error`s with a `wppilot_page_*`
	 * code. Anything the loopback produced — a page, a 403, no answer at all —
	 * is a 200 that says so, because none of it is a fault in this request.
	 *
	 * @param \WP_REST_Request $request Carries `url`: absolute, or a path from the site root.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle( \WP_REST_Request $request ) {
		if ( ! $this->within_rate_limit( time() ) ) {
			return new \WP_Error(
				'wppilot_page_rate_limited',
				'Too many page reads; try again in a minute.',
				array( 'status' => 429 )
			);
		}

		$target = $this->public_target( (string) $request->get_param( 'url' ) );
		if ( is_wp_error( $target ) ) {
			return $target;
		}

		$started  = microtime( true );
		$current  = $target;
		$response = null;
		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			$response = wp_remote_get(
				$current,
				array(
					'timeout'             => self::TIMEOUT,
					'redirection'         => 0,
					'limit_response_size' => self::MAX_BYTES + 1,
					'cookies'             => array(),
					'headers'             => array( 'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.1' ),
				)
			);
			if ( is_wp_error( $response ) ) {
				break;
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( ! in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ) {
				break;
			}
			$location = (string) wp_remote_retrieve_header( $response, 'location' );
			if ( '' === $location ) {
				break;
			}
			$next = $this->public_target( \WP_Http::make_absolute_url( $location, $current ) );
			if ( is_wp_error( $next ) ) {
				$this->logger->info( 'Public page read: redirect refused (' . $next->get_error_code() . ').' );
				return new \WP_Error(
					'wppilot_page_redirect_refused',
					'The page redirects somewhere this plugin does not read.',
					array( 'status' => 422 )
				);
			}
			if ( self::MAX_REDIRECTS === $hop ) {
				return new \WP_Error(
					'wppilot_page_too_many_redirects',
					'The page redirects too many times.',
					array( 'status' => 422 )
				);
			}
			$current = $next;
		}

		$elapsed = (int) round( ( microtime( true ) - $started ) * 1000 );
		if ( is_wp_error( $response ) ) {
			$this->logger->info( 'Public page read: the loopback got no response (' . $response->get_error_code() . ').' );
			return new \WP_REST_Response(
				array(
					'url'            => $target,
					'final_url'      => $current,
					'status'         => 0,
					'content_type'   => null,
					'html'           => null,
					'bytes'          => 0,
					'elapsed_ms'     => $elapsed,
					'retry_after'    => null,
					'withheld'       => null,
					'loopback_error' => $response->get_error_code(),
				),
				200
			);
		}

		$code         = (int) wp_remote_retrieve_response_code( $response );
		$body         = (string) wp_remote_retrieve_body( $response );
		$content_type = (string) wp_remote_retrieve_header( $response, 'content-type' );
		$retry_after  = (string) wp_remote_retrieve_header( $response, 'retry-after' );
		$withheld     = null;
		$html         = null;
		if ( $code >= 200 && $code < 300 ) {
			if ( strlen( $body ) > self::MAX_BYTES ) {
				$withheld = 'too_large';
			} elseif ( false === stripos( $content_type, 'html' ) ) {
				$withheld = 'not_html';
			} else {
				$html = $body;
			}
		}
		$this->logger->info( 'Public page read: the loopback answered HTTP ' . $code . ' in ' . $elapsed . ' ms.' );

		return new \WP_REST_Response(
			array(
				'url'            => $target,
				'final_url'      => $current,
				'status'         => $code,
				'content_type'   => '' === $content_type ? null : substr( $content_type, 0, 200 ),
				'html'           => $html,
				'bytes'          => strlen( $body ),
				'elapsed_ms'     => $elapsed,
				'retry_after'    => '' === $retry_after ? null : substr( $retry_after, 0, 64 ),
				'withheld'       => $withheld,
				'loopback_error' => null,
			),
			200
		);
	}

	/**
	 * The URL to request, if `$raw` names a public page of this site.
	 *
	 * @param string $raw Absolute URL, or a path from the site root.
	 * @return string|\WP_Error The normalised absolute URL, or why it is refused (status 422).
	 */
	public function public_target( string $raw ) {
		$raw = trim( $raw );
		if ( '' === $raw || strlen( $raw ) > self::MAX_URL || preg_match( '/[\x00-\x1f\\\\]/', $raw ) ) {
			return $this->refuse( 'wppilot_page_bad_url', 'Not a usable address.' );
		}
		$home = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $home ) || empty( $home['host'] ) ) {
			return $this->refuse( 'wppilot_page_bad_url', 'The site address could not be read.' );
		}
		if ( '/' === $raw[0] && ( strlen( $raw ) < 2 || '/' !== $raw[1] ) ) {
			$raw = ( $home['scheme'] ?? 'https' ) . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . (int) $home['port'] : '' ) . $raw;
		}
		$parts = wp_parse_url( $raw );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return $this->refuse( 'wppilot_page_bad_url', 'Not a usable address.' );
		}

		$scheme = strtolower( (string) $parts['scheme'] );
		if ( 'http' !== $scheme && 'https' !== $scheme ) {
			return $this->refuse( 'wppilot_page_bad_url', 'Only web pages are read.' );
		}
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return $this->refuse( 'wppilot_page_bad_url', 'Addresses with credentials are not read.' );
		}
		if ( strtolower( (string) $parts['host'] ) !== strtolower( (string) $home['host'] )
			|| ( $parts['port'] ?? null ) !== ( $home['port'] ?? null ) ) {
			return $this->refuse( 'wppilot_page_foreign_host', 'Only this site\'s own pages are read.' );
		}

		$path      = isset( $parts['path'] ) && '' !== $parts['path'] ? (string) $parts['path'] : '/';
		$home_path = '/' . ltrim( (string) ( $home['path'] ?? '/' ), '/' );
		if ( 0 !== strpos( trailingslashit( $path ), trailingslashit( $home_path ) ) ) {
			return $this->refuse( 'wppilot_page_foreign_host', 'Only this site\'s own pages are read.' );
		}
		$rest_prefix = strtolower( trim( rest_get_url_prefix(), '/' ) );
		foreach ( explode( '/', strtolower( rawurldecode( $path ) ) ) as $segment ) {
			if ( '..' === $segment
				|| in_array( $segment, self::DENIED_SEGMENTS, true )
				|| ( '' !== $rest_prefix && $segment === $rest_prefix )
				|| ( '.php' === substr( $segment, -4 ) && 'index.php' !== $segment ) ) {
				return $this->refuse( 'wppilot_page_not_public', 'That address is not a public page.' );
			}
		}

		$query = array();
		if ( isset( $parts['query'] ) && '' !== $parts['query'] ) {
			parse_str( (string) $parts['query'], $query );
			foreach ( $query as $key => $value ) {
				if ( ! in_array( (string) $key, self::ALLOWED_QUERY_ARGS, true ) || ! is_string( $value ) || strlen( $value ) > 100 ) {
					return $this->refuse( 'wppilot_page_query_refused', 'That address carries arguments this plugin does not read.' );
				}
			}
		}

		$url = $scheme . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ) . $path;
		if ( array() !== $query ) {
			$url = add_query_arg( array_map( 'rawurlencode', $query ), $url );
		}

		// Defence in depth: the loopback is anonymous, so WordPress would not
		// serve a draft, a private post or a protected body anyway. Refusing
		// here keeps the request from being made at all.
		$post_id = url_to_postid( $url );
		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( ! $post
				|| 'publish' !== get_post_status( $post )
				|| '' !== (string) $post->post_password
				|| ! is_post_type_viewable( $post->post_type ) ) {
				return $this->refuse( 'wppilot_page_not_public', 'That address is not a public page.' );
			}
		}
		return $url;
	}

	/**
	 * A refusal of the requested URL. 422, deliberately not 403: a 403 from a
	 * plugin route reads to the backend as a possibly refused connection.
	 */
	private function refuse( string $code, string $message ): \WP_Error {
		return new \WP_Error( $code, $message, array( 'status' => 422 ) );
	}

	/**
	 * At most RATE_LIMIT reads per RATE_WINDOW seconds, site-wide. The route
	 * serves only the backend, and a Briefing reads a handful of pages.
	 */
	private function within_rate_limit( int $now ): bool {
		$bucket = get_transient( self::RATE_KEY );
		if ( ! is_array( $bucket ) || ! isset( $bucket['start'], $bucket['count'] ) || $now - (int) $bucket['start'] >= self::RATE_WINDOW ) {
			$bucket = array(
				'start' => $now,
				'count' => 0,
			);
		}
		if ( (int) $bucket['count'] >= self::RATE_LIMIT ) {
			return false;
		}
		$bucket['count'] = (int) $bucket['count'] + 1;
		set_transient( self::RATE_KEY, $bucket, max( 1, self::RATE_WINDOW - ( $now - (int) $bucket['start'] ) ) );
		return true;
	}
}
