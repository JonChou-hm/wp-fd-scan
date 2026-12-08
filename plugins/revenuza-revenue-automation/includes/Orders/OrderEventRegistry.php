<?php
/**
 * Order notification event definitions.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Orders;

defined( 'ABSPATH' ) || exit;

/**
 * Class OrderEventRegistry
 */
final class OrderEventRegistry {

	/**
	 * Registered order events.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_events(): array {
		$events = array(
			'new_order'  => array(
				'label'        => __( 'New Order', 'revenuza-revenue-automation' ),
				'message_type' => 'order_new',
				'hook'         => 'woocommerce_new_order',
				'hook_type'    => 'action',
			),
			'processing' => array(
				'label'        => __( 'Processing', 'revenuza-revenue-automation' ),
				'message_type' => 'order_processing',
				'hook'         => 'woocommerce_order_status_processing',
				'hook_type'    => 'action',
			),
			'completed'  => array(
				'label'        => __( 'Completed', 'revenuza-revenue-automation' ),
				'message_type' => 'order_completed',
				'hook'         => 'woocommerce_order_status_completed',
				'hook_type'    => 'action',
			),
			'cancelled'  => array(
				'label'        => __( 'Cancelled', 'revenuza-revenue-automation' ),
				'message_type' => 'order_cancelled',
				'hook'         => 'woocommerce_order_status_cancelled',
				'hook_type'    => 'action',
			),
			'failed'     => array(
				'label'        => __( 'Failed', 'revenuza-revenue-automation' ),
				'message_type' => 'order_failed',
				'hook'         => 'woocommerce_order_status_failed',
				'hook_type'    => 'action',
			),
			'refunded'   => array(
				'label'        => __( 'Refunded', 'revenuza-revenue-automation' ),
				'message_type' => 'order_refunded',
				'hook'         => 'woocommerce_order_status_refunded',
				'hook_type'    => 'action',
			),
			'on_hold'    => array(
				'label'        => __( 'On Hold', 'revenuza-revenue-automation' ),
				'message_type' => 'order_on_hold',
				'hook'         => 'woocommerce_order_status_on-hold',
				'hook_type'    => 'action',
			),
		);

		return (array) apply_filters( 'revenuza_order_event_registry', $events );
	}

	/**
	 * Get a single event definition.
	 *
	 * @param string $event_key Event key.
	 * @return array<string, mixed>|null
	 */
	public static function get_event( string $event_key ): ?array {
		$events = self::get_events();

		return $events[ $event_key ] ?? null;
	}

	/**
	 * Resolve an event key from a message type.
	 *
	 * @param string $message_type Message type.
	 * @return string|null
	 */
	public static function get_event_key_by_message_type( string $message_type ): ?string {
		foreach ( self::get_events() as $event_key => $event ) {
			if ( $event['message_type'] === $message_type ) {
				return $event_key;
			}
		}

		return null;
	}
}
