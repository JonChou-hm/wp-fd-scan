<?php
/**
 * Background queue on top of Action Scheduler (bundled with WooCommerce).
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Sync;

defined( 'ABSPATH' ) || exit;

/**
 * All Salesforce calls triggered by store events run asynchronously so checkout never waits.
 */
class Queue {

	const GROUP = 'wksfc';

	/**
	 * Register handlers.
	 */
	public function register() {
		add_action( 'wksfc_process_order', array( $this, 'handle_order' ), 10, 2 );
		add_action( 'wksfc_process_order_note', array( $this, 'handle_note' ), 10, 3 );
		add_action( 'wksfc_delete_order_records', array( $this, 'handle_delete' ), 10, 1 );
		add_action( 'wksfc_sync_product', array( $this, 'handle_product' ), 10, 1 );
	}

	/**
	 * Enqueue an action (deduplicated: identical pending actions are not added twice).
	 *
	 * @param string $hook  Hook.
	 * @param array  $args  Args.
	 * @param int    $delay Seconds.
	 * @return bool Whether queued.
	 */
	public function push( $hook, array $args, $delay = 0 ) {
		if ( ! function_exists( 'as_enqueue_async_action' ) ) {
			do_action_ref_array( $hook, $args ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Fallback: run inline; callers pass wksfc_* hooks.
			return true;
		}
		if ( as_has_scheduled_action( $hook, $args, self::GROUP ) ) {
			return false;
		}
		if ( $delay > 0 ) {
			as_schedule_single_action( time() + $delay, $hook, $args, self::GROUP );
		} else {
			as_enqueue_async_action( $hook, $args, self::GROUP );
		}
		return true;
	}

	/**
	 * Run feeds for an order event.
	 *
	 * @param int    $order_id Order id.
	 * @param string $event    Event.
	 */
	public function handle_order( $order_id, $event ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order instanceof \WC_Order_Refund ) {
			return;
		}
		wksfc()->runner()->run_for_order( $order, (string) $event );
	}

	/**
	 * Sync an order note.
	 *
	 * @param int    $order_id Order.
	 * @param int    $note_id  Note (comment id).
	 * @param string $action   add|delete.
	 */
	public function handle_note( $order_id, $note_id, $action ) {
		( new Order_Notes() )->process( (int) $order_id, (int) $note_id, (string) $action );
	}

	/**
	 * Delete Salesforce records of a trashed order.
	 *
	 * @param int $order_id Order id.
	 */
	public function handle_delete( $order_id ) {
		wksfc()->runner()->delete_for_order( (int) $order_id );
	}

	/**
	 * Sync a product.
	 *
	 * @param int $product_id Product.
	 */
	public function handle_product( $product_id ) {
		wksfc()->product_sync()->sync( (int) $product_id );
	}
}
