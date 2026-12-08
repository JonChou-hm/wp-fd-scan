<?php

namespace Neuroon\Connector\Identity;

use Neuroon\Connector\Support\OriginGuard;
use Neuroon\Connector\Support\ResponseHeaders;

defined( 'ABSPATH' ) || exit;

final class VisitorEndpoint {
	public const ACTION = 'neuroon_visitor';
	public const IP_MAX = 300;
	public const WINDOW = 60;

	private $cookie;
	private $headers;

	public function __construct( VisitorCookie $cookie, ResponseHeaders $headers ) {
		$this->cookie  = $cookie;
		$this->headers = $headers;
	}

	public function boot(): void {
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle' ) );
	}

	public function handle(): void {
		$this->headers->status( $this->respond() );
		exit;
	}

	public function respond(): int {
		if ( 'GET' !== OriginGuard::method() ) {
			return 405;
		}
		if ( ! OriginGuard::is_allowed_request() ) {
			return 403;
		}
		if ( ! OriginGuard::consume( 'neuroon_visitor_rl_', self::IP_MAX, self::WINDOW ) ) {
			$this->headers->send( 'Retry-After: ' . self::WINDOW );
			return 429;
		}
		$this->headers->send( 'Cache-Control: no-store, no-cache, must-revalidate' );
		$this->headers->send( 'Pragma: no-cache' );
		if ( $this->cookie->allowed() ) {
			$this->cookie->issue_if_allowed();
		}
		return 204;
	}
}
