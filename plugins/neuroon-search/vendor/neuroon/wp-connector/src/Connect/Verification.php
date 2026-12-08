<?php

namespace Neuroon\Connector\Connect;

use Neuroon\Connector\Support\OriginGuard;

defined( 'ABSPATH' ) || exit;

final class Verification {
	private const LIMIT  = 30;
	private const WINDOW = 60;

	private $pending;

	public function __construct( PendingRequest $pending ) {
		$this->pending = $pending;
	}

	public function register(): void {
		register_rest_route(
			'neuroon/v1',
			'/connect/verify',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'answer' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public function answer( $request ): \WP_REST_Response {
		if ( ! OriginGuard::consume( 'connect-verify', self::LIMIT, self::WINDOW ) ) {
			return new \WP_REST_Response( null, 429 );
		}
		$pending   = $this->pending->load();
		$params    = $request->get_json_params();
		$challenge = is_array( $params ) && isset( $params['challenge'] ) && is_string( $params['challenge'] ) ? $params['challenge'] : '';
		if ( null === $pending || '' === $challenge || ! hash_equals( (string) $pending['challenge'], $challenge ) ) {
			return new \WP_REST_Response( null, 404 );
		}
		return new \WP_REST_Response( array( 'response' => $pending['verification_response'] ), 200 );
	}
}
