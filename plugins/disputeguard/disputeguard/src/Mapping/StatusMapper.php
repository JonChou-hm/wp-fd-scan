<?php
/**
 * WooCommerce order status → OrderInput.status.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Mapping;

defined( 'ABSPATH' ) || exit;

/**
 * Maps WooCommerce (and common extension) statuses onto DisputeGuard's order statuses:
 * pending, processing, on_hold, completed, cancelled, refunded, failed, other.
 */
final class StatusMapper {

	const MAP = array(
		'pending'          => 'pending',
		'checkout-draft'   => 'pending',
		'processing'       => 'processing',
		'on-hold'          => 'on_hold',
		'completed'        => 'completed',
		'cancelled'        => 'cancelled',
		'refunded'         => 'refunded',
		'failed'           => 'failed',
		// Advanced Shipment Tracking / common fulfilment statuses.
		'shipped'          => 'completed',
		'delivered'        => 'completed',
		'partial-shipped'  => 'processing',
		'updated-tracking' => 'completed',
	);

	/**
	 * Map a status (with or without the "wc-" prefix).
	 *
	 * @param string $status WooCommerce status.
	 */
	public static function map( string $status ): string {
		$status = strtolower( trim( $status ) );
		if ( 0 === strpos( $status, 'wc-' ) ) {
			$status = substr( $status, 3 );
		}

		$mapped = isset( self::MAP[ $status ] ) ? self::MAP[ $status ] : 'other';

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters the DisputeGuard status for a WooCommerce order status.
			 *
			 * @param string $mapped DisputeGuard status.
			 * @param string $status WooCommerce status without prefix.
			 */
			$mapped = (string) apply_filters( 'disputeguard_order_status', $mapped, $status );
		}

		return $mapped;
	}

	/**
	 * Statuses that represent a paid, non-reversed order (used for prior transactions).
	 *
	 * @return string[]
	 */
	public static function paid_statuses(): array {
		return array( 'processing', 'completed', 'shipped', 'delivered', 'partial-shipped', 'updated-tracking' );
	}

	/**
	 * Transient statuses that should never be synced.
	 *
	 * @return string[]
	 */
	public static function draft_statuses(): array {
		return array( 'checkout-draft', 'auto-draft', 'draft', 'trash' );
	}
}
