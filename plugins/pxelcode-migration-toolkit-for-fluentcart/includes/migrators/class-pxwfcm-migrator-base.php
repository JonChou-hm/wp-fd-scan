<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every step (customers, products, orders, coupons, subscriptions,
 * recount) implements this contract so the admin JS can drive all of
 * them through the same AJAX loop: ask for a total, then repeatedly
 * process_batch() until done.
 */
abstract class PXWFCM_Migrator_Base {

	/** Unique key, also used as the id-map "entity" and log "step" name. */
	abstract public function key();

	/** Total number of source records this step will walk. */
	abstract public function total();

	/**
	 * Process one batch starting at $offset. Must return:
	 * ['processed' => int, 'skipped' => int, 'errors' => int]
	 */
	abstract public function process_batch( $offset, $batch_size );

	protected function log( $message, $level = 'info' ) {
		PXWFCM_Helper::log( $this->key(), $message, $level );
	}
}
