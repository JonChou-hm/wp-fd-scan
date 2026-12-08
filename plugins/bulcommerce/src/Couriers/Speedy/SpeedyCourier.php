<?php
/**
 * Speedy implementation of the courier contract.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Couriers\Speedy;

use BulCommerce\Shipping\Address;
use BulCommerce\Shipping\CancelOutcome;
use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\CourierInterface;
use BulCommerce\Shipping\Quote;
use BulCommerce\Shipping\ShipmentRequest;
use BulCommerce\Shipping\TrackingStatus;
use BulCommerce\Shipping\Waybill;
use BulCommerce\Vat\Money;

final class SpeedyCourier implements CourierInterface, \BulCommerce\Shipping\RequestsCourier {

	/** Bulgarian VAT groups by fiscal device group number (1 = А, 2 = Б, …). */
	private const VAT_GROUPS = array( 1 => 'А', 2 => 'Б', 3 => 'В', 4 => 'Г', 5 => 'Д', 6 => 'Е', 7 => 'Ж', 8 => 'З' );

	public const ID = 'speedy';

	/** Speedy does not allow a declared value (insurance) on a parcel heavier than this. */
	private const MAX_DECLARED_PARCEL_KG = 32.0;

	/** Track and trace operation codes (documentation, appendix 1) that decide a state. */
	private const STATES = array(
		-14  => TrackingStatus::DELIVERED,
		124  => TrackingStatus::RETURNED,   // Delivered back to sender
		111  => TrackingStatus::RETURNING,  // Return to sender
		128  => TrackingStatus::CANCELLED,
		148  => TrackingStatus::PREPARED,   // Shipment data received
		1    => TrackingStatus::IN_TRANSIT,
		2    => TrackingStatus::IN_TRANSIT,
		11   => TrackingStatus::IN_TRANSIT,
		12   => TrackingStatus::IN_TRANSIT,
		21   => TrackingStatus::IN_TRANSIT,
		38   => TrackingStatus::IN_TRANSIT,
		39   => TrackingStatus::IN_TRANSIT,
		44   => TrackingStatus::IN_TRANSIT,
		69   => TrackingStatus::IN_TRANSIT,
		115  => TrackingStatus::IN_TRANSIT,
		116  => TrackingStatus::IN_TRANSIT,
		134  => TrackingStatus::IN_TRANSIT,
		136  => TrackingStatus::IN_TRANSIT,
		144  => TrackingStatus::IN_TRANSIT,
		152  => TrackingStatus::IN_TRANSIT,
		169  => TrackingStatus::IN_TRANSIT,
		175  => TrackingStatus::IN_TRANSIT,
		181  => TrackingStatus::IN_TRANSIT,
		190  => TrackingStatus::IN_TRANSIT,
		1134 => TrackingStatus::IN_TRANSIT,
	);

	public function __construct(
		private SpeedyClient $client,
		private int $service_id,
		private ?\Closure $clock = null,
		/** @var array{cod_processing?:string,cod_include_shipping?:bool,package?:string,vat_groups?:array<int,int>,return_payer?:string,ref1_content?:string} */
		private array $options = array()
	) {}

	public function id(): string {
		return self::ID;
	}

	public function name(): string {
		return 'Спиди';
	}

	public function quote( ShipmentRequest $request ): Quote {
		$parcels = $this->parcels( $request );
		$payload = array(
			'recipient' => $this->calculation_party( $request ),
			'service'   => array(
				'serviceIds'           => array( $this->service_id ),
				'autoAdjustPickupDate' => true,
			) + $this->additional_services( $request ),
			'content'   => array(
				'parcelsCount' => $request->pack_count,
				// As on the waybill: when per-parcel weights are sent, the total must equal their sum.
				'totalWeight'  => isset( $parcels['parcels'] ) ? array_sum( array_column( $parcels['parcels'], 'weight' ) ) : $request->weight_kg,
			) + $parcels,
			'payment'   => $this->payment( $request ),
		);
		$sender = array_filter(
			array(
				'clientId'        => ctype_digit( (string) ( $request->sender['client_id'] ?? '' ) ) ? (int) $request->sender['client_id'] : null,
				'dropoffOfficeId' => '' !== $request->origin['office_code'] ? (int) $request->origin['office_code'] : null,
			)
		);
		if ( $sender ) {
			$payload['sender'] = $sender;
		}

		try {
			$data = $this->client->call( 'calculate', $payload, 10 );
		} catch ( CourierError $e ) {
			throw self::explained( $e ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$results = $data['calculations'] ?? null;
		if ( ! is_array( $results ) ) {
			throw CourierError::unexpected( 'Speedy returned no calculation.' );
		}
		// The documentation shows both a list and a list of lists; accept either.
		$flat = array();
		foreach ( $results as $entry ) {
			if ( is_array( $entry ) && array_is_list( $entry ) ) {
				$flat = array_merge( $flat, $entry );
			} elseif ( is_array( $entry ) ) {
				$flat[] = $entry;
			}
		}
		foreach ( $flat as $entry ) {
			if ( (int) ( $entry['serviceId'] ?? 0 ) !== $this->service_id ) {
				continue;
			}
			if ( is_array( $entry['error'] ?? null ) ) {
				throw CourierError::refused( SpeedyClient::error_message( $entry['error'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			$total = $entry['price']['total'] ?? null;
			if ( ! is_numeric( $total ) || (float) $total <= 0 || (float) $total > 100000 ) {
				throw CourierError::unexpected( 'Speedy returned no plausible price for the service.' );
			}
			$currency = strtoupper( trim( (string) ( $entry['price']['currency'] ?? '' ) ) );
			if ( '' === $currency ) {
				throw CourierError::unexpected( 'Speedy returned a price without a currency.' );
			}
			// Speedy returns the expected delivery date with the price, so it costs no extra request.
			return new Quote( Money::to_minor( (float) $total ), $currency, Quote::SOURCE_LIVE, '', self::date( $entry['deliveryDeadline'] ?? null ) );
		}
		throw CourierError::unexpected( sprintf( 'Speedy returned no price for service %d.', $this->service_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
	}

	public function validate( ShipmentRequest $request ): void {
		try {
			$data = $this->client->call( 'validation/shipment', $this->shipment( $request ), 10 );
		} catch ( CourierError $e ) {
			throw self::explained( $e ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( true !== ( $data['valid'] ?? null ) ) {
			throw CourierError::unexpected( 'Speedy did not confirm the shipment details.' );
		}
	}

	/**
	 * Speedy's refusals that come from a setting of the plugin get the way out added: a
	 * postal money transfer the contract does not include is set in the courier settings.
	 */
	private static function explained( CourierError $e ): CourierError {
		if ( CourierError::REFUSED !== $e->kind ) {
			return $e;
		}
		$message = $e->getMessage();
		if ( str_contains( $message, 'money-transfer-not-allowed' ) ) {
			return CourierError::refused( $message . ' ' . __( 'Your Speedy contract does not include postal money transfers: in the Speedy settings set "Cash on delivery paid out" to "as cash on delivery", or ask Speedy to add postal money transfers to the contract.', 'bulcommerce' ), $e->detail ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		// Cash on delivery needs the shop to be a contract client, otherwise Speedy refuses the payer.
		if ( str_contains( $message, 'payer-should-be-contract-client' ) || str_contains( $message, 'payer-should-be-own-client' ) ) {
			return CourierError::refused( __( 'Speedy needs your shop to be a contract client for cash on delivery. In the Speedy settings choose your client profile (client number), or set "Courier fee paid by" to "us (the sender)".', 'bulcommerce' ), $e->detail ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return $e;
	}

	public function create( ShipmentRequest $request ): Waybill {
		try {
			$data = $this->client->call( 'shipment', $this->shipment( $request ), 30 );
		} catch ( CourierError $e ) {
			throw self::explained( $e ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$id   = trim( (string) ( $data['id'] ?? '' ) );
		if ( '' === $id ) {
			throw CourierError::unexpected( 'Speedy did not return a shipment id; no waybill was recorded.' );
		}
		$total   = $data['price']['total'] ?? null;
		$parcels = array_values( array_filter( array_map( static fn( $p ) => is_array( $p ) ? trim( (string) ( $p['id'] ?? '' ) ) : '', is_array( $data['parcels'] ?? null ) ? $data['parcels'] : array() ) ) );
		return new Waybill(
			self::ID,
			$id,
			'',
			is_numeric( $total ) ? Money::to_minor( (float) $total ) : null,
			strtoupper( (string) ( $data['price']['currency'] ?? '' ) ),
			$this->now(),
			new TrackingStatus( TrackingStatus::PREPARED, 'Създадена', $this->now() ),
			count( $parcels ) > 1 ? $parcels : array()
		);
	}

	public function cancel( string $waybill_number ): CancelOutcome {
		try {
			$data = $this->client->call(
				'shipment/cancel',
				array(
					'shipmentId' => $waybill_number,
					'comment'    => 'Анулирана от магазина',
				)
			);
		} catch ( CourierError $e ) {
			return CancelOutcome::from_error( $e );
		}
		// Documented success is an empty JSON object; anything else is not a confirmation.
		return array() === $data ? CancelOutcome::confirmed() : CancelOutcome::unexpected( 'Speedy answered the cancellation with unexpected content; it is not confirmed.' );
	}

	public function label_pdf( Waybill $waybill ): string {
		$file = $this->client->call_raw(
			'print',
			array(
				'format'    => 'pdf',
				'paperSize' => 'A6',
				// Every parcel's label (Speedy prints the parcels listed).
				'parcels'   => array_map( static fn( string $id ) => array( 'parcel' => array( 'id' => $id ) ), $waybill->parcel_numbers() ),
			),
			30
		);
		if ( ! str_starts_with( $file['body'], '%PDF' ) ) {
			throw CourierError::unexpected( 'Speedy did not return a PDF label.' );
		}
		return $file['body'];
	}

	public function track( array $waybill_numbers ): array {
		$numbers = array_values( array_unique( array_map( 'strval', $waybill_numbers ) ) );
		$out     = array();
		// The track method accepts up to 10 parcels per request.
		foreach ( array_chunk( $numbers, 10 ) as $chunk ) {
			$data = $this->client->call(
				'track',
				array(
					'parcels'           => array_map( static fn( string $n ) => array( 'id' => $n ), $chunk ),
					'lastOperationOnly' => true,
				)
			);
			if ( ! is_array( $data['parcels'] ?? null ) ) {
				throw CourierError::unexpected( 'Speedy returned no tracking data.' );
			}
			foreach ( $data['parcels'] as $parcel ) {
				$id = (string) ( $parcel['parcelId'] ?? '' );
				if ( ! in_array( $id, $chunk, true ) ) {
					continue;
				}
				if ( is_array( $parcel['error'] ?? null ) ) {
					$out[ $id ] = CourierError::refused( SpeedyClient::error_message( $parcel['error'] ) );
					continue;
				}
				$operations = array_filter( (array) ( $parcel['operations'] ?? array() ), 'is_array' );
				if ( ! $operations ) {
					$out[ $id ] = new TrackingStatus( TrackingStatus::PREPARED, 'Създадена', $this->now() );
					continue;
				}
				usort( $operations, static fn( $a, $b ) => strcmp( (string) ( $a['dateTime'] ?? '' ), (string) ( $b['dateTime'] ?? '' ) ) );
				$last       = end( $operations );
				$code       = (int) ( $last['operationCode'] ?? 0 );
				$out[ $id ] = new TrackingStatus(
					self::STATES[ $code ] ?? TrackingStatus::UNKNOWN,
					trim( (string) ( $last['description'] ?? '' ) ),
					$this->now(),
					trim( (string) ( $last['place'] ?? '' ) )
				);
			}
		}
		foreach ( $numbers as $number ) {
			$out[ $number ] ??= CourierError::unexpected( 'Speedy did not return a status for this shipment.' );
		}
		return $out;
	}

	public function nomenclature(): array {
		$csv   = $this->client->call_raw( 'location/site/csv/' . SpeedyClient::BULGARIA, array(), 120 );
		$sites = self::parse_sites( $csv['body'] );
		if ( ! $sites ) {
			throw CourierError::unexpected( 'Speedy returned no localities.' );
		}
		$by_id = array_column( $sites, null, 'id' );

		$data    = $this->client->call( 'location/office', array( 'countryId' => SpeedyClient::BULGARIA ), 90 );
		$offices = array();
		foreach ( (array) ( $data['offices'] ?? array() ) as $o ) {
			if ( ! is_array( $o ) || empty( $o['id'] ) ) {
				continue;
			}
			$site      = $by_id[ (int) ( $o['siteId'] ?? 0 ) ] ?? null;
			$offices[] = array(
				'code'      => (string) $o['id'],
				'name'      => (string) ( $o['name'] ?? '' ),
				'is_locker' => 'APT' === strtoupper( (string) ( $o['type'] ?? '' ) ),
				'city_id'   => (int) ( $o['siteId'] ?? 0 ),
				'city'      => $site['name'] ?? '',
				'post_code' => (string) ( $o['address']['postCode'] ?? ( $site['post_code'] ?? '' ) ),
				'address'   => trim( (string) ( $o['address']['localAddressString'] ?? $o['address']['fullAddressString'] ?? '' ) ),
			) + \BulCommerce\Shipping\Nomenclature::coords( $o['address']['y'] ?? null, $o['address']['x'] ?? null ); // Speedy: y = latitude, x = longitude
		}
		if ( ! $offices ) {
			throw CourierError::unexpected( 'Speedy returned no offices.' );
		}
		return array(
			'cities'  => array_values( $sites ),
			'offices' => $offices,
		);
	}

	/**
	 * Parse the documented site CSV: id, countryId, mainSiteId, type, typeEn,
	 * name, nameEn, municipality, municipalityEn, region, regionEn, postCode, ...
	 *
	 * @return array<int,array{id:int,name:string,name_en:string,post_code:string,region:string}>
	 */
	public static function parse_sites( string $csv ): array {
		// Not \R: as a "generic line break" it also matches the single byte 0x85 (NEL) even without the
		// /u modifier — which is the second byte of lowercase "х" (U+0445) in UTF-8 (D1 85). Every site
		// name with a lowercase "х" (Елхово, Ихтиман, Горна Оряховица, …) was being cut in half mid-
		// character: half becoming a mangled row ("Ел" plus a stray byte, stored as "Ел?"), the other
		// half an orphaned fragment whose first field is no longer numeric and so silently dropped —
		// losing that site's post code along with it. Uppercase "Х" (D0 A5 in UTF-8) was never affected,
		// which is why "Хасково" worked while "Елхово" did not.
		$rows   = preg_split( '/\r\n|\r|\n/', trim( $csv ) );
		$header = null;
		$sites  = array();
		foreach ( $rows as $row ) {
			if ( '' === trim( $row ) ) {
				continue;
			}
			$cells = str_getcsv( $row, ',', '"', '\\' );
			if ( null === $header && ! ctype_digit( trim( (string) $cells[0] ) ) ) {
				$header = array_map( static fn( $h ) => trim( (string) $h, "\u{FEFF} " ), $cells );
				continue;
			}
			$header ??= array( 'id', 'countryId', 'mainSiteId', 'type', 'typeEn', 'name', 'nameEn', 'municipality', 'municipalityEn', 'region', 'regionEn', 'postCode' );
			$record   = array_combine( array_slice( $header, 0, count( $cells ) ), array_slice( $cells, 0, count( $header ) ) );
			if ( ! $record || ! ctype_digit( trim( (string) ( $record['id'] ?? '' ) ) ) || '' === trim( (string) ( $record['name'] ?? '' ) ) ) {
				continue;
			}
			$sites[] = array(
				'id'        => (int) $record['id'],
				'name'      => self::title( (string) $record['name'] ),
				'name_en'   => self::title( (string) ( $record['nameEn'] ?? '' ) ),
				'post_code' => trim( (string) ( $record['postCode'] ?? '' ) ),
				'region'    => self::title( (string) ( $record['region'] ?? '' ) ),
			);
		}
		return $sites;
	}

	/** Names arrive in capitals ("ВЕЛИКО ТЪРНОВО"); show them as written normally. */
	private static function title( string $name ): string {
		$name  = trim( $name );
		$upper = mb_strtoupper( $name );
		return $upper === $name ? mb_convert_case( mb_strtolower( $name ), MB_CASE_TITLE ) : $name;
	}

	/** Shipment payload for create and validate. */
	public function shipment( ShipmentRequest $r ): array {
		if ( '' === trim( $r->sender['phone'] ) ) {
			throw CourierError::config( 'Sender phone is required for Speedy shipments.' );
		}
		// A company order ships to the firm: the company is the client and the person is the contact who
		// collects it (privatePerson off). A private order is the person, as before.
		$company   = trim( (string) ( $r->receiver['company'] ?? '' ) );
		$recipient = array(
			'phone1'        => array( 'number' => $r->receiver['phone'] ),
			'clientName'    => mb_substr( '' !== $company ? $company : $r->receiver['name'], 0, 60 ),
			'privatePerson' => '' === $company,
		);
		if ( '' !== $company ) {
			$recipient['contactName'] = mb_substr( $r->receiver['name'], 0, 60 );
		}
		if ( '' !== $r->receiver['email'] ) {
			$recipient['email'] = $r->receiver['email'];
		}
		if ( ShipmentRequest::TO_OFFICE === $r->destination_type ) {
			$recipient['pickupOfficeId'] = (int) $r->office_code;
		} else {
			$recipient['address'] = $this->address( $r->address );
		}

		$parcels = $this->parcels( $r );
		$payload = array(
			'recipient' => $recipient,
			'service'   => array(
				'serviceId'            => $this->service_id,
				'autoAdjustPickupDate' => true,
			) + $this->additional_services( $r ),
			'content'   => array(
				'parcelsCount' => $r->pack_count,
				// When per-parcel weights are sent, the total must equal their sum (Speedy checks it);
				// flooring a tiny parcel to its 0.1 kg minimum can otherwise push the sum past weight_kg.
				'totalWeight'  => isset( $parcels['parcels'] ) ? array_sum( array_column( $parcels['parcels'], 'weight' ) ) : $r->weight_kg,
				'contents'     => mb_substr( $r->description, 0, 100 ),
				'package'      => (string) ( $this->options['package'] ?? 'BOX' ),
			) + $parcels,
			'payment'   => $this->payment( $r ),
		) + self::references( $r, (string) ( $this->options['ref1_content'] ?? 'order' ) );

		// Without a sender block Speedy uses the logged-in client's own pickup address; a chosen
		// client profile sends from that profile (its address when collected).
		$client_id = ctype_digit( (string) ( $r->sender['client_id'] ?? '' ) ) ? (int) $r->sender['client_id'] : 0;
		if ( '' !== $r->origin['office_code'] ) {
			// A client id names the sender already: Speedy refuses a client name (or private-person
			// flag) next to it, so those are sent only when no client profile is chosen.
			$identity          = $client_id
				? array( 'clientId' => $client_id )
				: array(
					'clientName'    => mb_substr( $r->sender['name'], 0, 60 ),
					'privatePerson' => false,
				);
			$payload['sender'] = array_filter(
				$identity + array(
					'phone1'          => array( 'number' => $r->sender['phone'] ),
					'contactName'     => mb_substr( $r->sender['agent'], 0, 60 ),
					'dropoffOfficeId' => (int) $r->origin['office_code'],
				),
				static fn( $v ) => '' !== $v
			);
		} elseif ( $client_id ) {
			$payload['sender'] = array( 'clientId' => $client_id );
		}
		return $payload;
	}

	private function calculation_party( ShipmentRequest $r ): array {
		if ( ShipmentRequest::TO_OFFICE === $r->destination_type ) {
			return array(
				'privatePerson'  => true,
				'pickupOfficeId' => (int) $r->office_code,
			);
		}
		if ( null === $r->address?->courier_city_id ) {
			throw CourierError::config( 'A Speedy locality is required for the price.' );
		}
		return array(
			'privatePerson'   => true,
			'addressLocation' => array(
				'countryId' => SpeedyClient::BULGARIA,
				'siteId'    => $r->address->courier_city_id,
			),
		);
	}

	private function address( ?Address $a ): array {
		if ( ! $a || null === $a->courier_city_id ) {
			throw CourierError::config( 'A Speedy locality is required for address delivery.' );
		}
		$p = $a->parts;
		if ( $p && $p['street_id'] > 0 ) {
			// Chosen from Speedy's own list: the street or quarter by its id, and the door in parts.
			$quarter = \BulCommerce\Shipping\AddressParts::QUARTER === $p['kind'];
			return array_filter(
				array(
					'countryId'   => SpeedyClient::BULGARIA,
					'siteId'      => $a->courier_city_id,
					'streetId'    => $quarter ? null : $p['street_id'],
					'streetNo'    => $quarter ? null : $p['number'],
					'complexId'   => $quarter ? $p['street_id'] : null,
					'blockNo'     => $p['block'],
					'entranceNo'  => $p['entrance'],
					'floorNo'     => $p['floor'],
					'apartmentNo' => $p['apartment'],
					// A number in a quarter has no field of its own.
					'addressNote' => $quarter && '' !== $p['number'] ? '№ ' . $p['number'] : null,
				),
				static fn( $v ) => null !== $v && '' !== $v
			);
		}
		// Speedy accepts all address components within the locality as a note.
		return array(
			'countryId'   => SpeedyClient::BULGARIA,
			'siteId'      => $a->courier_city_id,
			'addressNote' => mb_substr( trim( $a->street . ' ' . $a->number . ' ' . $a->other ), 0, 200 ),
		);
	}

	/**
	 * Per-parcel weight and box size, when the box size is known. One parcel for a plain order; for a
	 * split, one entry per parcel, each the same box (every parcel of a split is the largest packaging).
	 * The weights are balanced so they add up to the total exactly, which Speedy checks.
	 */
	private function parcels( ShipmentRequest $r ): array {
		if ( null === $r->dimensions_cm ) {
			return array();
		}
		$size    = array(
			'width'  => (int) ceil( $r->dimensions_cm['w'] ),
			'depth'  => (int) ceil( $r->dimensions_cm['l'] ),
			'height' => (int) ceil( $r->dimensions_cm['h'] ),
		);
		$parcels = array();
		foreach ( $this->balanced_weights( $r ) as $i => $weight ) {
			$parcels[] = array(
				'seqNo'  => $i + 1,
				'weight' => $weight,
				'size'   => $size,
			);
		}
		return array( 'parcels' => $parcels );
	}

	/**
	 * Per-parcel weights that add up to the shipment's total weight: the known weights, with any
	 * rounding difference put on the last parcel so the sum matches Speedy's totalWeight.
	 *
	 * @return float[]
	 */
	private function balanced_weights( ShipmentRequest $r ): array {
		$weights = $r->parcels();
		$diff    = round( $r->weight_kg - array_sum( $weights ), 3 );
		if ( $weights && abs( $diff ) >= 0.001 ) {
			$last             = array_key_last( $weights );
			$weights[ $last ] = max( 0.1, round( $weights[ $last ] + $diff, 3 ) );
		}
		return $weights;
	}

	/**
	 * Whether the courier price is folded into the cash on delivery for this shipment: the shop's option
	 * is on, the shipment carries a COD, and the order did not already charge for delivery (otherwise the
	 * buyer would pay for it twice). When it is, Speedy requires the sender as the courier-service payer -
	 * see payment() - so the two must be decided together.
	 */
	private function includes_shipping_in_cod( ShipmentRequest $r ): bool {
		return SpeedyProfile::cod_carries_delivery( ! empty( $this->options['cod_include_shipping'] ), $r );
	}

	private function additional_services( ShipmentRequest $r ): array {
		$services = array();
		if ( null !== $r->cod_minor ) {
			$services['cod'] = array(
				'amount'         => (float) Money::to_decimal( $r->cod_minor ),
				'currencyCode'   => $r->currency,
				'processingType' => 'POSTAL_MONEY_TRANSFER' === ( $this->options['cod_processing'] ?? '' ) ? 'POSTAL_MONEY_TRANSFER' : 'CASH',
			);
			if ( $this->includes_shipping_in_cod( $r ) ) {
				$services['cod']['includeShippingPrice'] = true;
			}
			// A receipt for the collected cash: the order lines, when every line has a VAT group. Not when
			// the delivery price is added to the cash on delivery — Speedy then collects goods + shipping, but
			// the order lines total goods only, so the receipt would understate the cash and be fiscally wrong.
			$items = array();
			foreach ( empty( $services['cod']['includeShippingPrice'] ) ? $r->cod_items : array() as $item ) {
				$group = self::VAT_GROUPS[ (int) ( $this->options['vat_groups'][ (int) $item['rate_bp'] ] ?? 0 ) ] ?? null;
				if ( null === $group ) {
					$items = array();
					break;
				}
				$items[] = array(
					'description'   => mb_substr( (string) $item['name'], 0, 50 ),
					'vatGroup'      => $group,
					'amount'        => (float) Money::to_decimal( (int) $item['net_minor'] ),
					'amountWithVat' => (float) Money::to_decimal( (int) $item['gross_minor'] ),
				);
			}
			if ( $items ) {
				$services['cod']['fiscalReceiptItems'] = $items;
			}
			// Options before paying the cash on delivery; nobody hands a parcel over at a locker.
			if ( ( $r->allow_inspection || $r->allow_test ) && ! $r->destination_is_locker ) {
				$services['obpd'] = array(
					'option'                  => $r->allow_test ? 'TEST' : 'OPEN',
					'returnShipmentServiceId' => $this->service_id,
					'returnShipmentPayer'     => 'RECIPIENT' === ( $this->options['return_payer'] ?? '' ) ? 'RECIPIENT' : 'SENDER',
				);
			}
		}
		// No declared value on a shipment that starts or ends at a parcel locker (as for Econt), nor when any
		// single parcel is over 32 kg — Speedy refuses the insurance then and would reject the whole waybill,
		// so it is dropped and the waybill still goes out (such a parcel cannot be insured with Speedy anyway).
		if ( null !== $r->declared_value_minor && ! $r->destination_is_locker && ! $r->origin_is_locker && max( $r->parcels() ) <= self::MAX_DECLARED_PARCEL_KG ) {
			$services['declaredValue'] = array( 'amount' => (float) Money::to_decimal( $r->declared_value_minor ) );
		}
		// Return of the signed documents to the sender; nobody signs or hands them back at a parcel locker.
		if ( $r->return_documents && ! $r->destination_is_locker ) {
			$services['returns'] = array( 'rod' => array( 'enabled' => true ) );
		}
		return $services ? array( 'additionalServices' => $services ) : array();
	}

	/**
	 * A courier visit for the waybills, until the latest pickup time of the window.
	 *
	 * The moment goes over in the exact shape Speedy documents for it, yyyy-MM-dd'T'HH:mm:ssZ, whose
	 * last letter is the zone as +0200 and not +02:00. Both are the same instant and a lenient parser
	 * takes either, but the pattern Speedy publishes accepts only the first - and a moment a parser
	 * cannot read is refused before the request ever reaches Speedy's own code, which is why such a
	 * refusal arrives with no wording of its own.
	 */
	public function request_courier( ShipmentRequest $request, array $waybill_numbers, \DateTimeImmutable $from, \DateTimeImmutable $to ): array {
		$payload = array(
			'pickupDateTime'         => $from->format( 'Y-m-d\TH:i:sO' ),
			'autoAdjustPickupDate'   => true,
			'pickupScope'            => 'EXPLICIT_SHIPMENT_ID_LIST',
			'explicitShipmentIdList' => array_values( array_map( 'strval', $waybill_numbers ) ),
			'visitEndTime'           => $to->format( 'H:i' ),
		);
		if ( '' !== trim( $request->sender['agent'] ) || '' !== trim( $request->sender['name'] ) ) {
			$payload['contactName'] = mb_substr( trim( $request->sender['agent'] ) ?: trim( $request->sender['name'] ), 0, 60 );
		}
		if ( '' !== trim( $request->sender['phone'] ) ) {
			$payload['phoneNumber'] = array( 'number' => trim( $request->sender['phone'] ) );
		}
		$data   = $this->client->call( 'pickup', $payload, 30 );
		$orders = array_values( array_filter( (array) ( $data['orders'] ?? array() ), static fn( $o ) => is_array( $o ) && ! empty( $o['id'] ) ) );
		if ( ! $orders ) {
			throw CourierError::unexpected( 'Speedy did not return a pickup order; the courier is not confirmed.' );
		}
		$first  = $orders[0];
		$period = trim( (string) ( $first['pickupPeriodFrom'] ?? '' ) . ' - ' . (string) ( $first['pickupPeriodTo'] ?? '' ), ' -' );
		return array(
			'id'      => (string) $first['id'],
			'warning' => '' !== $period ? 'Speedy: ' . $period : '',
		);
	}

	/**
	 * REF1 and REF2 on the shipment.
	 *
	 * REF1 is what Speedy shows beside the shipment and in the cash-on-delivery payout, so a shop that
	 * reconciles those against its own documents wants the document's number there, not the order's. The
	 * order number then goes to REF2, which is otherwise left alone: a shop that has always matched on
	 * REF1 = order number sees exactly what it saw before, and no field repeats another.
	 *
	 * @return array{ref1:string,ref2?:string}
	 */
	private static function references( ShipmentRequest $r, string $ref1_content ): array {
		// An order whose document is not issued yet (the waybill is usually made first) keeps the order
		// number, so the field is never empty and the shipment is still identifiable.
		if ( 'document' !== $ref1_content || '' === $r->document_number ) {
			return array( 'ref1' => mb_substr( $r->order_ref, 0, 30 ) );
		}
		return array(
			'ref1' => mb_substr( $r->document_number, 0, 30 ),
			'ref2' => mb_substr( $r->order_ref, 0, 30 ),
		);
	}

	private function payment( ShipmentRequest $r ): array {
		// Folding the courier price into the cash on delivery makes the sender Speedy's payer for the
		// service (the sender is billed and recovers it from the buyer's COD). Speedy refuses that
		// sub-service with the recipient as payer - "cod-shipping-price-not-allowed" - and because
		// delivery_unpaid already implies a receiver-pays order, the two would otherwise always clash.
		// So when the price is folded into the COD the sender pays; otherwise it follows the order's payer.
		if ( $this->includes_shipping_in_cod( $r ) ) {
			return array( 'courierServicePayer' => 'SENDER' );
		}
		return array( 'courierServicePayer' => ShipmentRequest::PAYER_RECEIVER === $r->payer ? 'RECIPIENT' : 'SENDER' );
	}

	private function now(): string {
		return $this->clock ? ( $this->clock )() : gmdate( 'Y-m-d H:i:s' );
	}

	/** The delivery date (Y-m-d) from a Speedy "deliveryDeadline" such as "2026-09-16T19:00:00+03:00". */
	private static function date( mixed $value ): string {
		return is_string( $value ) && preg_match( '/^\d{4}-\d{2}-\d{2}/', $value ) ? substr( $value, 0, 10 ) : '';
	}
}
