<?php

namespace Neuroon\Connector\Support;

defined( 'ABSPATH' ) || exit;

final class PhpResponseHeaders implements ResponseHeaders {
	public function send( string $line ): void {
		if ( ! headers_sent() ) {
			header( $line );
		}
	}

	public function status( int $code ): void {
		status_header( $code );
	}
}
