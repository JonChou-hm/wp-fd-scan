<?php
/**
 * Catalogue of feed trigger events.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Feeds;

defined( 'ABSPATH' ) || exit;

/**
 * Event ids:
 *  - order_created        : order placed (classic + block checkout, admin, REST).
 *  - status:<slug>        : order status changed to <slug>.
 *  - manual               : only when sent manually (order screen / logs).
 * Extensions add events (e.g. customer_created) with the `wksfc_feed_events` filter.
 */
class Feed_Events {

	/**
	 * Events.
	 *
	 * @return array<string,array{label:string,entity:string,group:string,feature?:string}>
	 */
	public static function all() {
		$events = array(
			'order_created' => array(
				'label'  => __( 'Order is placed', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				'entity' => 'order',
				'group'  => __( 'Orders', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			),
		);
		foreach ( wc_get_order_statuses() as $slug => $label ) {
			$slug = 'wc-' === substr( $slug, 0, 3 ) ? substr( $slug, 3 ) : $slug;
			if ( in_array( $slug, array( 'checkout-draft' ), true ) ) {
				continue;
			}
			$events[ 'status:' . $slug ] = array(
				/* translators: %s: order status label. */
				'label'  => sprintf( __( 'Order status changes to %s', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $label ),
				'entity' => 'order',
				'group'  => __( 'Orders', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			);
		}
		$events['manual'] = array(
			'label'  => __( 'Only when sent manually', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'entity' => 'order',
			'group'  => __( 'Orders', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
		);

		/**
		 * Filter feed events.
		 *
		 * @since 1.0.0
		 * @param array<string,array> $events Event id => {label, entity, group}. Add-ons add their own events (and the code that fires them).
		 */
		return (array) apply_filters( 'wksfc_feed_events', $events );
	}

	/**
	 * Whether an event is registered.
	 *
	 * @param string $event Event id.
	 * @return bool
	 */
	public static function is_available( $event ) {
		$all = self::all();
		return isset( $all[ $event ] );
	}
}
