<?php
/**
 * Records downloads, customer notes, refunds, shipments and subscription changes as events.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Collect;

use DisputeGuard\WooCommerce\Config;
use DisputeGuard\WooCommerce\Events\EventFactory;
use DisputeGuard\WooCommerce\Events\EventQueue;
use DisputeGuard\WooCommerce\Mapping\ShipmentTracking;
use DisputeGuard\WooCommerce\Settings;
use DisputeGuard\WooCommerce\Support\OrderMeta;
use DisputeGuard\WooCommerce\Support\RequestContext;
use DisputeGuard\WooCommerce\Sync\OrderSync;

defined( 'ABSPATH' ) || exit;

/**
 * Live activity hooks.
 */
class ActivityTracker {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Event queue.
	 *
	 * @var EventQueue
	 */
	private $events;

	/**
	 * Tracking reader.
	 *
	 * @var ShipmentTracking
	 */
	private $tracking;

	/**
	 * Order sync.
	 *
	 * @var OrderSync
	 */
	private $order_sync;

	/**
	 * Constructor.
	 *
	 * @param Settings         $settings   Settings.
	 * @param EventQueue       $events     Event queue.
	 * @param ShipmentTracking $tracking   Tracking reader.
	 * @param OrderSync        $order_sync Order sync.
	 */
	public function __construct( Settings $settings, EventQueue $events, ShipmentTracking $tracking, OrderSync $order_sync ) {
		$this->settings   = $settings;
		$this->events     = $events;
		$this->tracking   = $tracking;
		$this->order_sync = $order_sync;
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'woocommerce_download_product', array( $this, 'on_download' ), 10, 6 );
		add_action( 'woocommerce_order_note_added', array( $this, 'on_note_added' ), 10, 2 );
		add_action( 'woocommerce_order_refunded', array( $this, 'on_refund' ), 10, 2 );

		// Shipment tracking: HPOS/CRUD saves, and legacy direct post-meta writes.
		add_action( 'woocommerce_update_order', array( $this, 'on_order_updated' ), 20, 2 );
		add_action( 'added_post_meta', array( $this, 'on_post_meta' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'on_post_meta' ), 10, 3 );

