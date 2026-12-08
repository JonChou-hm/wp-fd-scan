<?php
/**
 * Order screen box.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Admin;

use Webkul\SalesforceConnector\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * "Salesforce" side box on the order edit screen (HPOS and legacy).
 */
class Order_Metabox {

	/**
	 * Hook.
	 */
	public function register() {
		add_action( 'add_meta_boxes', array( $this, 'add' ), 30 );
	}

	/**
	 * Add box.
	 */
	public function add() {
		if ( ! Capabilities::current_user_can() || ! function_exists( 'wc_get_page_screen_id' ) ) {
			return;
		}
		add_meta_box( 'wksfc-order', __( 'Salesforce', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), array( $this, 'render' ), wc_get_page_screen_id( 'shop-order' ), 'side', 'default' );
	}

	/**
	 * Render root.
	 *
	 * @param \WP_Post|\WC_Order $post_or_order Object.
	 */
	public function render( $post_or_order ) {
		$order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}
		echo '<div id="wksfc-order-metabox" data-order-id="' . esc_attr( (string) $order->get_id() ) . '"><p class="wksfc-loading">' . esc_html__( 'Loading…', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) . '</p></div>';
	}
}
