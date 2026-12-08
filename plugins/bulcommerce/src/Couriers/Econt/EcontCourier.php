<?php
/**
 * Econt implementation of the courier contract.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Couriers\Econt;

use BulCommerce\Shipping\Address;
use BulCommerce\Shipping\CancelOutcome;
use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\CourierInterface;
use BulCommerce\Shipping\Quote;
use BulCommerce\Shipping\ShipmentRequest;
use BulCommerce\Shipping\TrackingStatus;
use BulCommerce\Shipping\UpdatesWaybills;
use BulCommerce\Shipping\Waybill;
use BulCommerce\Vat\Money;

final class EcontCourier implements CourierInterface, UpdatesWaybills, \BulCommerce\Shipping\RequestsCourier, \BulCommerce\Shipping\ListsShipments {

	/** Pages of the account's shipment list read for one search (getMyAWB). */
	private const MAX_LIST_PAGES = 30;

	public const ID = 'econt';

	/** Econt's English short statuses (documented list plus values observed on demo). */
	private const STATES = array(
		'prepared in eecont'          => TrackingStatus::PREPARED,
		'awaiting delivery to econt'  => TrackingStatus::PREPARED,
		'accepted in econt'           => TrackingStatus::IN_TRANSIT,
		'in route'                    => TrackingStatus::IN_TRANSIT,
		'in courier'                  => TrackingStatus::IN_TRANSIT,
		'in pick up courier'          => TrackingStatus::IN_TRANSIT,
		'accepted in office'          => TrackingStatus::IN_TRANSIT,
		"in delivery courier's office" => TrackingStatus::IN_TRANSIT,
		'arrived in office'           => TrackingStatus::IN_TRANSIT,
		'arrival departure from hub'  => TrackingStatus::IN_TRANSIT,
		'delivered'                   => TrackingStatus::DELIVERED,
		'cancelled after sending'     => TrackingStatus::CANCELLED,
		'cancelled before sending'    => TrackingStatus::CANCELLED,
		'is returning to sender'      => TrackingStatus::RETURNING,
		'returned to sender'          => TrackingStatus::RETURNED,
	);

	/**
	 * @param bool $online_sales The shop has an Econt "Онлайн продажби" agreement, so every waybill must
	 *                           carry the contents as a digital packing list. When on, it is sent up front
	 *                           instead of waiting for Econt to refuse the first attempt and asking again.
	 */
	public function __construct( private EcontClient $client, private ?\Closure $clock = null, private bool $online_sales = false ) {}

	/**
	 * The label for the first API call. Under an "Онлайн продажби" agreement the digital packing list is
	 * attached from the start; otherwise it is added only if Econt refuses and asks for it (see label_call).
	 *
	 * @return array<string,mixed>
	 */
	private function initial_label( ShipmentRequest $request ): array {
		$label = $this->label( $request );
		if ( $this->online_sales ) {
			$list = self::packing_list( $request );
			if ( $list ) {
				$label['packingListType'] = 'digital';
				$label['packingList']     = $list;
			}
		}
		return $label;
	}

	public function id(): string {
		return self::ID;
	}

	public function name(): string {
		return 'Еконт';
	}

	public function quote( ShipmentRequest $request ): Quote {
		// Through label_call(), as validate() and create() already are. Asking Econt directly left the price
		// alone without the send-date retry: after the daily cut-off, and all weekend, Econt refuses with
		// "choose a day" and the checkout fell back to the table (or to the deliberate 0.00), while the
		// waybill made later retried and got Econt's real price - so the shop was billed a price it had
		// never quoted. The packing-list handling the old code did by hand lives there too.
		$data = $this->label_call( $this->initial_label( $request ), 'calculate', 10, $request );
		$label = $data['label'] ?? null;
		if ( ! is_array( $label ) || ! isset( $label['totalPrice'] ) || ! is_numeric( $label['totalPrice'] ) ) {
			throw CourierError::unexpected( 'Econt returned no price for the calculation.' );
		}
		// A zero, negative or absurd price is not a price: never show free or broken shipping because of it.
		if ( (float) $label['totalPrice'] <= 0 || (float) $label['totalPrice'] > 100000 ) {
			throw CourierError::unexpected( sprintf( 'Econt returned an implausible price (%s).', (string) $label['totalPrice'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$currency = self::currency( (string) ( $label['currency'] ?? '' ) );
		if ( '' === $currency ) {
			throw CourierError::unexpected( 'Econt returned a price without a currency.' );
		}
		return new Quote( Money::to_minor( (float) $label['totalPrice'] ), $currency, Quote::SOURCE_LIVE, '', self::date( $label['expectedDeliveryDate'] ?? null ) );
	}

	/** Econt's expected delivery date (milliseconds since 1970, or a date text) as a Sofia date "Y-m-d"; '' when there is none. */
	public static function date( mixed $value ): string {
		$zone = new \DateTimeZone( 'Europe/Sofia' );
		if ( is_int( $value ) || is_float( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) {
			return $value > 0 ? ( new \DateTimeImmutable( '@' . intdiv( (int) $value, 1000 ) ) )->setTimezone( $zone )->format( 'Y-m-d' ) : '';
		}
		if ( is_string( $value ) && preg_match( '/^\d{4}-\d{2}-\d{2}/', $value ) ) {
			return substr( $value, 0, 10 );
		}
		return '';
	}

	public function request_courier( ShipmentRequest $request, array $waybill_numbers, \DateTimeImmutable $from, \DateTimeImmutable $to ): array {
		if ( ! $request->origin['address'] instanceof Address ) {
			throw CourierError::config( 'A courier is requested only when parcels are collected from your address; from an office you hand them in yourself.' );
		}
		$sender  = $this->label( $request );
		$payload = array(
			'requestTimeFrom'   => $from->format( 'Y-m-d H:i:s' ),
			'requestTimeTo'     => $to->format( 'Y-m-d H:i:s' ),
			'shipmentType'      => ShipmentRequest::TYPE_DOCUMENT === $request->shipment_type ? 'document' : 'pack',
			'shipmentPackCount' => $request->pack_count,
			'shipmentWeight'    => $request->weight_kg,
			'senderClient'      => $sender['senderClient'],
			'senderAddress'     => $sender['senderAddress'],
			'attachShipments'   => array_values( array_map( 'strval', $waybill_numbers ) ),
		);
		if ( isset( $sender['senderAgent'] ) ) {
			$payload['senderAgent'] = $sender['senderAgent'];
		}
		$data = $this->client->call( 'Shipments/ShipmentService.requestCourier.json', $payload, 30 );
		$id   = trim( (string) ( $data['courierRequestID'] ?? '' ) );
		if ( '' === $id ) {
			throw CourierError::unexpected( 'Econt did not return a courier request number; the courier is not confirmed.' );
		}
		return array(
			'id'      => $id,
			'warning' => trim( (string) preg_replace( '/\s+/u', ' ', (string) preg_replace( '/<[^>]*>/', ' ', (string) ( $data['warnings'] ?? '' ) . ' ' . (string) ( $data['delayedRequestWarning'] ?? '' ) ) ) ),
		);
	}

	/** ShipmentService.getMyAWB: every shipment of the account in the period, page by page. */
	public function shipments_between( \DateTimeImmutable $from, \DateTimeImmutable $to ): array {
		$out   = array();
		$page  = 1;
		$pages = 1;
		do {
			$data  = $this->client->call(
				'Shipments/ShipmentService.getMyAWB.json',
				array(
					'dateFrom' => $from->format( 'Y-m-d' ),
					'dateTo'   => $to->format( 'Y-m-d' ),
					'page'     => $page,
					'side'     => 'all',
				),
				20
			);
			$pages = max( 1, (int) ( $data['totalPages'] ?? 1 ) );
			if ( $pages > self::MAX_LIST_PAGES ) {
				// Part of a list would be taken for all of it: a waybill on a later page would look missing.
				throw CourierError::unexpected( sprintf( 'Econt lists %1$d pages of shipments for %2$s-%3$s; only %4$d can be read at once.', $pages, $from->format( 'd.m.Y' ), $to->format( 'd.m.Y' ), self::MAX_LIST_PAGES ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			foreach ( (array) ( $data['results'] ?? array() ) as $row ) {
				if ( ! is_array( $row ) || '' === trim( (string) ( $row['shipmentNumber'] ?? '' ) ) ) {
					continue;
				}
				$out[] = array(
					'number'    => trim( (string) $row['shipmentNumber'] ),
					'phone'     => (string) ( $row['receiverPhone'] ?? '' ),
					'cod_minor' => is_numeric( $row['cdAmount'] ?? null ) && (float) $row['cdAmount'] > 0 ? Money::to_minor( (float) $row['cdAmount'] ) : null,
					'created'   => is_numeric( $row['createdDate'] ?? null ) ? intdiv( (int) $row['createdDate'], 1000 ) : 0,
					'status'    => trim( (string) ( $row['status'] ?? '' ) ),
				);
			}
			++$page;
		} while ( $page <= $pages );
		return $out;
	}

	public function validate( ShipmentRequest $request ): void {
		$data = $this->label_call( $this->initial_label( $request ), 'validate', 10, $request );
		if ( ! is_array( $data['label'] ?? null ) ) {
			throw CourierError::unexpected( 'Econt did not confirm the shipment details.' );
		}
	}

	/**
	 * A label call that survives Econt's cut-off. Deliveries to an address are refused
	 * ("Моля, изберете ден за доставка на пратката.") when the day they would start on is
	 * no longer possible — in the evening, or on a non-working day. Econt has no flag for
	 * "adjust it yourself" the way Speedy does, so the next days are offered in turn.
	 *
	 * @return array<string,mixed>
	 * @throws CourierError
	 */
	private function label_call( array $label, string $mode, int $timeout = 30, ?ShipmentRequest $request = null ): array {
		$days = 0;
		while ( true ) {
			try {
				return $this->client->call( 'Shipments/LabelService.createLabel.json', array( 'label' => $label, 'mode' => $mode ), $timeout );
			} catch ( CourierError $e ) {
				// An agreement that wants the contents described ("данни за фактура или опис"): the
				// order lines are sent as a digital packing list, once.
				if ( CourierError::REFUSED === $e->kind && $request && preg_match( '/опис|данни за фактура/ui', $e->getMessage() ) ) {
					if ( ! isset( $label['packingList'] ) ) {
						$list = self::packing_list( $request );
						if ( $list ) {
							$label['packingListType'] = 'digital';
							$label['packingList']     = $list;
							continue;
						}
					} elseif ( count( $label['packingList'] ) > 1 && null !== $request->cod_minor && preg_match( '/сумата по описа/ui', $e->getMessage() ) ) {
						// The lines did not add up for Econt: the order as one element of exactly the cash on delivery.
						$label['packingList'] = self::whole_order( $request, $request->cod_minor );
						continue;
					}
				}
				// Econt insists on an authorised person for this recipient: its own client list holds the
				// phone as a firm, whatever the order says. The person on the order is that contact, which
				// is what Econt is asking for and what a company order already sends. Only the recipient's
				// complaint is answered here: the same words about the sender are the shop's own settings,
				// which no second attempt can mend ("подател: За юридическо лице …").
				if ( CourierError::REFUSED === $e->kind && $request && ! isset( $label['receiverAgent'] )
					&& preg_match( '/получател[^;]*упълномощено лице/ui', $e->getMessage() ) && '' !== trim( $request->receiver['name'] ) ) {
					$label['receiverAgent'] = array(
						'name'   => $request->receiver['name'],
						'phones' => array( $request->receiver['phone'] ),
					);
					unset( $label['receiverClient']['privatePerson'] );
					continue;
				}
				++$days;
				if ( CourierError::REFUSED !== $e->kind || $days > 2 || ! preg_match( '/ден за (доставка|изпращане)|дата на изпращане/ui', $e->getMessage() ) ) {
					throw $e;
				}
				$label['sendDate'] = ( new \DateTimeImmutable( 'now', new \DateTimeZone( 'Europe/Sofia' ) ) )->modify( '+' . $days . ' day' )->format( 'Y-m-d' );
			}
		}
	}

	/**
	 * The order lines as Econt's packing list (PackingListElement). Econt checks that the list
	 * adds up to the cash on delivery, so each line goes as one element priced at what the line
	 * costs (its quantity in the description): the total is the same whether Econt reads the price
	 * per piece or per line. A difference from the cash on delivery (delivery charged in the order,
	 * fees) is one more element; a list that would add up to more lists the order as a whole.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function packing_list( ShipmentRequest $r ): array {
		$list  = array();
		$total = 0;
		$kg    = 0.0;
		foreach ( $r->packing_items as $item ) {
			if ( (int) $item['quantity'] < 1 ) {
				continue;
			}
			$line   = max( 0, (int) $item['line_minor'] );
			$total += $line;
			$kg    += (float) $item['weight_kg'] * (int) $item['quantity'];
			$list[] = array(
				'inventoryNum' => mb_substr( '' !== trim( (string) $item['sku'] ) ? trim( (string) $item['sku'] ) : (string) ( count( $list ) + 1 ), 0, 50 ),
				'description'  => mb_substr( (string) $item['name'], 0, 90 ) . ( (int) $item['quantity'] > 1 ? ' × ' . (int) $item['quantity'] : '' ),
				'count'        => 1,
				'price'        => (float) Money::to_decimal( $line ),
				'weight'       => round( (float) $item['weight_kg'] * (int) $item['quantity'], 3 ),
			);
		}
		if ( ! $list || null === $r->cod_minor ) {
			return $list;
		}
		$rest = $r->cod_minor - $total;
		if ( $rest > 0 ) {
			$list[] = array(
				'inventoryNum' => mb_substr( 'ORDER-' . $r->order_ref, 0, 50 ),
				'description'  => 'Доставка и други суми по поръчката',
				'count'        => 1,
				'price'        => (float) Money::to_decimal( $rest ),
				'weight'       => 0,
			);
		} elseif ( $rest < 0 && -$rest <= count( $list ) ) {
			// Cents lost to rounding the lines: taken off the dearest line.
			$top = array_search( max( array_column( $list, 'price' ) ), array_column( $list, 'price' ), true );
			$list[ $top ]['price'] = (float) Money::to_decimal( Money::to_minor( $list[ $top ]['price'] ) + $rest );
		} elseif ( $rest < 0 ) {
			// Refunded or sent in parts: the order as one element for what is collected.
			$list = self::whole_order( $r, $r->cod_minor, $kg, count( $list ) );
		}
		return $list;
	}

	/** @return array<int,array<string,mixed>> the order as one element of the given amount */
	private static function whole_order( ShipmentRequest $r, int $amount_minor, ?float $kg = null, ?int $lines = null ): array {
		$lines ??= count( $r->packing_items );
		$kg    ??= array_sum( array_map( static fn( $i ) => (float) $i['weight_kg'] * (int) $i['quantity'], $r->packing_items ) );
		return array(
			array(
				'inventoryNum' => mb_substr( 'ORDER-' . $r->order_ref, 0, 50 ),
				'description'  => mb_substr( 'Поръчка №' . $r->order_ref . ' (' . $lines . ' артикула)', 0, 100 ),
				'count'        => 1,
				'price'        => (float) Money::to_decimal( $amount_minor ),
				'weight'       => round( $kg, 3 ),
			),
		);
	}

	public function create( ShipmentRequest $request ): Waybill {
		$data   = $this->label_call( $this->initial_label( $request ), 'create', 30, $request );
		$label  = $data['label'] ?? null;
		$number = is_array( $label ) ? trim( (string) ( $label['shipmentNumber'] ?? '' ) ) : '';
		if ( '' === $number ) {
			throw CourierError::unexpected( 'Econt did not return a shipment number; no waybill was recorded.' );
		}
		return new Waybill(
			self::ID,
			$number,
			(string) ( $label['pdfURL'] ?? '' ),
			isset( $label['totalPrice'] ) && is_numeric( $label['totalPrice'] ) ? Money::to_minor( (float) $label['totalPrice'] ) : null,
			self::currency( (string) ( $label['currency'] ?? '' ) ),
			$this->now(),
			// A just-created label carries no status text yet; it is prepared by definition.
			'' === trim( (string) ( $label['shortDeliveryStatusEn'] ?? '' ) )
				? new TrackingStatus( TrackingStatus::PREPARED, 'Създадена', $this->now() )
				: $this->status_from( $label ),
			array(),
			'',
			self::date( $label['expectedDeliveryDate'] ?? null )
		);
	}

	/** LabelService.updateLabel: the same label with its shipment number. */
	public function update( Waybill $waybill, ShipmentRequest $request ): Waybill {
		$label                   = $this->initial_label( $request );
		$label['shipmentNumber'] = $waybill->number;
		try {
			$data = $this->client->call( 'Shipments/LabelService.updateLabel.json', array( 'label' => $label ), 30 );
		} catch ( CourierError $e ) {
			// The same agreement condition as on creation: the contents as a packing list.
			$list = self::packing_list( $request );
			if ( CourierError::REFUSED !== $e->kind || ! $list || ! preg_match( '/опис|данни за фактура/ui', $e->getMessage() ) ) {
				throw $e;
			}
			$data = $this->client->call( 'Shipments/LabelService.updateLabel.json', array( 'label' => $label + array( 'packingListType' => 'digital', 'packingList' => $list ) ), 30 );
		}
		$result                  = $data['label'] ?? null;
		if ( ! is_array( $result ) ) {
			throw CourierError::unexpected( 'Econt did not confirm the changed shipment.' );
		}
		$number = trim( (string) ( $result['shipmentNumber'] ?? '' ) );
		return new Waybill(
			self::ID,
			'' !== $number ? $number : $waybill->number,
			(string) ( $result['pdfURL'] ?? '' ) ?: $waybill->label_url,
			isset( $result['totalPrice'] ) && is_numeric( $result['totalPrice'] ) ? Money::to_minor( (float) $result['totalPrice'] ) : $waybill->price_minor,
			self::currency( (string) ( $result['currency'] ?? '' ) ) ?: $waybill->currency,
			$waybill->created_at,
			$waybill->status,
			$waybill->parcels,
			$waybill->reference,
			self::date( $result['expectedDeliveryDate'] ?? null ) ?: $waybill->expected_delivery
		);
	}

	public function cancel( string $waybill_number ): CancelOutcome {
		try {
			$data = $this->client->call( 'Shipments/LabelService.deleteLabels.json', array( 'shipmentNumbers' => array( $waybill_number ) ) );
		} catch ( CourierError $e ) {
			return CancelOutcome::from_error( $e );
		}

		foreach ( (array) ( $data['results'] ?? array() ) as $result ) {
			if ( ! is_array( $result ) || (string) ( $result['shipmentNum'] ?? '' ) !== $waybill_number ) {
				continue;
			}
			if ( ! array_key_exists( 'error', $result ) ) {
				break;
			}
			if ( null === $result['error'] ) {
				return CancelOutcome::confirmed();
			}
			$message = EcontClient::flatten_error( is_array( $result['error'] ) ? $result['error'] : null );
			return CancelOutcome::refused( '' !== $message ? $message : 'Econt refused to cancel the shipment.' );
		}
		return CancelOutcome::unexpected( 'Econt did not report on this shipment number; the cancellation is not confirmed.' );
	}

	public function label_pdf( Waybill $waybill ): string {
		if ( '' === $waybill->label_url ) {
			throw CourierError::unexpected( 'Econt did not provide a label for this waybill.' );
		}
		return $this->client->fetch_pdf( $waybill->label_url );
	}

	public function nomenclature(): array {
		$offices = array();
		foreach ( (array) ( $this->client->call( 'Nomenclatures/NomenclaturesService.getOffices.json', array( 'countryCode' => 'BGR' ), 90 )['offices'] ?? array() ) as $o ) {
			if ( ! is_array( $o ) || empty( $o['code'] ) ) {
				continue;
			}
			$city      = $o['address']['city'] ?? array();
			$offices[] = array(
				'code'      => (string) $o['code'],
				'name'      => (string) ( $o['name'] ?? '' ),
				'is_locker' => ! empty( $o['isAPS'] ),
				'city_id'   => (int) ( $city['id'] ?? 0 ),
				'city'      => (string) ( $city['name'] ?? '' ),
				'post_code' => (string) ( $city['postCode'] ?? '' ),
				'address'   => trim( (string) ( $o['address']['fullAddress'] ?? '' ) ),
			) + \BulCommerce\Shipping\Nomenclature::coords( $o['address']['location']['latitude'] ?? null, $o['address']['location']['longitude'] ?? null );
		}
		if ( ! $offices ) {
			throw CourierError::unexpected( 'Econt returned no offices.' );
		}

		$cities = array();
		foreach ( (array) ( $this->client->call( 'Nomenclatures/NomenclaturesService.getCities.json', array( 'countryCode' => 'BGR' ), 180 )['cities'] ?? array() ) as $c ) {
			if ( ! is_array( $c ) || empty( $c['id'] ) || empty( $c['name'] ) ) {
				continue;
			}
			// Days the courier serves the locality (Monday first), when Econt says.
			$days = '';
			foreach ( array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ) as $day ) {
				$days .= array_key_exists( $day, $c ) ? ( empty( $c[ $day ] ) ? '0' : '1' ) : '';
			}
			$cities[] = array(
				'id'        => (int) $c['id'],
				'name'      => (string) $c['name'],
				'name_en'   => (string) ( $c['nameEn'] ?? '' ),
				'post_code' => (string) ( $c['postCode'] ?? '' ),
				'region'    => (string) ( $c['regionName'] ?? '' ),
			) + ( 7 === strlen( $days ) ? array( 'days' => $days ) : array() );
		}
		if ( ! $cities ) {
			throw CourierError::unexpected( 'Econt returned no localities.' );
		}
		return array(
			'cities'  => $cities,
			'offices' => $offices,
		);
	}

	public function track( array $waybill_numbers ): array {
		$numbers = array_values( array_unique( array_map( 'strval', $waybill_numbers ) ) );
		if ( ! $numbers ) {
			return array();
		}
		$data    = $this->client->call( 'Shipments/ShipmentService.getShipmentStatuses.json', array( 'shipmentNumbers' => $numbers ) );
		$results = $data['shipmentStatuses'] ?? null;
		if ( ! is_array( $results ) ) {
			throw CourierError::unexpected( 'Econt returned no shipment statuses.' );
		}

		$out = array();
		foreach ( $results as $i => $result ) {
			$status = is_array( $result ) ? ( $result['status'] ?? null ) : null;
			$number = is_array( $status ) && ! empty( $status['shipmentNumber'] ) ? (string) $status['shipmentNumber'] : ( $numbers[ $i ] ?? null );
			if ( null === $number || ! in_array( $number, $numbers, true ) ) {
				continue;
			}
			$error = is_array( $result ) ? ( $result['error'] ?? null ) : null;
			if ( null !== $error ) {
				$message        = is_array( $error ) ? EcontClient::flatten_error( $error ) : trim( is_scalar( $error ) ? (string) $error : '' );
				$out[ $number ] = CourierError::refused( '' !== $message ? $message : 'Econt reported an error for this shipment.' );
			} elseif ( is_array( $status ) && '' === trim( (string) ( $status['shortDeliveryStatusEn'] ?? '' ) . (string) ( $status['shortDeliveryStatus'] ?? '' ) ) ) {
				// A status without any status text says nothing: the stored status is kept.
				$out[ $number ] = CourierError::unexpected( 'Econt returned a status without a status text.' );
			} elseif ( is_array( $status ) ) {
				$out[ $number ] = $this->status_from( $status );
			}
		}
		foreach ( $numbers as $number ) {
			$out[ $number ] ??= CourierError::unexpected( 'Econt did not return a status for this shipment.' );
		}
		return $out;
	}

	/** Econt label payload for a request. */
	public function label( ShipmentRequest $r ): array {
		$sender_name = trim( $r->sender['name'] );
		if ( '' === $sender_name || '' === trim( $r->sender['phone'] ) ) {
			throw CourierError::config( 'Sender name and phone are required for Econt shipments.' );
		}
		$label = array(
			'senderClient'        => array(
				'name'   => $sender_name,
				'phones' => array( $r->sender['phone'] ),
			),
			// A company order ships to the firm: the company is the recipient (the phone is the contact's),
			// so the buyer's accountant can book the delivery as a company expense. A private order unchanged.
			'receiverClient'      => array_filter(
				array(
					'name'   => '' !== trim( (string) ( $r->receiver['company'] ?? '' ) ) ? trim( (string) $r->receiver['company'] ) : $r->receiver['name'],
					'phones' => array( $r->receiver['phone'] ),
					'email'  => $r->receiver['email'],
				)
			),
			'packCount'           => $r->pack_count,
			'shipmentType'        => ShipmentRequest::TYPE_DOCUMENT === $r->shipment_type ? 'document' : 'pack',
			'weight'              => $r->weight_kg,
			'shipmentDescription' => mb_substr( $r->description, 0, 150 ),
			'orderNumber'         => $r->order_ref,
		);
		if ( null !== $r->dimensions_cm ) {
			$label['shipmentDimensionsL'] = $r->dimensions_cm['l'];
			$label['shipmentDimensionsW'] = $r->dimensions_cm['w'];
			$label['shipmentDimensionsH'] = $r->dimensions_cm['h'];
		}
		if ( '' !== trim( $r->sender['agent'] ) ) {
			// Econt requires an authorised person when the sender is a legal entity.
			$label['senderAgent'] = array(
				'name'   => $r->sender['agent'],
				'phones' => array( $r->sender['phone'] ),
			);
		}
		// Likewise, when the receiver is a company Econt requires an authorised person: the individual on
		// the order is that contact. Without it Econt refuses the waybill ("за юридическо лице").
		//
		// A buyer who is not ordering for a firm is said to be a private person, instead of leaving it
		// for Econt to decide. Econt looks the phone up in its own client list, and a phone that is
		// registered there as a firm made the recipient a legal entity - and then the waybill was
		// refused for the authorised person of a firm that this order has nothing to do with.
		$label['receiverClient']['privatePerson'] = '' === trim( (string) ( $r->receiver['company'] ?? '' ) );
		if ( ! $label['receiverClient']['privatePerson'] ) {
			$label['receiverAgent'] = array(
				'name'   => $r->receiver['name'],
				'phones' => array( $r->receiver['phone'] ),
			);
		}
		if ( '' !== $r->origin['office_code'] ) {
			$label['senderOfficeCode'] = $r->origin['office_code'];
		} elseif ( $r->origin['address'] instanceof Address ) {
			$label['senderAddress'] = self::address( $r->origin['address'] );
		} else {
			throw CourierError::config( 'Set a sender office or sender address for Econt.' );
		}

		if ( ShipmentRequest::TO_OFFICE === $r->destination_type ) {
			$label['receiverOfficeCode'] = $r->office_code;
		} else {
			$label['receiverAddress'] = self::address( $r->address );
		}

		// Nobody hands a parcel over at a locker: no inspection, test or partial acceptance there,
		// and no declared value or SMS service on a shipment that starts or ends at one.
		$at_locker = $r->destination_is_locker || $r->origin_is_locker;
		$services  = array();
		if ( null !== $r->cod_minor ) {
			$services['cdAmount']   = (float) Money::to_decimal( $r->cod_minor );
			$services['cdType']     = 'get';
			$services['cdCurrency'] = $r->currency;
			if ( '' !== $r->cod_payout_template ) {
				$services['cdPayOptionsTemplate'] = $r->cod_payout_template;
			}
		}
		if ( null !== $r->declared_value_minor && ! $at_locker ) {
			$services['declaredValueAmount']   = (float) Money::to_decimal( $r->declared_value_minor );
			$services['declaredValueCurrency'] = $r->currency;
		}
		if ( $r->sms_notification && ! $at_locker ) {
			$services['smsNotification'] = true;
		}
		if ( '' !== $r->invoice_number ) {
			$services['invoiceNum'] = $r->invoice_number;
		}
		if ( $services ) {
			$label['services'] = $services;
		}
		if ( $r->allow_test && ! $r->destination_is_locker ) {
			$label['payAfterTest'] = true;
		} elseif ( $r->allow_inspection && ! $r->destination_is_locker ) {
			$label['payAfterAccept'] = true;
		}
		if ( $r->partial_delivery && ! $r->destination_is_locker ) {
			$label['partialDelivery'] = true;
		}
		// A two-way shipment (service DP): a second parcel comes back from the receiver. Returning the
		// signed documents is one of these, so it turns the two-way service on too. Not at a locker, where
		// nobody hands the returning parcel over. The return instruction defines what comes back: the signed
		// documents for "return documents", otherwise an ordinary parcel.
		if ( ( $r->two_way || $r->return_documents ) && ! $at_locker ) {
			$label['services']['twoWayShipment'] = true;
			$label['instructions'][]             = array(
				'type'                    => 'return',
				'returnInstructionParams' => $r->return_documents
					? array( 'returnParcelIsDocument' => true, 'signatureDocuments' => true )
					: array( 'returnParcelIsDocument' => false ),
			);
		}

		if ( ShipmentRequest::PAYER_RECEIVER === $r->payer ) {
			$label['paymentReceiverMethod'] = 'cash';
			// The receiver pays a fixed part of the courier fee; the rest is billed to our account, the
			// way the merchant said we pay the courier. "Default" means exactly that: nothing is sent and
			// Econt bills the account as the account is set up.
			//
			// This used to force "credit" whenever the setting was left at default, and Econt refuses a
			// waybill with "Посочили сте грешен клиентски номер за платец подател" on every account
			// without a credit agreement. It hit one order and not its neighbours - the split only
			// happens on an order that was charged for the delivery - and the merchant could not get out
			// of it: the setting said default and the waybill still asked for credit.
			if ( $r->receiver_fixed_minor > 0 ) {
				$label['paymentReceiverAmount'] = (float) Money::to_decimal( $r->receiver_fixed_minor );
				if ( '' !== $r->sender_payment_method ) {
					$label['paymentSenderMethod'] = $r->sender_payment_method;
				}
			}
		} elseif ( '' !== $r->sender_payment_method ) {
			$label['paymentSenderMethod'] = $r->sender_payment_method;
		}
		return $label;
	}

	private static function address( Address $a ): array {
		$city = array(
			'country'  => array( 'code3' => $a->country_code3 ),
			'name'     => $a->city_name,
			'postCode' => $a->post_code,
		);
		if ( null !== $a->courier_city_id ) {
			$city['id'] = $a->courier_city_id;
		}
		if ( $a->parts ) {
			// Typed in parts: the street (or quarter) and number, the rest as Econt's "other".
			$p = $a->parts;
			return array_filter(
				array(
					'city'    => $city,
					'street'  => \BulCommerce\Shipping\AddressParts::QUARTER === $p['kind'] ? '' : $p['street'],
					'quarter' => \BulCommerce\Shipping\AddressParts::QUARTER === $p['kind'] ? $p['street'] : '',
					'num'     => $p['number'],
					'other'   => \BulCommerce\Shipping\AddressParts::details( $p ),
				),
				static fn( $v ) => '' !== $v
			);
		}
		if ( '' === $a->number && '' === $a->quarter ) {
			// A free-text address line as typed by the buyer; Econt parses and validates it.
			return array(
				'city'        => $city,
				'fullAddress' => trim( $a->street . ' ' . $a->other ),
			);
		}
		return array_filter(
			array(
				'city'    => $city,
				'street'  => $a->street,
				'num'     => $a->number,
				'quarter' => $a->quarter,
				'other'   => $a->other,
			),
			static fn( $v ) => '' !== $v
		);
	}

	private function status_from( ?array $status ): ?TrackingStatus {
		if ( ! is_array( $status ) ) {
			return null;
		}
		$text   = trim( (string) ( $status['shortDeliveryStatusEn'] ?? '' ) );
		$events = array_filter( (array) ( $status['trackingEvents'] ?? array() ), 'is_array' );
		$last   = $events ? end( $events ) : null;
		$state  = self::STATES[ mb_strtolower( $text ) ] ?? TrackingStatus::UNKNOWN;
		if ( TrackingStatus::UNKNOWN === $state && '' !== $text && function_exists( 'wc_get_logger' ) ) {
			// Not in the list: logged so it can be added (returns and problems are only alerted when known).
			wc_get_logger()->notice( 'Econt status not recognised: ' . $text, array( 'source' => 'bulcommerce-shipping' ) );
		}
		return new TrackingStatus(
			$state,
			'' !== trim( (string) ( $status['shortDeliveryStatus'] ?? '' ) ) ? (string) $status['shortDeliveryStatus'] : $text, // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- '' is already on the left; the sniff miscounts the ternary.
			$this->now(),
			is_array( $last ) ? trim( ( $last['destinationDetails'] ?? '' ) . ' ' . ( $last['cityName'] ?? '' ) ) : ''
		);
	}

	/** Econt reports "€" in some responses and "EUR" in others. */
	private static function currency( string $currency ): string {
		return match ( trim( $currency ) ) {
			'€', 'EUR' => 'EUR',
			'лв', 'лв.', 'BGN' => 'BGN',
			default => strtoupper( trim( $currency ) ),
		};
	}

	private function now(): string {
		return $this->clock ? ( $this->clock )() : gmdate( 'Y-m-d H:i:s' );
	}
}
