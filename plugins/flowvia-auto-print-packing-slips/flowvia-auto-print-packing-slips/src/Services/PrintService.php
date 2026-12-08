<?php
/**
 * Puts packing slips in the print queue: automatically when an order becomes Processing,
 * as a test print, or as a reprint. Each job is then emailed to the printer in the background.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Services;

use Flowvia\AutoPrintPackingSlips\Framework\Logger;
use Flowvia\AutoPrintPackingSlips\Slip\PackingSlip;
use Flowvia\AutoPrintPackingSlips\Storage\Jobs;
use Flowvia\AutoPrintPackingSlips\Storage\Printers;

defined( 'ABSPATH' ) || exit;

final class PrintService {

	/**
	 * @param \Closure(): bool $slip_prices Whether packing slips show prices (setting).
	 */
	public function __construct(
		private Logger $logger,
		private EmailDelivery $email,
		private \Closure $slip_prices
	) {}

	/**
	 * Order status changed: when it is now Processing, queue the packing slip on the printer
	 * (if it is enabled and prints automatically). Each order prints automatically only once.
	 *
	 * @return int Job ID, or 0 when nothing was queued.
	 */
	public function on_status( \WC_Order $order, string $status ): int {
		/**
		 * Filters whether this status change prints the order automatically.
		 *
		 * @param bool      $print  True when the new status is "processing".
		 * @param \WC_Order $order
		 * @param string    $status New order status (without "wc-").
		 */
		if ( ! apply_filters( 'flowvia_auto_print_packing_slips_auto_print', 'processing' === $status, $order, $status ) ) {
			return 0;
		}

		$printer = Printers::current();
		if ( ! $printer || ! $printer['enabled'] || ! $printer['auto_print'] ) {
			return 0;
		}
		// Serialize automatic queue creation per order, including concurrent status hooks.
		// MySQL releases advisory locks if the connection closes unexpectedly.
		global $wpdb;
		$lock = 'fvaps_' . md5( $wpdb->prefix . ':' . $order->get_id() );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			throw new \RuntimeException( 'Could not acquire the automatic packing-slip lock.' );
		}
		try {
			// Reload after acquiring the lock; another request may have queued this order.
			$fresh = wc_get_order( $order->get_id() );
			if ( ! $fresh instanceof \WC_Order ) {
				return 0;
			}
			if ( $fresh->get_meta( '_flowvia_auto_print_packing_slips_auto_queued', true ) ) {
				return 0;
			}
			// Preserve history from installations predating the lasting order marker.
			if ( Jobs::has_auto_job( $printer['id'], $fresh->get_id() ) ) {
				$fresh->update_meta_data( '_flowvia_auto_print_packing_slips_auto_queued', 'yes' );
				$fresh->save_meta_data();
				return 0;
			}
			$job = $this->queue( $fresh, $printer, 'auto' );
			if ( $job ) {
				$fresh->update_meta_data( '_flowvia_auto_print_packing_slips_auto_queued', 'yes' );
				$fresh->save_meta_data();
			}
			return $job;
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * @param array<string, mixed> $printer
	 * @return int Job ID, or 0 when the order has no products.
	 */
	public function queue( \WC_Order $order, array $printer, string $source ): int {
		$slip = PackingSlip::from_order( $order, ( $this->slip_prices )() );
		if ( null === $slip ) {
			return 0;
		}

		$job = $this->insert( $printer, $order->get_id(), $source, $slip->to_json() );
		$this->logger->info(
			'Queued order {order} on printer {printer} ({source}).',
			array(
				'order'   => $order->get_order_number(),
				'printer' => $printer['name'],
				'source'  => $source,
				'job'     => $job,
			)
		);

		/**
		 * Fires after an order's packing slip was added to the queue.
		 *
		 * @param int       $job
		 * @param \WC_Order $order
		 * @param array     $printer
		 * @param string    $source auto|reprint
		 */
		do_action( 'flowvia_auto_print_packing_slips_job_created', $job, $order, $printer, $source );
		return $job;
	}

	/** @param array<string, mixed> $printer */
	public function test( array $printer ): int {
		$job = $this->insert( $printer, 0, 'test', PackingSlip::test( (string) $printer['name'] )->to_json() );
		$this->logger->info( 'Queued a test print on printer {printer}.', array( 'printer' => $printer['name'] ) );
		return $job;
	}

	/** Prints a finished job again with exactly the same content. */
	public function reprint( array $job ): int {
		$printer = Printers::get( (int) $job['printer_id'] );
		if ( ! $printer || ! PackingSlip::is_payload( (string) $job['payload'] ) ) {
			return 0;
		}
		return $this->insert( $printer, (int) $job['order_id'], 'reprint', (string) $job['payload'] );
	}

	/** Sends the printer's waiting jobs, e.g. after it was enabled again. */
	public function send_waiting( array $printer ): void {
		if ( ! $printer['enabled'] ) {
			return;
		}
		foreach ( Jobs::pending_ids( (int) $printer['id'] ) as $id ) {
			$this->email->dispatch( $id );
		}
	}

	/** Adds a job to the queue and sends it in the background. */
	private function insert( array $printer, int $order_id, string $source, string $payload ): int {
		$job = Jobs::insert( (int) $printer['id'], $order_id, $source, $payload );
		if ( $job && $printer['enabled'] ) {
			$this->email->dispatch( $job );
		}
		return $job;
	}
}
