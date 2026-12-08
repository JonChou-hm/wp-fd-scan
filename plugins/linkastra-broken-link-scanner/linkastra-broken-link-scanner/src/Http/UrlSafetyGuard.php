<?php
/**
 * SSRF guard: decides whether a URL may be requested, before every hop.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Defence in depth on top of wp_safe_remote_*() (ADR-007).
 *
 * Checks scheme, credentials, port, ambiguous numeric hosts, and that every
 * address the host resolves to is public. The resolved address is returned so
 * the request can be pinned to it (prevents DNS rebinding between this check
 * and the connection).
 */
final class UrlSafetyGuard {

	const INVALID_URL        = 'invalid_url';
	const UNSUPPORTED_SCHEME = 'unsupported_scheme';
	const CREDENTIALS        = 'credentials';
	const PORT_NOT_ALLOWED   = 'port_not_allowed';
	const AMBIGUOUS_IP       = 'ambiguous_ip';
	const PRIVATE_ADDRESS    = 'private_address';
	const DNS_NOT_FOUND      = 'dns_not_found';
	const DNS_UNAVAILABLE    = 'dns_unavailable';

	/**
	 * The site's own address could not be resolved from this server.
	 */
	const OWN_SITE_UNREACHABLE = 'own_site_unreachable';

	/**
	 * Resolver.
	 *
	 * @var Resolver
	 */
	private $resolver;

	/**
	 * Allowed destination ports.
	 *
	 * @var int[]
	 */
	private $ports;

	/**
	 * Own origins (host => ports); null until first needed.
	 *
	 * @var array<string, int[]>|null
	 */
	private $own;

	/**
	 * Constructor.
	 *
	 * @param Resolver|null $resolver Resolver.
	 * @param int[]         $ports    Allowed ports.
	 * @param array|null    $own_origins Own origins (host => ports); null = from home_url()/site_url().
	 */
	public function __construct( $resolver = null, array $ports = array( 80, 443, 8080 ), $own_origins = null ) {
		$this->resolver = $resolver ? $resolver : new Resolver();
		$this->ports    = array_map( 'intval', $ports );
		$this->own      = null === $own_origins ? null : (array) $own_origins;
	}

	/**
	 * The site's own origins: host => allowed ports. Built from the Site Address and
	 * WordPress Address settings (admin-controlled, never from content).
	 *
	 * @return array<string, int[]>
	 */
	public static function site_origins() {
		$origins = array();

		foreach ( array( 'home_url', 'site_url' ) as $fn ) {
			if ( ! function_exists( $fn ) ) {
				continue;
			}

			$parts = \Linkastra\BrokenLinkScanner\Support\UrlParts::parse( (string) call_user_func( $fn, '/' ) );

			if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
				continue;
			}

			$scheme = \Linkastra\BrokenLinkScanner\Support\Ascii::lower( $parts['scheme'] );
			$host   = rtrim( \Linkastra\BrokenLinkScanner\Support\Ascii::lower( $parts['host'] ), '.' );
			$port   = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );

