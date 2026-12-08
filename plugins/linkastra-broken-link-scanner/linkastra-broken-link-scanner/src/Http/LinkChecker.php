<?php
/**
 * Checks one URL safely with the WordPress HTTP API.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Http;

use Linkastra\BrokenLinkScanner\Settings;
use Linkastra\BrokenLinkScanner\Url\HrefResolver;
use Linkastra\BrokenLinkScanner\Url\UrlNormalizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Secure link checker (ADR-007, ADR-008).
 *
 * - Every hop passes UrlSafetyGuard first (scheme, credentials, port,
 *   numeric-host tricks, public IPs only) and is then requested with
 *   wp_safe_remote_*() — two independent SSRF layers.
 * - The connection is pinned to the IP the guard approved (cURL
 *   CURLOPT_RESOLVE), so DNS cannot be changed between check and connect.
 * - Redirects are followed manually (redirection => 0), each hop re-checked,
 *   loops detected, at most N hops.
 * - HEAD first; GET (body capped at 32 KB) to confirm anything that looks bad.
 * - Never stores bodies or raw remote error text.
 */
final class LinkChecker {

	/** Response body limit for GET requests (bytes). */
	const MAX_BODY_BYTES = 32768;

	/**
	 * Internal outcome: the request could not be pinned to the approved IP (no cURL, or another
	 * transport handled it). The answer is discarded.
	 */
	const UNPINNED = 'linkastra_bls_unpinned';

	/**
	 * Internal outcome: cURL connected to an address other than the approved one. Discarded.
	 */
	const PIN_MISMATCH = 'linkastra_bls_pin_mismatch';

	/**
	 * SSRF guard.
	 *
	 * @var UrlSafetyGuard
	 */
	private $guard;

	/**
	 * Request timeout in seconds.
	 *
	 * @var int
	 */
	private $timeout;

	/**
	 * Maximum redirects followed.
	 *
	 * @var int
	 */
	private $max_redirects;

	/**
	 * Allowed ports (also passed to WordPress' own safe-port check).
	 *
	 * @var int[]
	 */
	private $ports;

	/**
	 * Constructor.
	 *
	 * @param UrlSafetyGuard|null $guard         Guard (tests inject a resolver through it).
	 * @param int|null            $timeout       Seconds; null = setting.
	 * @param int|null            $max_redirects Hops; null = setting.
	 * @param int[]|null          $ports         Allowed ports; null = setting.
	 */
	public function __construct( $guard = null, $timeout = null, $max_redirects = null, $ports = null ) {
		$this->ports         = null === $ports ? array_map( 'intval', (array) Settings::get( 'allowed_ports' ) ) : array_map( 'intval', $ports );
		$this->guard         = $guard ? $guard : new UrlSafetyGuard( new Resolver(), $this->ports );
		$this->timeout       = null === $timeout ? (int) Settings::get( 'request_timeout' ) : (int) $timeout;
		$this->max_redirects = null === $max_redirects ? (int) Settings::get( 'max_redirects' ) : (int) $max_redirects;
	}

