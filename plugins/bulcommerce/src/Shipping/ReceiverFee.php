<?php
/**
 * The courier fee a buyer pays to the courier on delivery, shown next to the order
 * total: with "the receiver pays" the fee is not part of the order (the shop does not
 * collect it), so the order says "Delivery 0.00" and the buyer and the merchant could
 * not see what the delivery will cost. The total itself is never changed — invoices,
 * cash on delivery and the payment stay the goods only — only two informative rows are
 * added: the expected fee and the total with delivery.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

use BulCommerce\Vat\Money;

final class ReceiverFee {

	/**
	 * The "≈" before a courier fee the buyer pays on delivery, shown only when the amount is an
	 * estimate — a price from the merchant's table. When the courier priced the parcel itself the
	 * amount is its own exact fee, not a guess, so no "≈" is shown. A shop that would rather never
	 * mark a fee as approximate turns it off in the checkout design; then the amount is always plain.
	 *
	 * @param bool $estimated whether the shown amount is an estimate (a table price) rather than the courier's live price.
	 */
	public static function approx( bool $estimated = true ): string {
		if ( ! $estimated ) {
			return '';
		}
		return \BulCommerce\Settings::yes( 'approx_courier_fee' ) ? '≈ ' : '';
	}

	public function register(): void {
		add_action( 'woocommerce_admin_order_totals_after_total', array( $this, 'admin_rows' ) );
		add_filter( 'woocommerce_get_order_item_totals', array( $this, 'order_rows' ), 20, 2 );
		add_action( 'woocommerce_review_order_after_order_total', array( $this, 'checkout_rows' ) );
		add_action( 'woocommerce_cart_totals_after_order_total', array( $this, 'checkout_rows' ) );
	}

	/** Expected fee of the courier lines the receiver pays for, in minor units (0 when none). */
	public static function for_order( \WC_Order $order ): int {
		return self::totals_for_order( $order )[0];
	}

	/**
	 * Fee and whether it is only an estimate, for the courier lines the receiver pays for.
	 *
	 * @return array{0:int,1:bool} the fee in minor units, and true when any of it is a table price (an estimate) rather than the courier's live price.
	 */
	public static function totals_for_order( \WC_Order $order ): array {
		$sum       = 0;
		$estimated = false;
		foreach ( $order->get_items( 'shipping' ) as $item ) {
			if ( 'yes' !== (string) $item->get_meta( '_bulcom_receiver_pays' ) ) {
				continue;
			}
			$sum += Money::to_minor( (float) $item->get_meta( '_bulcom_courier_fee' ) );
			if ( Quote::SOURCE_LIVE !== (string) $item->get_meta( '_bulcom_price_source' ) ) {
				$estimated = true;
			}
		}
		return array( max( 0, $sum ), $estimated );
	}

	/** The same for the delivery options chosen in the cart. */
	public static function for_cart(): int {
		return self::totals_for_cart()[0];
	}

	/** Whether the cart's expected courier fee is only an estimate (a table price). */
	public static function estimated_for_cart(): bool {
		return self::totals_for_cart()[1];
	}

	/** @return array{0:int,1:bool} fee in minor units, and whether any of it is an estimate. */
	public static function totals_for_cart(): array {
		if ( ! function_exists( 'WC' ) || ! WC()->shipping() || ! WC()->session ) {
			return array( 0, false );
		}
		$chosen    = (array) WC()->session->get( 'chosen_shipping_methods', array() );
		$sum       = 0;
		$estimated = false;
		foreach ( WC()->shipping()->get_packages() as $index => $package ) {
			$rate = $package['rates'][ $chosen[ $index ] ?? '' ] ?? null;
			if ( ! $rate instanceof \WC_Shipping_Rate ) {
				continue;
			}
			$meta = $rate->get_meta_data();
			if ( 'yes' === ( $meta['_bulcom_receiver_pays'] ?? '' ) ) {
				$sum += Money::to_minor( (float) ( $meta['_bulcom_courier_fee'] ?? 0 ) );
				if ( Quote::SOURCE_LIVE !== (string) ( $meta['_bulcom_price_source'] ?? '' ) ) {
					$estimated = true;
				}
			}
		}
		return array( max( 0, $sum ), $estimated );
	}

	/**
	 * @return array{0:string,1:string,2:string,3:string} fee label, fee, total label, total
	 */
	private static function rows( int $fee_minor, int $total_minor, string $currency, bool $estimated ): array {
		$args = array( 'currency' => $currency );
		return array(
			__( 'Delivery, paid to the courier on arrival', 'bulcommerce' ),
			self::approx( $estimated ) . wc_price( (float) Money::to_decimal( $fee_minor ), $args ),
			__( 'Total with delivery', 'bulcommerce' ),
			self::approx( $estimated ) . wc_price( (float) Money::to_decimal( $total_minor + $fee_minor ), $args ),
		);
	}

	/** The delivery amount shown on the single "Delivery" row: the fee, marked as paid to the courier. */
	private static function fee_value( int $fee_minor, string $currency, bool $estimated ): string {
		return self::approx( $estimated ) . wc_price( (float) Money::to_decimal( $fee_minor ), array( 'currency' => $currency ) )
			. ' <span class="bulcom-paid-courier">(' . esc_html__( 'paid to the courier', 'bulcommerce' ) . ')</span>';
	}

	/** @param int $order_id */
	public function admin_rows( $order_id ): void {
		$order = wc_get_order( (int) $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		[ $fee, $estimated ] = self::totals_for_order( $order );
		if ( ! $fee ) {
			return;
		}
		[ $fee_label, $fee_html, $total_label, $total_html ] = self::rows( $fee, Money::to_minor( (float) $order->get_total() ) - Money::to_minor( (float) $order->get_total_refunded() ), $order->get_currency(), $estimated );
		printf(
			'<tr><td class="label">%1$s:</td><td width="1%%"></td><td class="total">%2$s</td></tr><tr><td class="label" style="font-weight:600">%3$s:</td><td width="1%%"></td><td class="total" style="font-weight:600">%4$s</td></tr>',
			esc_html( $fee_label ),
			wp_kses_post( $fee_html ),
			esc_html( $total_label ),
			wp_kses_post( $total_html )
		);
		echo '<tr><td colspan="3" class="label" style="color:#646970;font-size:12px">' . esc_html__( 'Not part of the order total: the buyer pays the courier directly, so invoices and payments do not include it.', 'bulcommerce' ) . '</td></tr>';
	}

	/**
	 * Thank-you page, order e-mails and "My account": the two rows after the total.
	 *
	 * @param array<string,array{label:string,value:string}> $rows
	 * @param \WC_Order|mixed                                  $order
	 */
	public function order_rows( $rows, $order ) {
		if ( ! is_array( $rows ) || ! $order instanceof \WC_Order ) {
			return $rows;
		}
		[ $fee, $estimated ] = self::totals_for_order( $order );
		if ( ! $fee ) {
			return $rows;
		}
		$total_label = __( 'Total with delivery', 'bulcommerce' );
		$total_html  = self::approx( $estimated ) . wc_price( (float) Money::to_decimal( Money::to_minor( (float) $order->get_total() ) + $fee ), array( 'currency' => $order->get_currency() ) );
		// One delivery line: put the fee (paid to the courier) on the order's own shipping row instead of
		// adding a second delivery row next to WooCommerce's 0.00 one, which read as two conflicting lines.
		if ( isset( $rows['shipping'] ) ) {
			$rows['shipping']['value'] = self::fee_value( $fee, $order->get_currency(), $estimated );
		}
		$added = array(
			'bulcom_total_with_fee' => array(
				'label' => $total_label . ':',
				'value' => $total_html,
			),
		);
		// Right under the order total, before the payment method.
		$at = array_search( 'order_total', array_keys( $rows ), true );
		return false === $at ? $rows + $added : array_slice( $rows, 0, $at + 1, true ) + $added + array_slice( $rows, $at + 1, null, true );
	}

	/** Classic checkout and cart: only the total with delivery — the fee already shows on the delivery row. */
	public function checkout_rows(): void {
		[ $fee, $estimated ] = self::totals_for_cart();
		if ( ! $fee || ! WC()->cart ) {
			return;
		}
		$total_html = self::approx( $estimated ) . wc_price( (float) Money::to_decimal( Money::to_minor( (float) WC()->cart->get_total( 'edit' ) ) + $fee ), array( 'currency' => get_woocommerce_currency() ) );
		printf(
			'<tr class="bulcom-total-with-fee"><th>%1$s</th><td data-title="%1$s"><strong>%2$s</strong></td></tr>',
			esc_html__( 'Total with delivery', 'bulcommerce' ),
			wp_kses_post( $total_html )
		);
	}
}