		// WooCommerce Subscriptions (no-ops when the extension is inactive).
		add_action( 'woocommerce_subscription_renewal_payment_complete', array( $this, 'on_subscription_renewed' ), 10, 2 );
		add_action( 'woocommerce_subscription_status_cancelled', array( $this, 'on_subscription_cancelled' ), 10, 1 );
		add_action( 'woocommerce_subscription_status_pending-cancel', array( $this, 'on_subscription_pending_cancel' ), 10, 1 );
	}

	/**
	 * Hook: woocommerce_download_product.
	 *
	 * @param string $email       Customer email.
	 * @param string $order_key   Order key.
	 * @param int    $product_id  Product id.
	 * @param int    $user_id     User id.
	 * @param string $download_id Download id.
	 * @param int    $order_id    Order id.
	 */
	public function on_download( $email, $order_key, $product_id, $user_id, $download_id, $order_id ): void {
		if ( ! $this->settings->is_connected() ) {
			return;
		}

		$product      = wc_get_product( (int) $product_id );
		$product_name = $product ? (string) $product->get_name() : null;
		$file_name    = null;
		if ( $product && method_exists( $product, 'get_file' ) ) {
			$file = $product->get_file( (string) $download_id );
			if ( $file && method_exists( $file, 'get_name' ) ) {
				$file_name = (string) $file->get_name();
			}
		}

		$device = $this->settings->enabled( Settings::TOGGLE_DEVICE_DATA );
		$this->events->record(
			EventFactory::download(
				(int) $order_id,
				(string) $email,
				(string) $download_id,
				time(),
				$product_name,
				$file_name,
				array(
					'ip'         => RequestContext::ip(),
					'user_agent' => $device ? RequestContext::user_agent() : null,
					'device_id'  => $device ? RequestContext::device_id() : null,
				)
			)
		);
	}

	/**
	 * Hook: woocommerce_order_note_added — customer-facing notes only.
	 *
	 * @param int       $note_id Comment id.
	 * @param \WC_Order $order   Order.
	 */
	public function on_note_added( $note_id, $order ): void {
		if ( ! $order instanceof \WC_Order || ! $this->settings->is_connected() || ! $this->settings->enabled( Settings::TOGGLE_ORDER_NOTES ) ) {
			return;
		}
		if ( ! get_comment_meta( (int) $note_id, 'is_customer_note', true ) ) {
			return;
		}
		$comment = get_comment( (int) $note_id );
		if ( ! $comment ) {
			return;
		}

		$this->events->record( EventFactory::customer_note( $order, (int) $note_id, (string) $comment->comment_content, (string) $comment->comment_date_gmt ) );
	}

	/**
	 * Hook: woocommerce_order_refunded.
	 *
	 * @param int $order_id  Order id.
	 * @param int $refund_id Refund id.
	 */
	public function on_refund( $order_id, $refund_id ): void {
		if ( ! $this->settings->is_connected() ) {
			return;
		}
		$order  = wc_get_order( (int) $order_id );
		$refund = wc_get_order( (int) $refund_id );
		if ( ! $order instanceof \WC_Order || ! $refund instanceof \WC_Order_Refund ) {
			return;
		}
		$this->events->record( EventFactory::refund( $order, $refund ) );
	}

	/**
	 * Hook: woocommerce_update_order.
	 *
	 * @param int            $order_id Order id.
	 * @param \WC_Order|null $order    Order.
	 */
	public function on_order_updated( $order_id, $order = null ): void {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( (int) $order_id );
		if ( $order instanceof \WC_Order ) {
			$this->maybe_record_shipments( $order );
		}
	}

	/**
	 * Hook: added_post_meta / updated_post_meta (legacy Shipment Tracking writes).
	 *
	 * @param int    $meta_id   Meta id.
	 * @param int    $object_id Post id.
	 * @param string $meta_key  Meta key.
	 */
	public function on_post_meta( $meta_id, $object_id, $meta_key ): void {
		if ( ShipmentTracking::META_KEY !== $meta_key ) {
			return;
		}
		$order = wc_get_order( (int) $object_id );
		if ( $order instanceof \WC_Order ) {
			$this->maybe_record_shipments( $order );
		}
	}

	/**
	 * Record fulfillment.shipped for new tracking numbers and re-sync the order.
	 *
	 * @param \WC_Order $order Order.
	 */
	public function maybe_record_shipments( $order ): void {
		if ( ! $this->settings->is_connected() || ! OrderSync::is_syncable( $order ) ) {
			return;
		}

		$items = $this->tracking->items( $order );
		if ( empty( $items ) ) {
			return;
		}

		$hash = md5( (string) wp_json_encode( $items ) );
		if ( $hash === (string) $order->get_meta( OrderMeta::TRACKING_HASH, true ) ) {
			return;
		}

		// save_meta_data() does not fire woocommerce_update_order, so this cannot recurse.
		$order->update_meta_data( OrderMeta::TRACKING_HASH, $hash );
		$order->save_meta_data();

		foreach ( $items as $item ) {
			$this->events->record( EventFactory::shipped( $order, $item ) );
		}

		$this->order_sync->queue_order( (int) $order->get_id() );
	}

	/**
	 * Hook: woocommerce_subscription_renewal_payment_complete.
	 *
	 * @param \WC_Subscription $subscription Subscription.
	 * @param \WC_Order        $last_order   Renewal order.
	 */
	public function on_subscription_renewed( $subscription, $last_order = null ): void {
		if ( ! $this->settings->is_connected() || ! is_object( $subscription ) ) {
			return;
		}
		if ( ! $last_order instanceof \WC_Order && method_exists( $subscription, 'get_last_order' ) ) {
			$last_order = $subscription->get_last_order( 'all' );
		}
		if ( ! $last_order instanceof \WC_Order ) {
			return;
		}

		$this->events->record( EventFactory::subscription_renewed( $subscription, $last_order ) );
		$this->order_sync->queue_order( (int) $last_order->get_id() );
	}

	/**
	 * Hook: woocommerce_subscription_status_cancelled.
	 *
	 * @param \WC_Subscription $subscription Subscription.
	 */
	public function on_subscription_cancelled( $subscription ): void {
		$this->record_cancellation( $subscription, 'cancelled' );
	}

	/**
	 * Hook: woocommerce_subscription_status_pending-cancel.
	 *
	 * @param \WC_Subscription $subscription Subscription.
	 */
	public function on_subscription_pending_cancel( $subscription ): void {
		$this->record_cancellation( $subscription, 'pending-cancel' );
	}

	/**
	 * Record subscription.cancelled.
	 *
	 * @param \WC_Subscription $subscription Subscription.
	 * @param string           $status       Status.
	 */
	private function record_cancellation( $subscription, string $status ): void {
		if ( ! $this->settings->is_connected() || ! is_object( $subscription ) ) {
			return;
		}

		$current = get_current_user_id();
		if ( $current > 0 && $current === (int) $subscription->get_customer_id() ) {
			$requested_by = 'customer';
		} elseif ( $current > 0 && current_user_can( Config::CAPABILITY ) ) {
			$requested_by = 'merchant';
		} else {
			$requested_by = 'system';
		}

		$this->events->record( EventFactory::subscription_cancelled( $subscription, $requested_by, $status ) );

		$parent_id = (int) $subscription->get_parent_id();
		if ( $parent_id > 0 ) {
			$this->order_sync->queue_order( $parent_id );
		}
	}
}
