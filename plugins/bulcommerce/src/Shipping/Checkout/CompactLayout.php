<?php
/**
 * Compact checkout (classic and block): when a courier method with the plugin's locality
 * picker is chosen, WooCommerce's own country / region / postcode / city /
 * address fields are hidden and not required — the courier locality (and
 * office or street) is the address. The order still gets a complete billing
 * and shipping address, filled from the courier delivery.
 *
 * Pickup from the shop needs no address either: the fields are hidden the same
 * way and the order gets the shop's address. With any other delivery option the
 * usual fields are shown and required as WooCommerce defines them.
 *
 * On the block checkout the address fields are hidden while a picker method is
 * chosen and kept filled from the courier choice (so WooCommerce's own checks
 * pass); the server then writes the address from the stored delivery.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

use BulCommerce\Settings;
use BulCommerce\Shipping\Delivery;
use BulCommerce\Shipping\ShipmentRequest;
use BulCommerce\Shipping\ShippingModule;

final class CompactLayout {

	private const FIELDS = array( 'country', 'state', 'postcode', 'city', 'address_1', 'address_2' );

	public static function enabled(): bool {
		return 'compact' === Settings::get( 'checkout_layout' );
	}

	/**
	 * Whether this cart is one this layout has anything to say about.
	 *
	 * The compact checkout hides WooCommerce's address rows because the courier choice stands in for
	 * them. A cart that is not delivered at all - everything in it virtual or downloadable - has no
	 * courier to stand in for anything, so there is nothing to replace and the rows were hidden with
	 * nothing put in their place. WooCommerce still called them required, and a field that is required
	 * and not shown is an order nobody can place: reported from a live shop (2026-11-24) as three
	 * complaints about a billing street, town and post code that were nowhere on the page.
	 *
	 * So on such a cart this layout stands aside and WooCommerce's own checkout is shown as it is.
	 * Whether a shop should be asked for an address at all when it is selling a download is a question
	 * for the shop, not something to decide by hiding the field it is being asked for.
	 */
	public static function applies(): bool {
		return self::enabled() && self::anything_delivered();
	}

	/**
	 * Whether anything in this cart is going anywhere.
	 *
	 * Read by the "do not ask for an address" setting too, so the two always agree about what an
	 * undelivered cart is. Where the cart cannot be read at all the answer is yes, which leaves
	 * everything as it was: this is not a question to answer by guessing.
	 */
	public static function anything_delivered(): bool {
		if ( ! function_exists( 'WC' ) || ! ( WC()->cart instanceof \WC_Cart ) ) {
			return true;
		}
		if ( WC()->cart->needs_shipping() ) {
			return true;
		}
		// A chosen method says something is being delivered even where the cart looks empty, which is
		// the case in parts of the block checkout and whenever this is asked outside a page request.
		return (bool) ( WC()->session ? array_filter( array_map( 'strval', (array) WC()->session->get( 'chosen_shipping_methods', array() ) ) ) : array() );
	}

	/**
	 * No package of the cart needs a typed address: each goes by a courier with the plugin's
	 * locality picker or is picked up (a cart split into packages may mix methods).
	 */
	public static function no_address_needed(): bool {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return false;
		}
		$chosen = array_filter( array_map( 'strval', (array) WC()->session->get( 'chosen_shipping_methods', array() ) ) );
		foreach ( $chosen as $rate ) {
			$id = explode( ':', $rate )[0];
			if ( ! self::is_pickup( $id ) && ! ShippingModule::method_needs_picker( $id ) ) {
				return false;
			}
		}
		return (bool) $chosen;
	}

	private static function is_pickup( string $method_id ): bool {
		return ShippingModule::is_pickup_method( $method_id );
	}

	/**
	 * Whether the address rows should already be hidden when the checkout is first
	 * drawn – so the fields are never shown and then removed by a late script. With
	 * nothing chosen yet the compact checkout offers the couriers first and keeps the
	 * address hidden, so it starts hidden and is only revealed for a courier that
	 * delivers to an address.
	 */
	public static function hide_address_now(): bool {
		if ( ! self::enabled() || ! function_exists( 'WC' ) || ! WC() || ! WC()->session ) {
			return false;
		}
		$chosen = array_filter( array_map( 'strval', (array) WC()->session->get( 'chosen_shipping_methods', array() ) ) );
		return empty( $chosen ) ? true : self::no_address_needed();
	}

	/**
	 * The body class the head style keys on. Set on the server so the address rows are
	 * hidden before the first paint (classic and block checkout); the scripts only keep
	 * it in step as the buyer changes the courier.
	 *
	 * @param string[] $classes
	 * @return string[]
	 */
	public function body_class( $classes ) {
		if ( function_exists( 'is_checkout' ) && is_checkout() && self::applies() && self::hide_address_now() ) {
			$classes[] = 'bulcom-compact';
		}
		return (array) $classes;
	}

	/** @return array{country:string,state:string,city:string,postcode:string,address:string} */
	public static function shop_address(): array {
		if ( ! function_exists( 'WC' ) || ! WC()->countries ) {
			return array( 'country' => 'BG', 'state' => '', 'city' => '', 'postcode' => '', 'address' => '' );
		}
		$countries = WC()->countries;
		return array(
			'country'  => (string) ( $countries->get_base_country() ?: 'BG' ),
			'state'    => (string) $countries->get_base_state(),
			'city'     => (string) $countries->get_base_city(),
			'postcode' => (string) $countries->get_base_postcode(),
			'address'  => trim( $countries->get_base_address() . ' ' . $countries->get_base_address_2() ),
		);
	}

	public function register(): void {
		add_filter( 'woocommerce_checkout_fields', array( $this, 'fields' ), 50 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'fill_address' ), 30 );
		// Block checkout: after the delivery was validated and stored (priority 4).
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'fill_address' ), 30 );
		add_filter( 'update_user_metadata', array( $this, 'keep_account_address' ), 10, 3 );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ), 20 );
		add_filter( 'body_class', array( $this, 'body_class' ) );
		add_filter( 'pre_option_woocommerce_shipping_cost_requires_address', array( $this, 'rates_without_address' ) );
		add_action( 'wp', array( $this, 'preselect_country' ), 20 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'preselect_country' ), 1 );
		add_filter( 'woocommerce_checkout_posted_data', array( $this, 'posted_country' ), 20 );
		// Inside the order review, so it is rewritten every time the checkout refreshes.
		add_action( 'woocommerce_review_order_after_shipping', array( $this, 'address_hint' ), 30 );
	}

	/**
	 * The address this checkout will write, where the browser can read it.
	 *
	 * The address fields are hidden here and filled on the server when the order is made, so in the
	 * browser they stay empty - and a card gateway reads the browser. WooPayments, for one, looks at
	 * the billing fields before it asks Stripe for a payment method, finds the town or the street
	 * empty while WooCommerce's own address rules call them required, and quietly does not ask: the
	 * order is then placed with no payment method and refused with "Invalid or missing payment
	 * details", which names nothing the merchant could act on.
	 *
	 * So the address the order will carry is published with every refresh of the review, and the
	 * script puts it into the hidden fields. Nothing else changes: the server still writes the
	 * address itself when the order is created.
	 */
	public function address_hint(): void {
		if ( ! self::enabled() || ! self::no_address_needed() ) {
			return;
		}
		$address = self::address_now();
		if ( ! $address ) {
			return;
		}
		printf(
			'<tr class="bulcom-compact-address" hidden><td colspan="2" data-bulcom-address="%s"></td></tr>',
			esc_attr( (string) wp_json_encode( $address ) )
		);
	}

	/**
	 * The billing and delivery address of the choice made so far, or null when there is none yet.
	 *
	 * @return array<string,array<string,string>>|null
	 */
	public static function address_now(): ?array {
		$delivery = ClassicDeliveryFields::current_delivery();
		if ( $delivery ) {
			return self::address_lines( $delivery );
		}
		$chosen = function_exists( 'WC' ) && WC()->session ? array_filter( array_map( 'strval', (array) WC()->session->get( 'chosen_shipping_methods', array() ) ) ) : array();
		foreach ( $chosen as $rate ) {
			if ( ! self::is_pickup( explode( ':', $rate )[0] ) ) {
				return null;
			}
		}
		return $chosen ? self::pickup_lines() : null;
	}

	/**
	 * The address a courier delivery writes on the order, by group.
	 *
	 * One source for both the order and the hint above, so what the buyer's browser holds while the
	 * checkout is being filled in is what the order ends up carrying.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function address_lines( Delivery $delivery ): array {
		// An office: what and whose it is on the first line, its street on the second.
		$office = \BulCommerce\Shipping\OfficeAddress::lines( $delivery, true );
		$line   = $office ? $office[0] : ( ShipmentRequest::TO_OFFICE === $delivery->type ? $delivery->office_name . ' (' . $delivery->office_code . ')' : $delivery->address_line );
		$common = array(
			'country'  => 'BG',
			'state'    => '',
			'city'     => $delivery->city_name,
			'postcode' => $delivery->post_code,
		);
		return array(
			// The billing side keeps the office alone: documents print it as the buyer's address.
			'billing'  => $common + array(
				'address_1' => $office ? trim( $delivery->office_name . ' (' . $delivery->office_code . ')' ) : $line,
				'address_2' => '',
			),
			'shipping' => $common + array(
				'address_1' => $line,
				'address_2' => $office ? $office[1] : '',
			),
		);
	}

	/**
	 * The shop's own address, as a pickup writes it.
	 *
	 * @return array<string,array<string,string>>
	 */
	private static function pickup_lines(): array {
		$shop  = self::shop_address();
		$label = __( 'Pickup from the shop', 'bulcommerce' );
		$both  = array(
			'country'   => $shop['country'],
			'state'     => $shop['state'],
			'city'      => $shop['city'],
			'postcode'  => $shop['postcode'],
			'address_1' => $label,
			'address_2' => $shop['address'],
		);
		return array(
			'billing'  => $both,
			'shipping' => $both,
		);
	}

	/**
	 * The compact checkout offers the couriers before any address is typed, but
	 * WooCommerce can only price a delivery once it knows the country. When the
	 * buyer has none yet, the shop's own country is used (they can still change
	 * it), so the courier list is there from the first look.
	 */
	public function preselect_country(): void {
		if ( is_admin() || ( ! did_action( 'woocommerce_store_api_checkout_update_order_from_request' ) && ! DeliveryDisplay::on_checkout() ) ) {
			return;
		}
		self::apply_default_country();
	}

	/**
	 * Fills the buyer's empty country with the shop's own; true when it did.
	 *
	 * Each address is looked at on its own. The delivery side used to decide for both, so a buyer who
	 * already had a delivery country (the cart's shipping calculator sets that one alone) kept an empty
	 * country on the payer's side - the very field this checkout hides, which left the order refused
	 * with "Please enter an address to continue." and nothing on the page to put right.
	 */
	public static function apply_default_country(): bool {
		if ( ! self::enabled() || ! function_exists( 'WC' ) || ! WC()->customer || ! WC()->countries ) {
			return false;
		}
		// Selling to other countries the country field stays in view and the buyer picks it, so an empty one
		// is their answer so far, not a gap to fill: the payer's country decides the VAT and prints on the
		// invoice. Only the checkout that hides the field answers for it.
		if ( Abroad::enabled() ) {
			return false;
		}
		$filled = false;
		foreach ( array( 'shipping', 'billing' ) as $group ) {
			$country = self::default_country( $group );
			if ( '' === $country || '' !== (string) WC()->customer->{"get_{$group}_country"}() ) {
				continue;
			}
			WC()->customer->{"set_{$group}_country"}( $country );
			$filled = true;
		}
		if ( ! $filled ) {
			return false;
		}
		try {
			WC()->customer->save();
		} catch ( \Exception $e ) {
			// Nothing else of the buyer is touched here; the country stays for this request.
			return true;
		}
		return true;
	}

	/**
	 * The country to answer with for one of the two addresses: the couriers with a locality picker
	 * deliver in Bulgaria, and the shop's own country is the fallback. Empty when the shop offers
	 * neither for that address.
	 */
	private static function default_country( string $group ): string {
		if ( ! function_exists( 'WC' ) || ! WC()->countries ) {
			return '';
		}
		$allowed = 'shipping' === $group
			? (array) WC()->countries->get_shipping_countries()
			: (array) WC()->countries->get_allowed_countries();
		$country = isset( $allowed['BG'] ) ? 'BG' : (string) WC()->countries->get_base_country();
		return '' !== $country && isset( $allowed[ $country ] ) ? $country : '';
	}

	/**
	 * A country the buyer was never shown must not be what refuses the order. WooCommerce stops a
	 * checkout without one with "Please enter an address to continue." and names no field, which is
	 * nothing the buyer can act on when the field is not on the page at all. The shop's own country
	 * answers for it here, exactly as it does when this checkout is drawn.
	 *
	 * Two checkouts get that answer. This one, which hides the address itself. And any checkout where
	 * the courier locality is the address - a picker method or a pickup is chosen, so the country is
	 * Bulgaria whatever else the shop did with the field: a shop that offers these couriers often takes
	 * WooCommerce's address fields out with a field editor, and then neither the payer's country nor
	 * the delivery one is ever posted. An empty one also left the order itself without a country, so
	 * the invoice and the waybill had none either.
	 *
	 * Selling to other countries the buyer picks the country and sees the field, so their own answer
	 * is left alone.
	 *
	 * @param mixed $data
	 * @return mixed
	 */
	public function posted_country( $data ) {
		if ( ! is_array( $data ) || Abroad::enabled() ) {
			return $data;
		}
		if ( ! self::enabled() && ! self::no_address_needed() ) {
			return $data;
		}
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			$key = $group . '_country';
			// The payer's country is answered even when the field is not among the posted ones at all - that
			// is the field editor case. The delivery one only when WooCommerce itself asked for it: without
			// that, a downloadable order, which needs no delivery address, would be given a country.
			if ( 'shipping' === $group && ! array_key_exists( $key, $data ) ) {
				continue;
			}
			if ( '' !== (string) ( $data[ $key ] ?? '' ) ) {
				continue;
			}
			$country = self::default_country( $group );
			if ( '' !== $country ) {
				$data[ $key ] = $country;
			}
		}
		return $data;
	}

	/**
	 * The address fields only disappear once a courier is chosen, so the delivery
	 * options must be offered before any address is typed.
	 *
	 * @param mixed $pre
	 * @return mixed
	 */
	public function rates_without_address( $pre ) {
		return self::enabled() ? 'no' : $pre;
	}

	/** @param array<string,array> $fields */
	public function fields( $fields ) {
		if ( ! self::applies() || ! is_array( $fields ) ) {
			return $fields;
		}
		$picker = self::no_address_needed();
		// Selling to other countries: the country stays in view, the buyer chooses it.
		$abroad = Abroad::enabled();
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			foreach ( self::FIELDS as $name ) {
				$key = $group . '_' . $name;
				if ( ! isset( $fields[ $group ][ $key ] ) || ( $abroad && 'country' === $name ) ) {
					continue;
				}
				$fields[ $group ][ $key ]['class']   = array_merge( (array) ( $fields[ $group ][ $key ]['class'] ?? array() ), array( 'bulcom-compact-hide' ) );
				if ( $picker ) {
					$fields[ $group ][ $key ]['required'] = false; // the courier delivery (or the shop) is the address
				}
			}
			if ( isset( $fields[ $group ][ $group . '_country' ] ) ) {
				$fields[ $group ][ $group . '_country' ]['default'] = 'BG';
			}
		}
		return $fields;
	}

	/**
	 * While the compact block checkout fills the hidden address fields from the courier
	 * choice, those values must not replace the address saved in the buyer's account.
	 *
	 * @param mixed  $check
	 * @param int    $user_id
	 * @param string $meta_key
	 * @return mixed
	 */
	public function keep_account_address( $check, $user_id, $meta_key ) {
		if ( null !== $check || ! self::enabled() || ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			return $check;
		}
		if ( ! preg_match( '/^(billing|shipping)_(' . implode( '|', self::FIELDS ) . ')$/', (string) $meta_key ) ) {
			return $check;
		}
		$route = (string) ( $GLOBALS['wp']->query_vars['rest_route'] ?? ( $_SERVER['REQUEST_URI'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared.
		if ( ! str_contains( $route, 'wc/store' ) || ! self::no_address_needed() ) {
			return $check;
		}
		return true; // skip saving: the account keeps the buyer's own address
	}

	/** Complete the order address from the courier delivery when the buyer did not type one. */
	public function fill_address( $order ): void {
		if ( ! self::enabled() || ! $order instanceof \WC_Order ) {
			return;
		}
		$delivery = Delivery::from_order( $order );
		if ( ! $delivery || ! ClassicDeliveryFields::chosen_method() ) {
			$this->fill_pickup_address( $order );
			return;
		}
		foreach ( $order->get_items( 'shipping' ) as $item ) {
			$id = (string) $item->get_method_id();
			if ( ! self::is_pickup( $id ) && ! ShippingModule::method_needs_picker( $id ) ) {
				return; // the buyer typed the address for this delivery (or another package's)
			}
		}
		// The address fields were hidden: whatever they held (e.g. an old saved address) was not seen by the buyer.
		$address = self::address_lines( $delivery );
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			foreach ( $address[ $group ] as $field => $value ) {
				$order->{"set_{$group}_{$field}"}( $value );
			}
		}
	}

	/** Pickup from the shop: the hidden fields get the shop's address, labelled as a pickup. */
	private function fill_pickup_address( \WC_Order $order ): void {
		$items = $order->get_items( 'shipping' );
		if ( ! $items ) {
			return;
		}
		foreach ( $items as $item ) {
			if ( ! self::is_pickup( (string) $item->get_method_id() ) ) {
				return;
			}
		}
		$shop  = self::shop_address();
		$label = reset( $items )->get_name() ?: __( 'Pickup from the shop', 'bulcommerce' );
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			// WooCommerce's own pickup locations already put their address on the shipping side.
			if ( 'shipping' === $group && 'pickup_location' === reset( $items )->get_method_id() && '' !== $order->get_shipping_address_1() ) {
				continue;
			}
			$order->{"set_{$group}_country"}( $shop['country'] );
			$order->{"set_{$group}_state"}( $shop['state'] );
			$order->{"set_{$group}_city"}( $shop['city'] );
			$order->{"set_{$group}_postcode"}( $shop['postcode'] );
			$order->{"set_{$group}_address_1"}( $label );
			$order->{"set_{$group}_address_2"}( $shop['address'] );
		}
	}

	public function assets(): void {
		if ( ! self::applies() || ! function_exists( 'is_checkout' ) ) {
			return;
		}
		if ( is_singular() && has_block( 'woocommerce/checkout' ) ) {
			wp_register_style( 'bulcom-compact-blocks', false, array(), BULCOMMERCE_VERSION );
			wp_enqueue_style( 'bulcom-compact-blocks' );
			$fields = array();
			foreach ( array( 'country', 'state', 'postcode', 'city', 'address_1', 'address_2' ) as $name ) {
				$fields[] = 'body.bulcom-compact .wc-block-components-address-form__' . $name;
			}
			// Selling to other countries: the delivery options show their own country choice instead.
			$fields[] = 'body.bulcom-compact .wc-block-components-address-form__address_2-toggle';
			wp_add_inline_style( 'bulcom-compact-blocks', implode( ',', $fields ) . '{display:none!important}' );
			return;
		}
		if ( ! DeliveryDisplay::on_checkout() ) {
			return;
		}
		// The address rows carry the "bulcom-compact-hide" class from the fields filter; this head
		// style hides them the moment the page paints, keyed to the "bulcom-compact" body class the
		// server already set for this request. So they are never shown and then removed.
		wp_register_style( 'bulcom-compact', false, array(), BULCOMMERCE_VERSION );
		wp_enqueue_style( 'bulcom-compact' );
		wp_add_inline_style( 'bulcom-compact', 'body.bulcom-compact .bulcom-compact-hide{display:none!important}' );
		$picker_methods = array_merge( array_keys( BlocksDeliveryFields::script_data()['methods'] ), ShippingModule::pickup_methods() );
		// The script only keeps the body class in step with the chosen courier. Until a choice can be
		// read (before the first review AJAX) it leaves the server's decision alone, so no flash.
		wp_add_inline_script(
			'bulcom-courier-checkout',
			'(function($){var picker=' . wp_json_encode( $picker_methods ) . ';function sync(){var chosen=$("input[name^=\'shipping_method\']:checked, input[type=hidden][name^=\'shipping_method\']").map(function(){return String($(this).val()||"").split(":")[0];}).get();if(!chosen.length){return;}var hide=chosen.every(function(id){return picker.indexOf(id)!==-1;});document.body.classList.toggle("bulcom-compact",hide);}$(document.body).on("updated_checkout",sync);$(sync);})(jQuery);'
		);
	}
}