	/**
	 * Check a URL.
	 *
	 * @param string $url Normalised absolute URL.
	 * @return CheckResult
	 */
	public function check( $url ) {
		$current   = (string) $url;
		$visited   = array();
		$redirects = array();
		$resolver  = new HrefResolver();
		$normal    = new UrlNormalizer();

		for ( $hop = 0; $hop <= $this->max_redirects; $hop++ ) {
			if ( isset( $visited[ $current ] ) ) {
				return $this->finish( new CheckResult( CheckResult::LIKELY_BROKEN, 0, 'redirect_loop' ), $current, $redirects, '' );
			}

			$visited[ $current ] = true;

			$safety = $this->guard->inspect( $current );

			if ( ! $safety['ok'] ) {
				return $this->finish( $this->unsafe_result( $safety['reason'], $hop ), $current, $redirects, '' );
			}

			list( $code, $headers, $error, $method ) = $this->request_with_fallback( $current, $safety );

			// Only answers from a connection pinned to the approved IP count (DNS-rebinding defence).
			if ( self::UNPINNED === $error ) {
				return $this->finish( new CheckResult( CheckResult::SKIPPED, 0, 'curl_required' ), $current, $redirects, '' );
			}

			if ( self::PIN_MISMATCH === $error ) {
				return $this->finish( new CheckResult( CheckResult::SKIPPED, 0, 0 === $hop ? 'pin_mismatch' : 'redirect_pin_mismatch' ), $current, $redirects, '' );
			}

			if ( null !== $error ) {
				// The site could not reach itself (loopback blocked, local-only address): say so,
				// never let it turn into "broken" through repeated temporary failures.
				if ( ! empty( $safety['own'] ) ) {
					return $this->finish( new CheckResult( CheckResult::SKIPPED, 0, UrlSafetyGuard::OWN_SITE_UNREACHABLE ), $current, $redirects, $method );
				}

				list( $category, $reason ) = StatusClassifier::for_error( $error );
				return $this->finish( new CheckResult( $category, 0, $reason ), $current, $redirects, $method );
			}

			if ( $code >= 300 && $code < 400 && 304 !== $code && isset( $headers['location'] ) && '' !== (string) $headers['location'] ) {
				$location = is_array( $headers['location'] ) ? (string) reset( $headers['location'] ) : (string) $headers['location'];
				$next     = $resolver->resolve( $location, $current );
				$next     = null === $next ? null : $normal->normalize( $next );

				$redirects[] = array(
					'url'  => $current,
					'code' => $code,
				);

				if ( null === $next ) {
					// A redirect to a URL with credentials is unsafe, not merely invalid.
					if ( UrlNormalizer::SKIP_CREDENTIALS === $normal->last_skip_reason() ) {
						return $this->finish( new CheckResult( CheckResult::SKIPPED, $code, 'redirect_' . UrlSafetyGuard::CREDENTIALS ), $current, $redirects, $method );
					}

					return $this->finish( new CheckResult( CheckResult::LIKELY_BROKEN, $code, 'invalid_redirect' ), $current, $redirects, $method );
				}

				$current = $next;
				continue;
			}//end if

			list( $category, $reason ) = StatusClassifier::for_status( $code, $headers );

			if ( CheckResult::OK === $category && array() !== $redirects ) {
				$category = CheckResult::REDIRECT_OK;
			}

			return $this->finish( new CheckResult( $category, $code, $reason ), $current, $redirects, $method );
		}//end for

		return $this->finish( new CheckResult( CheckResult::TEMPORARY, 0, 'too_many_redirects' ), $current, $redirects, '' );
	}

	/**
	 * HEAD, then GET when HEAD failed or looked bad.
	 *
	 * @param string $url    URL.
	 * @param array  $safety Guard result (host, port, ip).
	 * @return array{0:int, 1:array, 2:string|null, 3:string} [ code, headers, error message or null, method ].
	 */
	private function request_with_fallback( $url, array $safety ) {
		list( $code, $headers, $error ) = $this->request( 'HEAD', $url, $safety );

		if ( self::UNPINNED === $error || self::PIN_MISMATCH === $error ) {
			return array( 0, array(), $error, 'HEAD' );
		}

		if ( StatusClassifier::needs_get_confirmation( null === $error ? $code : 0 ) ) {
			// A DNS failure from the transport will not change with GET.
			if ( null !== $error && 'dns_error' === StatusClassifier::for_error( $error )[1] ) {
				return array( 0, array(), $error, 'HEAD' );
			}

			list( $code, $headers, $error ) = $this->request( 'GET', $url, $safety );

			return array( $code, $headers, $error, 'GET' );
		}

		return array( $code, $headers, $error, 'HEAD' );
	}

