<?php
/**
 * No-op turn progress emitter.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Default no-op emitter (retrocompatible).
 */
final class Kinedio_Turn_Emitter_Noop implements Kinedio_Turn_Emitter {

	/**
	 * Emit a turn progress event (no-op).
	 *
	 * @param string              $type Event type.
	 * @param array<string,mixed> $data Payload.
	 * @return void
	 */
	public function emit( $type, array $data ) {}

	/**
	 * Tear down transport state when the turn ends (no-op).
	 *
	 * @return void
	 */
	public function finish() {}
}
