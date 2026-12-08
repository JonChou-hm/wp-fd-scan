<?php
/**
 * Speedy: settings, credentials and client construction.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Couriers\Speedy;

use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\CourierInterface;
use BulCommerce\Shipping\CourierProfile;
use BulCommerce\Shipping\Transport\HttpTransport;

final class SpeedyProfile extends CourierProfile {

	/**
	 * Written out rather than read from the courier's own ID, because this is asked on every request
	 * (the option name is built from it) and a constant on SpeedyCourier would pull that whole
	 * courier in - its API client, its parsing, all of it - just to learn one word. The two are held
	 * together by a test, so they cannot drift apart.
	 */
	public function id(): string {
		return 'speedy';
	}

	public function name(): string {
		return 'Спиди';
	}

	protected function specific_defaults(): array {
		return array(
			'username'   => '',
			'password'   => '',
			'service_id'           => '505',
			'cod_processing'       => 'CASH',
			'cod_fiscal_receipt'   => 'no',
			'cod_include_shipping' => 'no',
			'ref1_content'         => 'order',
			'cod_at_lockers'       => 'no',
			'return_payer'         => 'SENDER',
			'package_type'         => 'BOX',
		);
	}

	public function specific_fields(): array {
		return array(
			'username'   => array(
				'credential' => true,
				'label'       => __( 'Speedy API username', 'bulcommerce' ),
				'type'        => 'text',
				'description' => __( 'Speedy issues API accounts on request (including test accounts).', 'bulcommerce' ),
			),
			'password'   => array(
				'credential' => true,
				'label' => __( 'Speedy API password', 'bulcommerce' ),
				'type'  => 'password',
			),
			'service_id' => array(
				'label'       => __( 'Speedy service ID', 'bulcommerce' ),
				'type'        => 'text',
				'description' => __( 'The courier service from your Speedy contract used for domestic parcels. "Test connection" lists the services available to your account.', 'bulcommerce' ),
			),
			'cod_processing'       => array(
				'label'       => __( 'Cash on delivery paid out', 'bulcommerce' ),
				'type'        => 'select',
				'section'     => 'parcels',
				'options'     => array(
					'CASH'                  => __( 'as cash on delivery', 'bulcommerce' ),
					'POSTAL_MONEY_TRANSFER' => __( 'as a postal money transfer (ППП)', 'bulcommerce' ),
				),
				'description' => __( 'A postal money transfer needs the matching Speedy contract.', 'bulcommerce' ),
			),
			'package_type'         => array(
				'label'       => __( 'Packaging', 'bulcommerce' ),
				'type'        => 'text',
				'section'     => 'parcels',
				'placeholder' => 'BOX',
				'description' => __( 'The packaging written on the waybill, e.g. BOX or ENVELOPE. Empty = BOX.', 'bulcommerce' ),
			),
			'cod_fiscal_receipt'   => array(
				'label'       => __( 'Cash on delivery against a fiscal receipt', 'bulcommerce' ),
				'type'        => 'toggle',
				'section'     => 'parcels',
				'description' => __( 'Speedy issues the receipt for the cash it collects, from the order lines with their VAT groups (the groups of the fiscal receipt settings). Needs the matching Speedy contract; not sent when the lines do not add up to the cash on delivery.', 'bulcommerce' ),
			),
			'return_payer'         => array(
				'label'       => __( 'Return after a refusal paid by', 'bulcommerce' ),
				'type'        => 'select',
				'section'     => 'parcels',
				'options'     => array(
					'SENDER'    => __( 'us (the sender)', 'bulcommerce' ),
					'RECIPIENT' => __( 'the receiver', 'bulcommerce' ),
				),
				'description' => __( 'With inspection or test before paying, the receiver may refuse the parcel and Speedy returns it; this is who pays for the return. Speedy offers inspection only with cash on delivery.', 'bulcommerce' ),
			),
			'ref1_content'         => array(
				'label'       => __( 'What goes in REF1', 'bulcommerce' ),
				'type'        => 'select',
				'section'     => 'parcels',
				'options'     => array(
					'order'    => __( 'the order number', 'bulcommerce' ),
					'document' => __( 'the number of the sale document', 'bulcommerce' ),
				),
				'description' => __( 'Speedy shows REF1 in its own system and in the cash-on-delivery payouts. With the sale document there, a payout is matched to the document it belongs to; the order number then goes in REF2. An order whose document is not issued yet keeps the order number in REF1, so make sure the document is issued no later than the status that creates the waybill.', 'bulcommerce' ),
			),
			'cod_include_shipping' => array(
				'label'       => __( 'Add the delivery price to the cash on delivery', 'bulcommerce' ),
				'type'        => 'toggle',
				'section'     => 'parcels',
				'description' => __( 'Speedy adds its shipping price to the amount it collects from the receiver, only for orders that did not charge for the delivery and whose delivery was not free.', 'bulcommerce' ),
			),
			'cod_at_lockers'       => array(
				'label'       => __( 'Allow cash on delivery to a parcel locker', 'bulcommerce' ),
				'type'        => 'toggle',
				'section'     => 'parcels',
				'description' => __( 'Turn on only if your Speedy lockers have a payment terminal that takes payment on collection. When off, cash on delivery is hidden at the checkout for orders sent to a Speedy locker.', 'bulcommerce' ),
			),
		);
	}

	/**
	 * A postal money transfer only works when the Speedy contract includes it. Chosen now, Speedy
	 * is asked for the price of a parcel with one (nothing is created); a refusal is said here and
	 * not first on the next waybill. Any other answer (no connection, other settings) says nothing.
	 *
	 * @param array<string,string> $settings
	 * @return string[]
	 */
	public function settings_problems( array &$settings ): array {
		if ( 'POSTAL_MONEY_TRANSFER' !== ( $settings['cod_processing'] ?? '' ) || 'POSTAL_MONEY_TRANSFER' === $this->get( 'cod_processing' ) || '' === (string) ( $settings['username'] ?? '' ) || '' === (string) ( $settings['password'] ?? '' ) ) {
			return array();
		}
		$sender = array_filter(
			array(
				'clientId'        => (int) ( $settings['client_profile'] ?? 0 ),
				'dropoffOfficeId' => 'office' === ( $settings['origin_type'] ?? '' ) ? (int) ( $settings['sender_office_code'] ?? 0 ) : 0,
			)
		);
		$payload = array(
			'recipient' => array( 'privatePerson' => true, 'pickupOfficeId' => 1 ),
			'service'   => array(
				'serviceIds'         => array( max( 1, (int) ( $settings['service_id'] ?? 505 ) ) ),
				'additionalServices' => array( 'cod' => array( 'amount' => 20, 'currencyCode' => 'EUR', 'processingType' => 'POSTAL_MONEY_TRANSFER' ) ),
			),
			'content'   => array( 'parcelsCount' => 1, 'totalWeight' => 1 ),
			'payment'   => array( 'courierServicePayer' => 'SENDER' ),
		) + ( $sender ? array( 'sender' => $sender ) : array() );
		try {
			$data  = ( new SpeedyClient( self::transport(), (string) $settings['username'], (string) $settings['password'] ) )->call( 'calculate', $payload, 10 );
			$error = wp_json_encode( $data['calculations'][0]['error'] ?? '' );
		} catch ( \Throwable $e ) {
			$error = $e->getMessage();
		}
		if ( ! is_string( $error ) || ! str_contains( $error, 'money-transfer-not-allowed' ) ) {
			return array();
		}
		return array( __( 'Speedy does not allow postal money transfers for this account: waybills with cash on delivery would be refused. Set "Cash on delivery paid out" to "as cash on delivery", or ask Speedy to add postal money transfers to the contract.', 'bulcommerce' ) );
	}

	public function environment(): string {
		// Speedy test accounts use the same API address; keep one data set per account.
		return 'u' . substr( md5( strtolower( $this->get( 'username' ) ) ), 0, 8 );
	}

	public function has_credentials(): bool {
		return '' !== $this->get( 'username' ) && '' !== $this->get( 'password' );
	}

	public function service_id(): int {
		return max( 1, (int) $this->get( 'service_id' ) );
	}

	/**
	 * The one rule, so the courier class and the order record cannot drift apart: Speedy is told to add the
	 * delivery price to the cash on delivery only for a shipment whose delivery the buyer has not paid for.
	 */
	public static function cod_carries_delivery( bool $setting_on, \BulCommerce\Shipping\ShipmentRequest $request ): bool {
		return null !== $request->cod_minor && $setting_on && $request->delivery_unpaid;
	}

	public function folds_delivery_into_cod( \BulCommerce\Shipping\ShipmentRequest $request ): bool {
		return self::cod_carries_delivery( $this->yes( 'cod_include_shipping' ), $request );
	}

	public function may_fold_delivery_into_cod(): bool {
		return $this->yes( 'cod_include_shipping' );
	}

	public function provides_streets(): bool {
		return true;
	}

	public function streets( int $city_id, string $query ): array {
		$query = trim( $query );
		if ( $city_id <= 0 || mb_strlen( $query ) < 2 ) {
			return array();
		}
		if ( ! $this->nomenclature()->city( $city_id ) ) {
			return array(); // not one of Speedy's towns: nothing to ask
		}
		$key   = 'bulcom_speedy_streets_' . md5( $this->environment() . '|' . $city_id . '|' . mb_strtolower( $query ) );
		$found = get_transient( $key );
		if ( 'unavailable' === $found ) {
			// A failing call is not repeated at every keystroke, but it stays a failure: the caller must not
			// cache "no streets" for the buyer's browser or a CDN.
			throw \BulCommerce\Shipping\CourierError::transport( __( 'The courier could not be reached. Please try again in a moment.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( ! is_array( $found ) ) {
			set_transient( $key, 'unavailable', 5 * MINUTE_IN_SECONDS ); // replaced by the list below when the call succeeds
			$client = $this->client();
			$found  = array();
			$kinds  = array(
				'location/street'  => array( 'streets', \BulCommerce\Shipping\AddressParts::STREET ),
				'location/complex' => array( 'complexes', \BulCommerce\Shipping\AddressParts::QUARTER ),
			);
			foreach ( $kinds as $path => [ $list, $kind ] ) {
				foreach ( (array) ( $client->call( $path, array( 'siteId' => $city_id, 'name' => $query ), 20 )[ $list ] ?? array() ) as $row ) {
					if ( is_array( $row ) && (int) ( $row['id'] ?? 0 ) > 0 ) {
						$found[] = array( 'id' => (int) $row['id'], 'name' => trim( (string) ( $row['type'] ?? '' ) . ' ' . self::name_case( (string) ( $row['name'] ?? '' ) ) ), 'kind' => $kind );
					}
				}
			}
			set_transient( $key, $found, DAY_IN_SECONDS );
		}
		return self::match_streets( $found, $query );
	}

	public function client( ?HttpTransport $transport = null ): SpeedyClient {
		return new SpeedyClient( $transport ?? self::transport(), $this->get( 'username' ), $this->get( 'password' ) );
	}

	protected function build_courier( HttpTransport $transport ): CourierInterface {
		$fiscal = class_exists( \BulCommerce\Fiscal\FiscalSettings::class ) && function_exists( 'get_option' ) ? \BulCommerce\Fiscal\FiscalSettings::tax_groups( \BulCommerce\Fiscal\FiscalSettings::all(), \BulCommerce\Settings::vat_registered() ) : array();
		return new SpeedyCourier(
			$this->client( $transport ),
			$this->service_id(),
			null,
			array(
				'cod_processing'       => 'POSTAL_MONEY_TRANSFER' === $this->get( 'cod_processing' ) ? 'POSTAL_MONEY_TRANSFER' : 'CASH',
				'cod_include_shipping' => $this->yes( 'cod_include_shipping' ),
				'package'              => '' !== trim( $this->get( 'package_type' ) ) ? mb_substr( trim( $this->get( 'package_type' ) ), 0, 50 ) : 'BOX',
				'vat_groups'           => $fiscal,
				'return_payer'         => 'RECIPIENT' === $this->get( 'return_payer' ) ? 'RECIPIENT' : 'SENDER',
				'ref1_content'         => 'document' === $this->get( 'ref1_content' ) ? 'document' : 'order',
			)
		);
	}

	public function load_client_profiles(): array {
		$data     = $this->client()->call( 'client/contract', array() );
		$profiles = array();
		foreach ( (array) ( $data['clients'] ?? array() ) as $client ) {
			if ( ! is_array( $client ) || empty( $client['clientId'] ) ) {
				continue;
			}
			$phones = array();
			foreach ( (array) ( $client['phones'] ?? array() ) as $phone ) {
				$number = is_array( $phone ) ? trim( (string) ( $phone['number'] ?? '' ) ) : trim( (string) $phone );
				if ( '' !== $number ) {
					$phones[] = $number;
				}
			}
			$name       = trim( (string) ( $client['clientName'] ?? '' ) );
			$object     = trim( (string) ( $client['objectName'] ?? '' ) );
			$profiles[] = array(
				'id'        => (string) $client['clientId'],
				'name'      => '' !== $name ? $name : $object,
				'phones'    => $phones,
				'mol'       => trim( (string) ( $client['contactName'] ?? '' ) ),
				'juridical' => empty( $client['privatePerson'] ),
				'cod'       => array(),
				'object'    => $object,
			);
		}
		if ( ! $profiles ) {
			throw CourierError::unexpected( __( 'Speedy returned no client profiles for this account.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$this->store_client_profiles( $profiles );
		return $profiles;
	}

	public function supports( string $feature ): bool {
		return in_array( $feature, array( 'multi_parcel', 'client_profiles', 'courier_request', 'dimensions', 'cod_receipt', 'inspection_test', 'inspection_needs_cod', 'delivery_date', 'return_documents' ), true ) || ( 'sms' !== $feature && parent::supports( $feature ) );
	}

	/**
	 * The parcel's own page at Speedy.
	 *
	 * Their own page writes this address: the language switcher on it links to
	 * /public/index.php/{bg,en}/track-shipment?shipmentNumber=<number>, and the tracking view embedded
	 * in it carries the template trackingUrl=...?shipmentNumber={shipmentId}. The segment
	 * /public/index.php/ is theirs, not a slip - that is the form their site hands out. Checked against
	 * a real waybill: the field comes pre-filled and the parcel is looked up.
	 */
	public function tracking_url( string $number ): string {
		$number = trim( $number );
		return '' === $number
			? ''
			: 'https://www.speedy.bg/public/index.php/bg/track-shipment?shipmentNumber=' . rawurlencode( $number );
	}

	public function services_at_lockers(): bool {
		return false;
	}

	public function sends_origin_address(): bool {
		return false;
	}

	public function origin_note(): string {
		return __( 'For collection from your address Speedy uses the pickup address of your Speedy account.', 'bulcommerce' );
	}

	public function probe(): string {
		$data     = $this->client()->call( 'services', array() );
		$services = array_map( static fn( $s ) => ( $s['id'] ?? '?' ) . ' ' . ( $s['name'] ?? '' ), array_filter( (array) ( $data['services'] ?? array() ), static fn( $s ) => is_array( $s ) && ! empty( $s['id'] ) ) );
		if ( ! $services ) {
			// Only an account with its services proves the credentials work.
			throw CourierError::unexpected( __( 'Speedy answered without the services of the account; the connection is not confirmed.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return __( 'Connected to Speedy. Services on your account:', 'bulcommerce' ) . ' ' . implode( ', ', array_slice( $services, 0, 15 ) );
	}
}
