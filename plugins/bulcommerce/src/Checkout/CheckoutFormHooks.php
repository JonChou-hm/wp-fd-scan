<?php
/**
 * Where the shop's own checkout form hangs, without reading it.
 *
 * CheckoutForm is 21 KB about which fields the checkout shows and what each one is called. It also
 * answers WooCommerce's three field-visibility settings, which is why the option names live here:
 * the filters have to be in the table on every request, and reading the class to learn three option
 * names was the whole cost.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Checkout;

use BulCommerce\Support\DefersHooks;

final class CheckoutFormHooks {

	use DefersHooks;

	/**
	 * WooCommerce's own settings for the three fields the shop's form takes over.
	 *
	 * @var array<string,string>
	 */
	public const WC_OPTIONS = array(
		'company'   => 'woocommerce_checkout_company_field',
		'address_2' => 'woocommerce_checkout_address_2_field',
		'phone'     => 'woocommerce_checkout_phone_field',
	);

	public static function target(): string {
		return CheckoutForm::class;
	}

	/**
	 * assets() asks whether this is a checkout and leaves if it is not, and wp_enqueue_scripts fires
	 * on every page of the shop.
	 *
	 * @return array<int,string>
	 */
	public static function only_on_checkout(): array {
		return array( 'assets' );
	}

	/** @return array<int,array{0:string,1:string,2?:int,3?:int}> hook, method, priority, arguments */
	public static function hooks(): array {
		return array(
			array( 'woocommerce_checkout_fields', 'classic_fields', 60 ),
			array( 'woocommerce_get_country_locale', 'country_locale', 20 ),
			array( 'woocommerce_enable_order_notes_field', 'order_notes_field', 20 ),
			array( 'wp_enqueue_scripts', 'assets', 20 ),
		);
	}

	/** WooCommerce's three field settings, answered without reading the form. */
	public static function register_own(): void {
		foreach ( array_keys( self::WC_OPTIONS ) as $short ) {
			// Early, so the plugin's own rules still have the last word: a courier needs the telephone,
			// and the shop may have hidden WooCommerce's company field in favour of the invoice fields.
			$answer = static fn( $value ) => CheckoutForm::visibility_option( (string) $short, $value );
			add_filter( 'option_' . self::WC_OPTIONS[ $short ], $answer, 5 );
			add_filter( 'default_option_' . self::WC_OPTIONS[ $short ], $answer, 5 );
		}
	}
}
