<?php
/**
 * Turn progress emitter contract.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Emitter contract: loop emits machine-readable steps; transport is pluggable.
 */
interface Kinedio_Turn_Emitter {

	/**
	 * Emit a turn progress event.
	 *
	 * @param string              $type Event type (start, thinking, tool, tool_done, …).
	 * @param array<string,mixed> $data Whitelisted payload fields only.
	 * @return void
	 */
	public function emit( $type, array $data );

	/**
	 * Tear down transport state when the turn ends.
	 *
	 * @return void
	 */
	public function finish();
}
