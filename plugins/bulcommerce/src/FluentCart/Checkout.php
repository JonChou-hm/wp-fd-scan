<?php
/**
 * Choosing the office or the parcel locker, in FluentCart's checkout.
 *
 * A Bulgarian buyer who picks "to an office" has said almost nothing yet: there are two thousand of
 * them. The address fields cannot hold the answer either, because what the courier needs is its own
 * code for that office, not a street. So the checkout gets one more pair of fields, in FluentCart's own
 * form and with its own look, and they are filled from the courier's real list.
 *
 * The chosen office travels with the rest of the form: FluentCart keeps the checkout form on the cart
 * and carries it to the order, and the order keeps what the waybill will need.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\Shipping\AddressParts;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\Delivery;

final class Checkout {

	/** What the form field is called, and what the order remembers it as. */
	public const FIELD_CITY   = 'bulcom_city';
	public const FIELD_OFFICE = 'bulcom_office';
	public const FIELD_STREET = 'bulcom_street';

	/** The short parts of a street address, in the order a Bulgarian writes them. */
	public const DETAILS = array( 'number', 'block', 'entrance', 'floor', 'apartment' );

	public function register(): void {
		add_action( 'fluent_cart/after_shipping_fields_section', array( $this, 'picker' ) );
		add_action( 'fluent_cart/order_created', array( $this, 'remember' ), 10, 2 );
		// Before the order exists, not after: an order to an office with no office chosen was being
		// taken without a word, and the shop found out at the waybill screen.
		add_filter( 'fluent_cart/checkout/validate_data', array( $this, 'validate' ), 10, 2 );
	}

	/**
	 * The checkout is refused when the courier has not been told where to deliver.
	 *
	 * Both WooCommerce checkouts stop the order here and say what is missing; this one took it, stored
	 * nothing, and left a parcel nobody could send. The same three answers are required: a town of the
	 * courier's own, and in it either a point of the kind the chosen rate delivers to, or an address
	 * complete enough to drive to.
	 *
	 * @param mixed $errors  what FluentCart has found wrong so far: field => code => message
	 * @param mixed $context ['data' => the posted checkout, 'cart' => the cart]
	 * @return mixed
	 */
	public function validate( $errors, $context = array() ) {
		if ( ! is_array( $errors ) ) {
			return $errors;
		}
		$data = is_array( $context ) ? (array) ( $context['data'] ?? array() ) : array();
		$pick = Rate::parse( trim( (string) ( $data['fc_selected_shipping_method'] ?? $data['shipping_method_id'] ?? '' ) ) );
		if ( ! $pick ) {
			return $errors;
		}
		$profile = CourierProfiles::all()[ $pick['courier'] ] ?? null;
		if ( ! $profile ) {
			return $errors;
		}
		$form  = self::fields( $data );
		$town  = $profile->nomenclature()->city( (int) ( $form[ self::FIELD_CITY ] ?? 0 ) );
		if ( ! $town ) {
			$errors['shipping_method']['bulcom_city'] = __( 'Please choose your town or village from the list for courier delivery.', 'bulcommerce' );
			return $errors;
		}
		if ( Rate::ADDRESS === $pick['type'] ) {
			if ( ! AddressParts::complete( self::address_parts( $form, (int) $town['id'] ) ) ) {
				$errors['shipping_method']['bulcom_street'] = __( 'Please enter the street or quarter, and the number or block, for courier delivery.', 'bulcommerce' );
			}
			return $errors;
		}
		if ( ! self::point( $profile, $form, (int) $town['id'], $pick['type'] ) ) {
			$errors['shipping_method']['bulcom_office'] = Rate::LOCKER === $pick['type']
				? __( 'Please choose a parcel locker.', 'bulcommerce' )
				: __( 'Please choose a courier office.', 'bulcommerce' );
		}
		return $errors;
	}

	/**
	 * The point the buyer chose, when it is one this town and this rate really offer.
	 *
	 * A code is only a string until it is found in the courier's own list, and a point found in another
	 * town is the one the buyer left behind - the town field is typed over, the list below it is not.
	 *
	 * @param array<string,string> $form
	 * @return array<string,mixed>|null
	 */
	private static function point( \BulCommerce\Shipping\CourierProfile $profile, array $form, int $city_id, string $type ): ?array {
		$code  = trim( (string) ( $form[ self::FIELD_OFFICE ] ?? '' ) );
		$point = '' !== $code ? $profile->nomenclature()->office( $code ) : null;
		if ( ! $point || (int) $point['city_id'] !== $city_id ) {
			return null;
		}
		// The rate says which kind it delivers to, and the list the buyer was shown held only that kind.
		return ( Rate::LOCKER === $type ) === ! empty( $point['is_locker'] ) ? $point : null;
	}

	/**
	 * The address in parts, with a street id kept only for the town it was chosen in.
	 *
	 * @param array<string,string> $form
	 * @return array<string,mixed>
	 */
	private static function address_parts( array $form, int $city_id ): array {
		$same  = $city_id > 0 && (int) ( $form['bulcom_street_city'] ?? 0 ) === $city_id;
		$parts = array(
			'street'    => (string) ( $form[ self::FIELD_STREET ] ?? '' ),
			'street_id' => $same ? (int) ( $form['bulcom_street_id'] ?? 0 ) : 0,
			'kind'      => $same ? (string) ( $form['bulcom_street_kind'] ?? '' ) : '',
		);
		foreach ( self::DETAILS as $key ) {
			$parts[ $key ] = (string) ( $form[ 'bulcom_' . $key ] ?? '' );
		}
		return AddressParts::clean( $parts );
	}

	/**
	 * The picker's fields, from the checkout the request carries and from the request itself.
	 *
	 * @param array<string,mixed> $data
	 * @return array<string,string>
	 */
	private static function fields( array $data ): array {
		$out = array();
		foreach ( self::field_keys() as $key ) {
			$value = $data[ $key ] ?? null;
			if ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
				$out[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		return $out + self::posted();
	}

	/** @return list<string> */
	private static function field_keys(): array {
		$keys = array( self::FIELD_CITY, self::FIELD_OFFICE, self::FIELD_STREET, 'bulcom_street_id', 'bulcom_street_kind', 'bulcom_street_city' );
		foreach ( self::DETAILS as $detail ) {
			$keys[] = 'bulcom_' . $detail;
		}
		return $keys;
	}

	/**
	 * The fields the courier needs, hidden until a rate that needs them is chosen.
	 *
	 * The town is asked for whichever way the parcel goes, because a courier delivers to its own towns
	 * and not to whatever is typed in the address line. After it comes either the point - an office or a
	 * parcel locker - or the street, which is searched in the courier's own list of streets and quarters
	 * where the courier keeps one, and typed freely where it does not.
	 *
	 * Rendered server side like everything else in this checkout, so there is markup to fill in before
	 * any script runs, and a buyer whose script fails still sees what is being asked of them.
	 */
	public function picker(): void {
		if ( ! Module::any_carrier_on() ) {
			return;
		}
		?>
		<div class="fct_input_wrapper bulcom-fc-picker" data-bulcom-picker hidden>
			<label class="fct_input_label" for="bulcom-city"><?php esc_html_e( 'Town', 'bulcommerce' ); ?></label>
			<input class="fct-input" type="text" id="bulcom-city" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="bulcom-city-list"
				placeholder="<?php esc_attr_e( 'Start typing the town', 'bulcommerce' ); ?>" value="">
			<ul id="bulcom-city-list" class="bulcom-fc-list" role="listbox" hidden></ul>
			<input type="hidden" name="<?php echo esc_attr( self::FIELD_CITY ); ?>" value="" data-bulcom-city-id>

			<div data-bulcom-point hidden>
				<label class="fct_input_label" for="bulcom-office" data-bulcom-office-label><?php esc_html_e( 'Office', 'bulcommerce' ); ?></label>
				<select class="fct-input fct-input-select" id="bulcom-office" name="<?php echo esc_attr( self::FIELD_OFFICE ); ?>" data-bulcom-office>
					<option value=""><?php esc_html_e( 'Choose a town first', 'bulcommerce' ); ?></option>
				</select>
			</div>

			<div data-bulcom-street-block hidden>
				<label class="fct_input_label" for="bulcom-street"><?php esc_html_e( 'Street or quarter', 'bulcommerce' ); ?></label>
				<input class="fct-input" type="text" id="bulcom-street" name="<?php echo esc_attr( self::FIELD_STREET ); ?>" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="bulcom-street-list"
					placeholder="<?php esc_attr_e( 'e.g. bul. Vitosha or Mladost 1', 'bulcommerce' ); ?>" value="">
				<ul id="bulcom-street-list" class="bulcom-fc-list" role="listbox" hidden></ul>
				<input type="hidden" name="bulcom_street_id" value="" data-bulcom-street-id>
				<input type="hidden" name="bulcom_street_kind" value="" data-bulcom-street-kind>
				<?php // Which town the street was chosen in: a street id means nothing in another one. ?>
				<input type="hidden" name="bulcom_street_city" value="" data-bulcom-street-city>
				<div class="bulcom-fc-details">
					<?php foreach ( self::detail_labels() as $key => $label ) : ?>
						<label class="bulcom-fc-detail">
							<span class="fct_input_label"><?php echo esc_html( $label ); ?></span>
							<input class="fct-input" type="text" name="<?php echo esc_attr( 'bulcom_' . $key ); ?>" id="<?php echo esc_attr( 'bulcom-' . $key ); ?>" maxlength="10" autocomplete="off" value="">
						</label>
					<?php endforeach; ?>
				</div>
			</div>
			<span class="fct_form_error" data-bulcom-picker-error role="alert" aria-live="polite"></span>
		</div>
		<?php
	}

	/**
	 * The short address fields and their labels, in order.
	 *
	 * The same five the WooCommerce checkout asks for, because they are what a Bulgarian address has
	 * and what every courier's waybill has a box for.
	 *
	 * @return array<string,string>
	 */
	public static function detail_labels(): array {
		return array(
			'number'    => __( 'No.', 'bulcommerce' ),
			'block'     => __( 'Block', 'bulcommerce' ),
			'entrance'  => __( 'Entrance', 'bulcommerce' ),
			'floor'     => __( 'Floor', 'bulcommerce' ),
			'apartment' => __( 'Apartment', 'bulcommerce' ),
		);
	}

	/**
	 * Keep what was chosen on the order, in the courier's own terms.
	 *
	 * The form is the only place the answer exists at this point, and a form is a visitor's typing, so
	 * the town and the office are looked up in the courier's list again here and stored only when they
	 * are real. An order that reaches the warehouse with an office code nobody can find is a parcel that
	 * cannot be sent.
	 *
	 * @param mixed $data    what FluentCart's event carried: the order, among the rest
	 * @param mixed $context
	 */
	public function remember( $data, $context = null ): void {
		$order = self::order_of( $data );
		if ( null === $order ) {
			return;
		}
		$form = self::form_data( $data, $context );
		$pick = Rate::parse( self::chosen_rate( $order, $form ) );
		if ( ! $pick ) {
			return;
		}
		$profile = CourierProfiles::all()[ $pick['courier'] ] ?? null;
		if ( ! $profile ) {
			return;
		}

		$places = $profile->nomenclature();
		$found  = $places->city( (int) ( $form[ self::FIELD_CITY ] ?? 0 ) );
		$point  = $found ? self::point( $profile, $form, (int) $found['id'], $pick['type'] ) : null;
		if ( Rate::ADDRESS !== $pick['type'] ) {
			if ( ! $point ) {
				// The town was typed over after the point was picked, or the point is not this town's.
				// The point is the one answer the courier can work from, so the town comes from it.
				$code  = trim( (string) ( $form[ self::FIELD_OFFICE ] ?? '' ) );
				$point = '' !== $code ? $places->office( $code ) : null;
				$found = $point ? $places->city( (int) $point['city_id'] ) : null;
			}
			if ( ! $point ) {
				return; // nothing worth remembering: the waybill screen will ask for it
			}
		}

		$city_id = $found ? (int) $found['id'] : 0;
		// The street as the courier knows it when the buyer took it from the list, and as they wrote it
		// when they did not. A street id belongs to one town of one courier, so it is kept only when the
		// town it was chosen in is the town being stored.
		$parts = Rate::ADDRESS === $pick['type'] ? self::address_parts( $form, $city_id ) : array();

		// Delivery, the same value the WooCommerce side keeps under the same key: the waybill, the
		// order list, the exported file and everything else already read it, and a second shape of the
		// same answer would be a second thing to keep in step.
		$delivery = new Delivery(
			$pick['courier'],
			$pick['type'],
			$city_id,
			$found ? (string) $found['name'] : '',
			$found ? (string) $found['post_code'] : '',
			$point ? (string) $point['code'] : '',
			$point ? (string) $point['name'] : '',
			$parts ? AddressParts::line( $parts ) : '',
			'BG',
			$found ? (string) ( $found['region'] ?? '' ) : '',
			$parts,
			$point ? (bool) ( $point['is_locker'] ?? false ) : false
		);

		$order->updateMeta( Delivery::ORDER_META, $delivery->to_array() );
	}

	/**
	 * The order FluentCart is telling us about.
	 *
	 * FluentCart's events carry one array with everything they are about in it, so the order arrives
	 * inside that rather than on its own.
	 *
	 * @param mixed $data
	 * @return object|null
	 */
	private static function order_of( $data ) {
		$order = is_array( $data ) ? ( $data['order'] ?? null ) : $data;
		return is_object( $order ) && method_exists( $order, 'updateMeta' ) ? $order : null;
	}

	/**
	 * Which rate the buyer chose, as the order itself records it.
	 *
	 * FluentCart writes the chosen rate on the order, and that is the one answer that survives every
	 * way of reaching this point: the checkout's own form does not carry the delivery method among the
	 * fields it sends, so asking the form alone left the choice unread.
	 *
	 * @param mixed                $order
	 * @param array<string,mixed>  $form
	 */
	private static function chosen_rate( $order, array $form ): string {
		$rate = trim( (string) ( $form['shipping_method_id'] ?? '' ) );
		if ( '' !== $rate ) {
			return $rate;
		}
		$config = is_object( $order ) ? ( $order->config ?? null ) : null;
		$config = is_string( $config ) ? json_decode( $config, true ) : $config;
		$quote  = is_array( $config ) ? ( $config['shipping_quote'] ?? array() ) : array();
		return trim( (string) ( ( (array) $quote )['rate_id'] ?? '' ) );
	}

	/**
	 * The checkout form as it was submitted, wherever this hook carries it.
	 *
	 * @param mixed $data    what the event carried
	 * @param mixed $context
	 * @return array<string,mixed>
	 */
	private static function form_data( $data, $context ): array {
		$form = array();
		foreach ( array( $context, $data ) as $source ) {
			if ( is_array( $source ) ) {
				$found = $source['form_data'] ?? ( $source['checkout_data']['form_data'] ?? null );
				if ( is_array( $found ) ) {
					$form = $found;
					break;
				}
			}
		}
		if ( ! $form ) {
			$order    = self::order_of( $data );
			$checkout = is_object( $order ) && isset( $order->checkout_data ) ? $order->checkout_data : null;
			$checkout = is_string( $checkout ) ? json_decode( $checkout, true ) : $checkout;
			if ( is_array( $checkout ) ) {
				$stored = $checkout['form_data'] ?? array();
				$form   = is_array( $stored ) ? $stored : array();
				$form['shipping_method_id'] = $form['shipping_method_id'] ?? ( $checkout['shipping_data']['shipping_method_id'] ?? '' );
			}
		}
		return $form + self::posted();
	}

	/**
	 * The picker's own fields, as this very request submitted them.
	 *
	 * FluentCart keeps a short list of checkout fields on the cart and drops everything else, so the
	 * chosen town and office never reach the order through it. They do reach the server: the order is
	 * placed with the whole form, and this hook runs inside that request. Nothing is trusted on the way
	 * in - every value is looked up in the courier's own list before it is stored.
	 *
	 * @return array<string,string>
	 */
	private static function posted(): array {
		$out = array();
		foreach ( self::field_keys() as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- FluentCart checks the checkout's own nonce before this runs; a value that is not a single value is dropped and the rest are unslashed and sanitised on the next line, which the sniff cannot follow.
			$value = $_POST[ $key ] ?? null;
			if ( is_scalar( $value ) ) {
				$out[ $key ] = sanitize_text_field( wp_unslash( (string) $value ) );
			}
		}
		return array_filter( $out, static fn( string $value ): bool => '' !== $value );
	}
}
