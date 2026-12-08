<?php
/**
 * Historical backfill: last 180 days of orders via /orders/batch.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Sync;

use DisputeGuard\WooCommerce\Api\Client;
use DisputeGuard\WooCommerce\Logger;
use DisputeGuard\WooCommerce\Mapping\OrderMapper;
use DisputeGuard\WooCommerce\Mapping\StatusMapper;
use DisputeGuard\WooCommerce\Settings;
use DisputeGuard\WooCommerce\Support\OrderMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Pages through orders oldest-first (so new orders only append to the end) and upserts them in
 * batches of 50. State lives in a non-autoloaded option and drives the admin progress bar.
 */
class Backfill {

	const OPTION     = 'disputeguard_backfill';
	const HOOK       = 'disputeguard_backfill_batch';
	const BATCH_SIZE = 50;
	const DAYS       = 180;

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
	 * Register the job handler.
	 */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'handle' ), 10, 2 );
	}

	/**
	 * Current state.
	 *
	 * @return array<string, mixed>
	 */
	public function state(): array {
		$state = get_option( self::OPTION, array() );
		$state = is_array( $state ) ? $state : array();

		return array_merge(
			array(
				'status'      => 'idle',
				'run'         => '',
				'since'       => '',
				'started_at'  => 0,
				'finished_at' => 0,
				'total'       => 0,
				'processed'   => 0,
				'failed'      => 0,
				'page'        => 0,
				'attempt'     => 0,
				'last_error'  => '',
			),
			$state
		);
	}

	/**
	 * Progress summary for the admin UI.
	 *
	 * @return array<string, mixed>
	 */
	public function progress(): array {
		$state   = $this->state();
		$total   = (int) $state['total'];
		$done    = (int) $state['processed'] + (int) $state['failed'];
		$percent = $total > 0 ? (int) min( 100, floor( ( $done / $total ) * 100 ) ) : ( 'completed' === $state['status'] ? 100 : 0 );

		return array(
			'status'      => (string) $state['status'],
			'total'       => $total,
			'processed'   => (int) $state['processed'],
			'failed'      => (int) $state['failed'],
			'percent'     => $percent,
			'started_at'  => (int) $state['started_at'],
			'finished_at' => (int) $state['finished_at'],
			'last_error'  => (string) $state['last_error'],
		);
	}

	/**
	 * Whether a backfill is running.
	 */
	public function is_running(): bool {
		return 'running' === $this->state()['status'];
	}

	/**
	 * Start (or restart) a backfill.
	 */
	public function start(): bool {
		if ( ! $this->settings->is_connected() || ! $this->queue->available() ) {
			return false;
		}

		$this->queue->cancel( self::HOOK );

		$since = gmdate( 'Y-m-d', time() - self::DAYS * DAY_IN_SECONDS );
		$query = $this->query_args( $since, 1 );

		$query['limit']    = 1;
		$query['paginate'] = true;
		$query['return']   = 'ids';
		$result            = wc_get_orders( $query );
		$total             = is_object( $result ) && isset( $result->total ) ? (int) $result->total : 0;

		$run = str_replace( '-', '', wp_generate_uuid4() );
		$this->save_state(
			array(
				'status'      => 'running',
				'run'         => $run,
				'since'       => $since,
				'started_at'  => time(),
				'finished_at' => 0,
				'total'       => $total,
				'processed'   => 0,
				'failed'      => 0,
				'page'        => 1,
				'attempt'     => 0,
				'last_error'  => '',
			)
		);

		if ( 0 === $total ) {
			$this->finish( 'completed' );
			return true;
		}

		return $this->queue->enqueue(
			self::HOOK,
			array(
				'run'  => $run,
				'page' => 1,
			)
		);
	}

	/**
	 * Cancel a running backfill.
	 */
	public function cancel(): void {
		$this->queue->cancel( self::HOOK );
		if ( $this->is_running() ) {
			$this->finish( 'cancelled' );
		}
	}

	/**
	 * Job: process one page.
	 *
	 * @param string     $run  Run id (stale runs are ignored).
	 * @param int|string $page 1-based page.
	 */
	public function handle( $run, $page ): void {
		$state = $this->state();
		$page  = (int) $page;

		if ( 'running' !== $state['status'] || (string) $run !== $state['run'] ) {
			return;
		}
		if ( ! $this->settings->is_connected() ) {
			$this->finish( 'failed', __( 'DisputeGuard was disconnected.', 'disputeguard' ) );
			return;
		}

		$raw       = wc_get_orders( $this->query_args( (string) $state['since'], $page ) );
		$raw       = is_array( $raw ) ? $raw : array();
		$raw_count = count( $raw );
		$orders    = array_values( array_filter( $raw, array( OrderSync::class, 'is_syncable' ) ) );

		$payload = array();
		foreach ( $orders as $order ) {
			try {
				$payload[] = $this->mapper->map( $order );
			} catch ( \Throwable $e ) {
				++$state['failed'];
				$this->logger->error( sprintf( 'Backfill could not map order #%s: %s', $order->get_order_number(), $e->getMessage() ) );
			}
		}

		if ( ! empty( $payload ) ) {
			$response = $this->client->upsert_orders( $payload );

			if ( ! $response->ok() ) {
				$attempt = (int) $state['attempt'] + 1;

				if ( $response->is_retryable() && $attempt < Queue::MAX_ATTEMPTS ) {
					$state['attempt']    = $attempt;
					$state['last_error'] = $response->summary();
					$this->save_state( $state );
					$this->queue->schedule(
						self::HOOK,
						array(
							'run'  => $run,
							'page' => $page,
						),
						Queue::backoff( $attempt, $response->retry_after() )
					);
					return;
				}

				if ( $response->is_unauthorized() || $response->is_retryable() ) {
					$this->finish( 'failed', $response->summary() );
					return;
				}

				// Validation error: one bad order rejects the whole batch, so retry one by one.
				$state['last_error'] = $response->summary();
				foreach ( $payload as $single ) {
					$single_response = $this->client->upsert_order( $single );
					if ( $single_response->ok() ) {
						++$state['processed'];
					} else {
						++$state['failed'];
						$this->logger->error( sprintf( 'Backfill: order %s rejected: %s', isset( $single['external_id'] ) ? $single['external_id'] : '?', $single_response->summary() ) );
					}
				}
			} else {
				$state['processed'] += count( $payload );
				$synced_at           = gmdate( 'c' );
				foreach ( $orders as $order ) {
					$order->update_meta_data( OrderMeta::SYNCED_AT, $synced_at );
					$order->save_meta_data();
				}
			}
		}

		$state['attempt'] = 0;
		$state['page']    = $page + 1;
		$this->save_state( $state );

		// A short page is the last one; a full page may be followed by an empty one, which also finishes.
		if ( $raw_count < self::BATCH_SIZE ) {
			$this->finish( 'completed' );
			return;
		}

		$this->queue->enqueue(
			self::HOOK,
			array(
				'run'  => $run,
				'page' => $page + 1,
			)
		);
	}

	/**
	 * wc_get_orders() args for a page.
	 *
	 * @param string $since Y-m-d.
	 * @param int    $page  1-based page.
	 * @return array<string, mixed>
	 */
	private function query_args( string $since, int $page ): array {
		$statuses = array_keys( wc_get_order_statuses() );
		$statuses = array_values(
			array_filter(
				$statuses,
				static function ( $status ) {
					return ! in_array( substr( $status, 3 ), StatusMapper::draft_statuses(), true );
				}
			)
		);

		return array(
			'type'         => 'shop_order',
			'status'       => $statuses,
			'date_created' => '>=' . $since,
			'orderby'      => 'date',
			'order'        => 'ASC',
			'limit'        => self::BATCH_SIZE,
			'paged'        => max( 1, $page ),
			'return'       => 'objects',
		);
	}

	/**
	 * Mark the run finished.
	 *
	 * @param string $status completed|failed|cancelled.
	 * @param string $error  Error message.
	 */
	private function finish( string $status, string $error = '' ): void {
		$state                = $this->state();
		$state['status']      = $status;
		$state['finished_at'] = time();
		if ( '' !== $error ) {
			$state['last_error'] = $error;
			$this->logger->error( 'Backfill ' . $status . ': ' . $error );
		}
		$this->save_state( $state );
	}

	/**
	 * Persist state.
	 *
	 * @param array<string, mixed> $state State.
	 */
	private function save_state( array $state ): void {
		Settings::update_private_option( self::OPTION, $state );
	}
}
