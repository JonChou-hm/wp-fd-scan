<?php
/**
 * The look of the delivery choice on the checkout.
 *
 * Styles (setting "delivery_style"):
 *  - standard:  WooCommerce's own list of shipping options;
 *  - cards:     one card per option with delivery time, type and price; the
 *               chosen courier's office or address is summarised inside the card;
 *  - tiles:     a grid of tiles with the courier logo;
 *  - accordion: rows with logo, type, price and delivery time; the chosen row
 *               opens the office / address picker.
 *  - grouped:   one row per courier; a courier offering more than one delivery
 *               type (to an office, to an address, …) opens on click to show
 *               them, rather than listing every courier/type combination as its
 *               own row from the start. A courier with only one type is shown
 *               as a plain row, nothing to open. Classic checkout only: on the
 *               block checkout a shop using this style falls back to "tiles".
 * Optionally ("delivery_tabs") the buyer first picks where to receive the
 * parcel (office / parcel locker / address / pickup) and then the courier.
 *
 * One description of every shipping rate (rate()) feeds both checkouts: the
 * classic checkout renders it on the server, the block checkout receives it in
 * the cart's extension data and renders it in assets/js/courier-blocks.js.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

use BulCommerce\Settings;
use BulCommerce\Shipping\Methods\OfficeMethod;
use BulCommerce\Shipping\Methods\ProfileMethod;
use BulCommerce\Shipping\ShipmentRequest;
use BulCommerce\Shipping\ShippingModule;

final class DeliveryDisplay {

	public const STYLES = array( 'standard', 'cards', 'tiles', 'accordion', 'grouped' );

	/** @var array<int,\WC_Shipping_Method|null> */
	private static array $methods = array();

	public function __construct( private ?ClassicDeliveryFields $fields = null ) {}

	/** Built on first use, so registering on every request never constructs the fields helper. */
	private function fields(): ClassicDeliveryFields {
		return $this->fields ??= new ClassicDeliveryFields();
	}

	public static function style(): string {
		$style = Settings::get( 'delivery_style' );
		if ( ! in_array( $style, self::STYLES, true ) ) {
			return 'standard';
		}
		// "By courier" is a paid-edition style. Without the paid build it falls back to the closest
		// free one (rows/accordion), so a choice saved under Pro never leaves the list unstyled.
		if ( 'grouped' === $style && ! \BulCommerce\Edition::is_pro() ) {
			return 'accordion';
		}
		return $style;
	}

	public static function styled(): bool {
		return 'standard' !== self::style();
	}

	/**
	 * Show the delivery options in a pop-up (a summary line with "Change" that opens the full list in a
	 * modal), on top of whichever style is chosen. A paid-edition feature.
	 */
	public static function popup(): bool {
		return \BulCommerce\Edition::is_pro() && Settings::yes( 'delivery_popup' );
	}

	public static function tabs(): bool {
		return self::styled() && Settings::yes( 'delivery_tabs' );
	}

	/** The picker is drawn inside the chosen option (cards, accordion) rather than below the list. */
	public static function picker_inside(): bool {
		return in_array( self::style(), array( 'cards', 'accordion', 'grouped' ), true );
	}

	public static function accent(): string {
		return sanitize_hex_color( Settings::get( 'delivery_accent' ) ) ?: '#2563eb';
	}

	/** The look chosen on the "Checkout design" screen, as CSS custom properties. */
	public static function css_variables( string $selector = ':root' ): string {
		$radius  = array(
			'none'   => '0px',
			'medium' => '12px',
			'large'  => '18px',
		)[ Settings::get( 'delivery_radius' ) ] ?? '12px';
		$padding = array(
			'compact'  => '10px 14px',
			'medium'   => '14px 16px',
			'spacious' => '18px 20px',
		)[ Settings::get( 'delivery_density' ) ] ?? '14px 16px';
		$surface = sanitize_hex_color( Settings::get( 'delivery_surface' ) ) ?: '#ffffff';
		$border  = sanitize_hex_color( Settings::get( 'delivery_border' ) ) ?: '#e3e6ec';
		$office  = '';
		if ( Settings::yes( 'office_colors' ) ) {
			// Own colours for the office and parcel locker list; without them it follows the options.
			$office = ';--bulcom-office-surface:' . ( sanitize_hex_color( Settings::get( 'office_surface' ) ) ?: '#ffffff' )
				. ';--bulcom-office-line:' . ( sanitize_hex_color( Settings::get( 'office_border' ) ) ?: $border )
				. ';--bulcom-office-accent:' . ( sanitize_hex_color( Settings::get( 'office_accent' ) ) ?: self::accent() );
		}
		$pending = sanitize_hex_color( Settings::get( 'delivery_pending_color' ) ) ?: '#6b7280';
		$time    = sanitize_hex_color( Settings::get( 'delivery_time_color' ) ) ?: '#15803d';
		return $selector . '{--bulcom-accent:' . self::accent() . ';--bulcom-radius:' . $radius . ';--bulcom-pad:' . $padding . ';--bulcom-pad-y:' . strtok( $padding, ' ' ) . ';--bulcom-surface:' . $surface . ';--bulcom-line:' . $border . ';--bulcom-pending:' . $pending . ';--bulcom-time:' . $time . $office . '}';
	}

	public function register(): void {
		add_filter( 'woocommerce_cart_shipping_method_full_label', array( $this, 'label' ), 20, 2 );
		add_action( 'woocommerce_after_shipping_rate', array( $this, 'after_rate' ), 10, 2 );
		add_filter( 'body_class', array( $this, 'body_class' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'rest_post_dispatch', array( $this, 'untexturize_block_rates' ), 10, 3 );
	}

	/**
	 * WordPress's wptexturize turns the " - " in a shipping label into an en dash on the block
	 * checkout: the Store API runs rate names through its HTML formatter (wptexturize), with no
	 * per-field way to opt out. Put the plain hyphen back in the Store API response only, so the
	 * block checkout reads like the classic one. The stored order label is never touched.
	 *
	 * @param \WP_REST_Response|mixed $response
	 * @param \WP_REST_Server         $server
	 * @param \WP_REST_Request        $request
	 * @return \WP_REST_Response|mixed
	 */
	public function untexturize_block_rates( $response, $server, $request ) {
		if ( ! $response instanceof \WP_REST_Response ) {
			return $response;
		}
		// Only cart/checkout/batch responses carry shipping_rates; skip products and the other Store API
		// routes rather than walking their (often large) payloads for nothing.
		$route = (string) $request->get_route();
		if ( ! str_starts_with( $route, '/wc/store/' ) || ( ! str_contains( $route, 'cart' ) && ! str_contains( $route, 'checkout' ) && ! str_contains( $route, 'batch' ) ) ) {
			return $response;
		}
		$data = $response->get_data();
		if ( is_array( $data ) && self::hyphenate_rate_names( $data ) ) {
			$response->set_data( $data );
		}
		return $response;
	}

	/**
	 * Replace the dashes wptexturize produced with a plain hyphen, in place, but only in a shipping rate's
	 * name (an array that also carries a rate_id), never in product, coupon or other names. Returns whether
	 * anything was changed, so the caller only writes the response back when it has to.
	 *
	 * @param array<mixed> $data
	 */
	private static function hyphenate_rate_names( array &$data ): bool {
		$changed = false;
		$is_rate = isset( $data['rate_id'] );
		foreach ( $data as $key => &$value ) {
			if ( is_array( $value ) ) {
				$changed = self::hyphenate_rate_names( $value ) || $changed;
			} elseif ( $is_rate && 'name' === $key && is_string( $value ) ) {
				$new = str_replace( array( '&#8211;', '&#x2013;', "\u{2013}", '&#8212;', '&#x2014;', "\u{2014}" ), '-', $value );
				if ( $new !== $value ) {
					$value   = $new;
					$changed = true;
				}
			}
		}
		unset( $value );
		return $changed;
	}

	/**
	 * A checkout page: the one set in WooCommerce, or any page that holds the
	 * checkout block (a shop may keep the block checkout on a page of its own).
	 */
	public static function on_checkout(): bool {
		// The question is OnCheckout's, so the hooks that fire on every page can ask it without
		// reading this file. This stays because plenty of code already asks it here.
		return OnCheckout::now();
	}

	private static function on_classic_checkout(): bool {
		// The classic checkout re-renders its shipping methods over its own AJAX call
		// (wc-ajax=update_order_review), where is_checkout() is false and there is no page
		// context. Without this, the courier logo (and the picker) is dropped from the label
		// on every checkout refresh. update_order_review is the classic checkout's own action,
		// so treating it as the classic checkout is safe (the block checkout never uses it).
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() && 'update_order_review' === sanitize_key( wp_unslash( $_GET['wc-ajax'] ?? $_REQUEST['wc-ajax'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reads which WooCommerce AJAX action is running, not acting on input.
			return true;
		}
		return function_exists( 'is_checkout' ) && is_checkout() && ! ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) && ! has_block( 'woocommerce/checkout' );
	}

	/** Kind of delivery of a courier method, as the checkout names it ("to an office", "to an address"). */
	public static function kind_label( ProfileMethod $method ): string {
		if ( ShipmentRequest::TO_OFFICE !== $method->destination_type() ) {
			return __( 'to an address', 'bulcommerce' );
		}
		if ( $method instanceof OfficeMethod && ! $method->includes_offices() ) {
			return __( 'to a parcel locker', 'bulcommerce' );
		}
		return $method instanceof OfficeMethod && OfficeMethod::POINTS_BOTH === $method->points() ? __( 'to an office or parcel locker', 'bulcommerce' ) : __( 'to an office', 'bulcommerce' );
	}

	/**
	 * Description of one shipping rate for display.
	 *
	 * @return array{id:string,method:string,title:string,courier:string,courier_name:string,type:string,type_label:string,time:string,desc:string,map:string,price:string,pending:bool,note:string,picker:bool,lockers:bool,logo:array{url:string,text:string,color:string}|null}
	 */
	public static function rate( \WC_Shipping_Rate $rate ): array {
		$method_id = (string) $rate->get_method_id();
		$meta      = (array) $rate->get_meta_data();
		$courier   = (string) ( $meta['_bulcom_courier'] ?? '' );
		$method    = str_starts_with( $method_id, 'bulcom_' ) ? self::method( (int) $rate->get_instance_id() ) : null;
		$method    = $method instanceof ProfileMethod && $method->id === $method_id ? $method : null;

		// Pickup is pickup however it is implemented: the paid edition's several shops are chosen like
		// courier offices, but the buyer still collects the parcel from the shop — not "to an office".
		$pickup  = ShippingModule::is_pickup_method( $method_id );
		$type    = $pickup ? 'pickup' : 'address';
		$lockers = false;
		if ( ! $pickup && $method && ShipmentRequest::TO_OFFICE === $method->destination_type() ) {
			$lockers = $method instanceof OfficeMethod && OfficeMethod::POINTS_BOTH === $method->points();
			$type    = $method instanceof OfficeMethod && ! $method->includes_offices() ? 'locker' : 'office';
		}
		$type_labels = array(
			'office'  => $lockers ? __( 'to an office or parcel locker', 'bulcommerce' ) : __( 'to an office', 'bulcommerce' ),
			'locker'  => __( 'to a parcel locker', 'bulcommerce' ),
			'address' => __( 'to an address', 'bulcommerce' ),
			'pickup'  => __( 'pickup from the shop', 'bulcommerce' ),
		);

		$note = '';
		if ( 'yes' === ( $meta['_bulcom_receiver_pays'] ?? '' ) ) {
			$fee       = (float) ( $meta['_bulcom_courier_fee'] ?? 0 );
			$estimated = \BulCommerce\Shipping\Quote::SOURCE_LIVE !== (string) ( $meta['_bulcom_price_source'] ?? '' )
				|| 'yes' === (string) ( $meta['_bulcom_estimate'] ?? '' );
			$price     = $fee > 0 ? \BulCommerce\Shipping\ReceiverFee::approx( $estimated ) . wc_price( $fee ) : __( 'Paid on delivery', 'bulcommerce' );
			$note  = $fee > 0 ? __( 'paid to the courier', 'bulcommerce' ) : '';
		} else {
			$cost  = (float) $rate->get_cost();
			$tax   = (float) array_sum( (array) $rate->get_taxes() );
			$incl  = function_exists( 'WC' ) && WC()->cart ? WC()->cart->display_prices_including_tax() : true;
			$price = $cost > 0 ? wc_price( $incl ? $cost + $tax : $cost ) : __( 'Free', 'bulcommerce' );
			// A real courier price, but asked for a stand-in office of the same town: "≈" until the
			// buyer picks the destination, so the amount never silently changes under them.
			if ( $cost > 0 && 'yes' === (string) ( $meta['_bulcom_estimate'] ?? '' ) ) {
				$price = '≈ ' . $price;
			}
		}

		// Each courier may say its own words for the delivery time and the "not calculated yet" price.
		$profile_obj  = '' !== $courier ? ( \BulCommerce\Shipping\CourierProfiles::all()[ $courier ] ?? null ) : null;
		$method_time  = method_exists( $rate, 'get_delivery_time' ) ? wp_strip_all_tags( (string) $rate->get_delivery_time() ) : '';
		$courier_time = $profile_obj ? trim( $profile_obj->get( 'delivery_time_text' ) ) : '';
		$pending_text = $profile_obj ? trim( $profile_obj->get( 'pending_text' ) ) : '';

		$display = array(
			'desc'         => self::describe( $rate, $method, $pickup ),
			'map'          => $pickup ? self::pickup_map_url() : '',
			'id'           => (string) $rate->get_id(),
			'method'       => $method_id,
			'title'        => (string) ( $meta['_bulcom_title'] ?? '' ) ?: wp_strip_all_tags( (string) $rate->get_label() ),
			'courier'      => $courier,
			'courier_name' => $method ? $method->profile()->display_name() : '',
			'type'         => $type,
			'type_label'   => $type_labels[ $type ],
			// The courier's own delivery-time text overrides the method's; without one the method decides.
			'time'         => '' !== $courier_time ? $courier_time : $method_time,
			'price'        => $price,
			'pending'      => 'yes' === ( $meta['_bulcom_pending'] ?? '' ),
			'pending_text' => $pending_text,
			'note'         => $note,
			'picker'       => null !== $method && ! ShippingModule::method_uses_wc_address( $method_id ),
			'lockers'      => $lockers,
			// Pickup has its own mark; without this its "store" courier id printed as a wordmark reading "store".
			'logo'         => $pickup ? CourierBrand::pickup_logo() : ( '' !== $courier ? CourierBrand::logo( $courier ) : null ),
		);

		/**
		 * How a shipping option is shown on the checkout.
		 *
		 * @param array             $display see DeliveryDisplay::rate()
		 * @param \WC_Shipping_Rate $rate
		 */
		return (array) apply_filters( 'bulcommerce_rate_display', $display, $rate );
	}

	/**
	 * What this option is, in the shop's own words: the line typed for it (on the zone's method, or on
	 * the pickup/own-delivery screen). A single pickup shop says its address instead — the buyer wants
	 * to know where to go, not to be told "pickup" twice.
	 *
	 * @param \WC_Shipping_Rate $rate
	 */
	private static function describe( $rate, ?ProfileMethod $method, bool $pickup ): string {
		$meta = (array) $rate->get_meta_data();
		$desc = trim( (string) ( $meta['_bulcom_desc'] ?? '' ) );
		if ( '' === $desc && $method instanceof ProfileMethod ) {
			$desc = trim( wp_strip_all_tags( (string) $method->get_option( 'bulcom_description', '' ) ) );
		}
		if ( '' === $desc && $pickup && 1 === count( \BulCommerce\Shipping\StorePickup\StorePickup::stores() ) ) {
			$desc = \BulCommerce\Shipping\StorePickup\StorePickup::store_line( \BulCommerce\Shipping\StorePickup\StorePickup::store() );
		}
		// When the order is sent in several parcels, say so under the option, so the buyer knows up front.
		$packs = (int) ( $meta['_bulcom_packs'] ?? 1 );
		if ( $packs > 1 ) {
			/* translators: %d: number of parcels */
			$note = sprintf( _n( '%d package', '%d packages', $packs, 'bulcommerce' ), $packs );
			$desc = '' === $desc ? $note : $desc . ' · ' . $note;
		}
		return $desc;
	}

	/**
	 * Where the single pickup shop is, on a map anyone can open — OpenStreetMap, which needs no key and
	 * no account. With coordinates it is a pin; without them, a search for the address. Several shops are
	 * chosen in the picker, which has a map of its own.
	 */
	private static function pickup_map_url(): string {
		$stores = \BulCommerce\Shipping\StorePickup\StorePickup::stores();
		if ( 1 !== count( $stores ) ) {
			return '';
		}
		$store = $stores[0];
		$lat   = (string) ( $store['lat'] ?? '' );
		$lng   = (string) ( $store['lng'] ?? '' );
		if ( '' !== $lat && '' !== $lng ) {
			return 'https://www.openstreetmap.org/?mlat=' . rawurlencode( $lat ) . '&mlon=' . rawurlencode( $lng ) . '#map=17/' . rawurlencode( $lat ) . '/' . rawurlencode( $lng );
		}
		$where = trim( implode( ', ', array_filter( array( (string) ( $store['address'] ?? '' ), (string) ( $store['city'] ?? '' ) ) ) ) );
		return '' === $where ? '' : 'https://www.openstreetmap.org/search?query=' . rawurlencode( $where );
	}

	/**
	 * Short summary of a complete courier selection ("Selected office: Plovdiv – Maritsa").
	 *
	 * @return array{label:string,value:string,locker:bool}|null
	 */
	public static function summary( ProfileMethod $method, array $selection ): ?array {
		$places = $method->profile()->nomenclature();
		$city   = ! empty( $selection['city_id'] ) ? $places->city( (int) $selection['city_id'] ) : null;
		if ( ! $city ) {
			return null;
		}
		if ( ShipmentRequest::TO_OFFICE === $method->destination_type() ) {
			$office = '' !== (string) ( $selection['office_code'] ?? '' ) ? $places->office( (string) $selection['office_code'] ) : null;
			// A locker kept from another method does not count for an office method without lockers.
			if ( ! $office || (int) $office['city_id'] !== (int) $city['id'] || ( $method instanceof \BulCommerce\Shipping\Methods\OfficeMethod && ! $method->offers( $office ) ) ) {
				return null;
			}
			$name = (string) $office['name'];
			return array(
				'label'  => $office['is_locker'] ? __( 'Selected parcel locker', 'bulcommerce' ) : __( 'Selected office', 'bulcommerce' ),
				'value'  => 0 === mb_stripos( $name, (string) $city['name'] ) ? $name : $city['name'] . ' - ' . $name,
				'locker' => (bool) $office['is_locker'],
			);
		}
		$line  = trim( (string) ( $selection['address_line'] ?? '' ) );
		$parts = \BulCommerce\Shipping\AddressParts::clean( $selection['address'] ?? array() );
		// Folded away only when the checkout would take it: a street needs its number or block.
		if ( mb_strlen( $line ) < 4 || ( $parts && ! \BulCommerce\Shipping\AddressParts::complete( $parts ) ) ) {
			return null;
		}
		return array(
			'label'  => __( 'Delivery address', 'bulcommerce' ),
			'value'  => $city['name'] . ', ' . $line,
			'locker' => false,
		);
	}

	/**
	 * The cart's shipping options as shown on the block checkout, per package,
	 * with the chosen option marked and its courier selection summarised.
	 *
	 * @return array<int,array{package_id:int|string,rates:array<int,array>}>
	 */
	public function packages(): array {
		if ( ! function_exists( 'WC' ) || ! WC()->shipping() || ! WC()->session ) {
			return array();
		}
		$chosen = (array) WC()->session->get( 'chosen_shipping_methods', array() );
		$out    = array();
		foreach ( (array) WC()->shipping()->get_packages() as $index => $package ) {
			$rates = array();
			foreach ( (array) ( $package['rates'] ?? array() ) as $rate ) {
				if ( ! $rate instanceof \WC_Shipping_Rate ) {
					continue;
				}
				$d             = self::rate( $rate );
				$d['selected'] = (string) ( $chosen[ $index ] ?? '' ) === $d['id'];
				$d['summary']  = null;
				$method        = $d['selected'] && $d['picker'] ? self::method( (int) $rate->get_instance_id() ) : null;
				if ( $method instanceof ProfileMethod ) {
					$d['summary'] = self::summary( $method, $this->fields()->selection( $method->courier_id() ) );
				}
				$rates[] = $d;
			}
			$out[] = array(
				'package_id' => $index,
				'rates'      => $rates,
			);
		}
		return $out;
	}

	private static function method( int $instance_id ): ?\WC_Shipping_Method {
		if ( ! array_key_exists( $instance_id, self::$methods ) ) {
			$method                       = $instance_id ? \WC_Shipping_Zones::get_shipping_method( $instance_id ) : false;
			self::$methods[ $instance_id ] = $method instanceof \WC_Shipping_Method ? $method : null;
		}
		return self::$methods[ $instance_id ];
	}

	/**
	 * Classic checkout: the option's label as a card / tile / row.
	 *
	 * @param string            $label
	 * @param \WC_Shipping_Rate $rate
	 */
	public function label( $label, $rate ) {
		if ( ! $rate instanceof \WC_Shipping_Rate || ! self::on_classic_checkout() ) {
			return $label;
		}
		if ( ! self::styled() && ! ClassicDeliveryFields::listing() ) {
			// WooCommerce's own list: the delivery time goes into the label, before the price.
			$d    = self::rate( $rate );
			$time = $d['time'];
			// "Econt" twice says nothing: the kind of delivery follows when the name does not say it already.
			$kind = (string) ( $d['type_label'] ?? '' );
			if ( ! empty( $d['courier'] ) && '' !== $kind && ! str_contains( mb_strtolower( wp_strip_all_tags( $label ) ), mb_strtolower( $kind ) ) ) {
				$label = preg_replace( '/^([^:<]+)/u', '$1 - ' . esc_html( $kind ), $label, 1 ) ?? $label;
			}
			return '' === $time ? $label : $label . ' <span class="bulcom-rate-date">' . esc_html( $time ) . '</span>';
		}
		$d    = self::rate( $rate );
		$meta = array_filter( array( $d['type_label'] ) );
		$logo = ! empty( $d['logo']['url'] )
			? '<img class="bulcom-logo bulcom-logo--image" src="' . esc_url( $d['logo']['url'] ) . '" alt="' . esc_attr( $d['courier_name'] ?: $d['title'] ) . '" loading="lazy">'
			: ( $d['courier'] ? CourierBrand::logo_html( $d['courier'], $d['courier_name'] ) : CourierBrand::icon_html( 'pickup' === $d['type'] ? 'pickup' : 'truck', 'bulcom-icon bulcom-logo bulcom-logo--icon' ) );

		$html  = '<span class="bulcom-rate" data-type="' . esc_attr( $d['type'] ) . '" data-lockers="' . ( $d['lockers'] ? '1' : '0' ) . '" data-courier="' . esc_attr( $d['courier'] ) . '" data-courier-name="' . esc_attr( $d['courier_name'] ?: $d['title'] ) . '">';
		$html .= '<span class="bulcom-rate__radio" aria-hidden="true"></span>';
		$html .= '<span class="bulcom-rate__logo">' . $logo . '</span>';
		$html .= '<span class="bulcom-rate__main"><span class="bulcom-rate__title">' . esc_html( $d['title'] ) . '</span>';
		$html .= '<span class="bulcom-rate__meta">' . esc_html( implode( ' · ', $meta ) ) . '</span>';
		if ( '' !== $d['desc'] ) {
			$html .= '<span class="bulcom-rate__desc">' . esc_html( $d['desc'] );
			if ( '' !== $d['map'] ) {
				$html .= ' <a class="bulcom-rate__map" href="' . esc_url( $d['map'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View on the map', 'bulcommerce' ) . '</a>';
			}
			$html .= '</span>';
		}
		$html .= '</span>';
		if ( '' !== $d['time'] ) {
			// Between the name and the price: the delivery time is what buyers compare after it.
			$html .= '<span class="bulcom-rate__time">' . esc_html( $d['time'] ) . '</span>';
		}
		if ( $d['pending'] && '' === $d['note'] ) {
			// "Not calculated yet" only when there is no amount to show. With "the receiver pays" there is
			// a fee (the courier's or the table estimate), so show it — not calculated would contradict it.
			$pending = '' !== (string) $d['pending_text'] ? (string) $d['pending_text'] : __( 'Not calculated yet', 'bulcommerce' );
			$html   .= '<span class="bulcom-rate__side"><span class="bulcom-rate__price is-pending">' . esc_html( $pending ) . '</span>';
		} else {
			$html .= '<span class="bulcom-rate__side"><span class="bulcom-rate__price">' . wp_kses_post( $d['price'] ) . '</span>';
		}
		if ( '' !== $d['note'] ) {
			$html .= '<span class="bulcom-rate__note">' . esc_html( $d['note'] ) . '</span>';
		}
		$html .= '</span>';
		if ( 'accordion' === self::style() ) {
			$html .= CourierBrand::icon_html( 'chevron', 'bulcom-icon bulcom-rate__chevron' );
		}
		return $html . '</span>';
	}

	/**
	 * Classic checkout: the chosen courier option carries its office / address picker.
	 *
	 * @param \WC_Shipping_Rate $rate
	 * @param int               $index package index
	 */
	public function after_rate( $rate, $index ): void {
		if ( ! self::picker_inside() || ! $rate instanceof \WC_Shipping_Rate || ! self::on_classic_checkout() ) {
			return;
		}
		$chosen = function_exists( 'WC' ) && WC()->session ? (array) WC()->session->get( 'chosen_shipping_methods', array() ) : array();
		$method = ClassicDeliveryFields::chosen_method();
		if ( ! $method || (string) ( $chosen[ $index ] ?? '' ) !== (string) $rate->get_id() || $method->get_rate_id() !== (string) $rate->get_id() ) {
			return;
		}
		// With several parcels the picker is shown once, for the first one using the courier.
		foreach ( $chosen as $i => $id ) {
			if ( (string) $id === (string) $rate->get_id() ) {
				if ( (int) $i !== (int) $index ) {
					return;
				}
				break;
			}
		}
		echo '<div class="bulcom-rate-panel">';
		$this->fields()->render_panel( $method, true );
		echo '</div>';
	}

	/** @param string[] $classes */
	public function body_class( $classes ) {
		if ( ! self::on_checkout() ) {
			return $classes;
		}
		if ( self::popup() ) {
			$classes   = (array) $classes;
			$classes[] = 'bulcom-ds-popup';
		}
		if ( ! self::styled() ) {
			// WooCommerce's own list is left alone, except that the delivery time is put
			// between the name and the price instead of on a line of its own.
			$classes   = (array) $classes;
			$classes[] = 'bulcom-ds-standard';
			// The classic checkout shows the standard template as the plugin's plain list, with the same design settings.
			if ( Settings::yes( 'delivery_logos' ) ) {
				$classes[] = 'bulcom-ds-logos';
			}
			if ( Settings::yes( 'delivery_shadow' ) ) {
				$classes[] = 'bulcom-ds-shadow';
			}
			return $classes;
		}
		$classes   = (array) $classes;
		$classes[] = 'bulcom-ds';
		$classes[] = 'bulcom-ds--' . self::style();
		if ( self::tabs() ) {
			$classes[] = 'bulcom-ds-tabs';
		}
		if ( Settings::yes( 'delivery_logos' ) ) {
			$classes[] = 'bulcom-ds-logos';
		}
		if ( Settings::yes( 'delivery_shadow' ) ) {
			$classes[] = 'bulcom-ds-shadow';
		}
		return $classes;
	}

	/** Shared delivery styles for both checkouts. */
	public function assets(): void {
		if ( ! self::on_checkout() ) {
			return;
		}
		wp_enqueue_style( 'bulcom-delivery', BULCOMMERCE_URL . 'assets/css/delivery.css', array(), BULCOMMERCE_VERSION );
		wp_add_inline_style( 'bulcom-delivery', self::css_variables() );
		$custom = Settings::get( 'checkout_css' );
		if ( '' !== $custom ) {
			wp_add_inline_style( 'bulcom-delivery', wp_strip_all_tags( $custom ) ); // the merchant's own CSS from the "Checkout design" screen
		}
	}

	/** Whether any enabled courier shows an office map, so its script is worth loading on the checkout. */
	public static function uses_map(): bool {
		return MapScript::wanted();
	}

	/**
	 * The map script as a checkout-script dependency: the office-map script when a courier actually shows
	 * a map, otherwise nothing. The checkout script guards its map calls with `if (window.bulcomOfficeMap)`,
	 * so it works without it, and a shop whose couriers show no map saves the 16 KB.
	 *
	 * @return string[]
	 */
	public static function map_script_deps(): array {
		// Both answers are MapScript's, so the block checkout's integration can ask them while
		// WooCommerce registers its block types - on every page - without reading this file.
		return MapScript::deps();
	}

	/** Texts and icons both checkout scripts need. */
	/**
	 * The note under the delivery options: with cash on delivery the courier adds a fee on the
	 * collected amount, so the price depends on the payment. Empty when the shop turns it off.
	 */
	public static function payment_note(): string {
		if ( ! Settings::yes( 'delivery_note' ) ) {
			return '';
		}
		$text = trim( Settings::get( 'delivery_note_text' ) );
		return '' !== $text ? $text : __( 'The final delivery price may change with the chosen payment method.', 'bulcommerce' );
	}

	public static function script_strings(): array {
		return array(
			'style'   => self::style(),
			'tabs'    => self::tabs(),
			'popup'   => self::popup(),
			'logos'   => Settings::yes( 'delivery_logos' ),
			'shadow'  => Settings::yes( 'delivery_shadow' ),
			'approxFee' => Settings::yes( 'approx_courier_fee' ),
			'near'    => Settings::yes( 'office_near' ),
			'note'    => self::payment_note(),
			'icons'   => CourierBrand::icons(),
			// Couriers whose office pickers offer the map.
			'maps'    => array_keys( array_filter( \BulCommerce\Shipping\CourierProfiles::enabled(), static fn( $profile ) => $profile->yes( 'office_map' ) ) ),
			// Of those, the couriers whose map is shown in the picker itself instead of behind a button.
			'inlineMaps' => array_keys( array_filter( \BulCommerce\Shipping\CourierProfiles::enabled(), static fn( $profile ) => $profile->map_inline() ) ),
			'strings' => array(
				'where'        => __( 'Where', 'bulcommerce' ),
				'courier'      => __( 'Courier', 'bulcommerce' ),
				'deliveryType' => __( 'Delivery method', 'bulcommerce' ),
				/* translators: %d: number of delivery types this courier offers (to an office, to an address, …) */
				'deliveryOptionsCount' => __( '%d delivery options', 'bulcommerce' ),
				'office'       => __( 'Office', 'bulcommerce' ),
				'locker'       => __( 'Parcel locker', 'bulcommerce' ),
				'address'      => __( 'Address', 'bulcommerce' ),
				'pickup'       => __( 'Pickup', 'bulcommerce' ),
				'pending'      => __( 'Not calculated yet', 'bulcommerce' ), // the fallback; each rate may carry its courier's own words
				'change'       => __( 'Change', 'bulcommerce' ),
				'chooseDelivery' => __( 'Choose a delivery method', 'bulcommerce' ),
				'near'         => __( 'Nearest to me', 'bulcommerce' ),
				'nearError'    => __( 'Your location is not available. Search by name instead.', 'bulcommerce' ),
				'km'           => __( 'km', 'bulcommerce' ),
				'searchOffice' => __( 'Search offices by name or street', 'bulcommerce' ),
				'searchLocker' => __( 'Search parcel lockers by name or street', 'bulcommerce' ),
				'lockerTag'    => __( 'Locker', 'bulcommerce' ),
				'noMatch'      => __( 'Nothing matches your search.', 'bulcommerce' ),
				'map'          => __( 'View on map', 'bulcommerce' ),
				'mapTitle'     => __( 'Choose on the map', 'bulcommerce' ),
				'mapChoose'    => __( 'Choose', 'bulcommerce' ),
				'mapClose'     => __( 'Close', 'bulcommerce' ),
				'mapZoomIn'    => __( 'Zoom in', 'bulcommerce' ),
				'mapZoomOut'   => __( 'Zoom out', 'bulcommerce' ),
			),
		);
	}
}