			// The site's own port. On a standard port, also the other standard port (http <-> https
			// variants of the same address); a custom port (e.g. localhost:8080) exempts only itself,
			// so other services on the same machine stay off limits.
			$ports            = in_array( $port, array( 80, 443 ), true ) ? array( 80, 443 ) : array( $port );
			$origins[ $host ] = array_values( array_unique( array_merge( isset( $origins[ $host ] ) ? $origins[ $host ] : array(), $ports ) ) );
		}//end foreach

		return $origins;
	}

	/**
	 * Whether host:port is the site's own origin.
	 *
	 * @param string $host Lowercase host.
	 * @param int    $port Port.
	 * @return bool
	 */
	public function is_own( $host, $port ) {
		if ( null === $this->own ) {
			$this->own = self::site_origins();
		}

		$host = rtrim( (string) $host, '.' );

		return isset( $this->own[ $host ] ) && in_array( (int) $port, array_map( 'intval', $this->own[ $host ] ), true );
	}

	/**
	 * Inspect a URL.
	 *
	 * @param string $url Absolute URL.
	 * @return array{ok:bool, reason:string, host:string, port:int, ip:string, ips:string[], own:bool}
	 */
	public function inspect( $url ) {
		$result = array(
			'ok'     => false,
			'reason' => '',
			'host'   => '',
			'port'   => 0,
			'ip'     => '',
			'ips'    => array(),
			'own'    => false,
		);

		// Locale-independent URL split; see Support\UrlParts.
		$parts = \Linkastra\BrokenLinkScanner\Support\UrlParts::parse( (string) $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return self::fail( $result, self::INVALID_URL );
		}

		$scheme = \Linkastra\BrokenLinkScanner\Support\Ascii::lower( $parts['scheme'] );

		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return self::fail( $result, self::UNSUPPORTED_SCHEME );
		}

		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return self::fail( $result, self::CREDENTIALS );
		}

		$host = \Linkastra\BrokenLinkScanner\Support\Ascii::lower( $parts['host'] );
		$port = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );

		$result['host'] = $host;
		$result['port'] = $port;

		if ( ! self::is_valid_host( $host ) ) {
			return self::fail( $result, self::INVALID_URL );
		}

		// The site's own address (Site Address / WordPress Address): checked even when it resolves
		// to a private or loopback address (local development, intranets), so links to deleted
		// posts and pages are found. Only this exact origin is exempt; redirects elsewhere are
		// inspected again from scratch, and the connection is still pinned to the resolved IP.
		if ( $this->is_own( $host, $port ) ) {
			$resolved = $this->resolver->resolve_own( $host );

			if ( Resolver::OK !== $resolved['status'] ) {
				return self::fail( $result, self::OWN_SITE_UNREACHABLE );
			}

			$result['ok']  = true;
			$result['own'] = true;
			$result['ips'] = $resolved['ips'];
			$result['ip']  = self::preferred_ip( $resolved['ips'] );

			return $result;
		}

		if ( ! in_array( $port, $this->ports, true ) ) {
			return self::fail( $result, self::PORT_NOT_ALLOWED );
		}

		if ( self::is_ambiguous_numeric_host( $host ) ) {
			return self::fail( $result, self::AMBIGUOUS_IP );
		}

		// RFC 6761: "localhost" and "*.localhost" always mean loopback, whatever DNS says.
		$bare = rtrim( $host, '.' );
		if ( 'localhost' === $bare || '.localhost' === substr( $bare, -10 ) ) {
			return self::fail( $result, self::PRIVATE_ADDRESS );
		}

		$resolved = $this->resolver->resolve( $host );

		if ( Resolver::OK !== $resolved['status'] ) {
			return self::fail( $result, $this->resolver->dns_works() ? self::DNS_NOT_FOUND : self::DNS_UNAVAILABLE );
		}

		$result['ips'] = $resolved['ips'];

		// Every address must be public: a host with one private record could be
		// connected to that record by the HTTP client.
		foreach ( $resolved['ips'] as $ip ) {
			if ( ! IpRules::is_public( $ip ) ) {
				return self::fail( $result, self::PRIVATE_ADDRESS );
			}
		}

		$result['ok'] = true;
		$result['ip'] = self::preferred_ip( $resolved['ips'] );

		return $result;
	}

	/**
	 * Hosts made only of numeric/hex labels that are not a canonical dotted quad,
	 * e.g. 2130706433, 0x7f.1, 0177.0.0.1, 127.1 — HTTP clients may read these as
	 * IP addresses (often loopback), so they are never requested.
	 *
	 * @param string $host Host.
	 * @return bool
	 */
	public static function is_ambiguous_numeric_host( $host ) {
		if ( ! preg_match( '/^(0x[0-9a-f]*|\d+)(\.(0x[0-9a-f]*|\d+)){0,3}\.?$/i', $host ) ) {
			return false;
		}

		$labels = explode( '.', rtrim( $host, '.' ) );

		if ( 4 !== count( $labels ) ) {
			return true;
		}

		foreach ( $labels as $label ) {
			if ( ! preg_match( '/^(0|[1-9]\d{0,2})$/', $label ) || (int) $label > 255 ) {
				return true;
			}
		}

		return false;
		// Canonical dotted quad: checked as an IP by the resolver/IP rules.
	}

	/**
	 * Syntactically valid host: bracketed IPv6 literal, or LDH/underscore labels
	 * (punycode for international names), max 253 characters.
	 *
	 * @param string $host Lowercase host.
	 * @return bool
	 */
	public static function is_valid_host( $host ) {
		if ( '' !== $host && '[' === $host[0] ) {
			return ']' === substr( $host, -1 ) && false !== filter_var( substr( $host, 1, -1 ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 );
		}

		return strlen( $host ) <= 253 && (bool) preg_match( '/^[a-z0-9_]([a-z0-9_\-]{0,62})(\.[a-z0-9_]([a-z0-9_\-]{0,62}))*\.?$/', $host );
	}

	/**
	 * Prefer an IPv4 address (more widely reachable), else the first.
	 *
	 * @param string[] $ips Addresses.
	 * @return string
	 */
	private static function preferred_ip( array $ips ) {
		foreach ( $ips as $ip ) {
			if ( false !== filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
				return $ip;
			}
		}

		return (string) reset( $ips );
	}

	/**
	 * Mark a result as failed.
	 *
	 * @param array  $result Result.
	 * @param string $reason Reason.
	 * @return array
	 */
	private static function fail( array $result, $reason ) {
		$result['ok']     = false;
		$result['reason'] = $reason;

		return $result;
	}
}
