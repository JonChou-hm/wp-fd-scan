<?php
/**
 * "Card payment (Stripe)" box on the order screen: the payment, the customer and the raw ids, each
 * linked to the Stripe Dashboard in the order's own mode (test or live), so the merchant can trace
 * the transaction without leaving WooCommerce.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Stripe\Admin;

use BulCommerce\Stripe\StripeSettings;

final class StripeOrderPanel {

	public function register(): void {
		// In the main order column, under the order details — not the sidebar.
		add_action( 'woocommerce_admin_order_data_after_order_details', array( $this, 'render' ) );
	}

	/** @param \WP_Post|\WC_Order $object */
	public function render( $object ): void {
		$order = $object instanceof \WC_Order ? $object : ( isset( $object->ID ) ? wc_get_order( $object->ID ) : null );
		// Only card orders that actually have a Stripe transaction; otherwise show nothing (no empty block).
		if ( ! $order instanceof \WC_Order || StripeSettings::GATEWAY_ID !== $order->get_payment_method() ) {
			return;
		}
		$charge   = (string) $order->get_meta( StripeSettings::META_CHARGE );
		$intent   = (string) $order->get_meta( StripeSettings::META_INTENT );
		$customer = (string) $order->get_meta( StripeSettings::META_CUSTOMER );
		$mode     = (string) $order->get_meta( StripeSettings::META_MODE );
		$paid     = 'yes' === $order->get_meta( StripeSettings::META_PAID );
		// A bordered block in the order column (like the courier delivery block), clearing the floated
		// address columns above it so it sits on its own row.
		echo '<div style="clear:both;margin:12px 0 0;padding:12px 14px;border:1px solid #dbe3ee;border-radius:8px;background:#fff;max-width:520px">';
		echo '<h4 style="margin:0 0 8px">' . esc_html__( 'Card payment (Stripe)', 'bulcommerce' ) . '</h4>';
		if ( '' === $charge && '' === $intent ) {
			echo '<p style="margin:0">' . esc_html__( 'No Stripe transaction is recorded for this order yet.', 'bulcommerce' ) . '</p></div>';
			return;
		}
		// Default to the test dashboard when the mode was not recorded, so a link never points at a live
		// transaction by mistake.
		$test = 'live' !== $mode;
		$base = 'https://dashboard.stripe.com/' . ( $test ? 'test/' : '' );

		printf(
			'<p style="margin:.2em 0"><span style="display:inline-block;padding:1px 7px;border-radius:9px;font-size:11px;font-weight:600;%1$s">%2$s</span> %3$s</p>',
			$test ? 'background:#fef3c7;color:#92400e' : 'background:#dcfce7;color:#166534',
			esc_html( $test ? __( 'Test mode', 'bulcommerce' ) : __( 'Live', 'bulcommerce' ) ),
			esc_html( $paid ? __( 'Paid', 'bulcommerce' ) : __( 'Authorised, not captured', 'bulcommerce' ) )
		);

		echo '<ul style="margin:.4em 0 0;list-style:disc;padding-left:18px">';
		if ( '' !== $intent ) {
			printf(
				'<li><a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a></li>',
				esc_url( $base . 'payments/' . $intent ),
				esc_html__( 'View the payment in Stripe ↗', 'bulcommerce' )
			);
		}
		if ( '' !== $customer ) {
			printf(
				'<li><a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a></li>',
				esc_url( $base . 'customers/' . $customer ),
				esc_html__( 'View the customer in Stripe ↗', 'bulcommerce' )
			);
		}
		echo '</ul>';

		echo '<p style="margin:.6em 0 0;color:#64748b;font-size:11px;word-break:break-all">';
		if ( '' !== $charge ) {
			echo esc_html__( 'Charge', 'bulcommerce' ) . ': <code>' . esc_html( $charge ) . '</code><br>';
		}
		if ( '' !== $intent ) {
			echo esc_html__( 'Payment', 'bulcommerce' ) . ': <code>' . esc_html( $intent ) . '</code>';
		}
		echo '</p>';
		echo '</div>';
	}
}
