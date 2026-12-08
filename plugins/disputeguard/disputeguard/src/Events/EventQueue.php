<?php
/**
 * Buffers activity events per request and ships them in batches via Action Scheduler.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Events;

use DisputeGuard\WooCommerce\Api\Client;
use DisputeGuard\WooCommerce\Logger;
use DisputeGuard\WooCommerce\Settings;
use DisputeGuard\WooCommerce\Sync\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Event outbox.
 *
 * Events recorded during a request are buffered in memory; on shutdown they are written to a
 * non-autoloaded "outbox" option (Action Scheduler args are size-limited) and a background job
 * POSTs them to /events in batches of up to 100. Failures are retried with backoff; every event
 * carries an idempotency_key so retries are safe.
 */
class EventQueue {

	const HOOK          = 'disputeguard_send_events';
	const OUTBOX_PREFIX = 'disputeguard_outbox_';
	const BATCH_SIZE    = 100;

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
	 * Logger.
	 *
	 * @var Logger
	 */
	private $logger;

	/**
	 * Job queue.
	 *
	 * @var Queue
	 */
	private $queue;

	/**
	 * In-memory buffer keyed by idempotency key.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private $buffer = array();

	/**
	 * Whether the shutdown flush is registered.
	 *
	 * @var bool
	 */
	private $flush_registered = false;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 * @param Client   $client   Client.
	 * @param Logger   $logger   Logger.
	 * @param Queue    $queue    Queue.
	 */
	public function __construct( Settings $settings, Client $client, Logger $logger, Queue $queue ) {
		$this->settings = $settings;
		$this->client   = $client;
		$this->logger   = $logger;
		$this->queue    = $queue;
	}

	/**
	 * Register the job handler.
	 */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'handle' ), 10, 1 );
	}

	/**
	 * Record an event for delivery.
	 *
	 * @param array<string, mixed>|null $event EventInput.
	 */
	public function record( ?array $event ): void {
		if ( null === $event || ! $this->settings->is_connected() ) {
			return;
		}
		if ( empty( $event['order_external_id'] ) && empty( $event['customer_email'] ) ) {
			return; // The API requires one of the two.
		}

		/**
		 * Filters an activity event before it is queued. Return null to drop it.
		 *
		 * @param array|null $event EventInput.
		 */
		$event = apply_filters( 'disputeguard_event', $event );
		if ( ! is_array( $event ) ) {
			return;
		}

		$key                  = isset( $event['idempotency_key'] ) ? (string) $event['idempotency_key'] : md5( (string) wp_json_encode( $event ) );
		$this->buffer[ $key ] = $event;

		if ( ! $this->flush_registered ) {
			add_action( 'shutdown', array( $this, 'flush' ), 5 );
			$this->flush_registered = true;
		}
	}

	/**
	 * Number of buffered events (for tests/diagnostics).
	 */
	public function pending_count(): int {
		return count( $this->buffer );
	}

	/**
	 * Persist buffered events to the outbox and enqueue delivery jobs.
	 */
	public function flush(): void {
		if ( empty( $this->buffer ) ) {
			return;
		}

		$events       = array_values( $this->buffer );
		$this->buffer = array();

		foreach ( array_chunk( $events, self::BATCH_SIZE ) as $chunk ) {
			$batch = self::OUTBOX_PREFIX . str_replace( '-', '', wp_generate_uuid4() );
			add_option(
				$batch,
				array(
					'events'  => $chunk,
					'attempt' => 0,
				),
				'',
				false
			);

			if ( ! $this->queue->enqueue( self::HOOK, array( 'batch' => $batch ) ) ) {
				$this->logger->warning( 'Action Scheduler unavailable; activity events could not be queued.', array( 'count' => count( $chunk ) ) );
				delete_option( $batch );
			}
		}
	}

	/**
	 * Job: deliver one outbox batch.
	 *
	 * @param string $batch Outbox option name.
	 */
	public function handle( $batch ): void {
		$batch = (string) $batch;
		if ( 0 !== strpos( $batch, self::OUTBOX_PREFIX ) ) {
			return;
		}

		$payload = get_option( $batch );
		if ( ! is_array( $payload ) || empty( $payload['events'] ) ) {
			delete_option( $batch );
			return;
		}
		if ( ! $this->settings->is_connected() ) {
			delete_option( $batch );
			return;
		}

		$response = $this->client->create_events( $payload['events'] );

		if ( $response->ok() ) {
			delete_option( $batch );
			return;
		}

		$attempt = (int) $payload['attempt'] + 1;

		if ( $response->is_retryable() && $attempt < Queue::MAX_ATTEMPTS ) {
			$payload['attempt'] = $attempt;
			update_option( $batch, $payload, false );
			$this->queue->schedule( self::HOOK, array( 'batch' => $batch ), Queue::backoff( $attempt, $response->retry_after() ) );
			return;
		}

		$this->logger->error(
			sprintf( 'Dropped %d activity events after %d attempt(s): %s', count( $payload['events'] ), $attempt, $response->summary() ),
			array( 'status' => $response->status() )
		);
		delete_option( $batch );
	}
}
