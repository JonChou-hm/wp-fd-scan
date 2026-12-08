<?php

namespace Neuroon\Connector\Identity;

defined( 'ABSPATH' ) || exit;

final class PhpCookieJar implements CookieJar {
	public function can_send(): bool {
		return ! headers_sent();
	}

	public function set( string $name, string $value, array $options ): void {
		setcookie( $name, $value, $options );
	}
}
