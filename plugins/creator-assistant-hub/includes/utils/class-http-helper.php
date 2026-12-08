<?php
/**
 * Http_Helper.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Utils;

use CreatorAssistantHub\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A utility class providing various static methods for locale handling, asynchronous requests,
 * and access token management.
 */
abstract class Http_Helper {
	/**
	 * Determines whether SSL verification is required.
	 *
	 * @return bool returns true if SSL verification is required, false if in development mode
	 */
	private static function is_ssl_verify(): bool {
		return ! CREATOR_ASSISTANT_HUB_IS_DEV;
	}

	/**
	 * Sends an asynchronous POST request to a specified URL with the given data and headers.
	 *
	 * @param string $url The target URL to which the POST request will be sent.
	 * @param array  $data An associative array containing the data to be sent in the body of the POST request.
	 * @param array  $headers Optional. An associative array of headers to include in the request. Defaults to an empty array.
	 *
	 * @return void This method does not return a value.
	 */
	public static function async_post_request( string $url, array $data, array $headers = array() ): void {
		$parsed_url = wp_parse_url( $url );

		if ( ! $parsed_url || ! isset( $parsed_url['host'] ) ) {
			return;
		}

		$context = stream_context_create(
			array(
				'ssl' => array(
					'verify_peer'      => self::is_ssl_verify(),
					'verify_peer_name' => self::is_ssl_verify(),
				),
			)
		);

		$scheme = 'https' === $parsed_url['scheme'] ? 'ssl://' : '';
		$port   = $parsed_url['port'] ?? ( 'https' === $parsed_url['scheme'] ? 443 : 80 );

		$fp = stream_socket_client(
			$scheme . $parsed_url['host'] . ':' . $port,
			$error_code,
			$error_message,
			1,
			STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT,
			$context
		);

		if ( ! $fp ) {
			Plugin::log( "async_post_request failed: {$error_message} ({$error_code})" );

			return;
		}

		stream_set_blocking( $fp, false );

		$path = $parsed_url['path'] ?? '/';
		if ( ! empty( $parsed_url['query'] ) ) {
			$path .= '?' . $parsed_url['query'];
		}

		$body = wp_json_encode( $data );

		$request  = "POST {$path} HTTP/1.1\r\n";
		$request .= "Host: {$parsed_url['host']}\r\n";
		$request .= "Content-Type: application/json\r\n";

		foreach ( $headers as $key => $value ) {
			// Sanitize key and value to prevent CRLF injection / header splitting.
			$key      = str_replace( array( "\r", "\n" ), '', (string) $key );
			$value    = str_replace( array( "\r", "\n" ), '', (string) $value );
			$request .= "{$key}: {$value}\r\n";
		}

		$request .= 'Content-Length: ' . strlen( $body ) . "\r\n";
		$request .= "Connection: Close\r\n\r\n";
		$request .= $body;

		fwrite( $fp, $request ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_fwrite -- raw TCP socket, not a filesystem write.
		fclose( $fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closing a socket stream, not a file.
	}
}
