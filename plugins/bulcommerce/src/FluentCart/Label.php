<?php
/**
 * The label of a FluentCart waybill, as a page the merchant can open.
 *
 * A courier hands over a label as the bytes of a PDF. FluentCart keeps a label as a web address and
 * puts it on the shipment for the merchant to click, so the bytes need a door: this one. It opens only
 * for someone who may work with the shop's orders, and it asks the courier for the label each time
 * rather than keeping a copy, because a cancelled waybill must stop printing.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\LabelPage;

final class Label {

	public const ACTION = 'bulcom_fc_label';

	/** Who may print a waybill: whoever may work with the shop's orders. */
	public const CAPABILITY = 'manage_options';

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'send' ) );
	}

	/** The address of this order's label, with the format the merchant last printed in. */
	public static function url( int $order_id, string $format = '' ): string {
		return add_query_arg(
			array_filter(
				array(
					'action'   => self::ACTION,
					'order'    => $order_id,
					'format'   => $format,
					'_wpnonce' => wp_create_nonce( self::ACTION . '_' . $order_id ),
				)
			),
			admin_url( 'admin-post.php' )
		);
	}

	/** Ask the courier for the label and send it to the browser. */
	public function send(): void {
		$order_id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		check_admin_referer( self::ACTION . '_' . $order_id );
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}

		$order   = self::order( $order_id );
		$waybill = $order ? Shipment::saved( $order ) : null;
		if ( ! $waybill ) {
			wp_die( esc_html__( 'This order has no waybill to print.', 'bulcommerce' ), 404 );
		}
		$profile = CourierProfiles::all()[ $waybill->courier ] ?? null;
		if ( ! $profile ) {
			wp_die( esc_html__( 'The courier of this waybill is no longer set up.', 'bulcommerce' ), 404 );
		}

		try {
			$pdf = $profile->courier()->label_pdf( $waybill );
		} catch ( \Throwable $e ) {
			wp_die( esc_html( $e->getMessage() ), 502 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the referer is checked above.
		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : '';
		if ( '' !== $format && in_array( $format, array_keys( LabelPage::formats() ), true ) ) {
			$pdf = LabelPage::fit( $pdf, $format );
		}

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . sanitize_file_name( $waybill->courier . '-' . $waybill->number . '.pdf' ) . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the courier's PDF, sent as it came.
		exit;
	}

	/** Whether the current user may print a waybill of this shop. */
	public static function allowed(): bool {
		return current_user_can( self::CAPABILITY ) || current_user_can( 'manage_woocommerce' ) || current_user_can( 'edit_shop_orders' );
	}

	/**
	 * The FluentCart order, or null.
	 *
	 * @return mixed
	 */
	private static function order( int $order_id ) {
		if ( $order_id < 1 || ! class_exists( '\FluentCart\App\Models\Order' ) ) {
			return null;
		}
		return \FluentCart\App\Models\Order::query()->find( $order_id );
	}
}
