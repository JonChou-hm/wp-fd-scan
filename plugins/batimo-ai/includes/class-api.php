<?php
/**
 * HTTP client for Batimo API.
 *
 * @package Batimo_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Batimo_Api
 */
class Batimo_Api {

	/**
	 * Check connection status with Batimo.
	 *
	 * @return string 'connected' | 'disconnected' | 'error'
	 */
	public static function check_status() {
		Batimo_Logger::debug( 'API', 'Checking connection status', array( 'url' => BATIMO_API_BASE . '/wordpress/status' ) );

		$response = wp_remote_get(
			BATIMO_API_BASE . '/wordpress/status',
			array(
				'timeout' => 15,
				'headers' => self::auth_headers(),
			)
		);

		if ( is_wp_error( $response ) ) {
			Batimo_Logger::error( 'API', 'Status check failed (WP_Error)', array( 'error' => $response->get_error_message() ) );
			return 'error';
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			Batimo_Logger::error( 'API', 'Status check failed (HTTP)', array( 'http_code' => $code ) );
			return 'error';
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) || ! isset( $body['status'] ) ) {
			Batimo_Logger::error( 'API', 'Status check failed (invalid body)', array( 'body' => wp_remote_retrieve_body( $response ) ) );
			return 'error';
		}

		$status = sanitize_text_field( $body['status'] );
		Batimo_Logger::info( 'API', 'Status check result: ' . $status );
		return $status;
	}

	/**
	 * Connect site to Batimo.
	 *
	 * @param string $token         The connection token from Batimo dashboard.
	 * @param string $site_url      The site URL.
	 * @param string $generated_key The generated API key.
	 * @param string $rest_api_url  The REST API base URL.
	 * @return array|WP_Error Response body or WP_Error.
	 */
	public static function connect( $token, $site_url, $generated_key, $rest_api_url ) {
		Batimo_Logger::info( 'API', 'Connecting to Batimo', array( 'site_url' => $site_url, 'rest_api_url' => $rest_api_url ) );

		$response = wp_remote_post(
			BATIMO_API_BASE . '/wordpress/connect',
			array(
				'timeout' => 30,
				'headers' => array(
					'Content-Type' => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'token'         => $token,
						'site_url'      => $site_url,
						'generated_key' => $generated_key,
						'rest_api_url'  => $rest_api_url,
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			$message = isset( $body['message'] ) ? sanitize_text_field( $body['message'] ) : __( 'Connection failed.', 'batimo-ai' );
			Batimo_Logger::error( 'API', 'Connect failed', array( 'http_code' => $code, 'message' => $message ) );
			return new WP_Error( 'batimo_connect_failed', $message, array( 'status' => $code ) );
		}

		Batimo_Logger::info( 'API', 'Connected successfully', array( 'http_code' => $code ) );
		return is_array( $body ) ? $body : array();
	}

	/**
	 * Get channel list.
	 *
	 * @return array|WP_Error
	 */
	public static function get_channels() {
		$cached = get_transient( 'batimo_channel_list' );
		if ( false !== $cached ) {
			Batimo_Logger::debug( 'API', 'Returning cached channels' );
			return $cached;
		}

		Batimo_Logger::debug( 'API', 'Fetching channels from Batimo' );

		$response = wp_remote_get(
			BATIMO_API_BASE . '/wordpress/channels',
			array(
				'timeout' => 15,
				'headers' => self::auth_headers(),
				'body'   => array(
					'type' => 'webchat',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return new WP_Error( 'batimo_channels_failed', __( 'Failed to retrieve channels.', 'batimo-ai' ) );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) ) {
			return new WP_Error( 'batimo_channels_invalid', __( 'Invalid channel response.', 'batimo-ai' ) );
		}

		// Cache for 5 minutes.
		set_transient( 'batimo_channel_list', $body, 5 * MINUTE_IN_SECONDS );

		return $body;
	}

	/**
	 * Get webchat script for a channel.
	 *
	 * @param string $channel_id The channel ID.
	 * @return string|WP_Error The script tag or WP_Error.
	 */
	public static function get_webchat_script( $channel_id ) {
		$transient_key = 'batimo_webchat_script_' . md5( $channel_id );
		$cached        = get_transient( $transient_key );

		if ( false !== $cached ) {
			Batimo_Logger::debug( 'WEBCHAT', 'Returning cached webchat script' );
			return $cached;
		}

		Batimo_Logger::debug( 'WEBCHAT', 'Fetching webchat script', array( 'channel_id' => $channel_id ) );

		$response = wp_remote_get(
			add_query_arg( 'channel_id', rawurlencode( $channel_id ), BATIMO_API_BASE . '/wordpress/webchat-script' ),
			array(
				'timeout' => 15,
				'headers' => self::auth_headers(),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return new WP_Error( 'batimo_script_failed', __( 'Failed to retrieve webchat script.', 'batimo-ai' ) );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) || ! isset( $body['data']['script'] ) ) {
			return new WP_Error( 'batimo_script_invalid', __( 'Invalid webchat script response.', 'batimo-ai' ) );
		}

		$script = $body['data']['script'];

		// Cache for 1 hour.
		set_transient( $transient_key, $script, HOUR_IN_SECONDS );

		return $script;
	}

	/**
	 * Build auth headers using stored key.
	 *
	 * @return array
	 */
	private static function auth_headers() {
		$key = get_option( 'batimo_api_key', '' );
		if ( empty( $key ) ) {
			return array();
		}
		return array(
			'Authorization' => 'Bearer ' . $key,
		);
	}
}
