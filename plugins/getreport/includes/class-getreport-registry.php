<?php
/**
 * The data bundled with each release (docs/05 §3.2, §3.4): the AI check catalogue from
 * config/checks-ai.yaml, the bot registry, and the operators' published IP ranges. Built by
 * scripts/build-data.mjs; refreshed IP lists (opt-in) replace the bundled ones in an option.
 *
 * @package GetReport
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bundled data and the IP helpers that use it.
 */
class GetReport_Registry {

	/** Refreshed IP lists (only after the admin turned on "Keep bot lists up to date"). */
	const IP_OPTION = 'getreport_ip_ranges';

	/**
	 * Decoded files, per request.
	 *
	 * @var array<string, array>
	 */
	private static $cache = array();

	/**
	 * A bundled JSON file, decoded.
	 *
	 * @param string $name File name in data/.
	 * @return array
	 */
	public static function data( $name ) {
		if ( ! isset( self::$cache[ $name ] ) ) {
			$path = dirname( __DIR__ ) . '/data/' . $name;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file shipped with the plugin
			$json                 = is_readable( $path ) ? json_decode( (string) file_get_contents( $path ), true ) : null;
			self::$cache[ $name ] = is_array( $json ) ? $json : array();
		}
		return self::$cache[ $name ];
	}

	/** Forgets decoded files (tests). */
	public static function reset() {
		self::$cache = array();
	}

	/**
	 * The AI checks, keyed by id.
	 *
	 * @return array<string, array>
	 */
	public static function checks() {
		$out = array();
		foreach ( self::data( 'checks-ai.json' )['checks'] ?? array() as $c ) {
			$out[ $c['id'] ] = $c;
		}
		return $out;
	}

	/**
	 * One AI check (title, why, fix, evidence…), or null.
	 *
	 * @param string $id Check id.
	 */
	public static function check( $id ) {
		$all = self::checks();
		return $all[ $id ] ?? null;
	}

	/** Sub-scores: key → { weight, title }. */
	public static function subscores() {
		return self::data( 'checks-ai.json' )['subscores'] ?? array();
	}

	/** Quotability weights (spec §4.2). */
	public static function quotability() {
		return self::data( 'checks-ai.json' )['quotability'] ?? array();
	}

	/**
	 * Every bot, keyed by id.
	 *
	 * @return array<string, array>
	 */
	public static function bots() {
		$out = array();
		foreach ( self::data( 'bots.json' )['bots'] ?? array() as $b ) {
			$out[ $b['id'] ] = $b;
		}
		return $out;
	}

	/**
	 * The bot a user agent belongs to, or null. The longest token wins, so a more specific
	 * token is never shadowed by a shorter one it contains.
	 *
	 * @param string $ua User-Agent header.
	 * @return array|null
	 */
	public static function match_bot( $ua ) {
		if ( '' === $ua ) {
			return null;
		}
		static $tokens = null;
		if ( null === $tokens ) {
			$tokens = array();
			foreach ( self::bots() as $id => $b ) {
				foreach ( $b['ua'] as $t ) {
					$tokens[ strtolower( $t ) ] = $id;
				}
			}
			uksort(
				$tokens,
				function ( $a, $b ) {
					return strlen( $b ) - strlen( $a );
				}
			);
		}
		$lower = strtolower( $ua );
		foreach ( $tokens as $t => $id ) {
			if ( false !== strpos( $lower, $t ) ) {
				return self::bots()[ $id ];
			}
		}
		return null;
	}

	/**
	 * The IP lists in use: refreshed ones when present and valid, else the bundled ones.
	 *
	 * @return array{fetched: string, urls: array, lists: array<string, string[]>}
	 */
	public static function ip_ranges() {
		$fresh = get_option( self::IP_OPTION );
		if ( is_array( $fresh ) && ! empty( $fresh['lists'] ) ) {
			return $fresh;
		}
		return self::data( 'ip-ranges.json' );
	}

