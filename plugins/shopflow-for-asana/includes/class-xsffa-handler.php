<?php
/**
 * ShopFlow Handler.
 *
 * @package shopflow-for-asana
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class XSFFA_Handler
 *
 * Synchronize WooCommerce orders to Asana tasks.
 *
 * @package shopflow-for-asana
 */
class XSFFA_Handler {

	/**
	 * Constructor
	 */
	public function __construct() {
		add_action( 'woocommerce_thankyou', array( $this, 'handle_order_create' ) );
	}

	/**
	 * Handles the order created event.
	 *
	 * @param int $order_id WooCommerce Order ID.
	 *
	 * @return void
	 */
	public function handle_order_create( $order_id ) {
		$auto_sync    = xsffa_core()->settings->options['auto_sync'] ?? false;
		$access_token = xsffa_core()->settings->options['access_token'] ?? false;
		$project_id   = xsffa_core()->settings->options['project_id'] ?? false;

		if ( ! $auto_sync || empty( $access_token ) || empty( $project_id ) ) {
			return;
		}

		xsffa_core()->asana_api->sync_order( $order_id );
	}
}
