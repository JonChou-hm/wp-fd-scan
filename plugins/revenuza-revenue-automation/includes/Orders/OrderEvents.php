<?php
/**
 * WooCommerce order event hooks.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Orders;

use Revenuza\RevenueAutomation\Messages\MessageService;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Class OrderEvents
 */
final class OrderEvents {

	/**
	 * Register WooCommerce hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		foreach ( OrderEventRegistry::get_events() as $event_key => $event ) {
			if ( empty( $event['hook'] ) ) {
				continue;
			}

			add_action(
				(string) $event['hook'],
				static function ( $order_id ) use ( $event_key ) {
					self::handle_order_event( (int) $order_id, $event_key );
				},
				20,
				1
			);
		}

		add_action(
			'woocommerce_order_status_changed',
			static function ( $order_id, $old_status, $new_status, $order = null ) {
				self::handle_status_changed( (int) $order_id, (string) $old_status, (string) $new_status, $order );
			},
			20,
			4
		);
	}

	/**
	 * Handle status changed event for transitions and custom statuses.
	 *
	 * @param int       $order_id   Order ID.
	 * @param string    $old_status Old status slug.
	 * @param string    $new_status New status slug.
	 * @param WC_Order|null $order  WC_Order instance if provided.
	 * @return void
	 */
	public static function handle_status_changed( int $order_id, string $old_status, string $new_status, $order = null ): void {
		if ( $order_id <= 0 ) {
			return;
		}

		$clean_old = strtolower( preg_replace( '/^wc-/', '', trim( $old_status ) ) ?? '' );
		$clean_new = strtolower( preg_replace( '/^wc-/', '', trim( $new_status ) ) ?? '' );

		if ( $clean_old === $clean_new ) {
			return;
		}

		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		/**
		 * Action fired when an order status transition occurs.
		 * Allows Pro extension to trigger transition-aware and custom status notifications.
		 *
		 * @param int      $order_id  Order ID.
		 * @param string   $clean_old Old status slug.
		 * @param string   $clean_new New status slug.
		 * @param WC_Order $order     WooCommerce Order instance.
		 */
		do_action( 'revenuza_order_status_changed_notification', $order_id, $clean_old, $clean_new, $order );
	}

	/**
	 * Handle an order event.
	 *
	 * @param int    $order_id  Order ID.
	 * @param string $event_key Event key.
	 * @return void
	 */
	private static function handle_order_event( int $order_id, string $event_key ): void {
		if ( $order_id <= 0 ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		( new MessageService() )->queue_order_notification( $order, $event_key );
	}
}
