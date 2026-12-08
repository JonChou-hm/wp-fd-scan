<?php

namespace Neuroon\Connector\Connect;

use Neuroon\Connector\Identity\CookieJar;
use Neuroon\Connector\Support\ResponseHeaders;

defined( 'ABSPATH' ) || exit;

final class Browser {
	private $cookies;
	private $headers;

	public function __construct( CookieJar $cookies, ResponseHeaders $headers ) {
		$this->cookies = $cookies;
		$this->headers = $headers;
	}

	public function can_send(): bool {
		return $this->cookies->can_send();
	}

	public function set_link( string $value, int $expires ): void {
		$this->cookies->set( Module::COOKIE, $value, Module::cookie_options( $expires ) );
	}

	public function clear_link(): void {
		$this->set_link( '', time() - 3600 );
	}

	public function link_cookie(): string {
		return isset( $_COOKIE[ Module::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ Module::COOKIE ] ) ) : '';
	}

	public function no_referrer(): void {
		$this->headers->send( 'Referrer-Policy: no-referrer' );
	}
}
