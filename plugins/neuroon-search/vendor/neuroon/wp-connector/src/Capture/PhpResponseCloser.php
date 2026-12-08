<?php

namespace Neuroon\Connector\Capture;

defined( 'ABSPATH' ) || exit;

final class PhpResponseCloser implements ResponseCloser {
	public function close(): bool {
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			ignore_user_abort( true );
			fastcgi_finish_request();
			return true;
		}
		if ( function_exists( 'litespeed_finish_request' ) ) {
			ignore_user_abort( true );
			litespeed_finish_request();
			return true;
		}
		return false;
	}
}
