<?php
/**
 * Ahead-of-time order sync (POST /orders).
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Sync;

use DisputeGuard\WooCommerce\Api\Client;
use DisputeGuard\WooCommerce\Api\Response;
use DisputeGuard\WooCommerce\Logger;
use DisputeGuard\WooCommerce\Mapping\OrderMapper;
use DisputeGuard\WooCommerce\Mapping\StatusMapper;
use DisputeGuard\WooCommerce\Settings;
use DisputeGuard\WooCommerce\Support\OrderMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Queues an upsert whenever an order materially changes; the job maps the order at run time so
 * a single pending job always sends the latest state.
 */
class OrderSync {

	const HOOK = 'disputeguard_sync_order';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * API client.
	 *
	 * @var Client
	 */
	private $client;

	/**
	 * Mapper.
	 *
	 * @var OrderMapper
	 */
	private $mapper;

	/**
	 * Queue.
	 *
	 * @var Queue
	 */
	private $queue;

	/**
	 * Logger.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param Settings    $settings Settings.
	 * @param Client      $client   Client.
	 * @param OrderMapper $mapper   Mapper.
	 * @param Queue       $queue    Queue.
	 * @param Logger      $logger   Logger.
	 */
	public function __construct( Settings $settings, Client $client, OrderMapper $mapper, Queue $queue, Logger $logger ) {
		$this->settings = $settings;
		$this->client   = $client;
		$this->mapper   = $mapper;
		$this->queue    = $queue;
		$this->logger   = $logger;
	}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'woocommerce_new_order', array( $this, 'on_order_event' ), 20, 1 );
		add_action( 'woocommerce_payment_complete', array( $this, 'on_order_event' ), 20, 1 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'on_order_event' ), 20, 1 );
		add_action( 'woocommerce_order_refunded', array( $this, 'on_order_event' ), 20, 1 );
		add_action( self::HOOK, array( $this, 'handle' ), 10, 1 );
	}

	/**
	 * Hook callback: queue a sync for the order.
	 *
	 * @param int|string $order_id Order id.
	 */
	public function on_order_event( $order_id ): void {
		$this->queue_order( (int) $order_id );
	}

	/**
	 * Queue a sync unless one is already pending for this order.
	 *
	 * @param int $order_id Order id.
	 */
	public function queue_order( int $order_id ): void {
		if ( $order_id <= 0 || ! $this->settings->is_connected() ) {
			return;
		}
		$this->queue->enqueue( self::HOOK, array( 'order_id' => $order_id ) );
	}

	/**
	 * Job handler.
	 *
	 * @param int|string $order_id Order id.
	 */
	public function handle( $order_id ): void {
		if ( ! $this->settings->is_connected() ) {
			return;
		}

		$order = wc_get_order( (int) $order_id );
		if ( ! self::is_syncable( $order ) ) {
			return;
		}

		$response = $this->sync( $order );
		if ( $response->ok() ) {
			return;
		}

		$attempt = (int) $order->get_meta( OrderMeta::SYNC_ATTEMPTS, true ) + 1;

		if ( $response->is_retryable() && $attempt < Queue::MAX_ATTEMPTS ) {
			$order->update_meta_data( OrderMeta::SYNC_ATTEMPTS, $attempt );
			$order->save_meta_data();
			$this->queue->schedule( self::HOOK, array( 'order_id' => (int) $order->get_id() ), Queue::backoff( $attempt, $response->retry_after() ) );
			return;
		}

		$this->logger->error(
			sprintf( 'Order #%s could not be synced after %d attempt(s): %s', $order->get_order_number(), $attempt, $response->summary() ),
			array( 'order_id' => $order->get_id() )
		);
		$order->delete_meta_data( OrderMeta::SYNC_ATTEMPTS );
		$order->save_meta_data();
	}

	/**
	 * Map and upsert an order right now.
	 *
	 * @param \WC_Order $order Order.
	 */
	public function sync( $order ): Response {
		$response = $this->client->upsert_order( $this->mapper->map( $order ) );

		if ( $response->ok() ) {
			$order->update_meta_data( OrderMeta::SYNCED_AT, gmdate( 'c' ) );
			$order->delete_meta_data( OrderMeta::SYNC_ERROR );
			$order->delete_meta_data( OrderMeta::SYNC_ATTEMPTS );
		} else {
			$order->update_meta_data( OrderMeta::SYNC_ERROR, substr( $response->summary(), 0, 500 ) );
		}
		$order->save_meta_data();

		return $response;
	}

	/**
	 * Whether an order should be synced (real shop orders only, no drafts/refunds/subscriptions).
	 *
	 * @param mixed $order Order or false.
	 */
	public static function is_syncable( $order ): bool {
		if ( ! $order instanceof \WC_Order || $order instanceof \WC_Order_Refund ) {
			return false;
		}
		if ( 'shop_order' !== $order->get_type() ) {
			return false;
		}
		return ! in_array( $order->get_status(), StatusMapper::draft_statuses(), true );
	}
}
