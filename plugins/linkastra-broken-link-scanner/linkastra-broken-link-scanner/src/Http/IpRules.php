<?php
/**
 * Which IP addresses may be contacted (public unicast only).
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Public-address check for IPv4 and IPv6, including IPv6 forms that embed
 * an IPv4 address (mapped, NAT64, 6to4), so a private target cannot be
 * smuggled through an IPv6 spelling.
 */
final class IpRules {

	/**
	 * Non-public IPv4 ranges (RFC 6890 special-purpose registry and friends):
	 * "this network", private (10/8, 172.16/12, 192.168/16), carrier-grade NAT,
	 * loopback, link-local incl. cloud metadata 169.254.169.254, IETF protocol
	 * assignments, documentation (192.0.2/24, 198.51.100/24, 203.0.113/24),
	 * 6to4 relay anycast, benchmarking, multicast, reserved and broadcast.
	 */
	const V4_BLOCKED = array(
		'0.0.0.0/8',
		'10.0.0.0/8',
		'100.64.0.0/10',
		'127.0.0.0/8',
		'169.254.0.0/16',
		'172.16.0.0/12',
		'192.0.0.0/24',
		'192.0.2.0/24',
		'192.88.99.0/24',
		'192.168.0.0/16',
		'198.18.0.0/15',
		'198.51.100.0/24',
		'203.0.113.0/24',
		'224.0.0.0/4',
		'240.0.0.0/4',
	);

	/**
	 * Non-public IPv6 ranges: unspecified, loopback, discard, IETF protocol
	 * assignments (incl. Teredo tunnels), documentation, unique local,
	 * link-local, deprecated site-local, multicast.
	 */
	const V6_BLOCKED = array(
		'::/128',
		'::1/128',
		'100::/64',
		'2001::/23',
		'2001:db8::/32',
		'fc00::/7',
		'fe80::/10',
		'fec0::/10',
		'ff00::/8',
	);

	/**
	 * Whether an address is a public unicast address that may be contacted.
	 *
	 * @param string $ip IPv4 or IPv6 address (IPv6 with or without brackets).
	 * @return bool False for anything private, reserved, special or unparsable.
	 */
	public static function is_public( $ip ) {
		$ip  = trim( (string) $ip, '[] ' );
		$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Returns false on invalid input; warning is noise.

		if ( false === $bin ) {
			return false;
		}

		if ( 4 === strlen( $bin ) ) {
			$public = ! self::in_any( $bin, self::V4_BLOCKED );
		} else {
			$embedded = self::embedded_v4( $bin );
			$public   = null !== $embedded ? ! self::in_any( $embedded, self::V4_BLOCKED ) : ! self::in_any( $bin, self::V6_BLOCKED );
		}

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters whether an IP address may be contacted. Only loosen this for
			 * deliberate setups (e.g. scanning an intranet); it disables SSRF protection
			 * for the addresses you allow.
			 *
			 * @param bool   $public Whether the address is treated as public.
			 * @param string $ip     The address.
			 */
			$public = (bool) apply_filters( 'linkastra_bls_is_public_ip', $public, $ip );
		}

		return $public;
	}

	/**
	 * IPv4 address embedded in an IPv6 address, if any.
	 *
	 * Covers IPv4-mapped (::ffff:a.b.c.d), IPv4-compatible (::a.b.c.d),
	 * NAT64 (64:ff9b::/96) and 6to4 (2002:AABB:CCDD::/48).
	 *
	 * @param string $bin 16-byte IPv6 address.
	 * @return string|null 4-byte IPv4 address.
	 */
	private static function embedded_v4( $bin ) {
		$prefix96 = substr( $bin, 0, 12 );

		if ( str_repeat( "\0", 10 ) . "\xff\xff" === $prefix96 || str_repeat( "\0", 12 ) === $prefix96 ) {
			// ::ffff:0:0/96 and the deprecated ::/96 (except :: and ::1, caught as v4 0.0.0.0/8 range anyway).
			return substr( $bin, 12, 4 );
		}

		if ( "\x00\x64\xff\x9b" . str_repeat( "\0", 8 ) === $prefix96 ) {
			return substr( $bin, 12, 4 );
			// NAT64.
		}

		if ( "\x20\x02" === substr( $bin, 0, 2 ) ) {
			return substr( $bin, 2, 4 );
			// 6to4.
		}

		return null;
	}

	/**
	 * Whether a packed address falls in any CIDR range of the same family.
	 *
	 * @param string   $bin    Packed address.
	 * @param string[] $ranges CIDR ranges.
	 * @return bool
	 */
	private static function in_any( $bin, array $ranges ) {
		foreach ( $ranges as $cidr ) {
			list( $net, $bits ) = explode( '/', $cidr );
			$net_bin            = inet_pton( $net );

			if ( strlen( $net_bin ) !== strlen( $bin ) ) {
				continue;
			}

			if ( self::prefix_equal( $bin, $net_bin, (int) $bits ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Compare the first $bits bits of two packed addresses.
	 *
	 * @param string $a    Packed address.
	 * @param string $b    Packed network.
	 * @param int    $bits Prefix length.
	 * @return bool
	 */
	private static function prefix_equal( $a, $b, $bits ) {
		$bytes = intdiv( $bits, 8 );

		if ( $bytes > 0 && substr( $a, 0, $bytes ) !== substr( $b, 0, $bytes ) ) {
			return false;
		}

		$rest = $bits % 8;

		if ( 0 === $rest ) {
			return true;
		}

		$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;

		return ( ord( $a[ $bytes ] ) & $mask ) === ( ord( $b[ $bytes ] ) & $mask );
	}
}
