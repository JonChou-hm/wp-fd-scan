<?php
/**
 * Pickup from the shop and own delivery.
 *
 * The free edition offers ONE pickup location — a single shop the buyer collects from — plus the shop's
 * own delivery to the buyer's address. It is a complete, self-contained shipping feature: no external
 * API, no waybill, no live quote.
 *
 * The paid edition adds MULTIPLE pickup locations with a town → shop picker at the checkout. That is a
 * genuinely separate capability whose whole implementation (the multi-row editor, the synthetic-courier
 * office picker and its locality data) lives in `pro/` and ships only in the paid build — the free build
 * contains none of it. The free core exposes seams the paid edition fills:
 *   - filter `bulcommerce_store_pickup_multi` (paid returns true) — whether several shops are offered;
 *   - action `bulcommerce_store_pickup_editor` — the paid edition draws the multi-row shops table;
 *   - action `bulcommerce_store_pickup_saved` — the paid edition rebuilds the picker's locality data.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\StorePickup;

use BulCommerce\Admin\AdminApp;

final class StorePickup {

	public const OPTION = 'bulcom_store_pickup';
	public const SLUG   = 'bulcom-store-pickup';

	/** Method ids added to WooCommerce; auto-placed in the buyer's shipping zone when the module is on. */
	public const PICKUP_METHOD   = 'bulcom_store_pickup';
	public const DELIVERY_METHOD = 'bulcom_store_delivery';

	/** The id the paid edition registers its synthetic pickup "courier" under (shared so both refer to it). */
	public const COURIER_ID = 'store';
	public const NOM_ENV    = 'live';

	/** A hard ceiling on stored shops whatever the paid edition allows, so a bad import cannot run away. */
	private const HARD_MAX = 500;

	/**
	 * Several pickup shops can be set up, with a town → shop picker at the checkout. False on the free
	 * edition (one shop); the paid edition answers this filter with true. The free core names no paid
	 * class — it only reads this flag.
	 */
	public static function multi(): bool {
		return (bool) apply_filters( 'bulcommerce_store_pickup_multi', false );
	}

	/**
	 * @return array{
	 *   enabled:string, was_on:string,
	 *   pickup_enabled:string, pickup_title:string, pickup_cost:string, pickup_note:string,
	 *   delivery_enabled:string, delivery_title:string, delivery_prices:string, delivery_free_over:string,
	 *   delivery_note:string, delivery_areas:string,
	 *   stores:array<int,array{id:int,city:string,name:string,address:string,hours:string,phone:string,lat:string,lng:string}>
	 * }
	 */
	public static function all(): array {
		$s = get_option( self::OPTION, array() );
		$s = is_array( $s ) ? $s : array();
		return array(
			'enabled'            => 'yes' === ( $s['enabled'] ?? 'no' ) ? 'yes' : 'no',
			'was_on'             => 'yes' === ( $s['was_on'] ?? '' ) ? 'yes' : '',
			'pickup_enabled'     => 'no' === ( $s['pickup_enabled'] ?? 'yes' ) ? 'no' : 'yes',
			'pickup_title'       => '' !== trim( (string) ( $s['pickup_title'] ?? '' ) ) ? (string) $s['pickup_title'] : self::default_pickup_title(),
			'pickup_cost'        => (string) ( $s['pickup_cost'] ?? '' ),
			'pickup_note'        => (string) ( $s['pickup_note'] ?? '' ),
			'delivery_enabled'   => 'yes' === ( $s['delivery_enabled'] ?? 'no' ) ? 'yes' : 'no',
			'delivery_title'     => '' !== trim( (string) ( $s['delivery_title'] ?? '' ) ) ? (string) $s['delivery_title'] : self::default_delivery_title(),
			'delivery_prices'    => '' !== trim( (string) ( $s['delivery_prices'] ?? '' ) ) ? (string) $s['delivery_prices'] : '50=5.00',
			'delivery_free_over' => (string) ( $s['delivery_free_over'] ?? '' ),
			'delivery_note'      => (string) ( $s['delivery_note'] ?? '' ),
			'delivery_areas'     => (string) ( $s['delivery_areas'] ?? '' ),
			'stores'             => self::visible_stores( $s ),
		);
	}

	/**
	 * The shops this edition offers: the stored ones, and the ones a narrower edition put aside, back the
	 * moment this one can show them again. While it cannot, they stay out of every answer this class
	 * gives - the checkout's included - so a withheld shop is never offered by the back door.
	 *
	 * @param array<string,mixed> $s the raw option
	 * @return array<int,array{id:int,city:string,name:string,address:string,hours:string,phone:string,lat:string,lng:string}>
	 */
	private static function visible_stores( array $s ): array {
		$rows = is_array( $s['stores'] ?? null ) ? array_values( $s['stores'] ) : array();
		if ( self::multi() ) {
			$rows = array_merge( $rows, is_array( $s['stores_kept'] ?? null ) ? array_values( $s['stores_kept'] ) : array() );
		}
		return self::clean_stores( $rows );
	}

	public static function default_pickup_title(): string {
		return __( 'Pickup from the shop', 'bulcommerce' );
	}

	public static function default_delivery_title(): string {
		return __( 'Delivery to your address', 'bulcommerce' );
	}

	/** One coordinate, kept only when it is a number inside its range; anything else is no coordinate. */
	private static function coord( string $value, float $limit ): string {
		$value = str_replace( ',', '.', trim( $value ) );
		if ( '' === $value || ! is_numeric( $value ) || abs( (float) $value ) > $limit ) {
			return '';
		}
		return rtrim( rtrim( number_format( (float) $value, 6, '.', '' ), '0' ), '.' );
	}

	/**
	 * @param mixed $raw
	 * @return array<int,array{id:int,city:string,name:string,address:string,hours:string,phone:string,lat:string,lng:string}>
	 */
	private static function clean_stores( $raw ): array {
		// One shop on the free edition (its form has a single location); the paid edition allows several.
		$max = self::multi() ? self::HARD_MAX : 1;
		$out = array();
		$id  = 0;
		foreach ( (array) $raw as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$city    = sanitize_text_field( (string) ( $row['city'] ?? '' ) );
			$name    = sanitize_text_field( (string) ( $row['name'] ?? '' ) );
			$address = sanitize_text_field( (string) ( $row['address'] ?? '' ) );
			// A shop needs at least a town, name or address to be worth offering; a blank row is dropped.
			if ( '' === $city && '' === $name && '' === $address ) {
				continue;
			}
			$pair = array( (string) ( $row['lat'] ?? '' ), (string) ( $row['lng'] ?? '' ) );
			if ( '' === trim( $pair[0] . $pair[1] ) ) {
				$split = preg_split( '/[,;\s]+/', trim( (string) ( $row['coords'] ?? '' ) ) ) ?: array();
				$pair  = array( (string) ( $split[0] ?? '' ), (string) ( $split[1] ?? '' ) );
			}
			$out[] = array(
				'id'      => ++$id,
				'city'    => $city,
				'name'    => $name,
				'address' => $address,
				'hours'   => sanitize_text_field( (string) ( $row['hours'] ?? '' ) ),
				'phone'   => sanitize_text_field( (string) ( $row['phone'] ?? '' ) ),
				// Optional: with them the shop gets a pin on the same map the courier offices use.
				// Typed as one "lat, lng" the way a map hands them over, kept as two.
				'lat'     => self::coord( $pair[0], 90 ),
				'lng'     => self::coord( $pair[1], 180 ),
			);
			if ( $id >= $max ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * The two shop lists to write: the ones the form could show, and the ones it could not.
	 *
	 * Which kind of form this was is said by the form itself, not by asking the edition again here. The
	 * licence can turn between the page being drawn and Save being pressed, and an answer given now would
	 * then be about a form that was never on the screen - which is how a single-shop form came to speak
	 * for shops it had never heard of, and delete them.
	 *
	 * @param mixed  $raw  the posted rows
	 * @param string $form 'all' when the form drew every shop, 'one' when it drew a single one, '' when
	 *                     the save comes from code rather than from a form
	 * @return array{stores:array<int,array<string,mixed>>,kept:array<int,array<string,mixed>>}
	 */
	private static function stores_to_write( $raw, string $form ): array {
		$posted = self::clean_stores( $raw );
		if ( 'all' === $form || ( '' === $form && self::multi() ) ) {
			return array( 'stores' => $posted, 'kept' => array() );
		}
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$rows   = is_array( $stored['stores'] ?? null ) ? array_values( $stored['stores'] ) : array();
		$kept   = is_array( $stored['stores_kept'] ?? null ) ? array_values( $stored['stores_kept'] ) : array();
		// Everything past the one shop such a form draws was never on the screen, so it is put aside
		// whole rather than written from a form that knows nothing about it. The posted shop keeps the
		// first place even when it came back empty: clearing the shop on the screen clears pickup, it
		// does not move a shop the merchant cannot see into the offered one's place.
		return array(
			'stores' => array_slice( $posted, 0, 1 ),
			'kept'   => array_merge( array_slice( $rows, 1 ), $kept ),
		);
	}

	public static function enabled(): bool {
		return 'yes' === self::all()['enabled'];
	}

	public static function pickup_enabled(): bool {
		$s = self::all();
		return 'yes' === $s['enabled'] && 'yes' === $s['pickup_enabled'] && array() !== $s['stores'];
	}

	public static function delivery_enabled(): bool {
		$s = self::all();
		return 'yes' === $s['enabled'] && 'yes' === $s['delivery_enabled'];
	}

	/** @return array<int,array{id:int,city:string,name:string,address:string,hours:string,phone:string}> */
	public static function stores(): array {
		return self::all()['stores'];
	}

	/** The single pickup shop (the free edition offers one); the first of the list. */
	public static function store(): array {
		return self::all()['stores'][0] ?? array();
	}

	/** The shop's coordinates as one "lat, lng" line, for the settings form; empty when it has none. */
	public static function store_coords( array $store ): string {
		$lat = (string) ( $store['lat'] ?? '' );
		$lng = (string) ( $store['lng'] ?? '' );
		return '' !== $lat && '' !== $lng ? $lat . ', ' . $lng : '';
	}

	/** A readable one-line address of a shop, for the flat pickup option's info line. */
	public static function store_line( array $store ): string {
		$name  = trim( (string) ( $store['name'] ?? '' ) );
		$where = trim( implode( ', ', array_filter( array( (string) ( $store['address'] ?? '' ), (string) ( $store['city'] ?? '' ) ) ) ) );
		$hours = trim( (string) ( $store['hours'] ?? '' ) );
		$line  = trim( $name . ( '' !== $name && '' !== $where ? ' - ' : '' ) . $where );
		return $line . ( '' !== $hours ? ( '' !== $line ? ' (' . $hours . ')' : $hours ) : '' );
	}

	public static function pickup_title(): string {
		return self::all()['pickup_title'];
	}

	public static function pickup_cost_minor(): int {
		$cost = str_replace( ',', '.', trim( self::all()['pickup_cost'] ) );
		// Not a number (a currency sign, a word): free, rather than a fatal in every cart and checkout.
		if ( '' === $cost || ! is_numeric( $cost ) ) {
			return 0;
		}
		try {
			return max( 0, \BulCommerce\Vat\Money::to_minor( $cost ) );
		} catch ( \Throwable ) {
			return 0;
		}
	}

	public static function delivery_title(): string {
		return self::all()['delivery_title'];
	}

	public static function delivery_prices(): string {
		return self::all()['delivery_prices'];
	}

	public static function delivery_free_over(): string {
		return self::all()['delivery_free_over'];
	}

	/** A line of the shop's own about an option, shown under it at the checkout. */
	public static function pickup_note(): string {
		return trim( self::all()['pickup_note'] );
	}

	public static function delivery_note(): string {
		return trim( self::all()['delivery_note'] );
	}

	/**
	 * Where the shop delivers itself: towns and/or post codes, one per line (commas accepted). An empty
	 * list means everywhere — a shop that drives its own van usually covers one town, not the country.
	 *
	 * @return array{towns:string[],codes:string[]}
	 */
	public static function delivery_areas(): array {
		$towns = array();
		$codes = array();
		foreach ( preg_split( '/[\r\n,;]+/', self::all()['delivery_areas'] ) ?: array() as $line ) {
			$line = self::place_key( (string) $line );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '/^\d{4}$/', $line ) ) {
				$codes[ $line ] = true;
			} else {
				$towns[ $line ] = true;
			}
		}
		// array_keys() hands back a post code as an int (PHP's numeric-key rule), and the strict
		// comparison below would then never match the typed string.
		return array( 'towns' => array_map( 'strval', array_keys( $towns ) ), 'codes' => array_map( 'strval', array_keys( $codes ) ) );
	}

	/**
	 * Whether the shop's own delivery covers this destination. With no areas set it covers everywhere;
	 * a listed post code matches exactly and a listed town by name, without its "gr."/"s." prefix.
	 */
	public static function delivers_to( string $city, string $postcode ): bool {
		$areas = self::delivery_areas();
		if ( array() === $areas['towns'] && array() === $areas['codes'] ) {
			return true;
		}
		$code = self::place_key( $postcode );
		if ( '' !== $code && in_array( $code, $areas['codes'], true ) ) {
			return true;
		}
		$town = self::place_key( $city );
		return '' !== $town && in_array( $town, $areas['towns'], true );
	}

	/** A town or post code as it compares: lower case, no settlement prefix, single spaces. */
	private static function place_key( string $value ): string {
		$value = mb_strtolower( trim( $value ) );
		$value = (string) preg_replace( '/^(гр|с|град|село|gr|s)\s*\.?\s+/u', '', $value );
		return trim( (string) preg_replace( '/\s+/u', ' ', $value ) );
	}

	public static function set_enabled( bool $on ): void {
		$s            = self::all();
		$s['enabled'] = $on ? 'yes' : 'no';
		// Switched off, it keeps its card on the delivery-methods screen instead of going back among the
		// couriers the shop has never used; switched on, the card is the ordinary one again.
		$s['was_on'] = $on ? '' : 'yes';
		self::save_settings( $s );
		self::apply_zone_state();
	}

	/** @param array<string,mixed> $s */
	private static function save_settings( array $s ): void {
		$shops = self::stores_to_write( $s['stores'] ?? array(), (string) ( $s['stores_form'] ?? '' ) );
		update_option(
			self::OPTION,
			array(
				'enabled'            => 'yes' === ( $s['enabled'] ?? 'no' ) ? 'yes' : 'no',
				// Written by the switch on the delivery-methods screen alone. The settings form of this
				// page does not carry the field, and reading it from there as "no" made the switched-off
				// card disappear from that screen on any save made here.
				'was_on'             => array_key_exists( 'was_on', $s ) ? ( 'yes' === $s['was_on'] ? 'yes' : '' ) : ( self::all()['was_on'] ?? '' ),
				'pickup_enabled'     => 'no' === ( $s['pickup_enabled'] ?? 'yes' ) ? 'no' : 'yes',
				'pickup_title'       => sanitize_text_field( (string) ( $s['pickup_title'] ?? '' ) ),
				'pickup_cost'        => sanitize_text_field( (string) ( $s['pickup_cost'] ?? '' ) ),
				'pickup_note'        => sanitize_text_field( (string) ( $s['pickup_note'] ?? '' ) ),
				'delivery_enabled'   => 'yes' === ( $s['delivery_enabled'] ?? 'no' ) ? 'yes' : 'no',
				'delivery_title'     => sanitize_text_field( (string) ( $s['delivery_title'] ?? '' ) ),
				'delivery_prices'    => self::clean_prices( (string) ( $s['delivery_prices'] ?? '' ) ),
				'delivery_free_over' => sanitize_text_field( (string) ( $s['delivery_free_over'] ?? '' ) ),
				'delivery_note'      => sanitize_text_field( (string) ( $s['delivery_note'] ?? '' ) ),
				'delivery_areas'     => self::clean_areas( (string) ( $s['delivery_areas'] ?? '' ) ),
				// What this edition cannot show is kept as it was, in its own key. Without the paid edition
				// (or with its licence lapsed) the form carries a single shop, and a save from it used to
				// drop every other shop out of the option for good - silently, because the screen cannot
				// show what it does not know it had. They wait here, offered to nobody, until it can.
				'stores'             => $shops['stores'],
				'stores_kept'        => $shops['kept'],
			),
			false // not autoloaded: read only on the checkout and its own settings screen
		);
		// The paid edition rebuilds its picker's locality data from the shops here.
		do_action( 'bulcommerce_store_pickup_saved' );
		// The shops and prices decide the checkout rates, but the cart package is unchanged, so WooCommerce
		// would keep serving the cached rates: bump the shipping cache so the new options show at once.
		if ( class_exists( '\WC_Cache_Helper' ) ) {
			\WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
	}

	/** The delivery areas as typed, one per line, blank lines and stray spaces gone. */
	private static function clean_areas( string $areas ): string {
		$lines = array();
		foreach ( preg_split( '/[\r\n,;]+/', $areas ) ?: array() as $line ) {
			$line = sanitize_text_field( trim( (string) $line ) );
			if ( '' !== $line ) {
				$lines[] = $line;
			}
		}
		return implode( "\n", array_unique( $lines ) );
	}

	/** Kept verbatim (only unslashed and trimmed): the checkout price table tolerates and skips a bad
	 * line, and the settings screen reports errors on save without discarding what the merchant typed. */
	private static function clean_prices( string $prices ): string {
		return trim( (string) wp_unslash( $prices ) );
	}

	/* ------------------------------------------------------------ zones */

	/**
	 * The module's two methods must sit in a shipping zone to be offered. Pickup and own delivery are for
	 * the shop's own country, so they are added to the zone that covers the store's base country (the
	 * "Bulgaria" zone most shops have) — and to "Everywhere else" as a fallback for addresses no specific
	 * zone matches. WooCommerce only offers the methods of the first zone a buyer's address matches, so a
	 * method placed only in "Everywhere else" is never shown to buyers a specific country zone already
	 * covers. Each method is added per zone only when that zone does not already have it, so a method the
	 * merchant moved or switched off is left alone.
	 */
	public static function ensure_zone_methods(): void {
		if ( ! class_exists( '\WC_Shipping_Zones' ) ) {
			return;
		}
		$added = false;
		foreach ( self::target_zones() as $zone ) {
			$have = array();
			foreach ( $zone->get_shipping_methods( false ) as $method ) {
				$have[ (string) $method->id ] = true;
			}
			foreach ( array( self::PICKUP_METHOD, self::DELIVERY_METHOD ) as $id ) {
				if ( empty( $have[ $id ] ) ) {
					$zone->add_shipping_method( $id );
					$added = true;
				}
			}
		}
		if ( $added ) {
			\WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
	}

	/**
	 * Bring the module's own zone methods into line with the module switch: when it is on, add any missing
	 * ones and switch ours on; when it is off, switch ours off. They are kept in place (not removed), so the
	 * merchant's zone setup survives a round trip, but a disabled module no longer shows "Pickup from the
	 * shop" / "Own delivery" as active methods in WooCommerce's shipping zones.
	 */
	public static function apply_zone_state(): void {
		if ( self::enabled() ) {
			self::ensure_zone_methods();
			self::set_methods_enabled( true );
		} else {
			self::set_methods_enabled( false );
		}
	}

	/** Switch this module's own shipping methods on or off wherever they sit in the zones. */
	private static function set_methods_enabled( bool $on ): void {
		if ( ! class_exists( '\WC_Shipping_Zones' ) ) {
			return;
		}
		$ids = array( self::PICKUP_METHOD, self::DELIVERY_METHOD );
		foreach ( self::all_zones() as $zone ) {
			foreach ( $zone->get_shipping_methods( false ) as $method ) {
				if ( in_array( (string) $method->id, $ids, true ) && ( 'yes' === $method->enabled ) !== $on ) {
					\BulCommerce\Shipping\Admin\CourierSettingsPage::set_other_method( (int) $method->get_instance_id(), $on, (int) $zone->get_id(), (string) $method->id );
				}
			}
		}
	}

	/** @return \WC_Shipping_Zone[] every shipping zone, plus "Everywhere else". */
	private static function all_zones(): array {
		$zones = array();
		foreach ( \WC_Shipping_Zones::get_zones() as $data ) {
			$zones[] = new \WC_Shipping_Zone( (int) ( $data['zone_id'] ?? 0 ) );
		}
		$zones[] = new \WC_Shipping_Zone( 0 );
		return $zones;
	}

	/**
	 * Where the module's methods belong: "Everywhere else" (id 0) plus every zone that covers the store's
	 * base country by an exact country location (the usual single "Bulgaria" zone).
	 *
	 * @return \WC_Shipping_Zone[]
	 */
	private static function target_zones(): array {
		$zones = array( new \WC_Shipping_Zone( 0 ) );
		$base  = function_exists( 'WC' ) && WC()->countries ? strtoupper( (string) WC()->countries->get_base_country() ) : '';
		if ( '' === $base ) {
			return $zones;
		}
		foreach ( \WC_Shipping_Zones::get_zones() as $data ) {
			foreach ( (array) ( $data['zone_locations'] ?? array() ) as $loc ) {
				if ( is_object( $loc ) && 'country' === $loc->type && strtoupper( (string) $loc->code ) === $base ) {
					$zones[] = new \WC_Shipping_Zone( (int) ( $data['zone_id'] ?? 0 ) );
					break;
				}
			}
		}
		return $zones;
	}

	/* ------------------------------------------------------------ admin */

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 64 );
		add_action( 'admin_post_bulcom_store_pickup_save', array( $this, 'save' ) );
	}

	public static function url(): string {
		return AdminApp::url( self::SLUG );
	}

	public function menu(): void {
		add_submenu_page( AdminApp::PARENT, __( 'Pickup from the shop', 'bulcommerce' ), __( 'Pickup from the shop', 'bulcommerce' ), AdminApp::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	public function save(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_store_pickup_save' );
		// Only the shop rows and known scalar fields are read; each value is sanitised in save_settings()/clean_stores().
		$stores = isset( $_POST['stores'] ) && is_array( $_POST['stores'] ) ? wp_unslash( $_POST['stores'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised field by field in clean_stores().
		$input  = array(
			'enabled'            => ! empty( $_POST['enabled'] ) ? 'yes' : 'no',
			'pickup_enabled'     => ! empty( $_POST['pickup_enabled'] ) ? 'yes' : 'no',
			'pickup_title'       => sanitize_text_field( wp_unslash( (string) ( $_POST['pickup_title'] ?? '' ) ) ),
			'pickup_cost'        => sanitize_text_field( wp_unslash( (string) ( $_POST['pickup_cost'] ?? '' ) ) ),
			'pickup_note'        => sanitize_text_field( wp_unslash( (string) ( $_POST['pickup_note'] ?? '' ) ) ),
			'delivery_enabled'   => ! empty( $_POST['delivery_enabled'] ) ? 'yes' : 'no',
			'delivery_title'     => sanitize_text_field( wp_unslash( (string) ( $_POST['delivery_title'] ?? '' ) ) ),
			'delivery_prices'    => (string) ( $_POST['delivery_prices'] ?? '' ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- unslashed and validated in clean_prices().
			'delivery_free_over' => sanitize_text_field( wp_unslash( (string) ( $_POST['delivery_free_over'] ?? '' ) ) ),
			'delivery_note'      => sanitize_text_field( wp_unslash( (string) ( $_POST['delivery_note'] ?? '' ) ) ),
			'delivery_areas'     => sanitize_textarea_field( wp_unslash( (string) ( $_POST['delivery_areas'] ?? '' ) ) ),
			'stores'             => $stores,
			// 'all' or 'one': how many shops the form that is sending this was drawn with.
			'stores_form'        => sanitize_key( wp_unslash( (string) ( $_POST['stores_form'] ?? '' ) ) ),
		);
		self::save_settings( $input );

		// WooCommerce's own "Local pickup" is an independent option on this page (it has its own name, price
		// and zones in WooCommerce): switch it on or off to match the checkbox. The nonce is already checked.
		if ( ! empty( $_POST['wc_local_pickup'] ) ) {
			\BulCommerce\Shipping\Admin\CourierSettingsPage::enable_local_pickup();
		} else {
			\BulCommerce\Shipping\Admin\CourierSettingsPage::disable_local_pickup();
		}

		// Report a bad delivery price table without losing what was typed.
		$parsed = \BulCommerce\Shipping\PriceTable::parse( (string) wp_unslash( $input['delivery_prices'] ), $input['delivery_free_over'] );
		$cost   = str_replace( ',', '.', trim( $input['pickup_cost'] ) );
		if ( '' !== $cost && ! is_numeric( $cost ) ) {
			AdminApp::notice( 'error', __( 'The pickup price must be a number (for example 2.50) or empty for free pickup; it was read as free.', 'bulcommerce' ) );
		} elseif ( 'yes' === $input['delivery_enabled'] && $parsed['errors'] ) {
			AdminApp::notice( 'error', __( 'Delivery prices:', 'bulcommerce' ) . ' ' . implode( ' ', $parsed['errors'] ) );
		} elseif ( 'yes' === $input['enabled'] && 'yes' === $input['pickup_enabled'] && array() === self::stores() ) {
			AdminApp::notice( 'info', __( 'Fill in your pickup location for pickup to be offered.', 'bulcommerce' ) );
		} else {
			AdminApp::notice( 'success', __( 'Settings saved.', 'bulcommerce' ) );
		}
		self::apply_zone_state();
		wp_safe_redirect( self::url() );
		exit;
	}

	public function render(): void {
		AdminApp::guard();
		$s = self::all();
		AdminApp::open( self::SLUG );
		require __DIR__ . '/views/settings.php';
		AdminApp::close();
	}
}
