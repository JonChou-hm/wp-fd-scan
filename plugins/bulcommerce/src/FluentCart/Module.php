<?php
/**
 * BulCommerce inside FluentCart.
 *
 * Everything that knows FluentCart lives under this folder, and nothing outside it names a FluentCart
 * class. The rest of the plugin - the couriers, the towns and offices, the price tables, the documents -
 * does not know which shop it is serving, which is why this is a folder and not a fork.
 *
 * It registers only when FluentCart is really there, on FluentCart's own "loaded" signal, so a shop
 * without it pays nothing for this file existing.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\Shipping\CourierProfiles;

final class Module {

	/**
	 * Either way round, whichever of the two plugins got there first.
	 *
	 * FluentCart says it is ready on plugins_loaded at the usual priority; this plugin boots on the same
	 * signal at 20, which is after it. Waiting for a signal that has already been given is waiting for
	 * ever, so a signal already given is answered on the spot. The constant is not asked about at all:
	 * plugins load in alphabetical order, so on the shop this is written for it is not defined yet.
	 */
	public function register(): void {
		if ( did_action( 'fluentcart_loaded' ) ) {
			$this->boot();
			return;
		}
		add_action( 'fluentcart_loaded', array( $this, 'boot' ) );
	}

	public function boot(): void {
		// Both ways in, because which of them works depends on who was first. FluentCart asks for the
		// carriers once, while it is loading, and this plugin boots a step later: the filter is what a
		// plugin loaded before it would use, and the registry itself takes the carriers when the asking
		// is already over. Registering twice is registering once, since both are keyed by the same slug.
		add_filter( 'fluent_cart/shipping/carrier_providers', array( self::class, 'carriers' ) );
		self::register_late();
		( new Checkout() )->register();
		// Whether this cart may pay cash on delivery: the shop's per-courier rules, the courier's own
		// answer about its lockers, and the risk check - the same three the WooCommerce checkout asks.
		( new CodGate() )->register();
		( new Label() )->register();
		( new Documents\DocumentEvents() )->register();
		// And the document reaches the buyer: FluentCart's own e-mails carry its PDF, the way
		// WooCommerce's do. Without this the invoice existed only in the shop's own screens.
		( new Documents\EmailAttachments() )->register();
		// The buyer's two pages - where is my parcel, and I am withdrawing from this purchase - are the
		// plugin's own and know nothing of either shop. This is what they ask FluentCart, and the one
		// thing it has to be told: when a parcel arrives, the window to change one's mind starts.
		( new Tracking() )->register();
		// The fiscal receipt of a FluentCart sale: the same device, the same sale numbers, the same
		// records - only the moments it is due are FluentCart's own.
		( new Fiscal() )->register();
		add_action( 'wp_enqueue_scripts', array( self::class, 'assets' ) );
		// What the shop sells in and how it writes an amount. The rest of the plugin asks the shop these
		// two things rather than asking WooCommerce, because on a shop that has only FluentCart there is
		// no WooCommerce to ask - and an admin screen must not fail over the formatting of a number.
		add_filter( 'bulcommerce_shop_currency', array( self::class, 'currency' ) );
		add_filter( 'bulcommerce_format_money', array( self::class, 'money' ), 10, 3 );
		// A courier whose account has just been entered starts being offered at the checkout by itself.
		// Hooked on the stored settings rather than on one screen, so it holds whichever way the access
		// was entered: the couriers screen, its pop-up, or the setup wizard.
		foreach ( CourierProfiles::ids() as $id ) {
			// By id, and the profile built only if that option is really written: building every profile
			// here would read every courier's settings on every page of the shop, for a question that is
			// asked once in a while on one admin screen.
			$answer = static function () use ( $id ) {
				$profile = CourierProfiles::profile( $id );
				if ( $profile ) {
					Setup::offer_once( $profile );
				}
			};
			add_action( 'update_option_bulcom_courier_' . $id, $answer, 20 );
			add_action( 'add_option_bulcom_courier_' . $id, $answer, 20 );
		}
	}

	/**
	 * The currency FluentCart sells in.
	 *
	 * @param mixed $currency what another answer already gave, which is left alone
	 */
	public static function currency( $currency ): string {
		$currency = is_string( $currency ) ? trim( $currency ) : '';
		if ( '' !== $currency || ! class_exists( '\FluentCart\App\Helpers\Helper' ) ) {
			return $currency;
		}
		return (string) \FluentCart\App\Helpers\Helper::shopConfig( 'currency' );
	}

	/**
	 * An amount in minor units, as FluentCart writes money: its own sign, its own separators.
	 *
	 * @param mixed $formatted what another answer already gave, which is left alone
	 */
	public static function money( $formatted, int $minor = 0, string $currency = '' ): string {
		$formatted = is_string( $formatted ) ? trim( $formatted ) : '';
		if ( '' !== $formatted || ! class_exists( '\FluentCart\App\Helpers\Helper' ) ) {
			return $formatted;
		}
		// FluentCart keeps money in whole cents too, so the amount goes over as it is. A currency it is
		// not given it takes from the shop, which is what a sum of the shop's own money wants.
		return (string) \FluentCart\App\Helpers\Helper::toDecimal( $minor, true, '' !== $currency ? $currency : null );
	}

	/** Put the carriers straight into the registry, for when it was built before this plugin booted. */
	private static function register_late(): void {
		if ( ! class_exists( '\FluentCart\App\Modules\Shipping\Carriers\Core\CarrierManager' ) ) {
			return;
		}
		$manager = \FluentCart\App\Modules\Shipping\Carriers\Core\CarrierManager::getInstance();
		foreach ( self::carriers( array() ) as $slug => $carrier ) {
			$manager->register( (string) $slug, $carrier );
		}
	}

	/**
	 * The shop's couriers, as FluentCart carriers.
	 *
	 * One per courier the merchant has set up in BulCommerce. A courier with no account filled in is not
	 * offered at all: FluentCart would show a carrier that can never answer.
	 *
	 * FluentCart asks this while its own shipping module boots - on every single request, whether
	 * anybody is shopping or not - so the asking is done the cheap way round. The ids cost nothing
	 * (they are the keys of a map of class names), and whether a courier is switched on is one option
	 * read; only a courier that is switched on gets its profile built, which is what reads its code.
	 * On a shop using one of the six couriers, that is one profile instead of six.
	 *
	 * @param mixed $carriers
	 * @return mixed
	 */
	public static function carriers( $carriers ) {
		if ( ! is_array( $carriers ) || ! interface_exists( '\FluentCart\App\Modules\Shipping\Carriers\Contracts\CarrierContract' ) ) {
			return $carriers;
		}
		foreach ( CourierProfiles::ids() as $id ) {
			$stored = get_option( 'bulcom_courier_' . $id, array() );
			if ( ! is_array( $stored ) || 'yes' !== ( $stored['enabled'] ?? '' ) ) {
				continue; // switched off, and nothing of it has been read
			}
			$profile = CourierProfiles::profile( $id );
			// Pickup from the shop is not a courier FluentCart can be given, and a courier with no
			// account filled in can never answer - both are asked of the profile, as before. enabled()
			// is asked too, and not only the stored switch above it: a paid courier whose licence has
			// lapsed answers no to it, and without this question the lock held on the WooCommerce
			// checkout while that same courier went on pricing the FluentCart one.
			if ( ! $profile || $profile->pickup_provider() || ! $profile->enabled() || ! $profile->configured() ) {
				continue;
			}
			$carriers[ Rate::slug_for( $profile ) ] = new CourierCarrier( $profile, new CarrierSettings( $profile->id() ) );
		}
		return $carriers;
	}

	/**
	 * The couriers that can suggest streets, by id.
	 *
	 * @return array<string,bool>
	 */
	private static function street_couriers(): array {
		$list = array();
		foreach ( CourierProfiles::couriers_enabled() as $profile ) {
			$list[ $profile->id() ] = $profile->provides_streets();
		}
		return $list;
	}

	/** Whether any courier of ours is switched on in FluentCart, which is what the picker waits for. */
	public static function any_carrier_on(): bool {
		// Asked on wp_enqueue_scripts, which fires on every page of the shop, so it is asked the cheap
		// way round: the ids cost nothing, whether a courier is switched on is one option read, and
		// only one that is switched on has its profile built to be asked the rest.
		foreach ( CourierProfiles::ids() as $id ) {
			$stored = get_option( 'bulcom_courier_' . $id, array() );
			if ( ! is_array( $stored ) || 'yes' !== ( $stored['enabled'] ?? '' ) ) {
				continue;
			}
			$profile = CourierProfiles::profile( $id );
			if ( ! $profile || $profile->pickup_provider() || ! $profile->enabled() ) {
				continue;
			}
			if ( $profile->configured() && ( new CarrierSettings( $profile->id() ) )->yes( 'is_active' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The picker's script and its few rules of style, on the checkout only.
	 *
	 * There is no way to ask FluentCart "is this the checkout" that holds for a page built out of
	 * blocks, a shortcode and a modal alike, so the script is loaded wherever its markup can appear and
	 * does nothing when the markup is not there.
	 */
	public static function assets(): void {
		if ( is_admin() || ! self::any_carrier_on() ) {
			return;
		}
		wp_enqueue_script( 'bulcom-fluentcart', BULCOMMERCE_URL . 'assets/js/fluentcart.js', array(), BULCOMMERCE_VERSION, true );
		wp_localize_script(
			'bulcom-fluentcart',
			'bulcomFluent',
			array(
				'rest'       => esc_url_raw( rest_url( 'bulcom/v1' ) ),
				// Which couriers keep a list of streets to suggest from. The ones that do not take the
				// street as free text, rather than showing a search box whose suggestions never arrive.
				'streets'    => self::street_couriers(),
				'street'     => __( 'Street or quarter', 'bulcommerce' ),
				'town'       => __( 'Town', 'bulcommerce' ),
				'office'     => __( 'Office', 'bulcommerce' ),
				'locker'     => __( 'Parcel locker', 'bulcommerce' ),
				'chooseTown' => __( 'Choose a town first', 'bulcommerce' ),
				'choose'     => __( 'Choose', 'bulcommerce' ),
				'none'       => __( 'This courier has no point in that town.', 'bulcommerce' ),
				'failed'     => __( 'The list could not be loaded. Try again.', 'bulcommerce' ),
				// Said beside the fields when the order is tried without them; the checkout's own
				// warning is a note at the top of the page that fades after a second and a half.
				'needTown'   => __( 'Please choose your town or village from the list for courier delivery.', 'bulcommerce' ),
				'needOffice' => __( 'Please choose a courier office.', 'bulcommerce' ),
				'needLocker' => __( 'Please choose a parcel locker.', 'bulcommerce' ),
				'needStreet' => __( 'Please enter the street or quarter, and the number or block, for courier delivery.', 'bulcommerce' ),
				'template'   => self::template(),
				'logos'      => '' !== self::template() ? self::logos() : array(),
			)
		);
		wp_enqueue_style( 'bulcom-fluentcart', BULCOMMERCE_URL . 'assets/css/fluentcart.css', array(), BULCOMMERCE_VERSION );
		if ( '' !== self::template() ) {
			wp_enqueue_style( 'bulcom-fluentcart-template', BULCOMMERCE_URL . 'assets/css/fluentcart-template.css', array( 'bulcom-fluentcart' ), BULCOMMERCE_VERSION );
		}
	}

	/**
	 * Which of this checkout's templates draws the delivery options, or none for FluentCart's own list.
	 *
	 * The same choice as on the WooCommerce side, from the same screen (BulCommerce → Checkout
	 * template), and read the same way: the style the merchant picked there. This checkout has two
	 * templates of its own, so the five WooCommerce styles fall to the nearest - the ones that stack
	 * the couriers in a list to the rows, the rest to the cards.
	 */
	public static function template(): string {
		$style = \BulCommerce\Shipping\Checkout\DeliveryDisplay::style();
		if ( 'standard' === $style ) {
			return '';
		}
		return in_array( $style, array( 'accordion', 'grouped' ), true ) ? 'rows' : 'cards';
	}

	/**
	 * The logo of each courier that is offered here, by courier id.
	 *
	 * Only the image ones: a courier drawn as a wordmark on the WooCommerce checkout keeps its name on
	 * the card, which is what the title already says, rather than the same words twice.
	 *
	 * @return array<string,string>
	 */
	private static function logos(): array {
		$logos = array();
		foreach ( CourierProfiles::couriers_enabled() as $profile ) {
			$url = (string) \BulCommerce\Shipping\Checkout\CourierBrand::logo( $profile->id() )['url'];
			if ( '' !== $url ) {
				$logos[ $profile->id() ] = esc_url_raw( $url );
			}
		}
		return $logos;
	}
}
