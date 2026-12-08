<?php
/**
 * Custom order data handler.
 *
 * Centralizes reading and writing custom order meta. HPOS-compatible —
 * always uses WC_Order methods, never queries wp_posts directly.
 *
 * @package DevlinGeoPulse\Data
 */

declare(strict_types=1);

namespace DevlinGeoPulse\Data;

defined( 'ABSPATH' ) || exit;

final class OrderData {

	/**
	 * Get custom plugin data from an order.
	 */
	public static function get_custom_data( \WC_Order $order ): string {
		return (string) $order->get_meta( '_devlin_geo_pulse_data' );
	}

	/**
	 * Set custom plugin data on an order.
	 */
	public static function set_custom_data( \WC_Order $order, string $value ): void {
		$order->update_meta_data( '_devlin_geo_pulse_data', sanitize_text_field( $value ) );
	}

	/**
	 * Check if an order has custom plugin data.
	 */
	public static function has_custom_data( \WC_Order $order ): bool {
		return ! empty( self::get_custom_data( $order ) );
	}
}
