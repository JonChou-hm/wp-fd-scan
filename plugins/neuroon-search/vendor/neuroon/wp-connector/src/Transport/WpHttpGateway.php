<?php

namespace Neuroon\Connector\Transport;

defined( 'ABSPATH' ) || exit;

final class WpHttpGateway implements HttpGateway {
	public function request( string $method, string $url, array $headers, ?string $body, int $timeout ): Response {
		$args = array(
			'method'      => $method,
			'headers'     => $headers,
			'timeout'     => $timeout,
			'redirection' => 0,
			'sslverify'   => true,
		);
		if ( null !== $body ) {
			$args['body'] = $body;
		}
		$result = wp_remote_request( $url, $args );
		if ( is_wp_error( $result ) ) {
			return new Response( 0, null, true );
		}
		$decoded = json_decode( (string) wp_remote_retrieve_body( $result ), true );
		return new Response( (int) wp_remote_retrieve_response_code( $result ), is_array( $decoded ) ? $decoded : null );
	}
}
