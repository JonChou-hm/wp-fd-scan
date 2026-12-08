<?php
/**
 * Small persistent bookkeeping of the dispatcher.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

use TagDuck\Options;

defined( 'ABSPATH' ) || exit;

/**
 * `dispatch_failures`: consecutive transient failures of the dispatcher's own
 * calls (backoff step). `batch_cap`: smaller chunk after `batch_limit_exceeded`, valid while the plan's
 * batch limit still equals `cap_limit` (a changed limit means the plan changed).
 */
class EngineState {

	/**
	 * Raw values.
	 *
	 * @return array{dispatch_failures:int,batch_cap:int|null,cap_limit:int|null}
	 */
	public function get(): array {
		$raw = get_option( Options::ENGINE, array() );
		$raw = is_array( $raw ) ? $raw : array();

		return array(
			'dispatch_failures' => isset( $raw['dispatch_failures'] ) && is_numeric( $raw['dispatch_failures'] ) ? max( 0, (int) $raw['dispatch_failures'] ) : 0,
			'batch_cap'         => isset( $raw['batch_cap'] ) && is_numeric( $raw['batch_cap'] ) && (int) $raw['batch_cap'] > 0 ? (int) $raw['batch_cap'] : null,
			'cap_limit'         => isset( $raw['cap_limit'] ) && is_numeric( $raw['cap_limit'] ) ? (int) $raw['cap_limit'] : null,
		);
	}

	/**
	 * Stores values.
	 *
	 * @param array{dispatch_failures:int,batch_cap:int|null,cap_limit:int|null} $state State.
	 * @return void
	 */
	private function save( array $state ): void {
		if ( 0 === $state['dispatch_failures'] && null === $state['batch_cap'] ) {
			delete_option( Options::ENGINE );
			return;
		}
		update_option( Options::ENGINE, $state, false );
	}

	/**
	 * Counts one more failure.
	 *
	 * @return int New failure count.
	 */
	public function bump_failures(): int {
		$state                       = $this->get();
		$state['dispatch_failures'] += 1;
		$this->save( $state );

		return $state['dispatch_failures'];
	}

	/**
	 * Clears the failure count.
	 *
	 * @return void
	 */
	public function reset_failures(): void {
		$state                      = $this->get();
		$state['dispatch_failures'] = 0;
		$this->save( $state );
	}

	/**
	 * Caps the chunk size (null removes the cap).
	 *
	 * @param int|null $cap       Maximum images per job.
	 * @param int|null $cap_limit The plan batch limit the cap was derived from.
	 * @return void
	 */
	public function set_batch_cap( ?int $cap, ?int $cap_limit = null ): void {
		$state              = $this->get();
		$state['batch_cap'] = null === $cap ? null : max( 1, $cap );
		$state['cap_limit'] = null === $cap ? null : $cap_limit;
		$this->save( $state );
	}

	/**
	 * The chunk cap that applies for the current plan batch limit.
	 *
	 * @param int $plan_limit Current `planBatchLimit`.
	 * @return int|null
	 */
	public function effective_cap( int $plan_limit ): ?int {
		$state = $this->get();
		if ( null === $state['batch_cap'] ) {
			return null;
		}
		if ( $state['cap_limit'] !== $plan_limit ) {
			$this->set_batch_cap( null );
			return null;
		}

		return $state['batch_cap'];
	}
}
