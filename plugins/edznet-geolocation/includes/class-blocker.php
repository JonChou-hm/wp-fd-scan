<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EDZNET_Geo_Blocker {

	private $api;

	public function __construct( $api ) {
		$this->api = $api;
		add_action( 'template_redirect', array( $this, 'check_block' ) );
	}

	public function check_block() {
		if ( ! $this->is_enabled() ) {
			return;
		}

		if ( current_user_can( 'manage_options' ) ) {
			EDZNET_Geo_Debug::log( 'check_block() skipped: current user can manage_options' );
			return;
		}

		$ip = $this->get_visitor_ip();
		EDZNET_Geo_Debug::log( "check_block() resolved visitor IP: {$ip}" );

		if ( $this->whitelisted( $ip ) ) {
			EDZNET_Geo_Debug::log( "check_block() bypass: {$ip} is whitelisted" );
			return;
		}

		$blocklist = get_option( 'edznet_geo_ip_blocklist', array() );
		if ( is_array( $blocklist ) && $this->ip_in_list( $ip, $blocklist ) ) {
			EDZNET_Geo_Debug::log( "check_block() blocking IP {$ip} (IP blocklist)" );
			$this->do_block();
			return;
		}

		$blocked_countries = get_option( 'edznet_geo_blocked_countries', array() );
		$blocked_continents = get_option( 'edznet_geo_blocked_continents', array() );
		if ( ( empty( $blocked_countries ) || ! is_array( $blocked_countries ) ) && ( empty( $blocked_continents ) || ! is_array( $blocked_continents ) ) ) {
			return;
		}

		$data = $this->api->lookup( $ip );

		if ( is_wp_error( $data ) || ! is_array( $data ) ) {
			$reason = is_wp_error( $data ) ? $data->get_error_message() : 'invalid response';
			EDZNET_Geo_Debug::log( "check_block() aborted: API lookup failed for {$ip} - {$reason}" );
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				error_log( 'EDZNET Geo: check_block skipped for IP ' . $ip . ' - ' . $reason ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
			return;
		}

		$continent_code = $data['continent'] ?? '';
		if ( ! empty( $continent_code ) && is_array( $blocked_continents ) && in_array( $continent_code, $blocked_continents, true ) ) {
			EDZNET_Geo_Debug::log( "check_block() blocking visitor from continent {$continent_code} ({$ip})" );
			$this->do_block();
			return;
		}

		$country_code = $data['country_code'] ?? $data['country'] ?? '';
		EDZNET_Geo_Debug::log( "check_block() resolved country: {$country_code}" );
		if ( empty( $country_code ) ) {
			return;
		}

		if ( ! empty( $blocked_countries ) && is_array( $blocked_countries ) && in_array( $country_code, $blocked_countries, true ) ) {
			EDZNET_Geo_Debug::log( "check_block() blocking visitor from {$country_code} ({$ip})" );
			$this->do_block();
		}
	}

	private function do_block() {
		$restrict_page = get_option( 'edznet_geo_restrict_page', '' );

		if ( ! empty( $restrict_page ) ) {
			wp_safe_redirect( $restrict_page );
			exit;
		}

		wp_die(
			'<h1>Access Restricted</h1><p>Access from your location is restricted.</p>',
			'Access Restricted',
			array( 'response' => 403 )
		);
	}

	private function is_enabled() {
		return (bool) get_option( 'edznet_geo_block_enabled', 0 );
	}

	private function get_visitor_ip() {
		// Forwarding headers are only trusted from Cloudflare, a local proxy or a listed trusted proxy.
		return edznet_geo_visitor_ip();
	}

	/**
	 * Whitelisted: on this plugin's IP whitelist, or on EDZNET Security Guard's "Never lock
	 * out" list (its firewall allowlist, Security Guard 2.0+). Security Guard in turn never locks
	 * out this plugin's whitelist. Only the owner's own lists are shared, not Security Guard's
	 * remembered administrator addresses.
	 */
	public function whitelisted( $ip ) {
		$whitelist = get_option( 'edznet_geo_ip_whitelist', array() );
		if ( is_array( $whitelist ) && $this->ip_in_list( $ip, $whitelist ) ) {
			return true;
		}
		return $this->ip_in_list( $ip, self::guard_allowlist() );
	}

	/** EDZNET Security Guard's "Never lock out" addresses and ranges, when that plugin is active. */
	public static function guard_allowlist() {
		if ( ! class_exists( 'EDZNET_Guard_Firewall' ) || ! method_exists( 'EDZNET_Guard_Firewall', 'setting' ) ) {
			return array();
		}
		$list = EDZNET_Guard_Firewall::setting( 'allowlist' );
		return is_array( $list ) ? array_values( array_filter( $list, 'is_string' ) ) : array();
	}

	public function ip_in_list( $ip, $list ) {
		if ( ! is_array( $list ) ) {
			return false;
		}
		foreach ( $list as $entry ) {
			$entry = trim( $entry );
			if ( $entry === $ip ) {
				return true;
			}
			if ( false !== strpos( $entry, '/' ) ) {
				list( $subnet, $bits ) = explode( '/', $entry, 2 );
				$bits = (int) $bits;
				if ( $bits < 1 || $bits > 128 ) {
					continue;
				}
				if ( filter_var( $subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) && $bits <= 32 ) {
					if ( $this->ipv4_in_cidr( $ip, $subnet, $bits ) ) {
						return true;
					}
				} elseif ( filter_var( $subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) && $bits <= 128 ) {
					if ( $this->ipv6_in_cidr( $ip, $subnet, $bits ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	private function ipv4_in_cidr( $ip, $subnet, $bits ) {
		$ip_long    = ip2long( $ip );
		$subnet_long = ip2long( $subnet );
		if ( false === $ip_long || false === $subnet_long ) {
			return false;
		}
		$mask = -1 << ( 32 - $bits );
		return ( $ip_long & $mask ) === ( $subnet_long & $mask );
	}

	private function ipv6_in_cidr( $ip, $subnet, $bits ) {
		$ip_bin    = inet_pton( $ip );
		$subnet_bin = inet_pton( $subnet );
		if ( false === $ip_bin || false === $subnet_bin ) {
			return false;
		}
		$full_bytes = intdiv( $bits, 8 );
		$remain_bits = $bits % 8;
		for ( $i = 0; $i < $full_bytes; $i++ ) {
			if ( $ip_bin[ $i ] !== $subnet_bin[ $i ] ) {
				return false;
			}
		}
		if ( $remain_bits > 0 ) {
			$mask = 0xFF << ( 8 - $remain_bits );
			return ( ord( $ip_bin[ $full_bytes ] ) & $mask ) === ( ord( $subnet_bin[ $full_bytes ] ) & $mask );
		}
		return true;
	}
}
