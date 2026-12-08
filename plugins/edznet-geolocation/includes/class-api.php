<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EDZNET_Geo_API {

	private $api_key;

	public function __construct() {
		$this->api_key = $this->get_decrypted_key();
	}

	public function get_key_status() {
		if ( empty( $this->api_key ) ) {
			return 'missing';
		}
		return 'set';
	}

	public function has_key() {
		return ! empty( $this->api_key );
	}

	public function encrypt_key( $key ) {
		if ( empty( $key ) || ! is_string( $key ) || strlen( $key ) > 256 ) {
			return '';
		}
		$mask = substr( wp_salt( 'logged_in' ), 0, strlen( $key ) );
		return base64_encode( $key ^ $mask );
	}

	/**
	 * Where the key comes from: 'constant' (EDZNET_GEO_API_KEY in wp-config.php),
	 * 'network' (network option, network-activated Multisite), 'site' (this
	 * site's option) or '' when no key is configured.
	 *
	 * @return string
	 */
	public function get_key_source() {
		if ( defined( 'EDZNET_GEO_API_KEY' ) && is_string( EDZNET_GEO_API_KEY ) && '' !== EDZNET_GEO_API_KEY ) {
			return 'constant';
		}
		if ( edznet_geo_is_network_active() && '' !== $this->decrypt_stored( get_site_option( 'edznet_geo_api_key', '' ) ) ) {
			return 'network';
		}
		if ( '' !== $this->decrypt_stored( get_option( 'edznet_geo_api_key', '' ) ) ) {
			return 'site';
		}
		return '';
	}

	private function get_decrypted_key() {
		switch ( $this->get_key_source() ) {
			case 'constant':
				return EDZNET_GEO_API_KEY;
			case 'network':
				return $this->decrypt_stored( get_site_option( 'edznet_geo_api_key', '' ) );
			case 'site':
				// On a network-activated install this is a key saved before the switch.
				return $this->decrypt_stored( get_option( 'edznet_geo_api_key', '' ) );
		}
		return '';
	}

	private function decrypt_stored( $stored ) {
		if ( empty( $stored ) || ! is_string( $stored ) || strlen( $stored ) > 1024 ) {
			return '';
		}
		$decoded = base64_decode( $stored, true );
		if ( false === $decoded ) {
			return '';
		}
		$mask = substr( wp_salt( 'logged_in' ), 0, strlen( $decoded ) );
		return $decoded ^ $mask;
	}

	public function lookup( $ip, $bypass_cache = false, $timeout = 15 ) {
		EDZNET_Geo_Debug::log( "lookup() called for IP {$ip} (bypass_cache=" . ( $bypass_cache ? 'yes' : 'no' ) . ')' );

		if ( ! $this->has_key() ) {
			EDZNET_Geo_Debug::log( 'lookup() aborted: no API key configured' );
			return new WP_Error( 'no_key', 'API key not configured' );
		}

		$cache_key = 'edznet_geo_' . md5( $ip );

		if ( ! $bypass_cache ) {
			$cached = edznet_geo_get_shared_transient( $cache_key );
			if ( false !== $cached && is_array( $cached ) ) {
				EDZNET_Geo_Debug::log( "lookup() cache hit for {$ip}" );
				return $cached;
			}
		}

		EDZNET_Geo_Debug::log( "lookup() cache miss, calling API for {$ip}" );

		$response = wp_remote_get(
			add_query_arg(
				array(
					'ip'          => $ip,
					'license_key' => $this->api_key,
				),
				EDZNET_GEO_API_URL
			),
			array(
				'headers' => array(
					'Authorization' => 'License ' . $this->api_key,
				),
				'timeout' => max( 1, (int) $timeout ),
			)
		);

		if ( is_wp_error( $response ) ) {
			EDZNET_Geo_Debug::log( "lookup() wp_remote_get error for {$ip}: " . $response->get_error_message() );
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		EDZNET_Geo_Debug::log( "lookup() HTTP response code for {$ip}: {$code}" );

		if ( 200 !== $code ) {
			$message = 'API returned status ' . $code;
			$details = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( is_array( $details ) && ! empty( $details['message'] ) ) {
				$message .= ': ' . $details['message'];
			}
			EDZNET_Geo_Debug::log( "lookup() failed for {$ip}: {$message}" );
			return new WP_Error( 'api_error', $message );
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );

		if ( ! is_array( $data ) ) {
			EDZNET_Geo_Debug::log( "lookup() invalid JSON body for {$ip}: {$body}" );
			return new WP_Error( 'invalid_json', 'Invalid API response' );
		}

		EDZNET_Geo_Debug::log( "lookup() success for {$ip}: country=" . ( $data['country'] ?? $data['country_name'] ?? 'n/a' ) );

		$this->maybe_trim_cache();

		edznet_geo_set_shared_transient( $cache_key, $data, EDZNET_GEO_CACHE_TTL );

		if ( isset( $data['plan'] ) && is_array( $data['plan'] ) ) {
			$this->store_plan_from_data( $data );
		} else {
			$this->store_plan_from_headers( $response );
		}

		return $data;
	}

	private function maybe_trim_cache() {
		if ( edznet_geo_is_network_active() ) {
			$this->maybe_trim_network_cache();
			return;
		}

		if ( false !== get_transient( 'edznet_geo_cache_trim' ) ) {
			return;
		}
		set_transient( 'edznet_geo_cache_trim', 1, HOUR_IN_SECONDS );

		global $wpdb;
		$table = esc_sql( $wpdb->options );
		$lookup_prefix = $wpdb->esc_like( '_transient_edznet_geo_' ) . '%';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is derived from $wpdb->prefix and all LIKE patterns are the output of $wpdb->esc_like(); bounds the 30-day lookup cache so spoofed-header IPs cannot bloat the options table without limit.
		$count = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$table}
			 WHERE option_name LIKE %s
			   AND option_name NOT LIKE %s
			   AND option_name NOT LIKE %s
			   AND option_name NOT LIKE %s",
			$lookup_prefix,
			$wpdb->esc_like( '_transient_edznet_geo_rate_' ) . '%',
			$wpdb->esc_like( '_transient_edznet_geo_plan_' ) . '%',
			$wpdb->esc_like( '_transient_edznet_geo_cache_trim' )
		) );

		if ( $count > EDZNET_GEO_MAX_CACHE_ENTRIES ) {
			$over  = $count - EDZNET_GEO_MAX_CACHE_ENTRIES;
			$names = $wpdb->get_col( $wpdb->prepare(
				"SELECT option_name FROM {$table}
				 WHERE option_name LIKE %s
				   AND option_name NOT LIKE %s
				   AND option_name NOT LIKE %s
				   AND option_name NOT LIKE %s
				 ORDER BY option_id ASC
				 LIMIT %d",
				$lookup_prefix,
				$wpdb->esc_like( '_transient_edznet_geo_rate_' ) . '%',
				$wpdb->esc_like( '_transient_edznet_geo_plan_' ) . '%',
				$wpdb->esc_like( '_transient_edznet_geo_cache_trim' ),
				$over
			) );
			// phpcs:enable
			foreach ( $names as $name ) {
				delete_transient( substr( $name, strlen( '_transient_' ) ) );
			}
		}
	}

	/**
	 * Network-activated Multisite: the lookup cache is one set of network
	 * transients in the sitemeta table, capped and trimmed the same way.
	 */
	private function maybe_trim_network_cache() {
		if ( false !== get_site_transient( 'edznet_geo_cache_trim' ) ) {
			return;
		}
		set_site_transient( 'edznet_geo_cache_trim', 1, HOUR_IN_SECONDS );

		global $wpdb;
		$table         = esc_sql( $wpdb->sitemeta );
		$network_id    = get_current_network_id();
		$lookup_prefix = $wpdb->esc_like( '_site_transient_edznet_geo_' ) . '%';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $table is $wpdb->sitemeta and all LIKE patterns are the output of $wpdb->esc_like(); bounds the 30-day lookup cache so spoofed-header IPs cannot bloat the sitemeta table without limit.
		$count = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$table}
			 WHERE site_id = %d
			   AND meta_key LIKE %s
			   AND meta_key NOT LIKE %s
			   AND meta_key NOT LIKE %s",
			$network_id,
			$lookup_prefix,
			$wpdb->esc_like( '_site_transient_edznet_geo_plan_' ) . '%',
			$wpdb->esc_like( '_site_transient_edznet_geo_cache_trim' )
		) );

		if ( $count > EDZNET_GEO_MAX_CACHE_ENTRIES ) {
			$over  = $count - EDZNET_GEO_MAX_CACHE_ENTRIES;
			$names = $wpdb->get_col( $wpdb->prepare(
				"SELECT meta_key FROM {$table}
				 WHERE site_id = %d
				   AND meta_key LIKE %s
				   AND meta_key NOT LIKE %s
				   AND meta_key NOT LIKE %s
				 ORDER BY meta_id ASC
				 LIMIT %d",
				$network_id,
				$lookup_prefix,
				$wpdb->esc_like( '_site_transient_edznet_geo_plan_' ) . '%',
				$wpdb->esc_like( '_site_transient_edznet_geo_cache_trim' ),
				$over
			) );
			// phpcs:enable
			foreach ( $names as $name ) {
				delete_site_transient( substr( $name, strlen( '_site_transient_' ) ) );
			}
		}
	}

	private function store_plan_from_data( $data ) {
		if ( isset( $data['plan'] ) && is_array( $data['plan'] ) ) {
			if ( isset( $data['plan']['tier'] ) ) {
				edznet_geo_update_shared_option( 'edznet_geo_plan_tier', $data['plan']['tier'] );
			}
			if ( isset( $data['plan']['resets_at'] ) ) {
				edznet_geo_update_shared_option( 'edznet_geo_plan_resets_at', $data['plan']['resets_at'] );
			}
			if ( isset( $data['plan']['remaining'] ) ) {
				edznet_geo_update_shared_option( 'edznet_geo_rate_remaining', (int) $data['plan']['remaining'] );
			}
			if ( isset( $data['plan']['limit'] ) ) {
				edznet_geo_update_shared_option( 'edznet_geo_rate_limit', (int) $data['plan']['limit'] );
			}
		}
	}

	private function store_plan_from_headers( $response ) {
		$rh = wp_remote_retrieve_headers( $response );
		$header_reset = isset( $rh['x-ratelimit-reset'] ) ? trim( $rh['x-ratelimit-reset'] ) : '';
		if ( ! empty( $header_reset ) && false === strtotime( $header_reset ) ) {
			$header_reset = '';
		}
		if ( ! empty( $header_reset ) ) {
			edznet_geo_update_shared_option( 'edznet_geo_plan_resets_at', $header_reset );
		}
		$header_tier = isset( $rh['x-ratelimit-tier'] ) ? trim( $rh['x-ratelimit-tier'] ) : '';
		if ( ! empty( $header_tier ) ) {
			edznet_geo_update_shared_option( 'edznet_geo_plan_tier', $header_tier );
		}
		$remaining = isset( $rh['x-ratelimit-remaining'] ) ? (int) $rh['x-ratelimit-remaining'] : null;
		if ( null !== $remaining ) {
			edznet_geo_update_shared_option( 'edznet_geo_rate_remaining', $remaining );
		}
		$limit = isset( $rh['x-ratelimit-limit'] ) ? (int) $rh['x-ratelimit-limit'] : null;
		if ( null !== $limit ) {
			edznet_geo_update_shared_option( 'edznet_geo_rate_limit', $limit );
		}
	}

	public function get_usage_stats() {
		$remaining  = edznet_geo_get_shared_option( 'edznet_geo_rate_remaining', 0 );
		$limit      = edznet_geo_get_shared_option( 'edznet_geo_rate_limit', 100 );
		$tier       = edznet_geo_get_shared_option( 'edznet_geo_plan_tier', '' );
		$resets_at  = edznet_geo_get_shared_option( 'edznet_geo_plan_resets_at', '' );

		if ( empty( $tier ) && $this->has_key() ) {
			$this->maybe_refresh_plan();
			$tier      = edznet_geo_get_shared_option( 'edznet_geo_plan_tier', '' );
			$resets_at = edznet_geo_get_shared_option( 'edznet_geo_plan_resets_at', '' );
			$remaining = (int) edznet_geo_get_shared_option( 'edznet_geo_rate_remaining', 0 );
			$limit     = (int) edznet_geo_get_shared_option( 'edznet_geo_rate_limit', 100 );
		}

		$reset_formatted = '';
		if ( ! empty( $resets_at ) ) {
			$ts = strtotime( $resets_at );
			if ( false !== $ts ) {
				$reset_formatted = gmdate( 'Y-m-d H:i', $ts );
			}
		}

		return array(
			'remaining'      => (int) $remaining,
			'limit'          => (int) $limit,
			'tier'           => $tier,
			'resets_at'      => $resets_at,
			'reset_formatted' => $reset_formatted,
		);
	}

	public function maybe_refresh_plan() {
		$last = edznet_geo_get_shared_transient( 'edznet_geo_plan_refresh' );
		if ( false !== $last ) {
			return;
		}
		edznet_geo_set_shared_transient( 'edznet_geo_plan_refresh', time(), HOUR_IN_SECONDS );
		EDZNET_Geo_Debug::log( 'maybe_refresh_plan() performing fresh lookup for plan data' );
		$result = $this->lookup( '8.8.8.8', true );
		if ( is_wp_error( $result ) ) {
			EDZNET_Geo_Debug::log( 'maybe_refresh_plan() lookup failed: ' . $result->get_error_message() );
		}
	}
}
