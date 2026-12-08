<?php
/**
 * REST route for "Test connection".
 *
 * @package TagDuck
 */

namespace TagDuck\Rest;

use TagDuck\Access;
use TagDuck\Connection\ConnectionTester;
use TagDuck\Features;
use TagDuck\Limits;

defined( 'ABSPATH' ) || exit;

/**
 * POST tagduck/v1/connection/test (administrators) and POST tagduck/v1/connection/refresh (everyone who may use
 * TagDuck). Cookie auth + the standard REST nonce (X-WP-Nonce); the API key never reaches the browser.
 */
class ConnectionController {

	/** A `/me` answer younger than this many seconds is reused by the refresh route (throttle). */
	public const REFRESH_MAX_AGE = 15;

	/**
	 * Constructor.
	 *
	 * @param ConnectionTester|null $tester Tester.
	 */
	public function __construct( private ?ConnectionTester $tester = null ) {
		$this->tester = $tester ?? new ConnectionTester();
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			'tagduck/v1',
			'/connection/test',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
		register_rest_route(
			'tagduck/v1',
			'/connection/refresh',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'refresh' ),
				'permission_callback' => array( $this, 'can_use' ),
			)
		);
	}

	/**
	 * Permission check of the refresh route.
	 *
	 * @return bool
	 */
	public function can_use(): bool {
		return current_user_can( Access::CAP );
	}

	/**
	 * Refreshes the cached `/me` (at most one API call per REFRESH_MAX_AGE seconds) and returns only what the
	 * Start dialog and the import screen show: the quota numbers and the text limits. An error returns
	 * `{ ok: false }` without details: the dialogs just hide the quota line.
	 *
	 * @return \WP_REST_Response
	 */
	public function refresh(): \WP_REST_Response {
		$result = $this->tester->fresh( self::REFRESH_MAX_AGE );
		if ( empty( $result['ok'] ) || ! isset( $result['data'] ) || ! is_array( $result['data'] ) ) {
			return rest_ensure_response( array( 'ok' => false ) );
		}
		$data = $result['data'];
		$num  = static fn( $value ): ?int => is_numeric( $value ) ? (int) $value : null;

		return rest_ensure_response(
			array(
				'ok'       => true,
				'quota'    => array(
					'available' => $num( $data['available'] ?? null ),
					'monthly'   => $num( $data['monthlyQuotaRemaining'] ?? null ),
					'credits'   => $num( $data['creditBalance'] ?? null ),
				),
				'limits'   => Limits::from_payload( $result ),
				'features' => array( 'perImageContext' => Features::per_image_context_from_payload( $result ) ),
			)
		);
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Runs the connection test.
	 *
	 * @return \WP_REST_Response
	 */
	public function handle(): \WP_REST_Response {
		return rest_ensure_response( $this->tester->test() );
	}
}
