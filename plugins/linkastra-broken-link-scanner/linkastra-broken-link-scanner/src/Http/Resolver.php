<?php
/**
 * DNS resolution with a "does DNS work at all?" canary.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves hostnames to IP addresses.
 *
 * PHP cannot reliably tell "this domain does not exist" (NXDOMAIN) from
 * "the DNS server failed". To avoid reporting good links as broken while
 * the site's own DNS is down, a failed lookup is only treated as "domain not
 * found" when well-known canary domains still resolve (dns_works()).
 */
class Resolver {

	const OK        = 'ok';
	const NOT_FOUND = 'not_found';

	/** Seconds the canary result is reused. */
	const CANARY_TTL = 600;

	/**
	 * Canary result cached for this process: [ bool works, int checked_at ].
	 *
	 * @var array|null
	 */
	private static $canary = null;

	/**
	 * Resolve a host.
	 *
	 * @param string $host Hostname or IP literal (IPv6 may be bracketed).
	 * @return array{status:string, ips:string[]}
	 */
	public function resolve( $host ) {
		$host = \Linkastra\BrokenLinkScanner\Support\Ascii::lower( trim( (string) $host ) );
		$bare = trim( $host, '[]' );

		if ( false !== @inet_pton( $bare ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- False on non-IP input.
			return array(
				'status' => self::OK,
				'ips'    => array( $bare ),
			);
		}

		if ( 'localhost' === $host || '.localhost' === substr( $host, -10 ) ) {
			return array(
				'status' => self::OK,
				'ips'    => array( '127.0.0.1', '::1' ),
			);
		}

		$ips = $this->lookup( $host );

		return array(
			'status' => array() === $ips ? self::NOT_FOUND : self::OK,
			'ips'    => $ips,
		);
	}

	/**
	 * A and AAAA lookup.
	 *
	 * @param string $host Hostname.
	 * @return string[]
	 */
	protected function lookup( $host ) {
		$ips = array();
		$v4  = gethostbynamel( $host . '.' );
		// Trailing dot: no search-domain suffixes appended.

		if ( is_array( $v4 ) ) {
			$ips = $v4;
		}

		if ( function_exists( 'dns_get_record' ) ) {
			$v6 = @dns_get_record( $host, DNS_AAAA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Emits a warning on lookup failure; failure is handled.
			foreach ( is_array( $v6 ) ? $v6 : array() as $record ) {
				if ( ! empty( $record['ipv6'] ) ) {
					$ips[] = $record['ipv6'];
				}
			}
		}

		return array_values( array_unique( $ips ) );
	}

	/**
	 * Resolve the site's own host (home/site URL), which may live only in the hosts file
	 * (local development, intranets). Uses the system resolver without a trailing dot, so
	 * /etc/hosts is consulted, then falls back to the strict lookup. Never used for other hosts.
	 *
	 * @param string $host Own host name or IP literal.
	 * @return array{status:string, ips:string[]}
	 */
	public function resolve_own( $host ) {
		$host = \Linkastra\BrokenLinkScanner\Support\Ascii::lower( trim( (string) $host ) );
		$bare = trim( rtrim( $host, '.' ), '[]' );

		if ( false !== @inet_pton( $bare ) || 'localhost' === $bare || '.localhost' === substr( $bare, -10 ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- False on non-IP input.
			return $this->resolve( $bare );
		}

		$ips = $this->lookup_system( $bare );

		if ( array() === $ips ) {
			$ips = $this->lookup( $bare );
		}

		return array(
			'status' => array() === $ips ? self::NOT_FOUND : self::OK,
			'ips'    => $ips,
		);
	}

	/**
	 * System resolver lookup (hosts file, then DNS), IPv4 and IPv6.
	 *
	 * @param string $host Host name.
	 * @return string[]
	 */
	protected function lookup_system( $host ) {
		$v4 = gethostbynamel( $host );

		return is_array( $v4 ) ? array_values( array_unique( $v4 ) ) : array();
	}

	/**
	 * Whether DNS resolution works on this server right now (canary hosts resolve).
	 *
	 * @return bool
	 */
	public function dns_works() {
		if ( null !== self::$canary && time() - self::$canary[1] < self::CANARY_TTL ) {
			return self::$canary[0];
		}

		$hosts = array( 'wordpress.org', 'api.wordpress.org' );

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters the hosts used to confirm that DNS works before reporting "domain not found".
			 *
			 * @param string[] $hosts Hostnames that always exist.
			 */
			$hosts = (array) apply_filters( 'linkastra_bls_dns_canary_hosts', $hosts );
		}

		$works = false;

		foreach ( $hosts as $canary ) {
			if ( array() !== $this->lookup( (string) $canary ) ) {
				$works = true;
				break;
			}
		}

		self::$canary = array( $works, time() );

		return $works;
	}

	/**
	 * Forget the cached canary result (tests).
	 *
	 * @return void
	 */
	public static function reset_canary() {
		self::$canary = null;
	}
}
