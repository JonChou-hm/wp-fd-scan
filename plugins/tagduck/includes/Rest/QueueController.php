<?php
/**
 * REST routes of the queue panel.
 *
 * @package TagDuck
 */

namespace TagDuck\Rest;

use TagDuck\Access;
use TagDuck\Admin\BulkAction;
use TagDuck\Queue\Gates;
use TagDuck\Queue\Manager;
use TagDuck\Queue\Poller;
use TagDuck\Queue\Runtime;
use TagDuck\Queue\StartSelection;

defined( 'ABSPATH' ) || exit;

/**
 * Routes `tagduck/v1/queue/{status,pause,resume,cancel,start-token}`. Cookie auth + the standard
 * REST nonce (X-WP-Nonce); anyone who may use TagDuck (Access::CAP) may read the status and cancel their own
 * images; pause, resume and cancelling everyone's images need `edit_others_posts`. Responses never contain the API key or key details for non-admins.
 */
class QueueController {

	/**
	 * Manager (built lazily so registering routes costs nothing).
	 *
	 * @var Manager|null
	 */
	private ?Manager $manager;

	/**
	 * Gates (built lazily).
	 *
	 * @var Gates|null
	 */
	private ?Gates $gates;

	/**
	 * Poller used for live refreshes (built lazily).
	 *
	 * @var Poller|null
	 */
	private ?Poller $poller;

	/** Most images one hand-over to the Start dialog may carry (a grid selection can be large). */
	public const MAX_START_IDS = 1000;

	/**
	 * Constructor.
	 *
	 * @param Manager|null $manager Queue manager.
	 * @param Gates|null   $gates   Global gates.
	 * @param Poller|null  $poller  Poller for live refreshes.
	 */
	public function __construct( ?Manager $manager = null, ?Gates $gates = null, ?Poller $poller = null ) {
		$this->manager = $manager;
		$this->gates   = $gates;
		$this->poller  = $poller;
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
		$routes = array(
			'status'      => array( \WP_REST_Server::READABLE, 'status' ),
			'refresh'     => array( \WP_REST_Server::CREATABLE, 'refresh' ),
			'pause'       => array( \WP_REST_Server::CREATABLE, 'pause', 'can_control' ),
			'resume'      => array( \WP_REST_Server::CREATABLE, 'resume', 'can_control' ),
			'cancel'      => array( \WP_REST_Server::CREATABLE, 'cancel' ),
			'start-token' => array( \WP_REST_Server::CREATABLE, 'start_token' ),
		);
		foreach ( $routes as $route => $config ) {
			register_rest_route(
				'tagduck/v1',
				'/queue/' . $route,
				array(
					'methods'             => $config[0],
					'callback'            => array( $this, $config[1] ),
					'permission_callback' => array( $this, $config[2] ?? 'can_use' ),
				)
			);
		}
	}

	/**
	 * Permission check.
	 *
	 * @return bool
	 */
	public function can_use(): bool {
		return current_user_can( Access::CAP );
	}

	/**
	 * Permission check for pause and resume, which act on the whole site queue.
	 *
	 * @return bool
	 */
	public function can_control(): bool {
		return current_user_can( Access::CAP ) && Access::can_control_queue();
	}

	/**
	 * Current status.
	 *
	 * @return \WP_REST_Response
	 */
	public function status(): \WP_REST_Response {
		return $this->respond();
	}

	/**
	 * Live poll while the queue panel is open: collects the results of submitted jobs whose stored state is older than
	 * TagDuck's `pollAfterSeconds` (throttled and locked per job on the server), then returns the status.
	 *
	 * @return \WP_REST_Response
	 */
	public function refresh(): \WP_REST_Response {
		if ( null === $this->poller ) {
			$this->poller = new Poller( new Runtime() );
		}
		$this->poller->refresh_active();

		return $this->respond();
	}

