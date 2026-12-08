<?php
/**
 * What the buyer sees about the delivery after ordering: the waybill number (with
 * the courier's tracking page) and the expected delivery date, on the order
 * received page, in the account's order view and in the customer's order e-mails.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\Delivery;
use BulCommerce\Shipping\WaybillService;

final class OrderTracking {

	public function register(): void {
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'order_page' ) );
		add_action( 'woocommerce_email_after_order_table', array( $this, 'email' ), 15, 4 );
	}

	/**
	 * The lines to show for an order, or none. $place is where they will appear
	 * ('thankyou'|'account'|'email'), which decides whether the expected date is included.
	 *
	 * @return array{courier:string,waybill:string,tracking:string,date:string,days:string}|null
	 */
	public static function details( \WC_Order $order, string $place = 'thankyou' ): ?array {
		$delivery = Delivery::from_order( $order );
		$waybill  = WaybillService::active( $order );
		$courier  = $waybill ? $waybill->courier : ( $delivery ? $delivery->courier : '' );
		$profile  = CourierProfiles::all()[ $courier ] ?? null;
		if ( ! $profile ) {
			return null;
		}
		$out = array(
			'courier'  => $profile->display_name(),
			'waybill'  => '',
			'tracking' => '',
			'date'     => '',
			'days'     => '',
		);
		if ( $waybill && $profile->yes( 'tracking_to_customer' ) ) {
			$out['waybill'] = $waybill->number;
			// The shop's own tracking page when it has one — it carries the order with it; else the courier's site.
			$own             = \BulCommerce\Shipping\Tracking\TrackingPage::url( $order );
			$out['tracking'] = '' !== $own ? $own : $profile->tracking_url( $waybill->number );
		}
		if ( $profile->supports( 'delivery_date' ) && DeliveryDateDisplay::shows( $place, $courier ) ) {
			$date = $waybill ? $waybill->expected_delivery : '';
			if ( '' === $date ) {
				foreach ( $order->get_items( 'shipping' ) as $item ) {
					$date = '' !== $date ? $date : (string) $item->get_meta( '_bulcom_delivery_date' );
				}
			}
			// A date that has passed is not "expected" any more.
			$out['date'] = '' !== $date && $date >= current_datetime()->format( 'Y-m-d' ) ? $date : '';
			$out['days'] = $out['date'] && $delivery ? DeliveryDates::serving_days( $profile, $delivery->city_id ) : '';
		}
		return '' !== $out['waybill'] || '' !== $out['date'] ? $out : null;
	}

	/** @param mixed $order */
	public function order_page( $order ): void {
		// The one hook serves both the order-received (thank-you) page and the account's order view.
		$place   = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'view-order' ) ? 'account' : 'thankyou';
		$details = $order instanceof \WC_Order ? self::details( $order, $place ) : null;
		/**
		 * Whether to print the delivery lines here. A skin that shows the same thing in its own layout
		 * (the paid edition's order-received page) answers no, so they are not said twice.
		 *
		 * @param bool            $show
		 * @param \WC_Order|mixed $order
		 * @param string          $place
		 */
		if ( ! $details || ! apply_filters( 'bulcommerce_order_tracking_section', true, $order, $place ) ) {
			return;
		}
		echo '<section class="woocommerce-bulcom-delivery"><h2 class="woocommerce-column__title">' . esc_html__( 'Delivery', 'bulcommerce' ) . '</h2>' . self::html( $details ) . '</section>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html() escapes.
	}

	/**
	 * @param mixed $order
	 * @param mixed $sent_to_admin
	 * @param mixed $plain_text
	 */
	public function email( $order, $sent_to_admin = false, $plain_text = false, $email = null ): void {
		$details = $order instanceof \WC_Order && ! $sent_to_admin ? self::details( $order, 'email' ) : null;
		if ( ! $details ) {
			return;
		}
		if ( $plain_text ) {
			echo "\n" . esc_html( mb_strtoupper( __( 'Delivery', 'bulcommerce' ) ) ) . "\n\n";
			foreach ( self::lines( $details ) as $line ) {
				echo esc_html( $line ) . "\n";
			}
			echo "\n";
			return;
		}
		echo '<div style="margin:0 0 24px"><h2>' . esc_html__( 'Delivery', 'bulcommerce' ) . '</h2>' . self::html( $details ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html() escapes.
	}

	/** @return string[] */
	private static function lines( array $d ): array {
		$lines = array();
		if ( '' !== $d['waybill'] ) {
			/* translators: 1: courier, 2: waybill number */
			$lines[] = sprintf( __( '%1$s waybill: %2$s', 'bulcommerce' ), $d['courier'], $d['waybill'] ) . ( '' !== $d['tracking'] ? ' - ' . $d['tracking'] : '' );
		}
		if ( '' !== $d['date'] ) {
			$lines[] = DeliveryDates::text( $d['date'] );
		}
		if ( '' !== $d['days'] ) {
			$lines[] = $d['days'];
		}
		return $lines;
	}

	private static function html( array $d ): string {
		$html = '';
		if ( '' !== $d['waybill'] ) {
			/* translators: 1: courier, 2: waybill number */
			$text  = esc_html( sprintf( __( '%1$s waybill: %2$s', 'bulcommerce' ), $d['courier'], $d['waybill'] ) );
			$html .= '<p style="margin:0 0 6px">' . $text . ( '' !== $d['tracking'] ? ' - <a href="' . esc_url( $d['tracking'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'track the shipment', 'bulcommerce' ) . '</a>' : '' ) . '</p>';
		}
		if ( '' !== $d['date'] ) {
			$html .= '<p style="margin:0 0 6px"><strong>' . esc_html( DeliveryDates::text( $d['date'] ) ) . '</strong></p>';
		}
		if ( '' !== $d['days'] ) {
			$html .= '<p style="margin:0 0 6px">' . esc_html( $d['days'] ) . '</p>';
		}
		return $html;
	}
}
