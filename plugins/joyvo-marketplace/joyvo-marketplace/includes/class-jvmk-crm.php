<?php
/**
 * Optional: every marketplace sale into the CRM (same connection token as the CRM plugin; the buyer becomes or updates a
 * contact with what they bought and from which store). Nothing is sent unless the admin pasted a token.
 *
 * @package JoyvoMarketplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CRM hand-off.
 */
class JVMK_CRM {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'jvmk_order_paid', array( __CLASS__, 'send_order' ), 10, 2 );
	}

	/**
	 * Send one paid order.
	 *
	 * @param int   $order_id Order.
	 * @param int[] $vendors  Sellers in it.
	 */
	public static function send_order( $order_id, $vendors ) {
		$token = (string) JVMK_Settings::get( 'crm_token' );
		$api   = (string) JVMK_Settings::get( 'crm_api' );
		$order = wc_get_order( $order_id );
		if ( '' === $token || '' === $api || ! $order ) {
			return;
		}
		$stores = array_map( array( 'JVMK_Vendor', 'store_name' ), (array) $vendors );
		$items  = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = $item->get_name() . ' x' . $item->get_quantity();
		}
		wp_remote_post(
			trailingslashit( $api ) . 'api/crm/integrations/wordpress/' . rawurlencode( $token ),
			array(
				'timeout'  => 8,
				'blocking' => false,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode(
					array(
						'event' => 'marketplace_order',
						'data'  => array(
							'name'    => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
							'email'   => $order->get_billing_email(),
							'phone'   => $order->get_billing_phone(),
							'company' => $order->get_billing_company(),
							'message' => sprintf(
								/* translators: 1: order number, 2: total, 3: items, 4: stores */
								__( 'Marketplace order #%1$s, %2$s: %3$s - from %4$s', 'joyvo-marketplace' ),
								$order->get_order_number(),
								wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ),
								implode( ', ', $items ),
								implode( ', ', $stores )
							),
							'source'  => home_url( '/' ),
						),
					)
				),
			)
		);
	}
}
