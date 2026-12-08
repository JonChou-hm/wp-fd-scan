<?php
/**
 * Nothing is paid at a parcel locker: the buyer collects the parcel from the machine,
 * with no one there to take cash. With delivery to a locker the order is paid in advance,
 * so cash on delivery is not offered — on the classic and the block checkout alike, and
 * refused if it is posted anyway.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

use BulCommerce\Shipping\Methods\LockerMethod;
use BulCommerce\Shipping\Methods\OfficeMethod;

final class LockerPayment {

	public function register(): void {
		add_filter( 'woocommerce_available_payment_gateways', array( $this, 'without_cash_on_delivery' ), 20 );
		add_action( 'woocommerce_review_order_before_payment', array( $this, 'notice' ) );
		// WooCommerce fires that hook just ABOVE <div id="payment">, and the checkout's AJAX replaces only
		// the #payment div — so the line was printed once and then stayed, telling a buyer who had moved
		// to an office that nothing can be paid at a parcel locker, next to the cash-on-delivery option
		// that had correctly come back. It is a fragment of its own now, replaced on every change.
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'notice_fragment' ) );
	}

	/** Whether the buyer's delivery is to a parcel locker. */
	public static function to_locker(): bool {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return false;
		}
		$method = ClassicDeliveryFields::chosen_method();
		if ( ! $method instanceof OfficeMethod ) {
			return false;
		}
		if ( $method instanceof LockerMethod || OfficeMethod::POINTS_LOCKERS === $method->points() ) {
			return true;
		}
		if ( ! $method->includes_lockers() ) {
			return false;
		}
		// A method that lists offices and lockers together: the point chosen decides.
		$code = (string) ( ( new ClassicDeliveryFields() )->selection( $method->courier_id() )['office_code'] ?? '' );
		if ( '' === $code ) {
			return false;
		}
		$office = $method->profile()->nomenclature()->office( $code );
		return is_array( $office ) && ! empty( $office['is_locker'] );
	}

	/** Whether an order already placed goes to a parcel locker (its payment page). */
	public static function order_to_locker( \WC_Order $order ): bool {
		$delivery = \BulCommerce\Shipping\Delivery::from_order( $order );
		if ( ! $delivery || '' === $delivery->office_code ) {
			return false;
		}
		if ( $delivery->is_locker ) {
			return true; // recorded when the buyer chose it, so it holds even if the office later drops out of the list
		}
		$profile = \BulCommerce\Shipping\CourierProfiles::all()[ $delivery->courier ] ?? null;
		$office  = $profile ? $profile->nomenclature()->office( $delivery->office_code ) : null;
		return is_array( $office ) && ! empty( $office['is_locker'] );
	}

	/**
	 * @param array<string,\WC_Payment_Gateway> $gateways
	 * @return array<string,\WC_Payment_Gateway>
	 */
	public function without_cash_on_delivery( $gateways ) {
		if ( ! is_array( $gateways ) || ! isset( $gateways['cod'] ) || ! function_exists( 'WC' ) || ! WC()->session ) {
			return $gateways;
		}
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $gateways; // the order screen and settings list every gateway
		}
		// The payment page of an order: its own delivery decides, not what this visitor's cart chose.
		$paying = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' ) ? wc_get_order( absint( get_query_var( 'order-pay' ) ) ) : null;
		if ( $paying instanceof \WC_Order ? ( self::order_to_locker( $paying ) && ! self::order_locker_takes_cod( $paying ) ) || CodRules::refused_for_order( $paying ) : self::cod_refused() ) {
			unset( $gateways['cod'] );
		}
		return $gateways;
	}

	/** The courier of the buyer's chosen locker delivery, or null when the delivery is not to a locker. */
	private static function locker_profile(): ?\BulCommerce\Shipping\CourierProfile {
		if ( ! self::to_locker() ) {
			return null;
		}
		$method = ClassicDeliveryFields::chosen_method();
		return $method instanceof OfficeMethod ? $method->profile() : null;
	}

	/** The buyer's delivery is to a parcel locker whose courier does not collect cash there. */
	public static function locker_refuses_cod(): bool {
		$profile = self::locker_profile();
		return null !== $profile && ! $profile->cod_at_lockers();
	}

	/** Whether the already-placed order goes to a locker whose courier collects cash there. */
	private static function order_locker_takes_cod( \WC_Order $order ): bool {
		$delivery = \BulCommerce\Shipping\Delivery::from_order( $order );
		$profile  = $delivery ? ( \BulCommerce\Shipping\CourierProfiles::all()[ $delivery->courier ] ?? null ) : null;
		return $profile ? $profile->cod_at_lockers() : false;
	}

	/**
	 * Cash on delivery is not offered with the buyer's delivery: a parcel locker whose courier does not
	 * collect cash there, or the shop's choice for the courier.
	 */
	public static function cod_refused(): bool {
		return self::locker_refuses_cod() || CodRules::refused_for_cart();
	}

	public function notice(): void {
		echo self::notice_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in notice_html().
	}

	/**
	 * The same line, handed to the checkout's AJAX so it is replaced along with the payment methods it
	 * explains. The wrapper is always printed, empty when there is nothing to say: jQuery can only
	 * replace an element that is already on the page.
	 *
	 * @param array<string,string>|mixed $fragments
	 * @return array<string,string>|mixed
	 */
	public function notice_fragment( $fragments ) {
		if ( is_array( $fragments ) ) {
			$fragments['.bulcom-cod-note'] = self::notice_html();
		}
		return $fragments;
	}

	/** Why cash on delivery is not among the payment methods, or an empty wrapper when it is. */
	private static function notice_html(): string {
		$say = '';
		if ( \BulCommerce\Checkout\CodGateway::enabled() ) {
			if ( self::locker_refuses_cod() ) {
				$say = esc_html__( 'Nothing can be paid at a parcel locker, so an order delivered to one is paid in advance: cash on delivery is not available.', 'bulcommerce' );
			} elseif ( CodRules::refused_for_cart() ) {
				$say = esc_html__( 'Cash on delivery is not available with this delivery option.', 'bulcommerce' );
			}
		}
		// No whitespace inside the wrapper: with nothing to say it must leave no room on the page.
		return '<div class="bulcom-cod-note">' . ( '' !== $say ? '<p class="bulcom-locker-payment">' . $say . '</p>' : '' ) . '</div>';
	}
}
