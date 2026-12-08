<?php
/**
 * On-demand cache check.
 *
 * @package Nabitrix
 */

namespace Nabitrix;

defined( 'ABSPATH' ) || exit;

/**
 * Requests the site's own home page once and reports cache-related response headers. This is a request to the
 * site itself, not to any outside service, and only runs when an administrator asks for it.
 */
final class Cache_Probe {

	/**
	 * Response headers that usually indicate a cache layer.
	 */
	const HEADERS = array( 'cf-cache-status', 'x-litespeed-cache', 'x-cache', 'x-cache-status', 'x-proxy-cache', 'x-varnish', 'age' );

	/**
	 * Fetches the home page and collects the cache headers.
	 *
	 * @return array { ok: bool, status: int, headers: array<string,string>, message: string }
	 */
	public static function run() {
		$response = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'user-agent'  => 'Nabitrix cache probe',
				// Local development sites often use self-signed certificates; core's own loopback requests do the same.
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'      => false,
				'status'  => 0,
				'headers' => array(),
				'message' => $response->get_error_message(),
			);
		}

		$headers = array();
		foreach ( self::HEADERS as $name ) {
			$value = wp_remote_retrieve_header( $response, $name );
			if ( is_array( $value ) ) {
				$value = implode( ', ', $value );
			}
			if ( '' !== $value && false !== $value ) {
				$headers[ $name ] = substr( (string) $value, 0, 200 );
			}
		}

		return array(
			'ok'      => true,
			'status'  => (int) wp_remote_retrieve_response_code( $response ),
			'headers' => $headers,
			'message' => '',
		);
	}
}
