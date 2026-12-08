<?php
/**
 * Fetches and caches spot prices from MeltValue.com.
 *
 * @package MeltValue_Prices
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Price data with a short cache, a failure back-off, and a last-good copy.
 *
 * The site asks MeltValue.com for prices at most once every five minutes. If a
 * request fails it waits two minutes before trying again and keeps showing the
 * last good prices (for up to a day), so a slow or offline price source never
 * slows the host site's pages down.
 */
final class MVGSP_Api {

	const CACHE_KEY   = 'mvgsp_prices';
	const BACKOFF_KEY = 'mvgsp_backoff';
	const LAST_GOOD   = 'mvgsp_last_good';

	/**
	 * API endpoint, filterable for testing.
	 *
	 * @return string
	 */
	public static function url() {
		/**
		 * Filters the price endpoint.
		 *
		 * @param string $url Endpoint URL.
		 */
		return (string) apply_filters( 'mvgsp_api_url', MVGSP_API_URL );
	}

	/**
	 * Current prices, or null when none are available.
	 *
	 * @return array|null { timestamp: string, metals: array<string, array{price: float, change: ?float, change_percent: ?float}>, stale: bool }
	 */
	public static function get_prices() {
		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			$cached['stale'] = false;
			return $cached;
		}

		if ( ! get_transient( self::BACKOFF_KEY ) ) {
			$fresh = self::fetch();
			if ( $fresh ) {
				/**
				 * Filters how long prices are cached, in seconds.
				 *
				 * @param int $seconds Cache lifetime. Default 300.
				 */
				$ttl = max( 60, (int) apply_filters( 'mvgsp_cache_seconds', 5 * MINUTE_IN_SECONDS ) );
				set_transient( self::CACHE_KEY, $fresh, $ttl );
				update_option( self::LAST_GOOD, $fresh, false );
				$fresh['stale'] = false;
				return $fresh;
			}
			set_transient( self::BACKOFF_KEY, 1, 2 * MINUTE_IN_SECONDS );
		}

		$last = get_option( self::LAST_GOOD );
		if ( is_array( $last ) && ! empty( $last['timestamp'] ) ) {
			$age = time() - strtotime( $last['timestamp'] );
			if ( $age >= 0 && $age < DAY_IN_SECONDS ) {
				$last['stale'] = true;
				return $last;
			}
		}
		return null;
	}

	/**
	 * Calls the endpoint and validates the response.
	 *
	 * @return array|null
	 */
	private static function fetch() {
		$response = wp_remote_get(
			self::url(),
			array(
				'timeout'    => 4,
				'user-agent' => 'MeltValue-WP-Plugin/' . MVGSP_VERSION,
				'headers'    => array( 'Accept' => 'application/json' ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data['success'] ) || empty( $data['metals'] ) || ! is_array( $data['metals'] ) ) {
			return null;
		}

		$timestamp = isset( $data['timestamp'] ) ? (string) $data['timestamp'] : '';
		if ( '' === $timestamp || false === strtotime( $timestamp ) ) {
			return null;
		}

		$metals = array();
		foreach ( array_keys( MVGSP_Settings::metals() ) as $slug ) {
			if ( empty( $data['metals'][ $slug ] ) || ! is_array( $data['metals'][ $slug ] ) ) {
				continue;
			}
			$row   = $data['metals'][ $slug ];
			$price = isset( $row['price'] ) && is_numeric( $row['price'] ) ? (float) $row['price'] : 0.0;
			if ( $price <= 0 ) {
				continue;
			}
			$metals[ $slug ] = array(
				'price'          => $price,
				'change'         => isset( $row['change'] ) && is_numeric( $row['change'] ) ? (float) $row['change'] : null,
				'change_percent' => isset( $row['change_percent'] ) && is_numeric( $row['change_percent'] ) ? (float) $row['change_percent'] : null,
			);
		}
		if ( ! $metals ) {
			return null;
		}

		return array(
			'timestamp' => gmdate( 'c', strtotime( $timestamp ) ),
			'metals'    => $metals,
		);
	}
}
