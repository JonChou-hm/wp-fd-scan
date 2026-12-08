<?php
/**
 * Pigeon Express implementation of the courier contract.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Couriers\Pigeon;

use BulCommerce\Shipping\CancelOutcome;
use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\CourierInterface;
use BulCommerce\Shipping\Quote;
use BulCommerce\Shipping\ShipmentRequest;
use BulCommerce\Shipping\TrackingStatus;
use BulCommerce\Shipping\Waybill;
use BulCommerce\Vat\Money;

final class PigeonCourier implements CourierInterface {

	public const ID = 'pigeon';

	/**
	 * Status codes. Documented in the API examples: registered, accepted in
	 * office, in delivery, redirected, redirection requested, untracked
	 * (unclaimed), returning to sender, cancelled. "delivered" and
	 * "returned_to_sender" follow the same naming and are assumed; any other
	 * code stays UNKNOWN and never completes an order.
	 */
	private const STATES = array(
		'shipment_registered'            => TrackingStatus::PREPARED,
		'shipment_accepted_in_office'    => TrackingStatus::IN_TRANSIT,
		'shipment_in_delivery'           => TrackingStatus::IN_TRANSIT,
		'shipment_redirected'            => TrackingStatus::IN_TRANSIT,
		'shipment_redirection_requested' => TrackingStatus::IN_TRANSIT,
		'shipment_untracked'             => TrackingStatus::IN_TRANSIT,
		'shipment_returning_to_sender'   => TrackingStatus::RETURNING,
		'shipment_returned_to_sender'    => TrackingStatus::RETURNED,
		'shipment_delivered'             => TrackingStatus::DELIVERED,
		'shipment_cancelled'             => TrackingStatus::CANCELLED,
	);

	public function __construct(
		private PigeonClient $client,
		private string $service_type = 'standard',
		private ?\Closure $clock = null
	) {}

	public function id(): string {
		return self::ID;
	}

	public function name(): string {
		return 'Pigeon Express';
	}

	public function quote( ShipmentRequest $request ): Quote {
		$data  = $this->client->post( 'v1/shipments/calculate', $this->route( $request ), 10 )['data'];
		$total = is_array( $data ) ? ( $data['total_price'] ?? null ) : null;
		if ( ! is_numeric( $total ) || (float) $total <= 0 || (float) $total > 100000 ) {
			throw CourierError::unexpected( 'Pigeon Express returned no plausible price.' );
		}
		$currency = strtoupper( trim( (string) ( $data['currency'] ?? '' ) ) );
		if ( '' === $currency ) {
			throw CourierError::unexpected( 'Pigeon Express returned a price without a currency.' );
		}
		return new Quote( Money::to_minor( (float) $total ), $currency, Quote::SOURCE_LIVE );
	}

	/** No dedicated validation method: a price calculation checks locality, office and services. */
	public function validate( ShipmentRequest $request ): void {
		$this->quote( $request );
	}

	public function create( ShipmentRequest $request ): Waybill {
		$data      = $this->client->post( 'v1/shipments', $this->shipment( $request ), 30 )['data'];
		$reference = is_array( $data ) ? trim( (string) ( $data['reference_number'] ?? '' ) ) : '';
		if ( '' === $reference ) {
			throw CourierError::unexpected( 'Pigeon Express did not return a reference number; no waybill was recorded.' );
		}
		return new Waybill( self::ID, $reference, '', null, $request->currency, $this->now(), new TrackingStatus( TrackingStatus::PREPARED, (string) ( $data['status'] ?? 'Регистрирана пратка' ), $this->now() ) );
	}

	public function cancel( string $waybill_number ): CancelOutcome {
		try {
			$data = $this->client->post( 'v1/shipments/' . rawurlencode( $waybill_number ) . '/cancel', array() )['data'];
		} catch ( CourierError $e ) {
			return CancelOutcome::from_error( $e );
		}
		if ( is_array( $data ) && 'shipment_cancelled' === ( $data['status_code'] ?? null ) && (string) ( $data['reference_number'] ?? $waybill_number ) === $waybill_number ) {
			return CancelOutcome::confirmed();
		}
		return CancelOutcome::unexpected( 'Pigeon Express did not report the shipment as cancelled; the cancellation is not confirmed.' );
	}

	public function label_pdf( Waybill $waybill ): string {
		return $this->client->get_file( 'v1/shipments/' . rawurlencode( $waybill->number ) . '/label', array( 'format' => 'default' ) );
	}

	public function track( array $waybill_numbers ): array {
		$numbers = array_values( array_unique( array_map( 'strval', $waybill_numbers ) ) );
		$out     = array();
		foreach ( array_chunk( $numbers, 100 ) as $chunk ) {
			$data = $this->client->post( 'v1/shipments/track/bulk', array( 'references' => $chunk ) )['data'];
			if ( ! is_array( $data ) ) {
				throw CourierError::unexpected( 'Pigeon Express returned no tracking data.' );
			}
			foreach ( $chunk as $number ) {
				$entry = $data[ $number ] ?? null;
				if ( ! is_array( $entry ) ) {
					continue;
				}
				if ( true !== ( $entry['found'] ?? null ) ) {
					$out[ $number ] = CourierError::refused( (string) ( $entry['error'] ?? 'Shipment not found.' ) );
					continue;
				}
				$code           = (string) ( $entry['status_code'] ?? '' );
				if ( '' === trim( $code ) && '' === trim( (string) ( $entry['status'] ?? '' ) ) ) {
					// Found, but without any status: the stored status stays.
					$out[ $number ] = CourierError::unexpected( 'Pigeon Express returned the shipment without its status.' );
					continue;
				}
				$events         = array_filter( (array) ( $entry['tracking'] ?? array() ), 'is_array' );
				$last           = $events ? end( $events ) : null;
				$out[ $number ] = new TrackingStatus(
					self::STATES[ $code ] ?? TrackingStatus::UNKNOWN,
					trim( (string) ( $entry['status'] ?? $code ) ),
					$this->now(),
					is_array( $last ) ? trim( (string) ( $last['status'] ?? '' ) ) : ''
				);
			}
		}
		foreach ( $numbers as $number ) {
			$out[ $number ] ??= CourierError::unexpected( 'Pigeon Express did not return a status for this shipment.' );
		}
		return $out;
	}

	public function nomenclature(): array {
		$cities = array();
		foreach ( $this->all_pages( 'v1/cities' ) as $c ) {
			if ( empty( $c['id'] ) || empty( $c['name'] ) ) {
				continue;
			}
			$cities[] = array(
				'id'        => (int) $c['id'],
				'name'      => (string) $c['name'],
				'name_en'   => (string) ( $c['name_en'] ?? '' ),
				'post_code' => (string) ( $c['postal_code'] ?? '' ),
				'region'    => (string) ( $c['district'] ?? '' ),
			);
		}
		$offices = array();
		foreach ( $this->all_pages( 'v1/offices' ) as $o ) {
			if ( empty( $o['id'] ) ) {
				continue;
			}
			$offices[] = array(
				'code'      => (string) $o['id'],
				'name'      => (string) ( $o['name'] ?? '' ),
				'is_locker' => 'locker' === ( $o['type'] ?? '' ),
				'city_id'   => (int) ( $o['city']['id'] ?? 0 ),
				'city'      => (string) ( $o['city']['name'] ?? '' ),
				'post_code' => (string) ( $o['postal_code'] ?? ( $o['city']['postal_code'] ?? '' ) ),
				'address'   => trim( (string) ( $o['address'] ?? '' ) ),
			);
		}
		if ( ! $cities || ! $offices ) {
			throw CourierError::unexpected( 'Pigeon Express returned no localities or offices.' );
		}
		return array(
			'cities'  => $cities,
			'offices' => $offices,
		);
	}

	/** @return \Generator<array> */
	private function all_pages( string $path ): \Generator {
		$page = 1;
		do {
			$result = $this->client->get(
				$path,
				array(
					'page'     => $page,
					'per_page' => 100,
				),
				60
			);
			if ( ! is_array( $result['data'] ) ) {
				throw CourierError::unexpected( 'Pigeon Express returned a page without a list.' );
			}
			$rows = 0;
			foreach ( $result['data'] as $item ) {
				if ( is_array( $item ) ) {
					yield $item;
					++$rows;
				}
			}
			// Trust the pagination meta when present; without it, do not stop at page 1 — keep going while a
			// full page (100) comes back, so a missing/renamed meta.last_page never silently truncates the list.
			$last = isset( $result['meta']['last_page'] ) ? (int) $result['meta']['last_page'] : ( 100 === $rows ? $page + 1 : $page );
			++$page;
		} while ( $page <= $last && $page <= 500 );
	}

	/** Pickup, delivery, parcel and services — shared by calculation and creation. */
	private function route( ShipmentRequest $r ): array {
		if ( null === $r->dimensions_cm ) {
			// Pigeon Express requires every package's length, width and height.
			throw CourierError::config( 'Pigeon Express needs the size of the parcel: set the default box size in the Pigeon Express settings, or the size in the shipment details.' );
		}
		$payload = array(
			// Every package is one box of the shipment's size, when there is one (whole cm, 1–200).
			'packages'     => array_map(
				static fn( float $w ) => array( 'weight' => $w ) + ( null !== $r->dimensions_cm ? array_map( static fn( $cm ) => max( 1, min( 200, (int) ceil( $cm ) ) ), array( 'length' => $r->dimensions_cm['l'], 'width' => $r->dimensions_cm['w'], 'height' => $r->dimensions_cm['h'] ) ) : array() ),
				$r->parcels()
			),
			'service_type' => $this->service_type,
			'who_pays'     => ShipmentRequest::PAYER_RECEIVER === $r->payer ? 'receiver' : 'sender',
		);

		if ( '' !== $r->origin['office_code'] ) {
			$payload['pickup_type']      = 'office';
			$payload['pickup_office_id'] = (int) $r->origin['office_code'];
		} elseif ( $r->origin['address'] && null !== $r->origin['address']->courier_city_id ) {
			$payload['pickup_type']    = 'address';
			$payload['pickup_address'] = array(
				'city_id'         => $r->origin['address']->courier_city_id,
				'additional_info' => $this->address_info( trim( $r->origin['address']->street . ' ' . $r->origin['address']->number ) ),
			);
		} else {
			throw CourierError::config( 'Set a sender office or sender address for Pigeon Express.' );
		}

		if ( ShipmentRequest::TO_OFFICE === $r->destination_type ) {
			$payload['delivery_type']      = $r->destination_is_locker ? 'locker' : 'office';
			$payload['delivery_office_id'] = (int) $r->office_code;
		} else {
			if ( null === $r->address?->courier_city_id ) {
				throw CourierError::config( 'A Pigeon Express locality is required for address delivery.' );
			}
			// Pigeon's street list has its quarters too: any id from it is a street_id.
			$pigeon_street               = $r->address->parts && $r->address->parts['street_id'] > 0;
			$payload['delivery_type']    = 'address';
			$payload['delivery_address'] = array_filter(
				array(
					'city_id'         => $r->address->courier_city_id,
					'postal_code'     => $r->address->post_code,
					// Chosen from Pigeon's street list: the street by its id and the door in parts.
					'street_id'       => $pigeon_street ? $r->address->parts['street_id'] : null,
					'street_number'   => $pigeon_street ? $r->address->parts['number'] : null,
					'floor'           => $pigeon_street ? $r->address->parts['floor'] : null,
					'apartment'       => $pigeon_street ? $r->address->parts['apartment'] : null,
					// Otherwise (or for block and entrance, which have no field) as text: either street_id or additional_info is required.
					'additional_info' => $pigeon_street
						? ( '' !== trim( $r->address->parts['block'] . $r->address->parts['entrance'] ) ? $this->address_info( \BulCommerce\Shipping\AddressParts::details( array_merge( $r->address->parts, array( 'floor' => '', 'apartment' => '' ) ) ) ) : null )
						: ( '' !== trim( $r->address->street ) ? $this->address_info( trim( $r->address->street . ' ' . $r->address->number . ' ' . $r->address->other ) ) : null ),
					'contact_name'    => $r->receiver['name'],
					'contact_phone'   => $r->receiver['phone'],
				),
				static fn( $v ) => null !== $v && '' !== $v
			);
		}

		// Nobody hands a parcel over at a locker: no review there, and no declared value or SMS
		// service on a shipment that starts or ends at one (as for Econt and Speedy).
		$at_locker = $r->destination_is_locker || $r->origin_is_locker;
		$codes     = array();
		if ( null !== $r->cod_minor ) {
			$codes['cod_amount'] = (float) Money::to_decimal( $r->cod_minor );
		}
		if ( null !== $r->declared_value_minor && ! $at_locker ) {
			$codes['declared_value'] = (float) Money::to_decimal( $r->declared_value_minor );
		}
		if ( $r->sms_notification && ! $at_locker ) {
			$codes['sms_notification_receiver'] = true;
		}
		if ( $r->allow_inspection && ! $r->destination_is_locker ) {
			$codes['shipment_review'] = true;
		}
		if ( $codes ) {
			$payload['service_codes'] = $codes;
		}
		return $payload;
	}

	/** Shipment payload for creation. */
	public function shipment( ShipmentRequest $r ): array {
		if ( '' === trim( $r->receiver['name'] ) || '' === trim( $r->receiver['phone'] ) ) {
			throw CourierError::config( 'Receiver name and phone are required for Pigeon Express shipments.' );
		}
		return array_filter(
			array(
				'receiver_name'      => $r->receiver['name'],
				'receiver_phone'     => $r->receiver['phone'],
				'receiver_email'     => $r->receiver['email'],
				'inventory_items'    => $this->inventory_items( $r ),
				'external_reference' => mb_substr( $r->order_ref, 0, 100 ),
			),
			static fn( $v ) => '' !== $v
		) + $this->route( $r );
	}

	/**
	 * What the parcel holds, line by line, for the waybill's inventory. The real order lines when
	 * known, each with its quantity; otherwise one line with the shipment description.
	 *
	 * @return array<int,array{description:string,quantity:int}>
	 */
	private function inventory_items( ShipmentRequest $r ): array {
		$items = array();
		foreach ( $r->packing_items as $item ) {
			$name = trim( (string) ( $item['name'] ?? '' ) );
			if ( '' !== $name ) {
				$items[] = array(
					'description' => mb_substr( $name, 0, 200 ),
					'quantity'    => max( 1, (int) ( $item['quantity'] ?? 1 ) ),
				);
			}
		}
		return $items ? $items : array(
			array(
				'description' => mb_substr( $r->description, 0, 200 ),
				'quantity'    => 1,
			),
		);
	}

	private function address_info( string $text ): string {
		$text = mb_substr( trim( $text ), 0, 500 );
		return mb_strlen( $text ) >= 3 ? $text : str_pad( $text, 3, '.' );
	}

	private function now(): string {
		return $this->clock ? ( $this->clock )() : gmdate( 'Y-m-d H:i:s' );
	}
}
