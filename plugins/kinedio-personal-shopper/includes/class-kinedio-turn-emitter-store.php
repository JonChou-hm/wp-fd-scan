<?php
/**
 * Transient-backed turn progress emitter for AJAX polling.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Persist progress in a short-lived transient for AJAX polling.
 */
final class Kinedio_Turn_Emitter_Store implements Kinedio_Turn_Emitter {

	/**
	 * Client turn token for transient storage.
	 *
	 * @var string
	 */
	private $token;

	/**
	 * Constructor.
	 *
	 * @param string $client_turn_token Sanitized client token.
	 */
	public function __construct( $client_turn_token ) {
		$this->token = Kinedio_Turn_Progress::sanitize_client_token( $client_turn_token );
	}

	/**
	 * Emit a turn progress event into the transient store.
	 *
	 * @param string              $type Event type.
	 * @param array<string,mixed> $data Payload.
	 * @return void
	 */
	public function emit( $type, array $data ) {
		if ( '' === $this->token ) {
			return;
		}

		$key     = Kinedio_Turn_Progress::transient_key( $this->token );
		$type    = sanitize_key( (string) $type );
		$current = get_transient( $key );
		$current = is_array( $current ) ? $current : array();
		$event   = Kinedio_Turn_Progress::sanitize_event( $type, $data );

		if ( Kinedio_Turn_Progress::should_pin_event_type( $type ) ) {
			$event['pinned_until'] = time() + Kinedio_Turn_Progress::tool_pin_seconds();
			unset( $event['pending'] );
			set_transient( $key, $event, Kinedio_Turn_Progress::TRANSIENT_TTL );
			return;
		}

		if ( 'thinking' === $type && Kinedio_Turn_Progress::is_state_pinned( $current ) ) {
			$current['pending'] = $event;
			set_transient( $key, $current, Kinedio_Turn_Progress::TRANSIENT_TTL );
			return;
		}

		set_transient( $key, $event, Kinedio_Turn_Progress::TRANSIENT_TTL );
	}

	/**
	 * Tear down transport state when the turn ends.
	 *
	 * @return void
	 */
	public function finish() {
		Kinedio_Turn_Progress::delete_state( $this->token );
	}
}
