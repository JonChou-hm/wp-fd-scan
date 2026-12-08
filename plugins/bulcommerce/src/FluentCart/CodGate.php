<?php
/**
 * Whether this FluentCart cart may pay cash on delivery.
 *
 * The three answers that decide it on the WooCommerce checkout were deciding nothing here: a shop
 * running both was switching cash on delivery off for a courier and watching FluentCart go on
 * offering it, and the screens gave no hint that a setting covered half the shop.
 *
 * All three are asked at one point, FluentCart's own gateway gate, which governs both the list the
 * buyer sees and the method the checkout accepts - so a buyer cannot post their way past it:
 *
 * The courier and the kind of delivery, as the shop set them ("no cash on delivery with Econt to an
 * address"). The parcel locker, where it is the courier that decides and most of them do not collect
 * cash there at all; that switch is off by default, so this is the one most likely to have been
 * sending the courier to collect money it would refuse to take. And the buyer, where the shop runs a
 * risk check: a telephone that fails it was already refused cash on delivery on the other checkout.
 *
 * Everything is read from the cart, never from $_POST. FluentCart's checkout is a REST route whose
 * body its own request wrapper merges out of WP_REST_Request, so on a JSON checkout the superglobal
 * is empty; and when the list is merely being drawn there is no request to read at all. The cart is
 * server-side state that is there in both cases.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\Shipping\Checkout\CodRules;
use BulCommerce\Shipping\CourierProfiles;

final class CodGate {

	public function register(): void {
		if ( ! \BulCommerce\Store::has_fluent() ) {
			return;
		}
		// FluentCart applies this both when it renders the methods and when it checks the posted one
		// (Services/Payments/PaymentHelper), so one hook closes the door and hides it.
		add_filter( 'fluent_cart/checkout_active_payment_methods', array( self::class, 'gate' ), 10, 2 );
	}

	/**
	 * @param mixed $methods the gateways FluentCart would allow: slugs when the posted method is
	 *                       being checked, gateway objects when the checkout is being drawn
	 * @param mixed $context ['cart' => the cart being paid for]
	 * @return mixed
	 */
	public static function gate( $methods, $context = array() ) {
		if ( ! is_array( $methods ) || ! $methods ) {
			return $methods;
		}
		$cod = array_filter( $methods, static fn( $m ): bool => Payments::COD === self::slug_of( $m ) );
		if ( ! $cod || ! self::refused( $context ) ) {
			return $methods;
		}
		// Keys are kept: the renderer's list is a plain list, but another listener may have keyed it.
		return array_filter( $methods, static fn( $m ): bool => Payments::COD !== self::slug_of( $m ) );
	}

	/**
	 * The slug of one entry of that list, whichever of the two shapes it arrives in.
	 *
	 * @param mixed $method
	 */
	private static function slug_of( $method ): string {
		if ( is_string( $method ) ) {
			return $method;
		}
		if ( is_object( $method ) && method_exists( $method, 'getMeta' ) ) {
			$meta = (array) $method->getMeta();
			return (string) ( $meta['slug'] ?? $meta['route'] ?? '' );
		}
		return '';
	}

	/**
	 * @param mixed $context
	 */
	private static function refused( $context ): bool {
		$cart = is_array( $context ) ? ( $context['cart'] ?? null ) : null;
		$pick = Rate::parse( self::chosen_rate( $cart ) );
		if ( $pick ) {
			$profile = CourierProfiles::all()[ $pick['courier'] ] ?? null;
			if ( Rate::LOCKER === $pick['type'] ) {
				// The courier's own answer, not the shop's: a locker where no cash is collected.
				if ( $profile && ! $profile->cod_at_lockers() ) {
					return true;
				}
			} elseif ( CodRules::enabled() && CodRules::refuses( $pick['courier'], $pick['type'] ) ) {
				return true;
			}
		}
		$phone = self::phone( $cart );
		if ( '' === $phone ) {
			return false; // nothing to judge a buyer by yet
		}
		if ( \BulCommerce\Risk\RiskCheck::enabled() && ( new \BulCommerce\Risk\RiskCheck() )->refuses_cod( $phone ) ) {
			return true;
		}
		return \BulCommerce\Guard\Guard::enabled() && ( new \BulCommerce\Guard\Guard() )->refuses_cod( $phone );
	}

	/**
	 * The delivery this cart has chosen, as FluentCart keeps it on the cart itself.
	 *
	 * @param mixed $cart
	 */
	private static function chosen_rate( $cart ): string {
		$shipping = self::checkout_data( $cart, 'shipping_data' );
		return trim( (string) ( $shipping['shipping_method_id'] ?? '' ) );
	}

	/**
	 * The telephone this cart is being checked out with, for the shops that check one.
	 *
	 * @param mixed $cart
	 */
	private static function phone( $cart ): string {
		$form = self::checkout_data( $cart, 'form_data' );
		foreach ( array( 'billing_phone', 'shipping_phone', 'phone' ) as $key ) {
			$value = $form[ $key ] ?? null;
			if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
				return sanitize_text_field( (string) $value );
			}
		}
		return '';
	}

	/**
	 * One section of the cart's checkout data, whether FluentCart hands it over decoded or as JSON.
	 *
	 * @param mixed $cart
	 * @return array<string,mixed>
	 */
	private static function checkout_data( $cart, string $section ): array {
		if ( ! is_object( $cart ) ) {
			return array();
		}
		$data = $cart->checkout_data ?? null;
		$data = is_string( $data ) ? json_decode( $data, true ) : $data;
		$part = is_array( $data ) ? ( $data[ $section ] ?? array() ) : array();
		return is_array( $part ) ? $part : array();
	}
}
