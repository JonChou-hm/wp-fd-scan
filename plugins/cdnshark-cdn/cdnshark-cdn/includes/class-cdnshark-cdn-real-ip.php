<?php
/**
 * Real visitor IP: behind CDNShark every request comes from an edge server,
 * which passes the visitor's address in X-Real-IP. Trusted only when the
 * request really comes from one of CDNShark's published edge addresses.
 *
 * @package CDNShark_CDN
 */

defined( 'ABSPATH' ) || exit;

/**
 * Keeps CDNShark's edge IP list and restores REMOTE_ADDR from it.
 */
class CDNShark_CDN_Real_IP {

	const OPTION = 'cdnshark_cdn_edge_ips';
	const CRON   = 'cdnshark_cdn_refresh_ips';

	/** Hooks: daily list refresh while the feature is on. */
	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'refresh' ) );

		$on = (bool) CDNShark_CDN_Settings::get( 'real_ip' );
		if ( $on && ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::CRON );
		} elseif ( ! $on && wp_next_scheduled( self::CRON ) ) {
			wp_clear_scheduled_hook( self::CRON );
		}
	}

	/**
	 * Replace REMOTE_ADDR with the visitor's IP, when the request comes from a
	 * CDNShark edge. Runs when the plugin file loads, before other plugins.
	 */
	public static function apply() {
		if ( ! CDNShark_CDN_Settings::get( 'real_ip' ) || empty( $_SERVER['REMOTE_ADDR'] ) || empty( $_SERVER['HTTP_X_REAL_IP'] ) ) {
			return;
		}

		$peer    = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		$visitor = trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REAL_IP'] ) ) );
		if ( false === filter_var( $visitor, FILTER_VALIDATE_IP ) || ! self::is_edge( $peer ) ) {
			return;
		}

		// Keep the edge's address for anyone who needs it.
		$_SERVER['CDNSHARK_EDGE_ADDR'] = $peer;
		$_SERVER['REMOTE_ADDR']        = $visitor;
	}

	/**
	 * Whether an address is on CDNShark's published edge list.
	 *
	 * @param string $ip IP address.
	 * @return bool
	 */
	public static function is_edge( $ip ) {
		foreach ( self::cidrs() as $cidr ) {
			if ( self::in_cidr( $ip, $cidr ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The stored edge list (IPv4 and IPv6 CIDRs).
	 *
	 * @return string[]
	 */
	public static function cidrs() {
		$list = get_option( self::OPTION, array() );

		return is_array( $list ) && isset( $list['cidrs'] ) && is_array( $list['cidrs'] ) ? $list['cidrs'] : array();
	}

	/**
	 * When the list was last fetched (0 = never).
	 *
	 * @return int
	 */
	public static function fetched_at() {
		$list = get_option( self::OPTION, array() );

		return is_array( $list ) && isset( $list['fetched_at'] ) ? (int) $list['fetched_at'] : 0;
	}

	/**
	 * Fetch https://cdnshark.com/ips.json. A failed fetch keeps the last good list.
	 *
	 * @return bool Whether a list is stored afterwards.
	 */
	public static function refresh() {
		$response = wp_remote_get(
			untrailingslashit( CDNSHARK_CDN_API_URL ) . '/ips.json',
			array(
				'timeout'    => 10,
				'user-agent' => 'CDNShark-CDN-WordPress/' . CDNSHARK_CDN_VERSION,
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array() !== self::cidrs();
		}

		$json  = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$cidrs = array();
		foreach ( array( 'ipv4_cidrs', 'ipv6_cidrs' ) as $key ) {
			if ( isset( $json[ $key ] ) && is_array( $json[ $key ] ) ) {
				foreach ( $json[ $key ] as $c ) {
					if ( is_string( $c ) && self::valid_cidr( $c ) ) {
						$cidrs[] = $c;
					}
				}
			}
		}
		if ( array() === $cidrs ) {
			return array() !== self::cidrs(); // Never replace a good list with an empty one.
		}

		update_option(
			self::OPTION,
			array(
				'cidrs'      => $cidrs,
				'etag'       => isset( $json['etag'] ) ? (string) $json['etag'] : '',
				'fetched_at' => time(),
			),
			true // Autoloaded: read on every request when the feature is on.
		);

		return true;
	}

	/**
	 * Is $ip inside $cidr? IPv4 and IPv6.
	 *
	 * @param string $ip   Address.
	 * @param string $cidr Network/prefix.
	 * @return bool
	 */
	public static function in_cidr( $ip, $cidr ) {
		$parts = explode( '/', $cidr, 2 );
		$net   = inet_pton( $parts[0] );
		$addr  = false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
		if ( false === $net || false === $addr || strlen( $net ) !== strlen( $addr ) ) {
			return false;
		}
		$bits = isset( $parts[1] ) ? (int) $parts[1] : strlen( $net ) * 8;
		$full = intdiv( $bits, 8 );
		if ( substr( $net, 0, $full ) !== substr( $addr, 0, $full ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = chr( ( 0xff << ( 8 - $rest ) ) & 0xff );

		return ( $net[ $full ] & $mask ) === ( $addr[ $full ] & $mask );
	}

	/**
	 * A well-formed CIDR (or bare address).
	 *
	 * @param string $cidr Candidate.
	 * @return bool
	 */
	private static function valid_cidr( $cidr ) {
		$parts = explode( '/', $cidr, 2 );
		if ( false === filter_var( $parts[0], FILTER_VALIDATE_IP ) ) {
			return false;
		}
		$max = false !== filter_var( $parts[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ? 32 : 128;

		return ! isset( $parts[1] ) || ( ctype_digit( $parts[1] ) && (int) $parts[1] <= $max );
	}
}
