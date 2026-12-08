<?php
/**
 * Listens to WooCommerce order events and queues feed runs.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Sync;

defined( 'ABSPATH' ) || exit;

/**
 * Event wiring (HPOS + legacy, classic + block checkout).
 */
class Order_Events {

	/**
	 * Hook.
	 */
	public function register() {
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'on_checkout' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'on_store_api_checkout' ), 20, 1 );
		add_action( 'woocommerce_new_order', array( $this, 'on_checkout' ), 20, 1 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'on_status_changed' ), 20, 3 );
		add_action( 'woocommerce_update_order', array( $this, 'on_update' ), 20, 1 );
		add_action( 'woocommerce_trash_order', array( $this, 'on_trash' ), 10, 1 );
		add_action( 'woocommerce_untrash_order', array( $this, 'on_untrash' ), 10, 1 );
		add_action( 'wp_trash_post', array( $this, 'on_trash_post' ), 10, 1 );
		add_action( 'untrashed_post', array( $this, 'on_untrash_post' ), 10, 1 );
		add_action( 'woocommerce_order_note_added', array( $this, 'on_note_added' ), 10, 2 );
		add_action( 'woocommerce_order_note_deleted', array( $this, 'on_note_deleted' ), 10, 2 );
	}

	/**
	 * Whether automatic (event driven) sync runs.
	 *
	 * @return bool
	 */
	public static function realtime_enabled() {
		// While the legacy v4 connector is active both would sync the same orders, so pause.
		$enabled = ! class_exists( 'WooSfRest' );

		/**
		 * Filter whether event-driven sync is enabled.
		 *
		 * @since 1.0.0
		 * @param bool $enabled Enabled.
		 */
		return (bool) apply_filters( 'wksfc_realtime_enabled', $enabled );
	}

	/**
	 * Queue an order event.
	 *
	 * @param int    $order_id Order.
	 * @param string $event    Event.
	 * @param int    $delay    Delay.
	 */
	public function queue( $order_id, $event, $delay = 0 ) {
		if ( ! self::realtime_enabled() || ! $order_id ) {
			return;
		}

		/**
		 * Fires when an order event is about to be queued. Return false from
		 * `wksfc_should_queue_order_event` to skip.
		 *
		 * @since 1.0.0
		 * @param bool   $queue    Queue it.
		 * @param int    $order_id Order id.
		 * @param string $event    Event id.
		 */
		if ( ! apply_filters( 'wksfc_should_queue_order_event', true, $order_id, $event ) ) {
			return;
		}
		wksfc()->queue()->push( 'wksfc_process_order', array( (int) $order_id, (string) $event ), $delay );
	}

	/**
	 * New order / classic checkout.
	 *
	 * @param int|\WC_Order $order_id Order.
	 */
	public function on_checkout( $order_id ) {
		$order_id = $order_id instanceof \WC_Order ? $order_id->get_id() : (int) $order_id;
		$order    = wc_get_order( $order_id );
		if ( ! $order || $order instanceof \WC_Order_Refund || 'checkout-draft' === $order->get_status() ) {
			return;
		}
		// Several hooks fire for one checkout; queue once.
		$key = 'wksfc_created_' . $order_id;
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, 5 * MINUTE_IN_SECONDS );
		$this->queue( $order_id, 'order_created' );
	}

	/**
	 * Block checkout.
	 *
	 * @param \WC_Order $order Order.
	 */
	public function on_store_api_checkout( $order ) {
		if ( $order instanceof \WC_Order ) {
			$this->on_checkout( $order->get_id() );
		}
	}

	/**
	 * Status change.
	 *
	 * @param int    $order_id Order.
	 * @param string $from     Old status.
	 * @param string $to       New status.
	 */
	public function on_status_changed( $order_id, $from, $to ) {
		$this->queue( $order_id, 'status:' . $to );
	}

	/**
	 * Order saved (only already-synced orders, if enabled).
	 *
	 * @param int $order_id Order.
	 */
	public function on_update( $order_id ) {
		if ( ! wksfc()->settings()->get( 'sync_on_update' ) || did_action( 'wksfc_process_order' ) ) {
			return;
		}
		if ( ! wksfc()->object_map()->for_wc( 'order', array( (int) $order_id ) ) ) {
			return;
		}
		$this->queue( $order_id, 'order_updated', 15 );
	}

	/**
	 * HPOS trash.
	 *
	 * @param int $order_id Order.
	 */
	public function on_trash( $order_id ) {
		if ( self::realtime_enabled() && wksfc()->settings()->get( 'delete_on_trash' ) ) {
			wksfc()->queue()->push( 'wksfc_delete_order_records', array( (int) $order_id ) );
		}
	}

	/**
	 * HPOS untrash.
	 *
	 * @param int $order_id Order.
	 */
	public function on_untrash( $order_id ) {
		if ( wksfc()->settings()->get( 'recreate_on_restore' ) ) {
			$this->queue( $order_id, 'order_restored', 5 );
		}
	}

	/**
	 * Legacy (posts) trash.
	 *
	 * @param int $post_id Post.
	 */
	public function on_trash_post( $post_id ) {
		if ( in_array( get_post_type( $post_id ), wc_get_order_types( 'view-orders' ), true ) ) {
			$this->on_trash( $post_id );
		}
	}

	/**
	 * Legacy (posts) untrash.
	 *
	 * @param int $post_id Post.
	 */
	public function on_untrash_post( $post_id ) {
		if ( in_array( get_post_type( $post_id ), wc_get_order_types( 'view-orders' ), true ) ) {
			$this->on_untrash( $post_id );
		}
	}

	/**
	 * Note added.
	 *
	 * @param int       $note_id Comment id.
	 * @param \WC_Order $order   Order.
	 */
	public function on_note_added( $note_id, $order ) {
		if ( self::realtime_enabled() && wksfc()->settings()->get( 'sync_order_notes' ) && $order instanceof \WC_Order ) {
			wksfc()->queue()->push( 'wksfc_process_order_note', array( (int) $order->get_id(), (int) $note_id, 'add' ), 10 );
		}
	}

	/**
	 * Note deleted.
	 *
	 * @param int    $note_id Comment id.
	 * @param object $note    Note.
	 */
	public function on_note_deleted( $note_id, $note ) {
		if ( self::realtime_enabled() && wksfc()->settings()->get( 'sync_order_notes' ) ) {
			$order_id = is_object( $note ) && isset( $note->order_id ) ? (int) $note->order_id : 0;
			wksfc()->queue()->push( 'wksfc_process_order_note', array( $order_id, (int) $note_id, 'delete' ) );
		}
	}
}