	/**
	 * Whether cURL can pin requests (the only transport that can).
	 *
	 * @return bool
	 */
	public static function curl_ready() {
		return function_exists( 'curl_init' ) && function_exists( 'curl_setopt' ) && defined( 'CURLOPT_RESOLVE' );
	}

	/**
	 * Whether cURL's connected address is one the guard approved.
	 *
	 * @param string $ip     Connected IP (curl_getinfo primary_ip).
	 * @param array  $safety Guard result.
	 * @return bool
	 */
	private static function is_approved_ip( $ip, array $safety ) {
		$got = @inet_pton( trim( $ip, '[]' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- False on non-IP input.

		if ( false === $got ) {
			return false;
		}

		$approved = array_merge( array( (string) $safety['ip'] ), isset( $safety['ips'] ) ? (array) $safety['ips'] : array() );

		foreach ( $approved as $candidate ) {
			if ( '' !== $candidate && @inet_pton( trim( $candidate, '[]' ) ) === $got ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- False on non-IP input.
				return true;
			}
		}

		return false;
	}

	/**
	 * One request through the WordPress HTTP API, pinned to the approved IP.
	 *
	 * @param string $method HEAD|GET.
	 * @param string $url    URL.
	 * @param array  $safety Guard result.
	 * @return array{0:int, 1:array, 2:string|null} [ code, lowercase headers, error message or null ].
	 */
	private function request( $method, $url, array $safety ) {
		$args = array(
			'timeout'             => max( 1, $this->timeout ),
			'redirection'         => 0,
			'reject_unsafe_urls'  => true,
			'sslverify'           => true,
			'limit_response_size' => self::MAX_BODY_BYTES,
			'user-agent'          => self::user_agent(),
			'headers'             => array(
				'Accept'          => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
				'Accept-Language' => 'en;q=0.8,*;q=0.5',
			),
		);

		$host    = trim( $safety['host'], '[]' );
		$literal = false !== @inet_pton( $host ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- False on non-IP input. IP-literal hosts involve no DNS, so no pinning is needed.

		// DNS-rebinding defence: the connection must go to the IP the guard approved. Pinning works
		// only with cURL (CURLOPT_RESOLVE), so without cURL nothing is requested at all.
		if ( ! $literal && ! self::curl_ready() ) {
			return array( 0, array(), self::UNPINNED );
		}

		$pinned    = false;
		$connected = '';

		$pin = function ( $handle, $r, $request_url ) use ( $url, $safety, $host, $literal, &$pinned ) {
			if ( $request_url !== $url || $literal || '' === $safety['ip'] ) {
				return;
			}
			$ip = false !== strpos( $safety['ip'], ':' ) ? '[' . $safety['ip'] . ']' : $safety['ip'];
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- Pins the WP HTTP API's own cURL handle to the vetted IP (DNS-rebinding defence).
			$pinned = curl_setopt( $handle, CURLOPT_RESOLVE, array( $host . ':' . $safety['port'] . ':' . $ip ) );
		};

		// cURL reports the address it actually connected to; it must be one the guard approved.
		$after = function ( $headers, $info = array() ) use ( &$connected ) {
			if ( is_array( $info ) && isset( $info['primary_ip'] ) ) {
				$connected = (string) $info['primary_ip'];
			}
		};

		$own   = ! empty( $safety['own'] );
		$ports = function ( $allowed ) use ( $own, $safety ) {
			return array_values( array_unique( array_merge( (array) $allowed, $this->ports, $own ? array( (int) $safety['port'] ) : array() ) ) );
		};

		// Core's reject_unsafe_urls refuses private addresses except for the home URL's host.
		// The guard approved this exact own origin (e.g. a WordPress Address host that differs
		// from the Site Address); allow only that host, only for this request.
		$external = function ( $is_external, $host ) use ( $safety ) {
			return \Linkastra\BrokenLinkScanner\Support\Ascii::lower( (string) $host ) === $safety['host'] ? true : $is_external;
		};

		add_action( 'http_api_curl', $pin, 10, 3 );
		add_action( 'requests-curl.after_request', $after, 10, 2 );
		add_filter( 'http_allowed_safe_ports', $ports );
		if ( $own ) {
			add_filter( 'http_request_host_is_external', $external, 10, 2 );
		}

		$response = 'GET' === $method ? wp_safe_remote_get( $url, $args ) : wp_safe_remote_head( $url, $args );

		remove_action( 'http_api_curl', $pin, 10 );
		remove_action( 'requests-curl.after_request', $after, 10 );
		remove_filter( 'http_allowed_safe_ports', $ports );
		remove_filter( 'http_request_host_is_external', $external, 10 );

		if ( ! $literal ) {
			// Another transport handled the request (the pin never applied): discard the answer.
			if ( ! $pinned ) {
				return array( 0, array(), self::UNPINNED );
			}

			if ( '' !== $connected && ! self::is_approved_ip( $connected, $safety ) ) {
				return array( 0, array(), self::PIN_MISMATCH );
			}
		}

		if ( is_wp_error( $response ) ) {
			return array( 0, array(), $response->get_error_message() );
		}

		// The HTTP API returns a CaseInsensitiveDictionary object; casting it to an
		// array would expose its internals, not the headers. Read its entries.
		$raw = wp_remote_retrieve_headers( $response );

		if ( is_object( $raw ) && method_exists( $raw, 'getAll' ) ) {
			$raw = $raw->getAll();
		}

		$headers = array();
		foreach ( is_array( $raw ) ? $raw : array() as $name => $value ) {
			$headers[ \Linkastra\BrokenLinkScanner\Support\Ascii::lower( (string) $name ) ] = $value;
		}

		return array( (int) wp_remote_retrieve_response_code( $response ), $headers, null );
	}

	/**
	 * Result for a URL the guard refused.
	 *
	 * @param string $reason Guard reason.
	 * @param int    $hop    Hop number (0 = the link itself).
	 * @return CheckResult
	 */
	private function unsafe_result( $reason, $hop ) {
		if ( UrlSafetyGuard::DNS_NOT_FOUND === $reason ) {
			return new CheckResult( CheckResult::LIKELY_BROKEN, 0, 'dns_not_found' );
		}

		if ( UrlSafetyGuard::DNS_UNAVAILABLE === $reason ) {
			return new CheckResult( CheckResult::NOT_CHECKED, 0, 'dns_unavailable' );
		}

		if ( UrlSafetyGuard::OWN_SITE_UNREACHABLE === $reason ) {
			return new CheckResult( CheckResult::SKIPPED, 0, UrlSafetyGuard::OWN_SITE_UNREACHABLE );
		}

		return new CheckResult( CheckResult::SKIPPED, 0, ( $hop > 0 ? 'redirect_' : '' ) . $reason );
	}

	/**
	 * Attach final URL, redirect chain and method.
	 *
	 * @param CheckResult $result    Result.
	 * @param string      $last_url  Last URL reached.
	 * @param array       $redirects Chain.
	 * @param string      $method    Method.
	 * @return CheckResult
	 */
	private function finish( CheckResult $result, $last_url, array $redirects, $method ) {
		$result->final_url = array() === $redirects ? '' : (string) $last_url;
		$result->redirects = $redirects;
		$result->method    = (string) $method;

		return $result;
	}

	/**
	 * Honest User-Agent identifying the plugin and site.
	 *
	 * @return string
	 */
	public static function user_agent() {
		$version = defined( 'LINKASTRA_BLS_VERSION' ) ? LINKASTRA_BLS_VERSION : 'dev';

		/**
		 * Filters the User-Agent used for link checks.
		 *
		 * @param string $user_agent User-Agent header.
		 */
		return (string) apply_filters( 'linkastra_bls_user_agent', 'Mozilla/5.0 (compatible; LinkastraLinkChecker/' . $version . '; +' . home_url( '/' ) . ')' );
	}
}
