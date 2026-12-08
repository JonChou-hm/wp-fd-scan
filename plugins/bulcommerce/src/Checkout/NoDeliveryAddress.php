<?php
/**
 * An order with nothing to deliver is not asked for an address.
 *
 * A cart holding only downloads or services goes nowhere, and WooCommerce still asks the buyer for a
 * street, a town and a post code before it will take the order. A shop selling a PDF may not want to
 * ask for any of that, which is what this setting is for; it is off, so a shop that has always asked
 * goes on asking.
 *
 * Two fields are never touched, for the same reasons the checkout form add-on leaves them alone: the
 * country, because WooCommerce prices the VAT by it and the block checkout refuses to hide it, and
 * the e-mail of the payer, because the order and the download go there.
 *
 * Both checkouts are served, each the way it reads the fields: the classic one takes them from the
 * checkout field list, the block one from the fields of each country, which is also what the Store
 * API validates against - so what the buyer is shown and what the order is checked against agree. A
 * field is never hidden while still required, which is the fault that made this necessary.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Checkout;

use BulCommerce\Settings;
use BulCommerce\Shipping\Checkout\CompactLayout;

final class NoDeliveryAddress {

	/** What is dropped: everything of an address but the country. */
	private const FIELDS = array( 'address_1', 'address_2', 'city', 'state', 'postcode' );

	public static function enabled(): bool {
		return Settings::yes( 'no_address_undelivered' );
	}

	/** On, at a checkout, and nothing in this cart is going anywhere. */
	public static function applies(): bool {
		return self::enabled() && ! is_admin() && self::at_checkout() && ! CompactLayout::anything_delivered();
	}

	/**
	 * Only where the cart is what is being talked about.
	 *
	 * The fields of each country are read in other places than the checkout - the address page of the
	 * buyer's account, for one - and there the cart is empty for a reason that has nothing to do with
	 * what is being sold. Taking the address off that page because the cart happens to be empty would
	 * be a different thing altogether, and not one anybody asked for.
	 */
	private static function at_checkout(): bool {
		if ( \BulCommerce\Shipping\Checkout\OnCheckout::now() ) {
			return true;
		}
		// The classic checkout places the order through ?wc-ajax=checkout, which is no page at all: the
		// main query is the shop's front page, so is_checkout() is false there. WooCommerce rebuilds the
		// field list in that request to validate what was posted - and if this says no there, the rows
		// the buyer was never shown come back as required and the order cannot be placed at all. Which
		// is the very fault this setting exists to undo, moved from the form to the Place order button.
		// Every wc-ajax endpoint is about the cart, so the endpoint is not worth naming.
		if ( isset( $_GET['wc-ajax'] ) || ( defined( 'WC_DOING_AJAX' ) && WC_DOING_AJAX ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which kind of request this is, nothing is acted on.
			return true;
		}
		// The block checkout speaks through the Store API, which is a REST request and no page either.
		$route = (string) ( $GLOBALS['wp']->query_vars['rest_route'] ?? ( $_SERVER['REQUEST_URI'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared.
		return str_contains( $route, 'wc/store' );
	}

	/**
	 * Whether this shop sells anything that is not delivered at all.
	 *
	 * Asked only by the settings screen, to point the setting out to the shops it is for. A merchant
	 * whose download cannot be ordered is looking for why the order will not go through, not reading
	 * through the address settings, and would not find this on their own.
	 *
	 * One product is enough to know, so one row is asked for, and nothing is remembered: the screen
	 * that asks is drawn a few times a year, and a shop that has just added its first download must
	 * be told at once rather than tomorrow.
	 */
	public static function shop_sells_digital(): bool {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return false;
		}
		foreach ( array( 'downloadable', 'virtual' ) as $kind ) {
			$found = wc_get_products( array( 'limit' => 1, 'return' => 'ids', 'status' => 'publish', $kind => true ) );
			if ( is_array( $found ) && array() !== $found ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the settings screen should point this setting out.
	 *
	 * Only to a shop that sells something undelivered, and only while the setting is off: once it is
	 * on, saying what it is for is noise on a screen that has enough to say already.
	 */
	public static function hint_due(): bool {
		return ! self::enabled() && self::shop_sells_digital();
	}

	/**
	 * Said on the product screen, where a product is made virtual or downloadable.
	 *
	 * This is the moment the question arises - a merchant ticking these two boxes is deciding that this
	 * thing is not sent anywhere - and it is not the moment anybody goes looking through the checkout
	 * settings. The row carries show_if_virtual and show_if_downloadable, which are WooCommerce's own
	 * classes: its own script shows and hides it as the boxes are ticked, live and with no script of
	 * ours.
	 *
	 * It sits with the prices, at the top of the first tab, and not at the foot of that tab where this
	 * first put it - below the downloads and the VAT rate, a screen's worth under the two boxes it is
	 * about, which is as good as not saying it. The two boxes are the thing being read when this is
	 * worth reading, so it belongs beside them.
	 *
	 * Registered whatever the setting says, because the one who most needs to read it is the shop that
	 * has not found it yet.
	 */
	public static function register_product_hint(): void {
		add_action( 'woocommerce_product_options_pricing', array( self::class, 'product_hint' ), 20 );
	}

	public static function product_hint(): void {
		$url = \BulCommerce\Admin\SettingsPage::section_url( 'checkout' );
		printf(
			'<p class="form-field show_if_virtual show_if_downloadable" style="margin-top:4px"><strong>BulCommerce.</strong> %1$s <a href="%2$s">%3$s</a></p>',
			esc_html(
				self::enabled()
					? __( 'An order holding only products like this one is not asked for an address: that is switched on.', 'bulcommerce' )
					: __( 'This product is not delivered anywhere. An order holding only such products need not be asked for an address at all.', 'bulcommerce' )
			),
			esc_url( $url ),
			esc_html( self::enabled() ? __( 'Checkout settings', 'bulcommerce' ) : __( 'Switch it on in the checkout settings', 'bulcommerce' ) )
		);
	}

	public static function register(): void {
		// After the checkout form add-on (60 and 20), which may have had its own say about these
		// fields; what is not delivered is not asked for whatever that says.
		add_filter( 'woocommerce_checkout_fields', array( self::class, 'classic_fields' ), 70 );
		add_filter( 'woocommerce_get_country_locale', array( self::class, 'country_locale' ), 30 );
	}

	/**
	 * The classic checkout: the rows are taken out of the form altogether, so no style is needed and
	 * no theme can bring them back.
	 *
	 * @param mixed $fields
	 * @return mixed
	 */
	public static function classic_fields( $fields ) {
		if ( ! is_array( $fields ) || ! self::applies() ) {
			return $fields;
		}
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			foreach ( self::FIELDS as $short ) {
				unset( $fields[ $group ][ $group . '_' . $short ] );
			}
		}
		return $fields;
	}

	/**
	 * The block checkout and the Store API read the fields per country, so the same is written into
	 * every country the shop sells to - a country WooCommerce has no rules of its own for included,
	 * or the form would be drawn differently there.
	 *
	 * @param mixed $locales
	 * @return mixed
	 */
	public static function country_locale( $locales ) {
		if ( ! is_array( $locales ) || ! self::applies() ) {
			return $locales;
		}
		$countries = function_exists( 'WC' ) && WC()->countries
			? array_keys( array_merge( (array) WC()->countries->get_allowed_countries(), (array) WC()->countries->get_shipping_countries() ) )
			: array();
		foreach ( array_unique( array_merge( array_keys( $locales ), $countries ) ) as $country ) {
			if ( 'default' === $country ) {
				continue;
			}
			$locale = is_array( $locales[ $country ] ?? null ) ? $locales[ $country ] : array();
			foreach ( self::FIELDS as $short ) {
				// Hidden and not required together, never one without the other.
				$locale[ $short ] = array_merge(
					is_array( $locale[ $short ] ?? null ) ? $locale[ $short ] : array(),
					array( 'hidden' => true, 'required' => false )
				);
			}
			$locales[ $country ] = $locale;
		}
		return $locales;
	}
}
