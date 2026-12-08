<?php
/**
 * BOX NOW implementation of the courier contract: delivery to parcel lockers.
 *
 * BOX NOW has no price API (prices come from the partner contract, so the
 * merchant's price table is used) and no address delivery for Bulgarian
 * partners in the published manual.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Couriers\BoxNow;

use BulCommerce\Shipping\CancelOutcome;
use BulCommerce\Shipping\CancelsParcels;
use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\CourierInterface;
use BulCommerce\Shipping\Phone;
use BulCommerce\Shipping\Quote;
use BulCommerce\Shipping\ShipmentRequest;
use BulCommerce\Shipping\TrackingStatus;
use BulCommerce\Shipping\Waybill;
use BulCommerce\Vat\Money;

final class BoxNowCourier implements CourierInterface, CancelsParcels {

	public const ID = 'boxnow';

	/** Largest box: 36 × 45 × 60 cm, 20 kg. */
	public const MAX_WEIGHT_KG = 20.0;

	/** Documented COD range: more than 0 and less than 5000. */
	public const MAX_COD_MINOR = 500000;

	/** Inner height of each compartment in cm, smallest first; all of them are 45 deep and 60 wide. */
	private const COMPARTMENT_HEIGHTS = array( 1 => 8.0, 2 => 17.0, 3 => 36.0 );
	private const COMPARTMENT_WIDTH   = 45.0;
	private const COMPARTMENT_DEPTH   = 60.0;

	/** What a parcel of unknown size books, and what a shop that never chose has always had. */
	private const DEFAULT_COMPARTMENT = 2;

	/**
	 * Parcel states from the manual. "delivered" is the pickup by the
	 * customer; "final-destination" is the parcel waiting in the locker.
	 * lost / missing are a problem (not final: the parcel may be found); anything
	 * new stays UNKNOWN.
	 */
	private const STATES = array(
		'new'                  => TrackingStatus::PREPARED,
		'in-transit'           => TrackingStatus::IN_TRANSIT,
		'intransit'            => TrackingStatus::IN_TRANSIT,
		'in-depot'             => TrackingStatus::IN_TRANSIT,
		'wait-for-load'        => TrackingStatus::IN_TRANSIT,
		// In the locker the buyer chose, with the code sent to them.
		'final-destination'    => TrackingStatus::WAITING,
		'in-final-destination' => TrackingStatus::WAITING,
		'delivered'            => TrackingStatus::DELIVERED,
		'expired-return'       => TrackingStatus::RETURNING,
		'accepted-for-return'  => TrackingStatus::RETURNING,
		'returned'             => TrackingStatus::RETURNED,
		'lost'                 => TrackingStatus::PROBLEM,
		'missing'              => TrackingStatus::PROBLEM,
		'cancelled'            => TrackingStatus::CANCELLED,
		'canceled'             => TrackingStatus::CANCELLED,
	);

	public function __construct(
		private BoxNowClient $client,
		private string $sender_email,
		private int $compartment_size = 2,
		private bool $allow_return = true,
		private ?\Closure $clock = null
	) {}

	public function id(): string {
		return self::ID;
	}

	public function name(): string {
		return 'BOX NOW';
	}

	public function quote( ShipmentRequest $request ): Quote {
		throw CourierError::config( 'BOX NOW has no price API; the price table is used.' );
	}

	/** No validation call exists; check locally everything BOX NOW is documented to refuse. */
	public function validate( ShipmentRequest $request ): void {
		$this->payload( $request );
	}

	public function create( ShipmentRequest $request ): Waybill {
		$payload = $this->payload( $request );
		try {
			$data = $this->client->call( 'POST', 'api/v1/delivery-requests', $payload, array(), 30 );
		} catch ( CourierError $e ) {
			if ( 'P410' !== $e->detail ) {
				throw $e;
			}
			// The order number is already registered: an earlier attempt whose answer was
			// lost did create the parcels. Take them over only if they are clearly this shipment.
			$existing = $this->existing_parcels( $payload );
			if ( ! $existing ) {
				throw CourierError::refused( $e->getMessage() . ' - ' . sprintf( 'BOX NOW already has a delivery request with order number %s that does not match this shipment; check the BOX NOW partner portal.', $payload['orderNumber'] ), 'P410' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			if ( count( $existing ) !== count( $payload['items'] ) ) {
				throw CourierError::unexpected( sprintf( 'BOX NOW has %1$d of the %2$d parcels of order number %3$s; check the BOX NOW partner portal before creating the waybill again.', count( $existing ), count( $payload['items'] ), $payload['orderNumber'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			$first   = $existing[0];
			$numbers = array_map( static fn( array $p ) => (string) $p['id'], $existing );
			return new Waybill( self::ID, $numbers[0], '', null, $request->currency, $this->now(), new TrackingStatus( self::STATES[ (string) ( $first['state'] ?? '' ) ] ?? TrackingStatus::UNKNOWN, (string) ( $first['state'] ?? '' ), $this->now() ), count( $numbers ) > 1 ? $numbers : array(), count( $numbers ) > 1 ? (string) $payload['orderNumber'] : '' );
		}
		// One parcel per item: every parcel has its own number, label and state.
		$parcels = array_values(
			array_filter(
				array_map( static fn( $p ) => is_array( $p ) ? trim( (string) ( $p['id'] ?? '' ) ) : '', is_array( $data['parcels'] ?? null ) ? $data['parcels'] : array() )
			)
		);
		if ( ! $parcels ) {
			throw CourierError::unexpected( 'BOX NOW did not return a parcel number; no waybill was recorded.' );
		}
		return new Waybill( self::ID, $parcels[0], '', null, $request->currency, $this->now(), new TrackingStatus( TrackingStatus::PREPARED, 'new', $this->now() ), $parcels, (string) $payload['orderNumber'] );
	}

	/**
	 * The live parcels of the same order number, destination and receiver phone.
	 *
	 * @return array<int,array>
	 */
	private function existing_parcels( array $payload ): array {
		try {
			$data = $this->client->call( 'GET', 'api/v1/parcels', null, array( 'orderNumber' => $payload['orderNumber'] ) );
		} catch ( CourierError ) {
			return array();
		}
		$found = array();
		foreach ( is_array( $data['data'] ?? null ) ? $data['data'] : array() as $parcel ) {
			$destination = is_array( $parcel ) ? ( $parcel['deliveryRequest']['destination'] ?? array() ) : array();
			$state       = (string) ( $parcel['state'] ?? '' );
			if ( ! empty( $parcel['id'] )
				&& (string) ( $parcel['deliveryRequest']['orderNumber'] ?? '' ) === $payload['orderNumber']
				&& (string) ( $destination['locationId'] ?? '' ) === (string) ( $payload['destination']['locationId'] ?? '' )
				&& Phone::international( (string) ( $destination['contactNumber'] ?? '' ) ) === $payload['destination']['contactNumber']
				&& TrackingStatus::CANCELLED !== ( self::STATES[ $state ] ?? null ) ) {
				$found[] = $parcel;
			}
		}
		return $found;
	}

	public function cancel( string $waybill_number ): CancelOutcome {
		try {
			$this->client->call( 'POST', 'api/v1/parcels/' . rawurlencode( $waybill_number ) . ':cancel' );
		} catch ( CourierError $e ) {
			return CancelOutcome::from_error( $e );
		}
		// The call answers without a body and parcels carry a "cancelationRequested"
		// flag, so only the parcel state itself confirms the cancellation.
		try {
			$parcel = $this->parcel( $waybill_number );
		} catch ( CourierError $e ) {
			return CancelOutcome::unexpected( __( 'BOX NOW accepted the cancellation request, but its parcel state could not be read to confirm it:', 'bulcommerce' ) . ' ' . $e->getMessage() );
		}
		$state = (string) ( $parcel['state'] ?? '' );
		if ( TrackingStatus::CANCELLED === ( self::STATES[ $state ] ?? null ) ) {
			return CancelOutcome::confirmed();
		}
		// BOX NOW queues the cancellation: it flags the parcel and leaves the state alone until it has
		// processed the request, so a parcel still reading "new" with the flag set is the normal answer,
		// not a doubtful one. Reported as accepted - the waybill stays until BOX NOW confirms, and the
		// status check archives it then - rather than as an alert saying it may not have worked, which is
		// what sent merchants back to press cancel again.
		if ( ! empty( $parcel['cancelationRequested'] ) || ! empty( $parcel['cancellationRequested'] ) ) {
			return CancelOutcome::accepted( sprintf( /* translators: %s: the state BOX NOW reports for the parcel */ __( 'BOX NOW has the cancellation request for this parcel and still reports it as "%s"; it is carried out on their side, and the next status check records it.', 'bulcommerce' ), $state ) );
		}
		return CancelOutcome::unexpected( sprintf( /* translators: %s: the state BOX NOW reports for the parcel */ __( 'BOX NOW accepted the cancellation request but still reports the parcel as "%s" with no cancellation flag on it; the status check will record the cancellation if BOX NOW confirms it.', 'bulcommerce' ), $state ) );
	}

	public function label_pdf( Waybill $waybill ): string {
		// Several parcels: all their labels at once, through the request's order number.
		if ( count( $waybill->parcel_numbers() ) > 1 && '' !== $waybill->reference ) {
			return $this->client->pdf( 'api/v1/delivery-requests/' . rawurlencode( $waybill->reference ) . '/label.pdf' );
		}
		return $this->client->pdf( 'api/v1/parcels/' . rawurlencode( $waybill->number ) . '/label.pdf' );
	}

	public function track( array $waybill_numbers ): array {
		$out = array();
		foreach ( array_values( array_unique( array_map( 'strval', $waybill_numbers ) ) ) as $number ) {
			try {
				$parcel = $this->parcel( $number );
			} catch ( CourierError $e ) {
				if ( 'not-found' !== $e->detail && 'P414' !== $e->detail && '404' !== $e->detail ) {
					// Outage, rejected credentials, disabled account, odd answer: not this parcel's fault.
					throw $e;
				}
				$out[ $number ] = $e;
				continue;
			}
			$state  = trim( (string) ( $parcel['state'] ?? '' ) );
			if ( '' === $state ) {
				// No state says nothing about the parcel: the stored status stays.
				$out[ $number ] = CourierError::unexpected( sprintf( 'BOX NOW returned parcel %s without its state.', $number ) );
				continue;
			}
			$events = array_values( array_filter( (array) ( $parcel['events'] ?? array() ), 'is_array' ) );
			$last   = $events ? $events[ count( $events ) - 1 ] : null;

			$out[ $number ] = new TrackingStatus(
				self::STATES[ $state ] ?? TrackingStatus::UNKNOWN,
				$state,
				$this->now(),
				is_array( $last ) ? trim( (string) ( $last['type'] ?? '' ) . ' ' . (string) ( $last['locationDisplayName'] ?? '' ) ) : ''
			);
		}
		return $out;
	}

	/** Lockers from the public list; localities are the lockers' towns. */
	public function nomenclature(): array {
		$offices  = array();
		$towns    = array();
		$spelling = array();
		$refused  = array();
		$all      = array();
		foreach ( $this->client->lockers() as $locker ) {
			$code = trim( (string) ( $locker['id'] ?? '' ) );
			$town = self::clean( (string) ( $locker['addressLine2'] ?? '' ) );
			if ( '' === $code || '' === $town || 'apm' !== ( $locker['type'] ?? 'apm' ) || 'BG' !== strtoupper( (string) ( $locker['country'] ?? 'BG' ) ) ) {
				continue;
			}
			// A locker that is not taking parcels is no use to a buyer: offering it only moves the
			// refusal to the waybill. Which words BOX NOW uses for "taking parcels" is its own business,
			// so the ones we know are a list a shop can add to, and anything else is counted and logged
			// rather than silently dropped.
			$state = strtolower( trim( (string) ( $locker['state'] ?? '' ) ) );
			$ready = '' === $state || in_array( $state, self::ready_states(), true );
			if ( ! $ready ) {
				$refused[ $state ] = ( $refused[ $state ] ?? 0 ) + 1;
			}
			$all[] = array( $locker, $code, $town, $ready );
		}
		// Every locker in an unfamiliar state would mean no BOX NOW at all, which is worse than a
		// locker that may be busy: when the filter would empty the list, it is not applied.
		$filter = (bool) array_filter( $all, static fn( array $row ) => $row[3] );
		foreach ( $all as [ $locker, $code, $town, $ready ] ) {
			if ( $filter && ! $ready ) {
				continue;
			}
			$post_code                    = trim( (string) ( $locker['postalCode'] ?? '' ) );
			$town                         = self::canonical_town( $town, $post_code, $spelling );
			$towns[ $town ][ $post_code ] = true;
			$offices[]                    = array(
				'code'      => $code,
				'name'      => self::clean( (string) ( $locker['name'] ?? $locker['title'] ?? $code ) ),
				'is_locker' => true,
				'city'      => $town,
				'post_code' => $post_code,
				'address'   => self::clean( (string) ( $locker['addressLine1'] ?? '' ) ),
				// How to find it and when it is open ("24/7 — in the New Avenue centre"), in BOX NOW's
				// own words. Shown with the locker at the checkout and kept on the order.
				'note'      => self::clean( (string) ( $locker['note'] ?? '' ) ),
				// When a parcel handed over now is in this locker. An absolute moment, fetched with the
				// list, so whoever shows it must first ask whether it has passed.
				'ready_at'  => self::moment( $locker['expectedDeliveryTime'] ?? null ),
			) + \BulCommerce\Shipping\Nomenclature::coords( $locker['lat'] ?? null, $locker['lng'] ?? null );
		}
		if ( $refused && $filter ) {
			$seen = array();
			foreach ( $refused as $why => $count ) {
				$seen[] = $why . ' × ' . $count;
			}
			$seen = implode( ', ', $seen );
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->info(
					'BulCommerce: BOX NOW lockers left out of the picker: ' . $seen . '.',
					array( 'source' => 'bulcommerce-shipping' )
				);
			}
			// A locker left out is a locker no buyer can choose, so say it where the shop will see it:
			// a state BOX NOW adds and we do not know yet should not quietly cost sales.
			if ( function_exists( 'get_transient' ) ) {
				\BulCommerce\Support\Alerts::raise_once(
					'boxnow-states-' . md5( $seen ),
					sprintf(
						/* translators: %s: locker states and how many lockers each one covers */
						__( 'Some BOX NOW parcel lockers are not offered at the checkout, because they are not in a state that takes parcels: %s. If buyers are missing lockers they used to see, tell us which state that is.', 'bulcommerce' ),
						$seen
					),
					WEEK_IN_SECONDS
				);
			}
		}
		if ( ! $offices ) {
			throw CourierError::unexpected( 'BOX NOW returned no parcel lockers.' );
		}

		$ids    = self::town_ids( array_keys( $towns ) );
		$cities = array();
		foreach ( $towns as $town => $codes ) {
			$codes    = array_filter( array_keys( $codes ), 'strlen' );
			$cities[] = array(
				'id'        => $ids[ $town ],
				'name'      => $town,
				'name_en'   => '',
				'post_code' => 1 === count( $codes ) ? (string) reset( $codes ) : '',
				'region'    => '',
			);
		}
		foreach ( $offices as &$office ) {
			$office['city_id'] = $ids[ $office['city'] ];
		}
		unset( $office );

		return array(
			'cities'  => $cities,
			'offices' => $offices,
		);
	}

	/**
	 * The local delivery date to show for a locker's expected-delivery moment (a UTC timestamp read with
	 * the locker list). Shown as the shop's own date, and only for a day still ahead: never today, and
	 * never a day already past, so a sync from earlier in the day (or an earlier day) does not promise a
	 * date that has already arrived. An empty string means there is nothing to show.
	 */
	public static function delivery_date( int $at, int $now, \DateTimeZone $zone ): string {
		if ( $at <= 0 ) {
			return '';
		}
		$date  = ( new \DateTimeImmutable( '@' . $at ) )->setTimezone( $zone )->format( 'Y-m-d' );
		$today = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( $zone )->format( 'Y-m-d' );
		return $date > $today ? $date : '';
	}

	/** An ISO-8601 moment as a UTC timestamp, or 0 when BOX NOW did not give one we can read. */
	private static function moment( mixed $value ): int {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $value ) {
			return 0;
		}
		try {
			return ( new \DateTimeImmutable( $value ) )->getTimestamp();
		} catch ( \Throwable ) {
			return 0;
		}
	}

	/**
	 * The locker states that mean "taking parcels". BOX NOW answers "boxnow-ready" for a working
	 * locker; it documents no list of the others, so a shop whose account uses a word we do not know
	 * can add it rather than wait for a release. A locker with no state at all is taken as working,
	 * which is how every locker was treated before this was looked at.
	 *
	 * @return string[]
	 */
	public static function ready_states(): array {
		// "only-delivery" is a locker a parcel can be delivered to but not handed in at, which is
		// exactly what a buyer needs; the real locker list has them and they must stay.
		$states = array( 'boxnow-ready', 'only-delivery' );
		/**
		 * BOX NOW locker states that count as "taking parcels"; anything else is left out of the picker.
		 *
		 * @param string[] $states lower-case state names
		 */
		return function_exists( 'apply_filters' ) ? array_map( 'strtolower', (array) apply_filters( 'bulcommerce_boxnow_ready_states', $states ) ) : $states;
	}

	/**
	 * Stable numeric ids for town names (BOX NOW has no locality ids): the same
	 * name always gets the same id, and a hash collision is resolved in name order.
	 *
	 * @param string[] $towns
	 * @return array<string,int>
	 */
	public static function town_ids( array $towns ): array {
		sort( $towns, SORT_STRING );
		$ids  = array();
		$used = array();
		foreach ( $towns as $town ) {
			$id = ( crc32( mb_strtolower( $town, 'UTF-8' ) ) & 0x7fffffff ) ?: 1;
			while ( isset( $used[ $id ] ) ) {
				$id = $id >= 0x7fffffff ? 1 : $id + 1;
			}
			$used[ $id ]  = true;
			$ids[ $town ] = $id;
		}
		return $ids;
	}

	/** @throws CourierError */
	private function parcel( string $number ): array {
		$data = $this->client->call( 'GET', 'api/v1/parcels', null, array( 'parcelId' => $number ) );
		foreach ( is_array( $data['data'] ?? null ) ? $data['data'] : array() as $parcel ) {
			if ( is_array( $parcel ) && (string) ( $parcel['id'] ?? '' ) === $number ) {
				return $parcel;
			}
		}
		if ( ! is_array( $data['data'] ?? null ) ) {
			throw CourierError::unexpected( 'BOX NOW returned parcel data in an unknown shape.' );
		}
		throw CourierError::refused( sprintf( 'BOX NOW does not know parcel %s.', $number ), 'not-found' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
	}

	/**
	 * Delivery request payload.
	 *
	 * @throws CourierError
	 */
	public function payload( ShipmentRequest $r ): array {
		if ( '' === trim( $r->origin['office_code'] ) ) {
			throw CourierError::config( 'Set the BOX NOW origin (your warehouse or AnyAPM location ID).' );
		}
		if ( max( $r->parcels() ) > self::MAX_WEIGHT_KG ) {
			throw CourierError::config( sprintf( 'A parcel weighs %.2f kg; BOX NOW accepts up to 20 kg per parcel.', max( $r->parcels() ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( null !== $r->cod_minor && $r->cod_minor >= self::MAX_COD_MINOR ) {
			throw CourierError::config( 'BOX NOW collects cash on delivery below 5000 only.' );
		}
		$receiver_phone = Phone::international( $r->receiver['phone'] );
		$sender_phone   = Phone::international( $r->sender['phone'] );
		if ( null === $receiver_phone ) {
			throw CourierError::config( 'BOX NOW needs the receiver phone in full international form (e.g. +359 88 812 3456).' );
		}
		if ( null === $sender_phone || '' === trim( $r->sender['name'] ) ) {
			throw CourierError::config( 'Set the sender name and phone for BOX NOW.' );
		}
		if ( false === filter_var( $r->receiver['email'], FILTER_VALIDATE_EMAIL ) ) {
			throw CourierError::config( 'BOX NOW needs the receiver e-mail address.' );
		}
		if ( false === filter_var( $this->sender_email, FILTER_VALIDATE_EMAIL ) ) {
			throw CourierError::config( 'Set the sender e-mail address for BOX NOW.' );
		}

		if ( ShipmentRequest::TO_ADDRESS === $r->destination_type ) {
			if ( null === $r->address || '' === trim( $r->address->post_code ) || '' === trim( $r->address->street ) ) {
				throw CourierError::config( 'BOX NOW needs the street and postal code for delivery to address.' );
			}
			if ( mb_strlen( trim( $r->address->street ) ) > 100 ) {
				throw CourierError::config( 'BOX NOW accepts a street address of at most 100 characters.' );
			}
		}
		// The value of the goods, also for orders paid in advance (not 0.00).
		$value       = Money::to_decimal( $r->declared_value_minor ?? $r->goods_value_minor ?? $r->cod_minor ?? 0 );
		$compartment = $this->compartment_for( $r );
		return array(
			// Unique per request (BOX NOW refuses a repeated order number): a re-created
			// waybill after a confirmed cancellation needs a new one.
			// The same number on a retry lets BOX NOW refuse a duplicate (P410); a new waybill after a
			// cancelled one is a new attempt and gets a new number.
			'orderNumber'         => mb_substr( $r->order_ref, 0, 40 ) . ( $r->attempt > 1 ? '-' . $r->attempt : '' ),
			'invoiceValue'        => $value,
			'paymentMode'         => null !== $r->cod_minor ? 'cod' : 'prepaid',
			'amountToBeCollected' => Money::to_decimal( $r->cod_minor ?? 0 ),
			'allowReturn'         => $this->allow_return,
			'origin'              => array(
				'contactName'   => $r->sender['name'],
				'contactNumber' => $sender_phone,
				'contactEmail'  => $this->sender_email,
				'locationId'    => trim( $r->origin['office_code'] ),
			),
			'destination'         => array(
				'contactName'   => $r->receiver['name'],
				'contactNumber' => $receiver_phone,
				'contactEmail'  => $r->receiver['email'],
			) + $this->destination( $r ),
			'items'               => array_map(
				fn( int $n, float $weight ) => array(
					'id'              => (string) $n,
					'name'            => mb_substr( $r->description, 0, 100 ),
					'value'           => 1 === $n ? $value : '0.00',
					'weight'          => $weight,
					'compartmentSize' => $compartment,
				),
				range( 1, $r->pack_count ),
				$r->parcels()
			),
		);
	}

	/**
	 * The compartment the courier opens: the one chosen on the order, else the one named in the
	 * settings for every parcel, else the smallest the parcel fits in, from the size on the order. A
	 * parcel with no size, or one too big for any compartment, books a medium one — what a shop that
	 * never chose has always had.
	 */
	private function compartment_for( ShipmentRequest $r ): int {
		if ( $r->locker_compartment > 0 ) {
			return $r->locker_compartment; // chosen for this order, over everything else
		}
		if ( $this->compartment_size > 0 ) {
			return $this->compartment_size;
		}
		return self::smallest_fitting( $r->dimensions_cm ) ?? self::DEFAULT_COMPARTMENT;
	}

	/**
	 * The smallest compartment an axis-aligned parcel of this size goes into, or null when none does.
	 * A parcel may be laid on any face, so both it and the compartment are measured largest side first.
	 *
	 * @param array{l:float,w:float,h:float}|null $cm
	 */
	private static function smallest_fitting( ?array $cm ): ?int {
		if ( null === $cm ) {
			return null;
		}
		$parcel = array( (float) $cm['l'], (float) $cm['w'], (float) $cm['h'] );
		rsort( $parcel );
		if ( $parcel[0] > self::COMPARTMENT_DEPTH || $parcel[1] > self::COMPARTMENT_WIDTH ) {
			return null; // wider or deeper than the lockers themselves, whatever the height
		}
		foreach ( self::COMPARTMENT_HEIGHTS as $size => $height ) {
			if ( $parcel[2] <= $height ) {
				return $size;
			}
		}
		return null;
	}

	/**
	 * One spelling per town: different capitals ("Червен бряг" / "Червен Бряг") are
	 * the same town; with and without "с." only when the post code is the same
	 * ("Войводиново" / "с. Войводиново", but not "Първомай" / "с. Първомай").
	 *
	 * @param array<string,string> $seen
	 */
	private static function canonical_town( string $town, string $post_code, array &$seen ): string {
		$exact = 'name:' . mb_strtolower( $town, 'UTF-8' );
		$bare  = 'code:' . $post_code . ':' . mb_strtolower( (string) preg_replace( '/^(гр|с)\.\s*/u', '', $town ), 'UTF-8' );
		$name  = $seen[ $exact ] ?? ( '' !== $post_code ? ( $seen[ $bare ] ?? null ) : null ) ?? $town;
		$seen[ $exact ] = $name;
		if ( '' !== $post_code ) {
			$seen[ $bare ] ??= $name;
		}
		return $name;
	}

	private static function clean( string $text ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		return (string) preg_replace( '/^(гр|с)\.(?=\S)/u', '$1. ', $text ); // "с.Войводиново" → "с. Войводиново"
	}

	private function now(): string {
		return gmdate( 'Y-m-d H:i:s', $this->timestamp() );
	}

	private function timestamp(): int {
		if ( ! $this->clock ) {
			return time();
		}
		$value = ( $this->clock )();
		return is_int( $value ) ? $value : (int) strtotime( (string) $value . ' UTC' );
	}

	/** Destination: a locker, or the buyer's address (accounts with home delivery). */
	private function destination( ShipmentRequest $r ): array {
		if ( ShipmentRequest::TO_OFFICE === $r->destination_type ) {
			return array( 'locationId' => trim( $r->office_code ) );
		}
		return array(
			'addressLine1' => trim( $r->address->street ),
			'addressLine2' => trim( $r->address->city_name ),
			'postalCode'   => trim( $r->address->post_code ),
			'country'      => 'BG',
		);
	}
}
