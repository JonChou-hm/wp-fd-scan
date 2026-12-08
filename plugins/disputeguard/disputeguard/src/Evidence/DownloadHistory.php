<?php
/**
 * Reads WooCommerce's download permissions + download log for an order.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Evidence;

use DisputeGuard\WooCommerce\Support\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Download access history from WooCommerce's own tables (via data stores, not SQL).
 */
class DownloadHistory {

	const MAX_LOGS = 100;

	/**
	 * Download log entries for an order, oldest first.
	 *
	 * @param \WC_Order|object $order Order.
	 * @return array<int, array{timestamp: int, ip: string|null, download_id: string, product_name: string|null, file_name: string|null}>
	 */
	public function for_order( $order ): array {
		if ( ! class_exists( '\WC_Data_Store' ) ) {
			return array();
		}

		$entries = array();

		try {
			$permissions = \WC_Data_Store::load( 'customer-download' )->get_downloads(
				array(
					'order_id' => (int) $order->get_id(),
					'return'   => 'objects',
				)
			);
			$log_store   = \WC_Data_Store::load( 'customer-download-log' );

			foreach ( (array) $permissions as $permission ) {
				$product      = wc_get_product( (int) $permission->get_product_id() );
				$download_id  = (string) $permission->get_download_id();
				$product_name = $product ? (string) $product->get_name() : null;
				$file_name    = null;
				if ( $product && method_exists( $product, 'get_file' ) ) {
					$file = $product->get_file( $download_id );
					if ( $file && method_exists( $file, 'get_name' ) ) {
						$file_name = (string) $file->get_name();
					}
				}

				$logs = $log_store->get_download_logs(
					array(
						'permission_id' => (int) $permission->get_id(),
						'orderby'       => 'timestamp',
						'order'         => 'DESC',
						'limit'         => self::MAX_LOGS,
						'return'        => 'objects',
					)
				);

				foreach ( (array) $logs as $log ) {
					$timestamp = Dates::timestamp( $log->get_timestamp() );
					if ( null === $timestamp ) {
						continue;
					}
					$ip        = (string) $log->get_user_ip_address();
					$entries[] = array(
						'timestamp'    => $timestamp,
						'ip'           => '' !== $ip ? $ip : null,
						'download_id'  => $download_id,
						'product_name' => $product_name,
						'file_name'    => $file_name,
					);
				}
			}
		} catch ( \Throwable $e ) {
			return $entries;
		}

		usort(
			$entries,
			static function ( $a, $b ) {
				return $a['timestamp'] <=> $b['timestamp'];
			}
		);

		return array_slice( $entries, -self::MAX_LOGS );
	}
}