	/**
	 * Whether a bot's request came from one of its operator's published ranges.
	 *
	 * @param array  $bot Bot.
	 * @param string $ip Full client IP (kept in memory only).
	 * @return int 1 verified, 0 not in the ranges, -1 unverifiable (no published ranges).
	 */
	public static function verify( $bot, $ip ) {
		if ( empty( $bot['lists'] ) ) {
			return -1;
		}
		$ranges = self::ip_ranges()['lists'] ?? array();
		foreach ( $bot['lists'] as $key ) {
			foreach ( $ranges[ $key ] ?? array() as $cidr ) {
				if ( self::ip_in_cidr( $ip, $cidr ) ) {
					return 1;
				}
			}
		}
		return 0;
	}

	/**
	 * Whether an IP (v4 or v6) is inside a CIDR range.
	 *
	 * @param string $ip IP.
	 * @param string $cidr Range, e.g. 192.0.2.0/24.
	 */
	public static function ip_in_cidr( $ip, $cidr ) {
		$parts = explode( '/', $cidr, 2 );
		$net   = @inet_pton( $parts[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- invalid input is expected and means "no"
		$addr  = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $net || false === $addr || strlen( $net ) !== strlen( $addr ) ) {
			return false;
		}
		$bits = isset( $parts[1] ) ? (int) $parts[1] : strlen( $net ) * 8;
		if ( $bits < 0 || $bits > strlen( $net ) * 8 ) {
			return false;
		}
		$bytes = intdiv( $bits, 8 );
		if ( substr( $net, 0, $bytes ) !== substr( $addr, 0, $bytes ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = ( 0xff << ( 8 - $rest ) ) & 0xff;
		return ( ord( $net[ $bytes ] ) & $mask ) === ( ord( $addr[ $bytes ] ) & $mask );
	}

	/**
	 * The stored form of a client IP: its /24 (IPv4) or /48 (IPv6) network, never the full address.
	 *
	 * @param string $ip IP.
	 */
	public static function ip_prefix( $ip ) {
		$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $bin ) {
			return '';
		}
		if ( 4 === strlen( $bin ) ) {
			return inet_ntop( substr( $bin, 0, 3 ) . "\0" ) . '/24';
		}
		return inet_ntop( substr( $bin, 0, 6 ) . str_repeat( "\0", 10 ) ) . '/48';
	}

	/**
	 * Downloads the operators' IP lists (only when the admin turned on "Keep bot lists up to date").
	 *
	 * @return true|WP_Error
	 */
	public static function refresh_ip_ranges() {
		$bundled = self::data( 'ip-ranges.json' );
		$lists   = array();
		foreach ( $bundled['urls'] ?? array() as $key => $url ) {
			$res = wp_remote_get( $url, array( 'timeout' => 10 ) );
			if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
				continue;
			}
			$parsed = self::parse_ip_list( $key, (string) wp_remote_retrieve_body( $res ) );
			if ( $parsed ) {
				$lists[ $key ] = $parsed;
			}
		}
		if ( ! $lists ) {
			return new WP_Error( 'getreport_ips', __( 'None of the bot IP lists could be downloaded. The bundled lists stay in use.', 'getreport' ) );
		}
		// A list that failed today keeps the bundled copy.
		update_option(
			self::IP_OPTION,
			array(
				'fetched' => gmdate( 'Y-m-d' ),
				'urls'    => $bundled['urls'],
				'lists'   => array_merge( $bundled['lists'] ?? array(), $lists ),
			),
			false
		);
		return true;
	}

	/**
	 * Parses one downloaded list. The data is validated, never executed.
	 *
	 * @param string $key List key.
	 * @param string $body Response body.
	 * @return string[]
	 */
	public static function parse_ip_list( $key, $body ) {
		$candidates = array();
		if ( 0 === strpos( $key, 'cloudflare' ) ) {
			$candidates = preg_split( '/\s+/', trim( $body ) );
		} else {
			$json = json_decode( $body, true );
			foreach ( ( is_array( $json ) ? ( $json['prefixes'] ?? array() ) : array() ) as $p ) {
				$candidates[] = $p['ipv4Prefix'] ?? ( $p['ipv6Prefix'] ?? '' );
			}
		}
		return array_values(
			array_filter(
				(array) $candidates,
				function ( $c ) {
					return is_string( $c ) && preg_match( '#^[0-9a-f.:]+/\d{1,3}$#i', $c ) && false !== @inet_pton( strtok( $c, '/' ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				}
			)
		);
	}
}
