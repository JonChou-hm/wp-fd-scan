<?php
/**
 * Client for Boorsuc AI Proxy (keys stay on your server).
 *
 * @package BoorsucSEO
 */

namespace BoorsucSEO;

defined( 'ABSPATH' ) || exit;

final class Ai_Proxy {

	public static function is_configured(): bool {
		$url = Settings::get_ai_proxy_url();
		if ( '' === $url ) {
			return false;
		}
		// Public Boorsuc endpoint: URL alone is enough (no shared secret in the free plugin).
		if ( Settings::is_default_public_proxy() ) {
			return true;
		}
		// Self-hosted proxies still require a secret via Settings or wp-config.
		return '' !== Settings::get_ai_proxy_secret();
	}

	/**
	 * @param array<int, array<string, mixed>> $messages
	 * @return array{ok:bool,response?:array<string,mixed>,http_code?:int,message?:string,timed_out?:bool,raw?:string}
	 */
	public static function chat( string $model, array $messages, float $temperature = 0.6, int $timeout = 60 ): array {
		$base   = Settings::get_ai_proxy_url();
		$secret = Settings::get_ai_proxy_secret();
		if ( '' === $base || ( ! Settings::is_default_public_proxy() && '' === $secret ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'AI proxy is not configured.', 'boorsuc-seo' ),
			);
		}

		$headers = array(
			'Content-Type' => 'application/json',
		);
		if ( '' !== $secret ) {
			$headers['X-Boorsuc-Proxy-Secret'] = $secret;
		}

		$response = wp_remote_post(
			trailingslashit( $base ) . 'v1/chat',
			array(
				'timeout' => $timeout,
				'headers' => $headers,
				'body'    => wp_json_encode(
					array(
						'product'     => 'boorsuc-seo',
						'site_url'    => home_url( '/' ),
						'model'       => $model,
						'messages'    => $messages,
						'temperature' => $temperature,
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$msg   = $response->get_error_message();
			$timed = false !== stripos( $msg, 'timed out' ) || false !== stripos( $msg, 'cURL error 28' );
			return array(
				'ok'        => false,
				'message'   => $msg,
				'timed_out' => $timed,
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		if ( $code < 200 || $code >= 300 || ! is_array( $data ) ) {
			$detail = is_array( $data ) && isset( $data['message'] )
				? (string) $data['message']
				: ( is_array( $data ) && isset( $data['error']['message'] )
					? (string) $data['error']['message']
					: sprintf( 'HTTP %d', $code ) );
			return array(
				'ok'        => false,
				'http_code' => $code,
				'message'   => $detail,
				'raw'       => $raw,
			);
		}

		return array(
			'ok'        => true,
			'http_code' => $code,
			'response'  => $data,
			'raw'       => $raw,
		);
	}
}