	/**
	 * Pauses the dispatcher.
	 *
	 * @return \WP_REST_Response
	 */
	public function pause(): \WP_REST_Response {
		$this->manager()->pause();

		return $this->respond();
	}

	/**
	 * Resumes.
	 *
	 * @return \WP_REST_Response
	 */
	public function resume(): \WP_REST_Response {
		$this->manager()->resume();

		return $this->respond();
	}

	/**
	 * Cancels everything for people who control the queue, otherwise only the caller's own images.
	 *
	 * @return \WP_REST_Response
	 */
	public function cancel(): \WP_REST_Response {
		$this->manager()->cancel_all( Access::can_control_queue() ? null : get_current_user_id() );

		return $this->respond();
	}

	/**
	 * Hands images chosen in the Media Library grid (or the single-image panel) to the Start dialog:
	 * the same hand-over as the list-view bulk action. Nothing is queued here. Images the user may
	 * not edit are left out (the dialog would drop them anyway); the rest of the checks (type, size,
	 * state) happen when the batch is started, exactly as for the bulk action.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function start_token( $request ) {
		$raw = $request->get_param( 'ids' );
		if ( ! is_array( $raw ) || array() === $raw ) {
			return $this->invalid( 'ids' );
		}
		$ids = array();
		foreach ( $raw as $value ) {
			if ( ! is_int( $value ) && ! ( is_string( $value ) && ctype_digit( $value ) ) ) {
				return $this->invalid( 'ids' );
			}
			$ids[] = (int) $value;
		}
		$ids = array_values( array_unique( $ids ) );
		if ( count( $ids ) > self::MAX_START_IDS || min( $ids ) < 1 ) {
			return $this->invalid( 'ids' );
		}

		if ( '' !== $this->gates()->closed_reason() ) {
			return new \WP_Error(
				'tagduck_unavailable',
				current_user_can( 'manage_options' )
					? __( 'TagDuck cannot be used right now. See the notice at the top of the page and the TagDuck settings.', 'tagduck' )
					: __( 'TagDuck is not available right now. Ask a site administrator.', 'tagduck' ),
				array( 'status' => 409 )
			);
		}

		$allowed = array_values(
			array_filter(
				$ids,
				static fn( int $id ): bool => current_user_can( 'edit_post', $id )
			)
		);
		if ( array() === $allowed ) {
			return new \WP_Error( 'tagduck_forbidden', __( 'You are not allowed to edit these images.', 'tagduck' ), array( 'status' => 403 ) );
		}
		$token = StartSelection::store( get_current_user_id(), $allowed );

		return rest_ensure_response(
			array(
				'token'   => $token,
				'url'     => BulkAction::start_url( $token, 0 ),
				'total'   => count( $allowed ),
				'omitted' => count( $ids ) - count( $allowed ),
			)
		);
	}

	/**
	 * 400 for an invalid parameter.
	 *
	 * @param string $param Parameter name.
	 * @return \WP_Error
	 */
	private function invalid( string $param ): \WP_Error {
		return new \WP_Error(
			'tagduck_invalid_param',
			/* translators: %s: parameter name. */
			sprintf( __( 'Invalid value for "%s".', 'tagduck' ), $param ),
			array(
				'status' => 400,
				'param'  => $param,
			)
		);
	}

	/**
	 * Gates.
	 *
	 * @return Gates
	 */
	private function gates(): Gates {
		if ( null === $this->gates ) {
			$this->gates = new Gates();
		}

		return $this->gates;
	}

	/**
	 * The status payload.
	 *
	 * @return \WP_REST_Response
	 */
	private function respond(): \WP_REST_Response {
		return rest_ensure_response( $this->manager()->status( current_user_can( 'manage_options' ) ) );
	}

	/**
	 * Manager.
	 *
	 * @return Manager
	 */
	private function manager(): Manager {
		if ( null === $this->manager ) {
			$this->manager = new Manager();
		}

		return $this->manager;
	}
}
