<?php
/**
 * OAuth access-token renewal.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Auth;

use RuntimeException;
use IaraNativeAISocialMediaAutoPoster\Support\Http;
use IaraNativeAISocialMediaAutoPoster\Support\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class AccessTokens {
	/**
	 * Return a usable access token and refresh it where the provider supports refresh tokens.
	 *
	 * @param string $network Network key.
	 * @return string
	 */
	public static function get( $network ) {
		$data = ConnectionStore::get( $network );
		if ( empty( $data['access_token'] ) ) {
			throw new RuntimeException( __( 'The social account is not connected. Reconnect it in Settings > Iara Native AI Social Media Auto Poster.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}
		$expires = isset( $data['expires_at'] ) ? (int) $data['expires_at'] : 0;
		if ( ! $expires || $expires > time() + 300 ) {
			return (string) $data['access_token'];
		}

		switch ( $network ) {
			case 'threads':
				return self::refresh_threads( $data );
			case 'pinterest':
				return self::refresh_pinterest( $data );
			case 'tumblr':
				return self::refresh_tumblr( $data );
			case 'linkedin':
				return self::refresh_linkedin( $data );
			case 'x':
				return self::refresh_x( $data );
			default:
				throw new RuntimeException( __( 'The social authorization has expired. Reconnect the account in Settings > Iara Native AI Social Media Auto Poster.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}
	}

	/** @param array $data Connection. @return string */
	private static function refresh_x( $data ) {
		$settings = Settings::all();
		$secret   = Settings::secret( 'x_client_secret' );
		if ( empty( $data['refresh_token'] ) || empty( $settings['x_client_id'] ) || '' === $secret ) {
			throw new RuntimeException( __( 'X authorization cannot be refreshed. Reconnect X in Iara settings.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is data and must be escaped only when rendered.
		}
		$response = Http::request(
			'POST',
			'https://api.x.com/2/oauth2/token',
			array(
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode( $settings['x_client_id'] . ':' . $secret ),
					'Content-Type'  => 'application/x-www-form-urlencoded',
				),
				'body' => array(
					'grant_type'    => 'refresh_token',
					'refresh_token' => $data['refresh_token'],
				),
			)
		);
		return self::store_refreshed( 'x', $data, $response['body'] );
	}

	/** @param array $data Connection. @return string */
	private static function refresh_linkedin( $data ) {
		$settings = Settings::all();
		$secret   = Settings::secret( 'linkedin_client_secret' );
		if ( empty( $data['refresh_token'] ) || empty( $settings['linkedin_client_id'] ) || '' === $secret ) {
			throw new RuntimeException( __( 'The LinkedIn access token expired. Reconnect LinkedIn in Settings > Iara Native AI Social Media Auto Poster.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}
		$response = Http::request(
			'POST',
			'https://www.linkedin.com/oauth/v2/accessToken',
			array(
				'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
				'body'    => array(
					'grant_type'    => 'refresh_token',
					'refresh_token' => $data['refresh_token'],
					'client_id'     => $settings['linkedin_client_id'],
					'client_secret' => $secret,
				),
			)
		);
		return self::store_refreshed( 'linkedin', $data, $response['body'] );
	}

	/** @param array $data Connection. @return string */
	private static function refresh_threads( $data ) {
		if ( empty( $data['access_token'] ) ) {
			throw new RuntimeException( __( 'Threads authorization must be renewed.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}
		$response = Http::request(
			'GET',
			add_query_arg(
				array(
					'grant_type'   => 'th_refresh_token',
					'access_token' => $data['access_token'],
				),
				'https://graph.threads.net/refresh_access_token'
			)
		);
		return self::store_refreshed( 'threads', $data, $response['body'] );
	}

	/** @param array $data Connection. @return string */
	private static function refresh_pinterest( $data ) {
		$settings = Settings::all();
		$secret   = Settings::secret( 'pinterest_app_secret' );
		if ( empty( $data['refresh_token'] ) || empty( $settings['pinterest_app_id'] ) || '' === $secret ) {
			throw new RuntimeException( __( 'Pinterest authorization must be renewed.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}
		$response = Http::request(
			'POST',
			'https://api.pinterest.com/v5/oauth/token',
			array(
				'headers' => array(
					'Authorization' => 'Basic ' . base64_encode( $settings['pinterest_app_id'] . ':' . $secret ),
					'Content-Type'  => 'application/x-www-form-urlencoded',
				),
				'body' => array(
					'grant_type'    => 'refresh_token',
					'refresh_token' => $data['refresh_token'],
				),
			)
		);
		return self::store_refreshed( 'pinterest', $data, $response['body'] );
	}

	/** @param array $data Connection. @return string */
	private static function refresh_tumblr( $data ) {
		$settings = Settings::all();
		$secret   = Settings::secret( 'tumblr_consumer_secret' );
		if ( empty( $data['refresh_token'] ) || empty( $settings['tumblr_consumer_key'] ) || '' === $secret ) {
			throw new RuntimeException( __( 'Tumblr authorization must be renewed.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}
		$response = Http::request(
			'POST',
			'https://api.tumblr.com/v2/oauth2/token',
			array(
				'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
				'body' => array(
					'grant_type'    => 'refresh_token',
					'refresh_token' => $data['refresh_token'],
					'client_id'     => $settings['tumblr_consumer_key'],
					'client_secret' => $secret,
				),
			)
		);
		return self::store_refreshed( 'tumblr', $data, $response['body'] );
	}

	/** @param string $network Network. @param array $old Existing. @param array $body Token body. @return string */
	private static function store_refreshed( $network, $old, $body ) {
		if ( empty( $body['access_token'] ) ) {
			throw new RuntimeException( __( 'The provider did not return a refreshed access token.', 'iara-native-ai-social-media-auto-poster' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data; escape only when rendering in HTML.
		}
		$new = array(
			'access_token' => (string) $body['access_token'],
			'expires_at'   => time() + ( isset( $body['expires_in'] ) ? max( 60, (int) $body['expires_in'] ) : HOUR_IN_SECONDS ),
		);
		$new['refresh_token'] = ! empty( $body['refresh_token'] ) ? (string) $body['refresh_token'] : ( isset( $old['refresh_token'] ) ? (string) $old['refresh_token'] : '' );
		ConnectionStore::save( $network, $new );
		return $new['access_token'];
	}
}
