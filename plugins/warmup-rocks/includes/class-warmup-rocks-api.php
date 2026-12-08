<?php
/**
 * Remote API client.
 *
 * @package WarmupRocks
 */

defined( 'ABSPATH' ) || exit;

final class Warmup_Rocks_API {
	const OPTION_HOOK_URL = 'warmup_rocks_hook_url';

	/** Return a validated warmup.rocks hook URL, or an empty string. */
	public static function hook_url() {
		$url = (string) get_option( self::OPTION_HOOK_URL, '' );
		return self::validate_hook_url( $url ) ? $url : '';
	}

	/** Accept only HTTPS hook URLs on warmup.rocks. */
	public static function validate_hook_url( $url ) {
		$parts = wp_parse_url( esc_url_raw( trim( (string) $url ) ) );
		return isset( $parts['scheme'], $parts['host'], $parts['path'] )
			&& ! isset( $parts['user'], $parts['pass'], $parts['port'], $parts['query'], $parts['fragment'] )
			&& 'https' === strtolower( $parts['scheme'] )
			&& 'warmup.rocks' === strtolower( $parts['host'] )
			&& 1 === preg_match( '#^/api/hooks/[A-Za-z0-9_-]{20,}$#', $parts['path'] );
	}

	/** Redeem a short-lived browser connection code. */
	public static function exchange_connect_code( $code ) {
		$response = wp_remote_post(
			'https://warmup.rocks/api/wordpress-connect/exchange',
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
				'body'        => wp_json_encode( array( 'code' => sanitize_text_field( $code ), 'site_url' => home_url( '/' ) ) ),
			)
		);
		return self::decode( $response );
	}

	/** Trigger a warming run. */
	public static function trigger( $reason = 'wordpress-change' ) {
		$url = self::hook_url();
		if ( ! $url ) {
			return new WP_Error( 'warmup_not_connected', __( 'Connect the plugin to warmup.rocks first.', 'warmup-rocks' ) );
		}

		$response = wp_remote_post(
			$url,
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'headers'     => array(
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				),
				'body'        => wp_json_encode(
					array(
						'source'    => 'wordpress',
						'reason'    => sanitize_key( $reason ),
						'version'   => WARMUP_ROCKS_VERSION,
						'site_url'  => home_url( '/' ),
						'sitemaps'  => Warmup_Rocks_Plugin::detected_sitemaps(),
					)
				),
			)
		);

		return self::decode( $response );
	}

	/** Fetch project and latest-run status. */
	public static function status() {
		$url = self::hook_url();
		if ( ! $url ) {
			return new WP_Error( 'warmup_not_connected', __( 'Connect the plugin to warmup.rocks first.', 'warmup-rocks' ) );
		}
		$response = wp_remote_get(
			trailingslashit( $url ) . 'status',
			array(
				'timeout'     => 12,
				'redirection' => 0,
				'headers'     => array( 'Accept' => 'application/json' ),
			)
		);
		return self::decode( $response );
	}

	/** Decode a JSON API response with useful WordPress errors. */
	private static function decode( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
			$message = is_array( $data ) && ! empty( $data['error'] ) ? $data['error'] : __( 'warmup.rocks could not be reached.', 'warmup-rocks' );
			return new WP_Error( 'warmup_api_error', sanitize_text_field( $message ), array( 'status' => $code ) );
		}
		return $data;
	}
}
