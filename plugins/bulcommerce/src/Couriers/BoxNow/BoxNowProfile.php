<?php
/**
 * BOX NOW: settings, credentials and client construction.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Couriers\BoxNow;

use BulCommerce\Shipping\CourierInterface;
use BulCommerce\Shipping\CourierProfile;
use BulCommerce\Shipping\Transport\HttpTransport;

final class BoxNowProfile extends CourierProfile {

	/**
	 * Written out rather than read from the courier's own ID, because this is asked on every request
	 * (the option name is built from it) and a constant on BoxNowCourier would pull that whole
	 * courier in - its API client, its parsing, all of it - just to learn one word. The two are held
	 * together by a test, so they cannot drift apart.
	 */
	public function id(): string {
		return 'boxnow';
	}

	public function name(): string {
		return 'BOX NOW';
	}

	/** The locker list carries an expected delivery moment, which is only true for the day it was read. */
	public function sync_every(): string {
		return 'daily';
	}

	protected function specific_defaults(): array {
		return array(
			'environment'        => 'stage',
			'client_id'          => '',
			'client_secret'      => '',
			'partner_id'         => '',
			'origin_location_id' => '',
			'sender_email'       => '',
			'compartment_size'   => 'auto',
			'cod_at_lockers'     => 'no',
			'allow_return'       => 'yes',
			'home_delivery'      => 'no',
			'home_delivery_cod'  => 'no',
		);
	}

	public function specific_fields(): array {
		return array(
			'environment'        => array(
				'label'   => __( 'Environment', 'bulcommerce' ),
				'type'    => 'select',
				'options' => array(
					'stage'      => __( 'Test (stage)', 'bulcommerce' ),
					'production' => __( 'Production', 'bulcommerce' ),
				),
			),
			'client_id'          => array(
				'credential' => true,
				'label'       => __( 'Client ID', 'bulcommerce' ),
				'type'        => 'text',
				'description' => __( 'OAuth client ID and secret issued by BOX NOW (integrationsupport@boxnow.bg).', 'bulcommerce' ),
			),
			'client_secret'      => array(
				'credential' => true,
				'label' => __( 'Client secret', 'bulcommerce' ),
				'type'  => 'password',
			),
			'partner_id'         => array(
				'label'       => __( 'Partner ID', 'bulcommerce' ),
				'type'        => 'text',
				'description' => __( 'Only if your BOX NOW account manages several partners.', 'bulcommerce' ),
			),
			'origin_location_id' => array(
				'label'       => __( 'Origin location ID', 'bulcommerce' ),
				'type'        => 'text',
				'description' => __( 'Your warehouse ID, or the AnyAPM location ID if you drop parcels at any locker. "Test connection" lists the IDs on your account.', 'bulcommerce' ),
			),
			'sender_email'       => array(
				'label' => __( 'Sender e-mail', 'bulcommerce' ),
				'type'  => 'text',
			),
			'compartment_size'   => array(
				'label'       => __( 'Locker compartment', 'bulcommerce' ),
				'type'        => 'select',
				'options'     => array(
					'auto' => __( 'By the size of the parcel', 'bulcommerce' ),
					'1'    => __( 'Always small (8 × 45 × 60 cm)', 'bulcommerce' ),
					'2'    => __( 'Always medium (17 × 45 × 60 cm)', 'bulcommerce' ),
					'3'    => __( 'Always large (36 × 45 × 60 cm)', 'bulcommerce' ),
				),
				'description' => __( 'The compartment that opens for the courier. "By the size of the parcel" takes the smallest one the parcel fits in, from the length, width and height on the order - calculated from the products, or typed for that order. Without them it books a medium one, as a fixed choice does. BOX NOW takes parcels up to 20 kg that fit the large compartment; it is not offered for heavier ones.', 'bulcommerce' ),
			),
			'cod_at_lockers'     => array(
				'label'       => __( 'Allow cash on delivery to a parcel locker', 'bulcommerce' ),
				'type'        => 'toggle',
				'description' => __( 'BOX NOW lockers take no cash, but the buyer pays by card through the SMS link on collection, so cash on delivery can still be offered. Turn this on only if BOX NOW has enabled collecting the amount on your account. When off, cash on delivery is hidden at the checkout for orders sent to a BOX NOW locker, and the order is paid in advance.', 'bulcommerce' ),
			),
			'home_delivery'      => array(
				'label'       => __( 'Delivery to address', 'bulcommerce' ),
				'type'        => 'select',
				'options'     => array(
					'no'  => __( 'Not enabled on my account', 'bulcommerce' ),
					'yes' => __( 'Enabled by BOX NOW on my account', 'bulcommerce' ),
				),
				'description' => __( 'BOX NOW delivers to addresses only for accounts where it has enabled this. Add the "BOX NOW - to address" method to a shipping zone as well.', 'bulcommerce' ),
			),
			'home_delivery_cod'  => array(
				'label'   => __( 'Cash on delivery to address', 'bulcommerce' ),
				'type'    => 'select',
				'options' => array(
					'no'  => __( 'Not enabled', 'bulcommerce' ),
					'yes' => __( 'Enabled by BOX NOW on my account', 'bulcommerce' ),
				),
			),
			'webhook'            => array(
				'label'       => __( 'Status notifications', 'bulcommerce' ),
				'type'        => 'readonly',
				'value'       => BoxNowWebhook::url(),
				'description' => __( 'Optional: give this address to BOX NOW as your webhook endpoint, so shipment statuses change as soon as BOX NOW reports them. Without it they are checked every hour. Keep the address private.', 'bulcommerce' ),
			),
			'allow_return'       => array(
				'label'   => __( 'Returns', 'bulcommerce' ),
				'type'    => 'select',
				'options' => array(
					'yes' => __( 'Customer may return the parcel through BOX NOW', 'bulcommerce' ),
					'no'  => __( 'No returns through BOX NOW', 'bulcommerce' ),
				),
			),
		);
	}

	/** Delivery to an address only for accounts where BOX NOW has enabled it. */
	public function offers_method( string $method_id ): bool {
		return 'bulcom_boxnow_address' !== $method_id || 'yes' === $this->get( 'home_delivery' );
	}

	public function supports( string $feature ): bool {
		// The value of the goods always goes with the parcel (there is no separate declared-value service).
		// Dimensions: BOX NOW has no size on the waybill, but the compartment is chosen from them.
		return in_array( $feature, array( 'sender_contact', 'multi_parcel', 'dimensions', 'locker_compartment', 'delivery_date', 'origin_list' ), true );
	}

	public function uses_sender_agent(): bool {
		return false;
	}

	public function lockers_only(): bool {
		return true;
	}

	public function max_weight_kg(): ?float {
		return BoxNowCourier::MAX_WEIGHT_KG;
	}

	public function max_cod_minor(): ?int {
		return BoxNowCourier::MAX_COD_MINOR;
	}

	public function needs_international_phone(): bool {
		return true;
	}

	/**
	 * The parcel's page at BOX NOW, with the number already in the field.
	 *
	 * Their own script builds this address: boxNow.redirectTracking sends the browser to
	 * "/<language>?track=<number>", and BoxNowOnTrackingInit starts the lookup by itself when the field
	 * already carries a number. Checked: the page comes back with value="<number>" in it, both at the
	 * root and at /track. The lookup behind it runs through an invisible reCAPTCHA of theirs, so what
	 * the page then shows is for the buyer's own browser to answer - but even at worst the buyer lands
	 * on the tracking page with their number filled in, which is better than a letter with no button.
	 */
	public function tracking_url( string $number ): string {
		$number = trim( $number );
		return '' === $number ? '' : 'https://boxnow.bg/track?track=' . rawurlencode( $number );
	}

	public function settings_problems( array &$settings ): array {
		$problems = array();
		if ( '' === trim( (string) ( $settings['origin_location_id'] ?? '' ) ) ) {
			$problems[] = __( 'Set the BOX NOW origin location ID ("Test connection" lists them).', 'bulcommerce' );
		}
		if ( false === filter_var( (string) ( $settings['sender_email'] ?? '' ), FILTER_VALIDATE_EMAIL ) ) {
			$problems[] = __( 'Enter a valid sender e-mail address for BOX NOW.', 'bulcommerce' );
		}
		return $problems;
	}

	public function delivery_address( \BulCommerce\Shipping\Delivery $delivery ): ?\BulCommerce\Shipping\Address {
		if ( \BulCommerce\Shipping\ShipmentRequest::TO_ADDRESS !== $delivery->type ) {
			return null;
		}
		return new \BulCommerce\Shipping\Address( $delivery->city_name, $delivery->post_code, $delivery->address_line, '', $delivery->region, '', 'BGR', null );
	}

	public function refresh_delivery( \WC_Order $order, \BulCommerce\Shipping\Delivery $delivery ): \BulCommerce\Shipping\Delivery {
		return \BulCommerce\Shipping\ShipmentRequest::TO_ADDRESS === $delivery->type ? \BulCommerce\Shipping\Checkout\OrderAddressCheckout::delivery_from_order( $order, $this->id() ) : $delivery;
	}

	public function environment(): string {
		return 'production' === $this->get( 'environment' ) ? 'production' : 'stage';
	}

	public function has_credentials(): bool {
		return '' !== $this->get( 'client_id' ) && '' !== $this->get( 'client_secret' );
	}

	/**
	 * The locations on the account: a warehouse the courier collects from, or "any APM" when the shop
	 * drops parcels in a locker itself. Read from BOX NOW at most once a day, and never on a shop with
	 * no credentials; a failure leaves the list empty, which only means no choice is offered.
	 *
	 * @return array<string,string>
	 */
	public function origin_choices(): array {
		if ( '' === trim( $this->get( 'client_id' ) ) || '' === trim( $this->get( 'client_secret' ) ) ) {
			return array();
		}
		$key    = 'bulcom_boxnow_origins_' . $this->environment();
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$out = array();
		try {
			foreach ( (array) ( $this->client()->call( 'GET', 'api/v1/origins' )['data'] ?? array() ) as $origin ) {
				$id = trim( (string) ( ( (array) $origin )['id'] ?? '' ) );
				if ( '' !== $id ) {
					$name       = trim( (string) ( $origin['name'] ?? $origin['title'] ?? '' ) );
					$out[ $id ] = ( '' !== $name ? $name : $id ) . ' (' . $id . ')';
				}
			}
		} catch ( \Throwable ) {
			// Nothing to choose from is the same as a courier without a list: the setting decides.
			$out = array();
		}
		set_transient( $key, $out, $out ? DAY_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/** The origin is a BOX NOW location (warehouse or AnyAPM), not a courier office. */
	public function origin(): array {
		return array(
			'office_code' => $this->get( 'origin_location_id' ),
			'address'     => null,
		);
	}

	public function client( ?HttpTransport $transport = null ): BoxNowClient {
		return new BoxNowClient( $transport ?? self::transport(), self::tokens(), $this->environment(), $this->get( 'client_id' ), $this->get( 'client_secret' ), $this->get( 'partner_id' ) );
	}

	protected function build_courier( HttpTransport $transport ): CourierInterface {
		// 0 = follow the parcel; 1..3 = always that compartment.
		$compartment = 'auto' === $this->get( 'compartment_size' ) ? 0 : max( 1, min( 3, (int) $this->get( 'compartment_size' ) ) );
		return new BoxNowCourier( $this->client( $transport ), $this->get( 'sender_email' ), $compartment, 'no' !== $this->get( 'allow_return' ) );
	}

	public function probe(): string {
		$data    = $this->client()->call( 'GET', 'api/v1/origins' );
		$origins = array_map(
			static fn( array $o ) => ( $o['id'] ?? '?' ) . ' - ' . ( $o['name'] ?? $o['title'] ?? '' ) . ' (' . ( $o['type'] ?? '' ) . ')',
			array_filter( (array) ( $data['data'] ?? array() ), 'is_array' )
		);
		return __( 'Connected to BOX NOW. Origin locations on your account:', 'bulcommerce' ) . ' ' . ( $origins ? implode( '; ', array_slice( $origins, 0, 20 ) ) : '-' );
	}
}
