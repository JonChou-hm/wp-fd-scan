<?php
/**
 * Pause state of the dispatcher.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

use TagDuck\Options;

defined( 'ABSPATH' ) || exit;

/**
 * A pause (manual, quota or a plugin-level error) stops ONLY the dispatcher,
 * and only the creation of NEW jobs (a job already in `creating` is still sent,
 * and the stall rule keeps running): the uploader finishes its current job and the poller keeps collecting
 * results. Global hard stops (rejected key, blocked client) are not pauses,
 * see Gates.
 */
class Pause {

	public const MANUAL = 'manual';
	public const QUOTA  = 'quota';
	public const ERROR  = 'error';

	/**
	 * Current pause.
	 *
	 * @return array{reason:string,at:int,available:int|null,totalRemaining:int|null,message:string}|null
	 */
	public function get(): ?array {
		$raw = get_option( Options::PAUSED, array() );
		if ( ! is_array( $raw ) || ! isset( $raw['reason'] ) || ! in_array( $raw['reason'], array( self::MANUAL, self::QUOTA, self::ERROR ), true ) ) {
			return null;
		}

		return array(
			'reason'         => (string) $raw['reason'],
			'at'             => isset( $raw['at'] ) && is_numeric( $raw['at'] ) ? (int) $raw['at'] : 0,
			'available'      => isset( $raw['available'] ) && is_numeric( $raw['available'] ) ? (int) $raw['available'] : null,
			'totalRemaining' => isset( $raw['totalRemaining'] ) && is_numeric( $raw['totalRemaining'] ) ? (int) $raw['totalRemaining'] : null,
			'message'        => isset( $raw['message'] ) && is_string( $raw['message'] ) ? $raw['message'] : '',
		);
	}

	/**
	 * Whether the dispatcher is paused.
	 *
	 * @return bool
	 */
	public function is_paused(): bool {
		return null !== $this->get();
	}

	/**
	 * Pauses. An existing pause is kept (its reason is the first cause).
	 *
	 * @param string   $reason         MANUAL, QUOTA or ERROR.
	 * @param int|null $available      Images available at that moment (quota pause).
	 * @param int|null $total_remaining Images remaining in the quota (quota pause).
	 * @param string   $message        Readable detail (error pause).
	 * @param int      $now            Current time.
	 * @return void
	 */
	public function pause( string $reason, ?int $available = null, ?int $total_remaining = null, string $message = '', ?int $now = null ): void {
		if ( $this->is_paused() ) {
			return;
		}
		update_option(
			Options::PAUSED,
			array(
				'reason'         => $reason,
				'at'             => $now ?? time(),
				'available'      => $available,
				'totalRemaining' => $total_remaining,
				'message'        => sanitize_text_field( $message ),
			),
			false
		);
	}

	/**
	 * Lifts the pause.
	 *
	 * @return void
	 */
	public function resume(): void {
		delete_option( Options::PAUSED );
	}
}
