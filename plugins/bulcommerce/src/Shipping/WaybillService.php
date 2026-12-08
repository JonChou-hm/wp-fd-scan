<?php
/**
 * Waybill lifecycle for orders: create, cancel, forget, refresh status.
 *
 * Rules:
 *  - an order has at most one active waybill; a new one needs the old one
 *    cancelled (confirmed by the courier) or explicitly forgotten;
 *  - the stored waybill is only removed on a courier-confirmed cancellation,
 *    a courier-reported cancellation, or an explicit merchant "forget";
 *  - when a create call ends without a clear answer (timeout, unreadable
 *    response) the courier may still have made the label, so the order is
 *    flagged and a new attempt needs the merchant's explicit confirmation;
 *  - every failure is an order note plus an admin alert, and is re-thrown
 *    to the caller so an admin action can show it.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

use BulCommerce\Store;
use BulCommerce\Support\Alerts;
use BulCommerce\Vat\Money;

final class WaybillService {

	public const PACKAGE_META = '_bulcom_package_items';

	public const META           = '_bulcom_waybill';
	/** What the courier has said about the parcel so far, oldest first. */
	public const LOG_META       = '_bulcom_tracking_log';
	private const LOG_MAX       = 20;
	public const OPEN_META      = '_bulcom_waybill_open';
	/** Courier and number of the active waybill, searchable (e.g. "boxnow:9219709201"). */
	public const NUMBER_META    = '_bulcom_waybill_number';

	/** One row per parcel ("courier:parcel number") when a waybill has several numbered parcels. */
	public const PARCEL_META    = '_bulcom_waybill_parcel';

	/** Cash on delivery put on the waybill (minor units; 0 = none), for the COD report. */
	public const COD_META       = '_bulcom_waybill_cod';
	/** The courier delivery was set up by hand on an order placed without it. */
	public const MANUAL_META    = '_bulcom_delivery_manual';
	public const HISTORY_META   = '_bulcom_waybill_history';
	public const UNCERTAIN_META = '_bulcom_waybill_uncertain';

	/** The courier asked to collect the waybill: number, time window and any warning it gave. */
	public const COURIER_META   = '_bulcom_courier_request';

	/**
	 * A delivery the courier collects with the cash on delivery that could not be put on the order
	 * yet, because a sales document was already in force: the courier and the price, in minor units.
	 */
	public const FOLDED_DUE_META = '_bulcom_folded_delivery_due';

	/** Consecutive tracking failures after which a waybill stops being polled. */
	private const MAX_TRACK_FAILURES = 24;

	/** Waybills older than this that never reach a final state stop being polled. */
	private const MAX_TRACK_AGE_DAYS = 60;

	public static function active( \WC_Order $order ): ?Waybill {
		$data = $order->get_meta( self::META );
		return is_array( $data ) && ! empty( $data['number'] ) ? Waybill::from_array( $data ) : null;
	}

	/** @return array<int,array> */
	public static function history( \WC_Order $order ): array {
		$history = $order->get_meta( self::HISTORY_META );
		return is_array( $history ) ? $history : array();
	}

	/** @return array{time:int,message:string}|null a create attempt whose outcome is unknown */
	public static function uncertain( \WC_Order $order ): ?array {
		$data = $order->get_meta( self::UNCERTAIN_META );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * @param bool $confirmed_no_waybill merchant confirmed that an earlier uncertain attempt created nothing
	 * @throws CourierError
	 */
	public function create( \WC_Order $order, bool $confirmed_no_waybill = false ): Waybill {
		global $wpdb;
		// Named after this site's table prefix too: a MySQL lock is server-wide, and two shops on one server
		// (or two sites of a network) must not block each other over the same order id.
		$lock = $wpdb->prefix . 'bulcom_waybill_' . $order->get_id();
		// MySQL named lock: atomic across requests, released automatically if the request dies.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables; values are prepared.
			throw CourierError::config( __( 'A waybill is already being created for this order.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		try {
			$order = wc_get_order( $order->get_id() ); // fresh copy: another request may have just created one
			if ( self::active( $order ) ) {
				throw CourierError::config( __( 'This order already has a waybill. Cancel it first.', 'bulcommerce' ) );
			}
			$uncertain = self::uncertain( $order );
			if ( $uncertain && ! $confirmed_no_waybill ) {
				throw CourierError::config( __( 'An earlier attempt to create a waybill ended without a clear answer, so the courier may already have created one. Check the courier\'s system, then use "Create anyway".', 'bulcommerce' ) );
			}
			$delivery = Delivery::from_order( $order );
			if ( ! $delivery ) {
				throw CourierError::config( __( 'The order has no courier delivery details (office or address).', 'bulcommerce' ) );
			}
			// An order set for office/locker delivery but with no office chosen (typically entered by hand or
			// by phone, not through the checkout picker): say plainly what to do, instead of the courier's
			// raw "An office delivery needs an office code".
			if ( ShipmentRequest::TO_OFFICE === $delivery->type && '' === trim( $delivery->office_code ) ) {
				throw CourierError::config( __( 'This order is set for delivery to a courier office or parcel locker, but no office is chosen. Open “Edit shipment details”, choose the office, and create the waybill again.', 'bulcommerce' ) );
			}
			$courier = CourierProfiles::courier( $delivery->courier );
			$request = $this->request_for( $order, $delivery );

			$cod_error = CourierProfiles::get( $delivery->courier )->cod_agreement_error( $request );
			if ( '' !== $cod_error ) {
				throw CourierError::config( $cod_error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}

			if ( ! \BulCommerce\Edition::entitled() ) {
				// Looks like an ordinary courier hiccup; an unactivated paid copy cannot print labels.
				throw CourierError::transport( __( 'This looks like a temporary connection problem with the courier - try again in a moment.', 'bulcommerce' ) );
			}
			try {
				$waybill = $courier->create( $request );
			} catch ( CourierError $e ) {
				// Only a create request that was actually sent can have created a waybill.
				if ( in_array( $e->kind, array( CourierError::TRANSPORT, CourierError::UNEXPECTED ), true ) && CourierError::NOT_SENT !== $e->detail ) {
					$order->update_meta_data(
						self::UNCERTAIN_META,
						array(
							'time'    => time(),
							'message' => $e->getMessage(),
						)
					);
					$order->save();
					throw new CourierError( $e->kind, $e->getMessage() . ' ' . __( 'The courier may still have created the waybill - check its system before trying again.', 'bulcommerce' ) );
				}
				throw $e;
			}

			$order->update_meta_data( self::META, $waybill->to_array() );
			$order->update_meta_data( self::NUMBER_META, $waybill->courier . ':' . $waybill->number );
			// What the courier was actually told, not what the request asked for. A courier that adds the
			// delivery price to the cash on delivery collects goods plus that price, and is paid by the
			// sender for it: recording the goods alone made every such payout look short in the ledger,
			// and recording "receiver" kept those waybills out of the monthly courier costs the shop
			// really did pay.
			$folded = CourierProfiles::get( $delivery->courier )->folds_delivery_into_cod( $request );
			$order->update_meta_data( self::COD_META, (int) ( $request->cod_minor ?? 0 ) + ( $folded ? (int) ( $waybill->price_minor ?? 0 ) : 0 ) );
			// A payout marked for an earlier waybill is not this one's.
			$order->delete_meta_data( CodLedger::SETTLED_META );
			$order->update_meta_data( ShippingCosts::PAYER_META, $folded ? ShipmentRequest::PAYER_SENDER : $request->payer );
			if ( $folded ) {
				self::charge_folded_delivery( $order, $waybill );
			}
			\BulCommerce\Admin\DashboardData::forget();
			$order->delete_meta_data( self::PARCEL_META );
			if ( count( $waybill->parcel_numbers() ) > 1 ) {
				foreach ( $waybill->parcel_numbers() as $parcel ) {
					$order->add_meta_data( self::PARCEL_META, $waybill->courier . ':' . $parcel );
				}
			}
			$order->update_meta_data( self::OPEN_META, 'yes' );
			$order->delete_meta_data( self::UNCERTAIN_META );
			$order->add_order_note( sprintf( /* translators: 1: courier, 2: waybill number */ __( '[BulCommerce] %1$s waybill %2$s created.', 'bulcommerce' ), $courier->name(), $waybill->number ) );
			$order->save();
			/**
			 * A waybill was created for the order.
			 *
			 * @param \WC_Order $order
			 * @param Waybill   $waybill
			 */
			$this->after_create( $order, $waybill, $request, $courier );
			try {
				do_action( 'bulcommerce_waybill_created', $order, $waybill );
			} catch ( \Throwable $e ) {
				// The waybill exists: a failing listener must not be reported as a failed creation.
				if ( function_exists( 'wc_get_logger' ) ) {
					wc_get_logger()->error( 'bulcommerce_waybill_created listener failed: ' . $e->getMessage(), array( 'source' => 'bulcommerce' ) );
				}
			}
			return $waybill;
		} catch ( CourierError $e ) {
			// A benign duplicate (the order already has a waybill — e.g. a double-click, the first click
			// having just created it) is not a real failure, so it raises no standing alert; the caller still
			// gets the message. A genuine failure (no waybill exists) is reported as before.
			if ( ! self::active( wc_get_order( $order->get_id() ) ) ) {
				$this->report( $order, __( 'Waybill was not created', 'bulcommerce' ), $e );
			}
			throw $e;
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables; values are prepared.
		}
	}

	/**
	 * The courier collects its price with the cash on delivery, so the order must charge for it.
	 *
	 * Folding happens on an order whose checkout charged nothing for the delivery (the buyer was to pay
	 * the courier directly). With the price folded in, the buyer instead pays goods plus delivery as one
	 * amount, which reaches the shop - so the delivery is the shop's own sale and belongs on the order.
	 * Without this the order total stayed at the goods alone and the invoice came out smaller than what
	 * the buyer paid, which a buyer who is a company cannot book, and which understates the shop's own
	 * turnover and VAT.
	 *
	 * The price is the courier's own, VAT included, and is split exactly as the checkout splits it.
	 * An order that already has its sales document is left alone and the merchant is told: an issued
	 * document is not rewritten behind their back.
	 */
	private static function charge_folded_delivery( \WC_Order $order, Waybill $waybill ): void {
		$gross = (int) ( $waybill->price_minor ?? 0 );
		if ( $gross <= 0 ) {
			return;
		}
		// The courier prices in its own currency. Charging 12.20 BGN as 12.20 EUR would invoice the buyer
		// for a delivery they never pay, so a price in another currency is said, not guessed at.
		$currency = strtoupper( trim( (string) $waybill->currency ) );
		if ( '' !== $currency && strtoupper( (string) $order->get_currency() ) !== $currency ) {
			Alerts::raise(
				sprintf(
					/* translators: 1: amount, 2: courier currency, 3: order currency */
					__( 'The courier collects the delivery with the cash on delivery, but it priced it at %1$s %2$s while the order is in %3$s, so it was not added to the order. Add the delivery to the order yourself before the document is issued.', 'bulcommerce' ),
					(string) Money::to_decimal( $gross ),
					$currency,
					(string) $order->get_currency()
				),
				$order
			);
			return;
		}
		$item = self::folded_line( $order, $waybill->courier );
		if ( null === $item ) {
			return; // a delivery that is not ours: nothing of this order's to charge it on
		}
		if ( Money::to_minor( (float) $item->get_total() ) + Money::to_minor( (float) $item->get_total_tax() ) > 0 ) {
			return; // already charged for: the buyer would pay for the delivery twice
		}
		$issued = ( new \BulCommerce\Documents\DocumentService() )->sale_record( $order->get_id() );
		if ( null !== $issued ) {
			// The document in force decides the order's figures, so the delivery waits for it to go out of
			// force. It is kept here, with the price the courier gave, so that the merchant does not have to
			// read it off the waybill and type it in: the order's own box offers to charge it the moment the
			// document is annulled. Without this the advice "annul it and issue it again" was empty - the
			// delivery was still not on the order, so the new document came out exactly like the old one.
			$order->update_meta_data(
				self::FOLDED_DUE_META,
				array(
					'courier'     => $waybill->courier,
					'gross_minor' => $gross,
					'currency'    => (string) $order->get_currency(),
				)
			);
			$document = \BulCommerce\Documents\DocumentType::title_of( $issued ) . ' № ' . $issued->formatted_number();
			Alerts::raise(
				sprintf(
					/* translators: 1: document title and number, 2: amount with currency */
					__( 'The courier collects the delivery with the cash on delivery, but %1$s was already issued for this order, so its total was left as it is. The buyer pays %2$s more than the document says. To correct it: in "Documents (Bulgaria)" annul the document WITHOUT a new one, press "Charge the delivery to the order", and issue the document again.', 'bulcommerce' ),
					$document,
					(string) Money::to_decimal( $gross ) . ' ' . $order->get_currency()
				),
				$order
			);
			return;
		}
		self::write_folded_delivery( $order, $item, $waybill->courier, $gross );
	}

	/**
	 * The order's own shipping line of this courier, the one a folded-in delivery price belongs on.
	 */
	private static function folded_line( \WC_Order $order, string $courier_id ): ?\WC_Order_Item_Shipping {
		$prefix = 'bulcom_' . $courier_id . '_';
		foreach ( $order->get_items( 'shipping' ) as $shipping ) {
			if ( ! $shipping instanceof \WC_Order_Item_Shipping ) {
				continue;
			}
			$courier = (string) $shipping->get_meta( '_bulcom_courier' );
			// Normally the checkout wrote the courier on the line; a delivery set up by hand on the order
			// has only the method it was given, which carries the courier's id too.
			if ( $courier_id === $courier || ( '' === $courier && str_starts_with( (string) $shipping->get_method_id(), $prefix ) ) ) {
				return $shipping;
			}
		}
		return null;
	}

	/**
	 * The delivery the courier collects with the cash on delivery, waiting on the order because a
	 * document was in force when the waybill was made: the courier, the price and whether it can be
	 * charged now (no document in force, the line still at nothing).
	 *
	 * @return array{courier:string,gross_minor:int,currency:string,chargeable:bool}|null
	 */
	public static function folded_due( \WC_Order $order ): ?array {
		$due     = $order->get_meta( self::FOLDED_DUE_META );
		$gross   = is_array( $due ) ? (int) ( $due['gross_minor'] ?? 0 ) : 0;
		$courier = is_array( $due ) ? (string) ( $due['courier'] ?? '' ) : '';
		if ( $gross <= 0 || '' === $courier ) {
			// Orders whose waybill was made before this was remembered, and the shop's older orders:
			// the waybill itself still says it. A folded-in delivery is recorded as collected with the
			// cash on delivery, so what the courier collects is the order's total plus the courier's
			// own price - and that difference is the delivery that never reached the order.
			$waybill = self::active( $order );
			$price   = $waybill ? (int) ( $waybill->price_minor ?? 0 ) : 0;
			$wanted  = strtoupper( trim( (string) ( $waybill->currency ?? '' ) ) );
			if ( ! $waybill || $price <= 0 || ( '' !== $wanted && strtoupper( (string) $order->get_currency() ) !== $wanted ) ) {
				return null;
			}
			$collected = (int) $order->get_meta( self::COD_META );
			if ( abs( $collected - Money::to_minor( (float) $order->get_total() ) - $price ) > 1 ) {
				return null; // nothing was folded in, or the order has since been charged for it
			}
			$due     = array( 'currency' => (string) $order->get_currency() );
			$gross   = $price;
			$courier = (string) $waybill->courier;
		}
		$item = self::folded_line( $order, $courier );
		return array(
			'courier'     => $courier,
			'gross_minor' => $gross,
			'currency'    => (string) ( $due['currency'] ?? $order->get_currency() ),
			'chargeable'  => $item instanceof \WC_Order_Item_Shipping
				&& 0 === Money::to_minor( (float) $item->get_total() ) + Money::to_minor( (float) $item->get_total_tax() )
				&& null === ( new \BulCommerce\Documents\DocumentService() )->sale_record( $order->get_id() ),
		);
	}

	/**
	 * Charge the waiting delivery to the order, after the document that held it back was annulled.
	 *
	 * @throws CourierError when it cannot be charged (no document may be in force, and the delivery
	 *                      line must still be at nothing, or the buyer would pay for it twice).
	 */
	public static function charge_folded_due( \WC_Order $order ): int {
		$due = self::folded_due( $order );
		if ( ! $due ) {
			throw CourierError::config( __( 'This order has no delivery waiting to be charged.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( ! $due['chargeable'] ) {
			throw CourierError::config( __( 'The delivery cannot be charged now: annul the document in force first, and check that the delivery line is still at nothing.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$item = self::folded_line( $order, $due['courier'] );
		if ( ! $item instanceof \WC_Order_Item_Shipping ) {
			throw CourierError::config( __( 'The order has no delivery line of this courier to charge it on.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		self::write_folded_delivery( $order, $item, $due['courier'], $due['gross_minor'] );
		$order->save();
		return $due['gross_minor'];
	}

	/**
	 * Write the courier's own price, VAT included, onto the order's delivery line, split exactly as
	 * the checkout splits it.
	 */
	private static function write_folded_delivery( \WC_Order $order, \WC_Order_Item_Shipping $item, string $courier_id, int $gross ): void {
		$amount = (float) Money::to_decimal( $gross );
		$taxes  = array();
		if ( wc_tax_enabled() ) {
			// The courier's price has the VAT in it, as at the checkout, so the tax is split out of it.
			$rates = \WC_Tax::find_shipping_rates(
				array(
					'country'  => $order->get_shipping_country() ?: $order->get_billing_country(),
					'state'    => $order->get_shipping_state() ?: $order->get_billing_state(),
					'postcode' => $order->get_shipping_postcode() ?: $order->get_billing_postcode(),
					'city'     => $order->get_shipping_city() ?: $order->get_billing_city(),
				)
			);
			$taxes = \WC_Tax::calc_inclusive_tax( $amount, $rates );
		}
		$item->set_total( (string) round( $amount - array_sum( $taxes ), wc_get_price_decimals() ) );
		$item->set_taxes( array( 'total' => $taxes ) );
		// The checkout recorded that the buyer pays the courier directly; from here they do not, they pay
		// the shop with the cash on delivery. Everything that asks later - the payer of the next waybill
		// above all - reads this line, and leaving it at "yes" made a waybill made again after a
		// cancellation ask the courier to collect the delivery a second time, at the door, on top of a
		// cash on delivery that already held it.
		$item->update_meta_data( '_bulcom_receiver_pays', 'no' );
		$item->save();
		// The tax of this one line, into the order's tax lines; then the totals are summed from the lines.
		// Not calculate_totals( true ): that would price every other line again, against today's rates
		// rather than the ones the order was placed with.
		$order->update_taxes();
		$order->calculate_totals( false );
		$order->delete_meta_data( self::FOLDED_DUE_META );
		$order->add_order_note(
			sprintf(
				/* translators: 1: courier, 2: amount with currency */
				__( '[BulCommerce] %1$s collects the delivery with the cash on delivery, so it was added to the order: %2$s.', 'bulcommerce' ),
				CourierProfiles::get( $courier_id )->name(),
				(string) Money::to_decimal( $gross ) . ' ' . $order->get_currency()
			)
		);
	}

	/** What the courier settings ask for once a waybill exists: an order status, a courier visit. */
	private function after_create( \WC_Order $order, Waybill $waybill, ShipmentRequest $request, CourierInterface $courier ): void {
		$profile = CourierProfiles::get( $waybill->courier );
		$status  = $profile->get( 'status_after_waybill' );
		if ( '' !== $status && ! $order->has_status( array( $status, 'completed', 'cancelled', 'refunded', 'failed' ) ) ) {
			$order->update_status( $status, __( '[BulCommerce] Status changed after the waybill was created.', 'bulcommerce' ) );
		}
		if ( $courier instanceof RequestsCourier && $profile->yes( 'auto_courier_request' ) && '' === $request->origin['office_code'] ) {
			try {
				$this->request_courier( $order, $request );
			} catch ( \Throwable $e ) {
				/* translators: %s: error */
				Alerts::raise( sprintf( __( 'The waybill was created, but the courier could not be requested: %s Request it from the order.', 'bulcommerce' ), $e->getMessage() ), $order );
			}
		}
	}

	/**
	 * Ask the courier to collect the order's waybill from the sender address, in the time window of
	 * the courier settings on the next possible working day.
	 *
	 * @return array{id:string,from:string,to:string,warning:string}
	 * @throws CourierError
	 */
	public function request_courier( \WC_Order $order, ?ShipmentRequest $request = null ): array {
		$waybill = self::active( $order );
		if ( ! $waybill ) {
			throw CourierError::config( __( 'The order has no active waybill.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$courier = CourierProfiles::courier( $waybill->courier );
		if ( ! $courier instanceof RequestsCourier ) {
			throw CourierError::config( __( 'A courier cannot be requested for this courier from here.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( ! $request ) {
			$delivery = Delivery::from_order( $order );
			if ( ! $delivery ) {
				throw CourierError::config( __( 'The order has no courier delivery details (office or address).', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			$request = $this->request_for( $order, $delivery );
		}
		if ( '' !== $request->origin['office_code'] ) {
			throw CourierError::config( __( 'A courier is requested only when parcels are collected from your address; from an office you hand them in yourself.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$profile      = CourierProfiles::get( $waybill->courier );
		[ $from, $to ] = self::pickup_window( $profile->get( 'courier_from' ), $profile->get( 'courier_to' ), current_datetime() );
		$result       = $courier->request_courier( $request, $waybill->parcel_numbers(), $from, $to );
		$stored       = array(
			'id'      => $result['id'],
			'from'    => $from->format( 'Y-m-d H:i' ),
			'to'      => $to->format( 'Y-m-d H:i' ),
			'warning' => $result['warning'],
			'waybill' => $waybill->number,
		);
		$order->update_meta_data( self::COURIER_META, $stored );
		$order->add_order_note(
			sprintf(
				/* translators: 1: request number, 2: date, 3: from, 4: to */
				__( '[BulCommerce] Courier requested (№ %1$s) for %2$s, %3$s-%4$s.', 'bulcommerce' ),
				$result['id'],
				$from->format( 'd.m.Y' ),
				$from->format( 'H:i' ),
				$to->format( 'H:i' )
			) . ( '' !== $result['warning'] ? ' ' . $result['warning'] : '' )
		);
		$order->save();
		return $stored;
	}

	/** @return array{id:string,from:string,to:string,warning:string,waybill:string}|null the courier request of the active waybill */
	public static function courier_request( \WC_Order $order ): ?array {
		$data    = $order->get_meta( self::COURIER_META );
		$waybill = self::active( $order );
		return is_array( $data ) && $waybill && ( $data['waybill'] ?? '' ) === $waybill->number ? $data : null;
	}

	/**
	 * The next pickup window: today when there is still at least an hour of it left (starting no sooner than
	 * half an hour from now), otherwise the next working day (Monday to Friday).
	 *
	 * @return array{0:\DateTimeImmutable,1:\DateTimeImmutable}
	 */
	public static function pickup_window( string $from, string $to, \DateTimeImmutable $now ): array {
		$from = preg_match( '/^\d{2}:\d{2}$/', $from ) ? $from : '10:00';
		$to   = preg_match( '/^\d{2}:\d{2}$/', $to ) ? $to : '17:30';
		$day  = $now->setTime( 0, 0 );
		for ( $i = 0; $i < 8; $i++, $day = $day->modify( '+1 day' ) ) {
			if ( (int) $day->format( 'N' ) > 5 ) {
				continue;
			}
			$start = $day->modify( $from );
			$end   = $day->modify( $to );
			if ( 0 === $i ) {
				// Quarter hours, at least 30 minutes from now.
				$soonest = $now->modify( '+30 minutes' );
				$soonest = $soonest->setTime( (int) $soonest->format( 'H' ), (int) ( ceil( (int) $soonest->format( 'i' ) / 15 ) * 15 ) );
				$start   = max( $start, $soonest );
				if ( $end->getTimestamp() - $start->getTimestamp() < 3600 ) {
					continue;
				}
			}
			return array( $start, $end );
		}
		return array( $now->modify( 'next monday' )->modify( $from ), $now->modify( 'next monday' )->modify( $to ) );
	}

	public function cancel( \WC_Order $order ): CancelOutcome {
		$waybill = self::active( $order );
		if ( ! $waybill ) {
			return CancelOutcome::refused( __( 'The order has no active waybill.', 'bulcommerce' ) );
		}
		try {
			$courier = CourierProfiles::courier( $waybill->courier );
			if ( $courier instanceof CancelsParcels && count( $waybill->parcel_numbers() ) > 1 ) {
				// Every parcel is cancelled; the waybill counts as cancelled only when all are.
				$outcome = CancelOutcome::confirmed();
				foreach ( $waybill->parcel_numbers() as $parcel ) {
					$one = $courier->cancel( $parcel );
					if ( ! $one->is_confirmed() && $outcome->is_confirmed() ) {
						$outcome = $one;
					}
				}
			} else {
				$outcome = $courier->cancel( $waybill->number );
			}
		} catch ( CourierError $e ) {
			$outcome = CancelOutcome::failed( $e->getMessage() );
		}

		if ( $outcome->is_confirmed() ) {
			$this->archive( $order, $waybill, 'cancelled' );
			$order->add_order_note( sprintf( /* translators: %s: waybill number */ __( '[BulCommerce] Waybill %s cancelled; the courier confirmed.', 'bulcommerce' ), $waybill->number ) );
			$order->save();
			return $outcome;
		}

		if ( CancelOutcome::ACCEPTED === $outcome->result ) {
			// The courier has the request and will carry it out. The waybill stays until it says so, but
			// this is not something gone wrong: a note on the order, not an alert, and nothing for the
			// merchant to do except let the next status check see it.
			$order->add_order_note(
				sprintf(
					/* translators: 1: waybill number, 2: what the courier said */
					__( '[BulCommerce] The courier has the request to cancel waybill %1$s and will carry it out. It stays on the order until the courier confirms it, which the next status check records. %2$s', 'bulcommerce' ),
					$waybill->number,
					$outcome->message
				)
			);
			$order->save();
			return $outcome;
		}

		$message = match ( $outcome->result ) {
			CancelOutcome::REFUSED => sprintf( /* translators: 1: number, 2: reason */ __( 'The courier refused to cancel waybill %1$s: %2$s', 'bulcommerce' ), $waybill->number, $outcome->message ),
			CancelOutcome::FAILED  => sprintf( /* translators: 1: number, 2: reason */ __( 'Waybill %1$s was NOT cancelled - the courier could not be reached: %2$s', 'bulcommerce' ), $waybill->number, $outcome->message ),
			default                => sprintf( /* translators: 1: number, 2: reason */ __( 'Waybill %1$s may not be cancelled - the courier\'s answer was not a confirmation: %2$s', 'bulcommerce' ), $waybill->number, $outcome->message ),
		};
		Alerts::raise( $message . ' ' . __( 'The waybill is still recorded on the order.', 'bulcommerce' ), $order );
		return $outcome;
	}

	/** Drop the waybill from the order without cancelling it at the courier (explicit merchant decision). */
	/**
	 * The numbers of the orders this waybill is already on, in whichever shop they are, except one.
	 *
	 * A waybill number belongs to one order. Which orders exist, though, depends on which carts the
	 * shop runs: asked of WooCommerce alone, the check let the same number be attached to a WooCommerce
	 * order and to a FluentCart one at the same time, and then two orders claimed one parcel - the
	 * tracking, the cash-on-delivery report and the courier's own invoice all disagreeing afterwards.
	 *
	 * @param string $except_shop Store::WOO or Store::FLUENT: the shop of the order being worked on
	 * @return string[] order numbers, as each shop numbers its own
	 */
	public static function order_numbers_with_waybill( string $courier, string $number, string $except_shop = '', int $except_id = 0 ): array {
		$out = array();
		foreach ( self::orders_by_waybill( $courier, $number ) as $order ) {
			if ( Store::WOO !== $except_shop || $order->get_id() !== $except_id ) {
				$out[] = (string) $order->get_order_number();
			}
		}
		if ( Store::has_fluent() ) {
			foreach ( \BulCommerce\FluentCart\Shipment::orders_by_waybill( $courier, $number ) as $order ) {
				if ( Store::FLUENT !== $except_shop || $order->get_id() !== $except_id ) {
					$out[] = $order->get_order_number();
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Orders whose active waybill this is (normally one).
	 *
	 * @return \WC_Order[]
	 */
	public static function orders_by_waybill( string $courier, string $number ): array {
		// WooCommerce orders are what this looks through, and one caller is a courier's webhook: a public
		// address that a shop without WooCommerce would answer with a fatal error instead of "not mine".
		if ( ! \BulCommerce\Store::has_woo() ) {
			return array();
		}
		$found  = array();
		$orders = array();
		foreach ( array( self::NUMBER_META, self::PARCEL_META ) as $key ) {
			foreach ( wc_get_orders(
				array(
					'limit'      => 5,
					'type'       => 'shop_order',
					'meta_key'   => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one indexed lookup.
					'meta_value' => $courier . ':' . $number, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one indexed lookup.
				)
			) as $order ) {
				$orders[ $order->get_id() ] = $order;
			}
		}
		foreach ( $orders as $order ) {
			$active = self::active( $order );
			if ( $active && $active->courier === $courier && in_array( $number, $active->parcel_numbers(), true ) ) {
				$found[] = $order;
			}
		}
		return $found;
	}

	/**
	 * Give an order that was not placed with one of our delivery methods (an order from before
	 * the plugin, one taken by phone, one of another plugin) a courier delivery, so a waybill can
	 * be created for it here. The locality and street are taken from the order's address; the
	 * office is chosen in the shipment details. The order's shipping line becomes the courier's,
	 * keeping its title and price.
	 *
	 * @throws CourierError
	 */
	public function set_up_delivery( \WC_Order $order, string $courier_id, string $type ): Delivery {
		$profile = CourierProfiles::all()[ $courier_id ] ?? null;
		if ( ! $profile ) {
			throw CourierError::config( __( 'Choose a courier that is installed.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$kinds = array( 'office', 'address' ) + ( $profile->has_lockers() ? array( 2 => 'locker' ) : array() );
		if ( $profile->lockers_only() ) {
			$kinds = array( 'locker', 'address' );
		}
		if ( ! in_array( $type, $kinds, true ) ) {
			throw CourierError::config( __( 'Choose where the parcel is delivered.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( self::active( $order ) ) {
			throw CourierError::config( __( 'This order already has a waybill.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$method_id = 'bulcom_' . $courier_id . '_' . $type;
		if ( ! isset( ShippingModule::methods( array() )[ $method_id ] ) ) {
			throw CourierError::config( __( 'This courier has no such delivery method.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}

		// The locality from the order's delivery address, when the courier knows it.
		$city_name = trim( $order->get_shipping_city() ?: $order->get_billing_city() );
		$post_code = trim( $order->get_shipping_postcode() ?: $order->get_billing_postcode() );
		$city      = null;
		foreach ( array( $post_code, $city_name ) as $text ) {
			if ( '' === $text ) {
				continue;
			}
			foreach ( $profile->nomenclature()->search_cities( $text, 10 ) as $candidate ) {
				$same_name = LocalitySearch::normalize( (string) $candidate['name'] ) === LocalitySearch::normalize( $city_name );
				$same_code = '' !== $post_code && (string) ( $candidate['post_code'] ?? '' ) === $post_code;
				if ( $same_name || ( $same_code && '' === $city_name ) ) {
					$city = $candidate;
					break 2;
				}
			}
		}
		$street = trim( implode( ' ', array_filter( array( $order->get_shipping_address_1() ?: $order->get_billing_address_1(), $order->get_shipping_address_2() ?: $order->get_billing_address_2() ) ) ) );
		// An office the checkout wrote into the address is not the buyer's street.
		$before = Delivery::from_order( $order );
		if ( $before && ShipmentRequest::TO_OFFICE === $before->type && OfficeAddress::is_office_text( (string) ( $order->get_shipping_address_1() ?: $order->get_billing_address_1() ), $before ) ) {
			$street = '';
		}

		// An office written into the address (as other plugins do: "Econt: <office> (…)") is chosen
		// when its name is there: the longest office name of the locality found in the text.
		$office = null;
		if ( 'address' !== $type && $city ) {
			$text = LocalitySearch::normalize( implode( ' ', array( $order->get_shipping_company(), $order->get_shipping_address_1(), $order->get_shipping_address_2(), $order->get_billing_address_1() ) ) );
			foreach ( $profile->nomenclature()->offices_in_city( (int) $city['id'], 'locker' === $type, 'office' === $type ) as $candidate ) {
				$name = LocalitySearch::normalize( (string) $candidate['name'] );
				if ( mb_strlen( $name ) >= 3 && str_contains( $text, $name ) && ( ! $office || mb_strlen( $name ) > mb_strlen( LocalitySearch::normalize( (string) $office['name'] ) ) ) ) {
					$office = $candidate;
				}
			}
		}
		$delivery = new Delivery(
			$courier_id,
			'address' === $type ? ShipmentRequest::TO_ADDRESS : ShipmentRequest::TO_OFFICE,
			(int) ( $city['id'] ?? 0 ),
			(string) ( $city['name'] ?? $city_name ),
			(string) ( $city['post_code'] ?? $post_code ),
			(string) ( $office['code'] ?? '' ),
			(string) ( $office['name'] ?? '' ),
			'address' === $type ? $street : '',
			'BG',
			'',
			array(),
			! empty( $office['is_locker'] )
		);

		// The courier's shipping line: the order's own one taken over, or a new one without a price.
		$item = null;
		foreach ( $order->get_items( 'shipping' ) as $line ) {
			$item = $line;
			break;
		}
		if ( ! $item instanceof \WC_Order_Item_Shipping ) {
			$item = new \WC_Order_Item_Shipping();
			$item->set_method_title( $profile->display_name() );
			$item->set_total( '0' );
			$order->add_item( $item );
		}
		$previous = (string) $item->get_method_id();
		$item->set_method_id( $method_id );
		$item->update_meta_data( '_bulcom_courier', $courier_id );
		if ( Money::to_minor( (float) $item->get_total() ) > 0 ) {
			// The buyer already paid for the delivery in the order: the shop pays the courier.
			$item->update_meta_data( '_bulcom_receiver_pays', 'no' );
		}
		$item->save();

		$order->update_meta_data( Delivery::ORDER_META, $delivery->to_array() );
		$order->update_meta_data( self::MANUAL_META, 'yes' );
		$order->add_order_note(
			sprintf(
				/* translators: 1: courier, 2: user, 3: previous delivery method */
				__( '[BulCommerce] Courier delivery set up by hand: %1$s, by %2$s (the delivery method was "%3$s").', 'bulcommerce' ),
				$profile->name(),
				wp_get_current_user()->display_name ?: 'system',
				'' !== $previous ? $previous : '-'
			)
		);
		$order->save();
		return $delivery;
	}

	/**
	 * Put a waybill made elsewhere (in the courier's own system, or by an earlier plugin) on
	 * the order, by its number: the courier is asked about it first (unless its status is
	 * known already), so a mistyped number is refused, and from then on it is tracked, shown
	 * and can be cancelled like one made here.
	 * Its label is printed from the courier's system.
	 *
	 * @param int|false $cod_minor the amount the courier collects, when its list gave it
	 * @throws CourierError
	 */
	public function attach( \WC_Order $order, string $courier_id, string $number, ?TrackingStatus $known = null, int|false $cod_minor = false ): Waybill {
		$number  = strtoupper( trim( $number ) );
		$profile = CourierProfiles::all()[ $courier_id ] ?? null;
		if ( ! $profile ) {
			throw CourierError::config( __( 'Choose a courier that is installed.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( ! preg_match( '/^[A-Z0-9-]{4,40}$/', $number ) ) {
			throw CourierError::config( __( 'Enter the waybill number as the courier gave it (letters, digits and dashes).', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( self::active( $order ) ) {
			throw CourierError::config( __( 'This order already has a waybill. Cancel or remove it first.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$elsewhere = self::order_numbers_with_waybill( $courier_id, $number, Store::WOO, $order->get_id() );
		if ( $elsewhere ) {
			/* translators: %s: order number */
			throw CourierError::config( sprintf( __( 'This waybill is already on order #%s.', 'bulcommerce' ), reset( $elsewhere ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}

		// The status the courier gave when it listed or tracked the number already, or asked now.
		$result = $known ?? ( $profile->courier()->track( array( $number ) )[ $number ] ?? null );
		if ( ! $result instanceof TrackingStatus ) {
			$reason = $result instanceof CourierError ? ' ' . $result->getMessage() : '';
			/* translators: 1: courier, 2: waybill number */
			throw CourierError::refused( sprintf( __( '%1$s does not know waybill %2$s. Check the number.', 'bulcommerce' ), $profile->name(), $number ) . $reason ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}

		if ( TrackingStatus::CANCELLED === $result->state ) {
			/* translators: 1: waybill number, 2: courier */
			throw CourierError::refused( sprintf( __( 'Waybill %1$s is cancelled at %2$s: it cannot be the delivery of this order.', 'bulcommerce' ), $number, $profile->name() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}

		$waybill = new Waybill( $courier_id, $number, '', null, '', gmdate( 'Y-m-d H:i:s' ), $result, array(), 'attached' );
		$order->delete_meta_data( ShippingCosts::PAYER_META ); // made elsewhere: who pays is not known here
		$order->delete_meta_data( CodLedger::SETTLED_META ); // a payout marked for an earlier waybill is not this one's
		\BulCommerce\Admin\DashboardData::forget();
		if ( false !== $cod_minor ) {
			$order->update_meta_data( self::COD_META, max( 0, $cod_minor ) ); // what the courier collects, as its list says
		}
		$order->update_meta_data( self::META, $waybill->to_array() );
		$order->update_meta_data( self::NUMBER_META, $courier_id . ':' . $number );
		if ( $result->is_final() ) {
			$order->delete_meta_data( self::OPEN_META ); // delivered or returned already: nothing left to track
		} else {
			$order->update_meta_data( self::OPEN_META, 'yes' );
		}
		$order->delete_meta_data( self::UNCERTAIN_META );
		$order->add_order_note(
			sprintf(
				/* translators: 1: courier, 2: waybill number, 3: user */
				__( '[BulCommerce] %1$s waybill %2$s added by hand by %3$s.', 'bulcommerce' ),
				$profile->name(),
				$number,
				wp_get_current_user()->display_name ?: 'system'
			)
		);
		$order->save();
		return $waybill;
	}

	/**
	 * Waybills of the courier's account sent to this order's buyer: the receiver's phone is the
	 * same line, the waybill was made from a day before the order to ten days after it, and it
	 * is neither cancelled at the courier nor on another order. "amount_ok" says whether the
	 * amount to collect is the order's (for cash on delivery) or nothing (for a paid order);
	 * those come first. The account's list is kept for a while, so a screen of orders asks the
	 * courier once, and a courier that failed is not asked again for a few minutes.
	 *
	 * @return array<int,array{number:string,phone:string,cod_minor:?int,created:int,status:string,amount_ok:bool,tracking:?TrackingStatus}>
	 * @throws CourierError
	 */
	public function find_at_courier( \WC_Order $order, string $courier_id ): array {
		$profile = CourierProfiles::all()[ $courier_id ] ?? null;
		$courier = $profile?->courier();
		if ( ! $courier instanceof ListsShipments || ! $profile->has_credentials() ) {
			return array();
		}
		$phone = self::phone_key( $order->get_billing_phone() ?: $order->get_shipping_phone() );
		if ( '' === $phone ) {
			return array();
		}
		$created = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time();
		$zone    = new \DateTimeZone( 'Europe/Sofia' );
		$from    = ( new \DateTimeImmutable( '@' . ( $created - DAY_IN_SECONDS ) ) )->setTimezone( $zone );
		$to      = ( new \DateTimeImmutable( '@' . min( time(), $created + 10 * DAY_IN_SECONDS ) ) )->setTimezone( $zone );
		$key     = 'bulcom_awb_' . md5( $courier_id . '|' . $profile->environment() . '|' . $from->format( 'Y-m-d' ) . '|' . $to->format( 'Y-m-d' ) );
		$list    = get_transient( $key );
		if ( ! is_array( $list ) ) {
			$failed = get_transient( $key . '_failed' );
			if ( is_string( $failed ) ) {
				throw CourierError::transport( $failed ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			try {
				$list = $courier->shipments_between( $from, $to );
			} catch ( CourierError $e ) {
				set_transient( $key . '_failed', $e->getMessage(), 5 * MINUTE_IN_SECONDS );
				throw $e;
			}
			set_transient( $key, $list, 15 * MINUTE_IN_SECONDS );
		}
		$found = array_values( array_filter( $list, static fn( array $s ) => self::phone_key( (string) $s['phone'] ) === $phone ) );
		// A waybill already on another order is that order's.
		$found = array_values( array_filter( $found, fn( array $s ) => ! self::order_numbers_with_waybill( $courier_id, (string) $s['number'], Store::WOO, $order->get_id() ) ) );
		if ( ! $found ) {
			return array();
		}

		// Their state at the courier, in one request: a cancelled waybill is no one's delivery.
		$statuses = array();
		try {
			$statuses = $courier->track( array_slice( array_column( $found, 'number' ), 0, 20 ) );
		} catch ( CourierError ) {
			$statuses = array(); // the list alone still helps
		}
		$due = 'cod' === $order->get_payment_method() ? Money::to_minor( (float) $order->get_total() ) - Money::to_minor( (float) $order->get_total_refunded() ) : null;
		$out = array();
		foreach ( $found as $shipment ) {
			$tracking = ( $statuses[ $shipment['number'] ] ?? null ) instanceof TrackingStatus ? $statuses[ $shipment['number'] ] : null;
			if ( $tracking && TrackingStatus::CANCELLED === $tracking->state ) {
				continue;
			}
			$out[] = $shipment + array(
				'amount_ok' => null === $due ? null === $shipment['cod_minor'] : ( null !== $shipment['cod_minor'] && abs( $shipment['cod_minor'] - $due ) <= 1 ),
				'tracking'  => $tracking,
			);
		}
		// The matching amount first, then the waybill made closest to the order.
		usort( $out, static fn( array $a, array $b ) => array( ! $a['amount_ok'], abs( $a['created'] - $created ) ) <=> array( ! $b['amount_ok'], abs( $b['created'] - $created ) ) );
		return $out;
	}

	/**
	 * The subscriber number of a phone, without the country code or the leading 0: the same
	 * line however it was written (+359 87…, 0035987…, 087…; 02 … for Sofia landlines too).
	 */
	private static function phone_key( string $phone ): string {
		$digits = (string) preg_replace( '/\D+/', '', $phone );
		if ( str_starts_with( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
		}
		if ( str_starts_with( $digits, '359' ) && strlen( $digits ) >= 10 ) {
			$digits = substr( $digits, 3 );
		}
		$digits = ltrim( $digits, '0' );
		return strlen( $digits ) >= 7 ? $digits : '';
	}

	public function forget( \WC_Order $order ): void {
		$waybill = self::active( $order );
		if ( ! $waybill ) {
			return;
		}
		$this->archive( $order, $waybill, 'forgotten' );
		$order->add_order_note( sprintf( /* translators: 1: number, 2: user */ __( '[BulCommerce] Waybill %1$s removed from the order by %2$s WITHOUT cancelling it at the courier.', 'bulcommerce' ), $waybill->number, wp_get_current_user()->display_name ?: 'system' ) );
		$order->save();
	}

	/**
	 * Refresh statuses of open waybills.
	 *
	 * @param \WC_Order[] $orders
	 * @return array{updated:int,failed:int}
	 */
	public function refresh( array $orders ): array {
		$by_courier = array();
		$parcels    = array(); // order id => its parcel numbers, for couriers that track parcels one by one
		foreach ( $orders as $order ) {
			$waybill = self::active( $order );
			if ( ! $waybill ) {
				continue;
			}
			$by_courier[ $waybill->courier ][ $waybill->number ] = $order;
			if ( count( $waybill->parcel_numbers() ) > 1 ) {
				try {
					if ( CourierProfiles::courier( $waybill->courier ) instanceof CancelsParcels ) {
						$parcels[ $order->get_id() ] = $waybill->parcel_numbers();
					}
				} catch ( \Throwable ) {
					unset( $parcels[ $order->get_id() ] );
				}
			}
		}
		$updated = 0;
		$failed  = 0;
		foreach ( $by_courier as $courier_id => $orders_by_number ) {
			foreach ( array_chunk( $orders_by_number, 50, true ) as $chunk ) {
				try {
					$numbers = array_map( 'strval', array_keys( $chunk ) );
					foreach ( $chunk as $order ) {
						$numbers = array_merge( $numbers, $parcels[ $order->get_id() ] ?? array() );
					}
					$results = CourierProfiles::courier( $courier_id )->track( array_values( array_unique( $numbers ) ) );
				} catch ( CourierError $e ) {
					$failed += count( $chunk );
					Alerts::count_failure( 'track-' . $courier_id, sprintf( /* translators: %s: error */ __( 'Shipment statuses cannot be checked repeatedly: %s', 'bulcommerce' ), $e->getMessage() ) );
					foreach ( $chunk as $order ) {
						$this->track_failed( $order, $e->getMessage(), false );
					}
					continue;
				}
				foreach ( $chunk as $number => $order ) {
					$result = isset( $parcels[ $order->get_id() ] )
						? self::combined_status( array_map( static fn( $p ) => $results[ (string) $p ] ?? null, $parcels[ $order->get_id() ] ) )
						: ( $results[ (string) $number ] ?? null );
					if ( $result instanceof TrackingStatus ) {
						try {
							// Isolate each order: a status transition can fire third-party listeners that throw;
							// one bad order must not abort the whole cron/webhook run and skip every later courier.
							$this->apply_status( $order, $result );
							++$updated;
						} catch ( \Throwable $e ) {
							++$failed;
							if ( function_exists( 'wc_get_logger' ) ) {
								wc_get_logger()->error( sprintf( 'BulCommerce: applying the courier status to order #%d failed: %s', $order->get_id(), $e->getMessage() ), array( 'source' => 'bulcommerce' ) );
							}
						}
					} else {
						$this->track_failed( $order, $result instanceof CourierError ? $result->getMessage() : 'no status', true );
						++$failed;
					}
				}
			}
		}
		return array(
			'updated' => $updated,
			'failed'  => $failed,
		);
	}

	/**
	 * One state for several parcels: a problem or a return of any parcel shows; delivered only
	 * when every parcel is; otherwise the least advanced parcel.
	 *
	 * @param array<int,TrackingStatus|CourierError|null> $results
	 * @return TrackingStatus|CourierError|null
	 */
	public static function combined_status( array $results ) {
		$states = array_values( array_filter( $results, static fn( $r ) => $r instanceof TrackingStatus ) );
		if ( count( $states ) !== count( $results ) ) {
			foreach ( $results as $result ) {
				if ( ! $result instanceof TrackingStatus ) {
					return $result; // a parcel without a status: not yet known for the waybill
				}
			}
		}
		foreach ( array( TrackingStatus::PROBLEM, TrackingStatus::RETURNING, TrackingStatus::RETURNED, TrackingStatus::CANCELLED ) as $state ) {
			foreach ( $states as $status ) {
				if ( $state === $status->state ) {
					return $status;
				}
			}
		}
		// Least advanced first: an order with several parcels is only as far along as its slowest one.
		$order = array( TrackingStatus::UNKNOWN, TrackingStatus::PREPARED, TrackingStatus::IN_TRANSIT, TrackingStatus::WAITING, TrackingStatus::DELIVERED );
		usort( $states, static fn( $a, $b ) => (int) array_search( $a->state, $order, true ) <=> (int) array_search( $b->state, $order, true ) );
		return $states[0] ?? null;
	}

	/**
	 * Whether this order carries a live waybill that nothing is watching.
	 *
	 * The hourly round only ever looks at orders marked as having an open waybill, and the mark
	 * is written when a waybill is made or attached - never afterwards. So a waybill made before
	 * the mark existed is invisible to the round for good: its parcel is delivered, the courier
	 * knows it, and the order screen goes on saying the waybill was created. Refreshing the order
	 * by hand shows the truth, which is exactly what a merchant reported, on both of his shops.
	 *
	 * Deliberately narrow, because the mark is also absent from waybills that were taken off the
	 * round on purpose, and re-opening those would start the courier calls that were stopped for
	 * a reason. A finished parcel, one the courier has refused to report on for a day, and one
	 * too old to still be moving are all left exactly as they are.
	 */
	public static function should_be_open( \WC_Order $order ): bool {
		if ( '' !== (string) $order->get_meta( self::OPEN_META ) ) {
			return false; // already answered, one way or the other
		}
		$waybill = self::active( $order );
		if ( ! $waybill || $waybill->status?->is_final() ) {
			return false;
		}
		$data = $order->get_meta( self::META );
		if ( is_array( $data ) && (int) ( $data['failures'] ?? 0 ) >= self::MAX_TRACK_FAILURES ) {
			return false; // the courier stopped answering about it, and that was decided already
		}
		$age_days = $waybill->created_at ? ( time() - (int) strtotime( $waybill->created_at . ' UTC' ) ) / DAY_IN_SECONDS : 0;
		return $age_days <= self::MAX_TRACK_AGE_DAYS;
	}

	/** The age past which a parcel is no longer followed, for anything that has to agree with it. */
	public static function track_age_days(): int {
		return self::MAX_TRACK_AGE_DAYS;
	}

	private function track_failed( \WC_Order $order, string $reason, bool $per_waybill ): void {
		$waybill = self::active( $order );
		if ( ! $waybill ) {
			return;
		}
		$data             = $order->get_meta( self::META );
		$data['failures'] = (int) ( $data['failures'] ?? 0 ) + 1;
		$order->update_meta_data( self::META, $data );
		if ( $per_waybill && $data['failures'] >= self::MAX_TRACK_FAILURES ) {
			$order->delete_meta_data( self::OPEN_META );
			Alerts::raise( sprintf( /* translators: 1: number, 2: reason */ __( 'Stopped tracking waybill %1$s: the courier has not returned its status for a day (%2$s). Check it in the courier\'s system.', 'bulcommerce' ), $waybill->number, $reason ), $order );
		}
		$order->save(); // also moves the order to the back of the polling queue
	}

	private function apply_status( \WC_Order $order, TrackingStatus $status ): void {
		$waybill = self::active( $order );
		if ( ! $waybill ) {
			return;
		}
		$previous = $waybill->status?->state;

		// A report that goes back to "prepared" after the parcel moved on (e.g. an answer without
		// any operation) says nothing new: the stored status stays.
		if ( TrackingStatus::PREPARED === $status->state && null !== $previous && ! in_array( $previous, array( TrackingStatus::PREPARED, TrackingStatus::UNKNOWN ), true ) ) {
			$order->save(); // still moves the order to the back of the polling queue
			return;
		}
		if ( '' === trim( $status->courier_text ) ) {
			// No text from the courier: the stored text for the same state, or the state's own name.
			$text   = $previous === $status->state && '' !== (string) $waybill->status?->courier_text ? (string) $waybill->status->courier_text : self::state_label( $status->state );
			$status = new TrackingStatus( $status->state, $text, $status->checked_at, $status->last_event );
		}

		if ( TrackingStatus::CANCELLED === $status->state ) {
			// Cancelled in the courier's own system: the waybill no longer blocks a new one.
			$this->archive( $order, $waybill->with_status( $status ), 'cancelled_at_courier' );
			$order->add_order_note( sprintf( /* translators: 1: number, 2: status */ __( '[BulCommerce] Waybill %1$s was cancelled in the courier\'s system: %2$s', 'bulcommerce' ), $waybill->number, $status->courier_text ) );
			$order->save();
			return;
		}

		$order->update_meta_data( self::META, $waybill->with_status( $status )->to_array() );
		$age_days = $waybill->created_at ? ( time() - (int) strtotime( $waybill->created_at . ' UTC' ) ) / DAY_IN_SECONDS : 0;
		if ( $status->is_final() ) {
			$order->delete_meta_data( self::OPEN_META );
		} elseif ( $age_days > self::MAX_TRACK_AGE_DAYS ) {
			$order->delete_meta_data( self::OPEN_META );
			Alerts::raise( sprintf( /* translators: 1: number, 2: days, 3: status */ __( 'Stopped tracking waybill %1$s after %2$d days without delivery (last status: %3$s).', 'bulcommerce' ), $waybill->number, self::MAX_TRACK_AGE_DAYS, $status->courier_text ), $order );
		}
		if ( $previous !== $status->state ) {
			$order->add_order_note( sprintf( /* translators: 1: number, 2: courier status */ __( '[BulCommerce] Waybill %1$s: %2$s', 'bulcommerce' ), $waybill->number, $status->courier_text ) );
			/**
			 * The courier said something new about this parcel. The buyer's tracking e-mail listens
			 * here, and so does anything else that has to know the moment a parcel moves.
			 *
			 * @param \WC_Order      $order    the order the parcel belongs to
			 * @param Waybill        $waybill  the waybill, carrying the status it had until now
			 * @param TrackingStatus $status   what the courier says now
			 * @param string|null    $previous the state it was in before, null when there was none
			 */
			try {
				do_action( 'bulcommerce_waybill_status_changed', $order, $waybill, $status, $previous );
			} catch ( \Throwable $e ) {
				// The courier's word is the point of this round: a listener that fails must not take the
				// new status down with it. Without this the status was never written and the order never
				// moved to the back of the polling queue, so the same answer was asked for again and again.
				if ( function_exists( 'wc_get_logger' ) ) {
					wc_get_logger()->error( 'bulcommerce_waybill_status_changed listener failed: ' . $e->getMessage(), array( 'source' => 'bulcommerce' ) );
				}
			}
		}
		self::log_status( $order, $status );
		$order->save();

		if ( TrackingStatus::DELIVERED === $status->state && CourierProfiles::get( $waybill->courier )->yes( 'complete_on_delivery' ) ) {
			// Re-read the order before promoting: the cron loads orders in bulk, so this object may be minutes
			// old and an admin may have cancelled/refunded it since — do not resurrect it to completed.
			$fresh = wc_get_order( $order->get_id() );
			if ( $fresh instanceof \WC_Order && $fresh->has_status( 'processing' ) ) {
				$fresh->update_status( 'completed', __( '[BulCommerce] Delivered according to the courier.', 'bulcommerce' ) );
			}
		}
		if ( in_array( $status->state, array( TrackingStatus::RETURNING, TrackingStatus::RETURNED ), true ) && $previous !== $status->state ) {
			Alerts::raise( sprintf( /* translators: 1: number, 2: status */ __( 'Shipment %1$s is being returned: %2$s', 'bulcommerce' ), $waybill->number, $status->courier_text ), $order );
		}
		if ( TrackingStatus::PROBLEM === $status->state && $previous !== $status->state ) {
			Alerts::raise( sprintf( /* translators: 1: number, 2: status */ __( 'Shipment %1$s is reported lost or damaged by the courier: %2$s. Contact the courier.', 'bulcommerce' ), $waybill->number, $status->courier_text ), $order );
		}
	}

	/**
	 * Keep what the courier said, each time it says something new. The couriers' APIs answer with the
	 * parcel's state now, not with its history, so the history is what we have watched happen: every
	 * change of state, text or place, in order, for the buyer's tracking page to show.
	 */
	private static function log_status( \WC_Order $order, TrackingStatus $status ): void {
		$log  = $order->get_meta( self::LOG_META );
		$log  = is_array( $log ) ? $log : array();
		$last = $log ? end( $log ) : null;
		$now  = array(
			'state' => $status->state,
			'text'  => trim( $status->courier_text ),
			'place' => trim( $status->last_event ),
			'at'    => '' !== $status->checked_at ? $status->checked_at : current_time( 'mysql', true ),
		);
		if ( is_array( $last ) && ( $last['state'] ?? '' ) === $now['state'] && ( $last['text'] ?? '' ) === $now['text'] && ( $last['place'] ?? '' ) === $now['place'] ) {
			return; // nothing new to say
		}
		$log[] = $now;
		$order->update_meta_data( self::LOG_META, array_slice( $log, -self::LOG_MAX ) );
	}

	/** A readable name for a tracking state, for couriers that report one without text. */
	public static function state_label( string $state ): string {
		return match ( $state ) {
			TrackingStatus::PREPARED   => __( 'Waybill created', 'bulcommerce' ),
			TrackingStatus::IN_TRANSIT => __( 'On the way', 'bulcommerce' ),
			TrackingStatus::WAITING    => __( 'Waiting to be collected', 'bulcommerce' ),
			TrackingStatus::DELIVERED  => __( 'Delivered to the receiver', 'bulcommerce' ),
			TrackingStatus::RETURNING  => __( 'Being returned to the sender', 'bulcommerce' ),
			TrackingStatus::RETURNED   => __( 'Returned to the sender', 'bulcommerce' ),
			TrackingStatus::CANCELLED  => __( 'Cancelled at the courier', 'bulcommerce' ),
			TrackingStatus::PROBLEM    => __( 'Problem reported by the courier', 'bulcommerce' ),
			default                    => __( 'Status not recognised', 'bulcommerce' ),
		};
	}

	private function archive( \WC_Order $order, Waybill $waybill, string $how ): void {
		$history   = self::history( $order );
		$history[] = $waybill->to_array() + array(
			'ended'    => $how,
			'ended_at' => gmdate( 'Y-m-d H:i:s' ),
			'ended_by' => get_current_user_id(),
			'payer'    => (string) $order->get_meta( ShippingCosts::PAYER_META ),
		);
		$order->update_meta_data( self::HISTORY_META, $history );
		$order->delete_meta_data( self::META );
		$order->delete_meta_data( self::NUMBER_META );
		$order->delete_meta_data( self::PARCEL_META );
		$order->delete_meta_data( self::OPEN_META );
		$order->delete_meta_data( self::LOG_META ); // what the courier said about this parcel; the next waybill starts its own story
		$order->delete_meta_data( ShippingCosts::PAYER_META ); // the next waybill records its own
		$order->delete_meta_data( self::COD_META ); // and its own cash on delivery
		\BulCommerce\Admin\DashboardData::forget();
	}

	/**
	 * The waybill label as PDF bytes, fetched from the courier.
	 *
	 * @throws CourierError
	 */
	public function label_pdf( \WC_Order $order ): string {
		$waybill = self::active( $order );
		if ( ! $waybill ) {
			throw CourierError::config( __( 'The order has no active waybill.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$pdf    = CourierProfiles::courier( $waybill->courier )->label_pdf( $waybill );
		$format = CourierProfiles::get( $waybill->courier )->get( 'label_format' );
		return '' === $format ? $pdf : LabelPage::fit( $pdf, $format );
	}

	/**
	 * Send the order's current shipment details to the courier for its existing waybill.
	 *
	 * @throws CourierError
	 */
	public function update( \WC_Order $order ): Waybill {
		$waybill = self::active( $order );
		if ( ! $waybill ) {
			throw CourierError::config( __( 'The order has no active waybill.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$courier = CourierProfiles::courier( $waybill->courier );
		if ( ! $courier instanceof UpdatesWaybills ) {
			throw CourierError::config( __( 'This courier does not allow changing a waybill. Cancel it and create a new one.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$delivery = Delivery::from_order( $order );
		if ( ! $delivery ) {
			throw CourierError::config( __( 'The order has no courier delivery details (office or address).', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$request = $this->request_for( $order, $delivery );
		// The same cash-on-delivery agreement check as on creation: an update re-sends the whole
		// shipment, so it could otherwise put a COD amount on an agreement that may not carry one.
		$cod_error = CourierProfiles::get( $waybill->courier )->cod_agreement_error( $request );
		if ( '' !== $cod_error ) {
			throw CourierError::config( $cod_error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$updated = $courier->update( $waybill, $request );
		$order->update_meta_data( self::META, $updated->to_array() );
		// The searchable number follows the change. A courier may answer an update with a different
		// shipment number, and leaving the old one behind meant the webhook, the "already on order #x"
		// guard and the waybill search all looked for a number the order no longer had - and the new one
		// could be attached to a second order.
		$order->update_meta_data( self::NUMBER_META, $updated->courier . ':' . $updated->number );
		$order->delete_meta_data( self::PARCEL_META );
		if ( count( $updated->parcel_numbers() ) > 1 ) {
			foreach ( $updated->parcel_numbers() as $parcel ) {
				$order->add_meta_data( self::PARCEL_META, $updated->courier . ':' . $parcel );
			}
		}
		// What the courier was told, as on creation: a folded-in delivery price is collected and is the
		// sender's to pay.
		$folded = CourierProfiles::get( $waybill->courier )->folds_delivery_into_cod( $request );
		$order->update_meta_data( self::COD_META, (int) ( $request->cod_minor ?? 0 ) + ( $folded ? (int) ( $updated->price_minor ?? 0 ) : 0 ) );
		if ( $folded ) {
			self::charge_folded_delivery( $order, $updated );
		}
		$order->update_meta_data( ShippingCosts::PAYER_META, $folded ? ShipmentRequest::PAYER_SENDER : $request->payer );
		\BulCommerce\Admin\DashboardData::forget();
		$order->add_order_note( sprintf( /* translators: 1: courier, 2: waybill number */ __( '[BulCommerce] %1$s waybill %2$s changed.', 'bulcommerce' ), $courier->name(), $updated->number ) );
		$order->save();
		return $updated;
	}

	public static function can_update( \WC_Order $order ): bool {
		$waybill = self::active( $order );
		try {
			return $waybill && CourierProfiles::courier( $waybill->courier ) instanceof UpdatesWaybills;
		} catch ( \Throwable ) {
			return false;
		}
	}

	/**
	 * Build the courier request for an order.
	 *
	 * @throws CourierError
	 */
	public function request_for( \WC_Order $order, Delivery $delivery, bool $preview = false ): ShipmentRequest {
		$profile  = CourierProfiles::get( $delivery->courier );
		$delivery = $profile->refresh_delivery( $order, $delivery );
		$phone   = trim( $order->get_billing_phone() ?: $order->get_shipping_phone() );
		if ( $preview ) {
			// Only to show weight, parcels and payment on the order screen: the receiver may still be incomplete.
			$phone = '' !== $phone ? $phone : (string) $profile->get( 'sender_phone' );
		}
		if ( '' === $phone ) {
			throw CourierError::config( __( 'The order has no phone number; couriers require one for the receiver.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$name = trim( $order->get_formatted_shipping_full_name() ) ?: trim( $order->get_formatted_billing_full_name() );
		$name = '' === $name && $preview ? '-' : $name;
		if ( '' === $name ) {
			throw CourierError::config( __( 'The order has no receiver name.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		// A company order with an invoice ships to the firm: the courier shows the company as the recipient
		// and the person as the contact, so the buyer's accountant can book the delivery as a company
		// expense. Only when a company name was actually given; a private order is unchanged.
		$buyer   = \BulCommerce\Company\BuyerDetails::from_order( $order );
		$company = $buyer->wants_invoice ? trim( $buyer->company_name ) : '';

		$unit     = (string) get_option( 'woocommerce_weight_unit', 'kg' );
		$packages = self::courier_packages( $order, $profile );
		$left     = $packages['lines']; // quantities still to assign, per product (several order lines may share one)
		$weights  = array();
		$items    = array();
		$contents = array(); // what goes with this courier: order line and quantity
		foreach ( $order->get_items() as $item ) {
			/** @var \WC_Order_Item_Product $item */
			$product = $item->get_product();
			if ( $product && ! $product->needs_shipping() ) {
				continue;
			}
			$quantity = max( 0, $item->get_quantity() - abs( (int) $order->get_qty_refunded_for_item( $item->get_id() ) ) );
			$key      = $item->get_variation_id() ?: $item->get_product_id();
			if ( null !== $left ) {
				// Only the parcels sent with this courier (the cart was split into packages).
				$quantity      = min( $quantity, $left[ $key ] ?? 0 );
				$left[ $key ] = ( $left[ $key ] ?? 0 ) - $quantity;
			}
			$weights[ $key ] = $product ? Weight::to_kg( (string) $product->get_weight(), $unit ) : 0.0;
			$items[]         = array(
				'weight'   => $weights[ $key ],
				'quantity' => $quantity,
			);
			if ( $quantity > 0 ) {
				$contents[] = array( $item, $quantity );
			}
		}
		// Weight of each parcel, when the checkout recorded what every package holds.
		$parcel_weights = array();
		foreach ( $packages['parcels'] as $parcel ) {
			$parcel_items = array();
			foreach ( $parcel as $product_id => $qty ) {
				$parcel_items[] = array(
					'weight'   => $weights[ $product_id ] ?? 0.0,
					'quantity' => $qty,
				);
			}
			$parcel_weights[] = Weight::parcel( $parcel_items, $profile->default_item_weight() );
		}

		$outstanding = Money::to_minor( (float) $order->get_total() ) - Money::to_minor( (float) $order->get_total_refunded() );
		$office      = ShipmentRequest::TO_OFFICE === $delivery->type ? $profile->nomenclature()->office( $delivery->office_code ) : null;

		// The merchant's choices for this order (order screen, shipping line "Edit").
		$options = Admin\ShipmentEditor::options( $order );
		$weight  = (float) $options['weight'] > 0 ? (float) $options['weight'] : Weight::parcel( $items, $profile->default_item_weight() );
		$packs   = (int) $options['packs'] >= 1 ? (int) $options['packs'] : $packages['count'];
		$cod     = 'cod' === $order->get_payment_method() && $outstanding > 0 ? $outstanding : null;
		// A cash-on-delivery amount the merchant typed holds only while the amount it replaced
		// still applies: a changed total, refund or payment method brings back the computed one.
		if ( '' !== $options['cod'] && ( '' === $options['cod_base'] || (int) ( $cod ?? 0 ) === (int) $options['cod_base'] ) ) {
			$cod = Money::to_minor( (float) $options['cod'] ) > 0 ? Money::to_minor( (float) $options['cod'] ) : null;
		}
		// The cash the courier collects on delivery (minor units), or null for none. A gift-card, store-credit
		// or deposit integration hooks here to subtract what the buyer already paid, which get_total() does not.
		$cod = apply_filters( 'bulcommerce_cod_amount', $cod, $order );
		$cod = null !== $cod && (int) $cod > 0 ? (int) $cod : null;
		// The courier's own cash-on-delivery ceiling is checked at the checkout, but a merchant-typed amount or
		// an edited total can still exceed it: say so here, in the shop's language, before the courier refuses it.
		$max_cod = $profile->max_cod_minor();
		if ( ! $preview && null !== $max_cod && null !== $cod && $cod >= $max_cod ) { // the ceiling is "below", as at the checkout
			throw CourierError::config( sprintf( /* translators: 1: courier, 2: amount with currency */ __( '%1$s does not collect more than %2$s as cash on delivery. Lower the cash on delivery or choose another payment method.', 'bulcommerce' ), $profile->name(), (string) Money::to_decimal( $max_cod ) . ' ' . $order->get_currency() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		// Who pays the courier is what the checkout charged for, unless the merchant chose otherwise.
		$checkout_payer = self::checkout_payer( $order, $profile );
		if ( '' === $options['payer'] ) {
			$options['payer'] = (string) $checkout_payer;
		}
		// The order charged nothing for the delivery, and not because it was free.
		// Only when the checkout said so: an order without that record may have had free delivery.
		// The effective payer (a merchant override on the order screen wins over what the checkout recorded):
		// if the shop takes over paying the courier, the delivery is no longer added to the buyer's COD.
		$effective_payer = '' !== $options['payer'] ? $options['payer'] : (string) $checkout_payer;
		$options['delivery_unpaid'] = Money::to_minor( (float) $order->get_shipping_total() ) <= 0 && ShipmentRequest::PAYER_RECEIVER === $effective_payer ? 'yes' : 'no';
		$by_parcel = '' === $options['weight'] && $packs === $packages['count'] && count( $parcel_weights ) === $packs && $packs > 1 ? $parcel_weights : array();
		// Auto-split an order too heavy or too large for one box into several parcels on one waybill, the
		// same split the checkout quoted, unless the merchant set a parcel count or the cart was already
		// split into packages.
		$split_pack = null;  // the packaging each split parcel uses, forced below for a split
		$did_split  = false; // the order was auto-split into parcels (not just arrived as several packages)
		// A splitting courier sizes the whole shipment into parcels within its per-parcel limit, so no single
		// parcel is over the limit even when the cart arrived as several packages; a merchant-typed parcel
		// count still wins.
		if ( '' === (string) $options['packs'] && $profile->splits_parcels() ) {
			$products = array();
			foreach ( $contents as [ $line_item, $line_qty ] ) {
				$line_product = $line_item->get_product();
				if ( $line_product ) {
					$products[] = array( $line_product, (float) $line_qty );
				}
			}
			// The same split the checkout quoted: products sized so each box's products plus its own weight
			// stay within the limit (split_products_kg leaves room for the box), the same capacity the
			// checkout used.
			$plan = ParcelSplit::plan( $weight, self::products_volume_cm3( $products ), $profile->split_products_kg(), $profile->box_volume_cm3() );
			if ( $plan['packs'] > 1 ) {
				$packs      = $plan['packs'];
				$by_parcel  = '' === $options['weight'] ? $plan['weights'] : array();
				$did_split  = true;
				// Each split parcel is the largest packaging (its box and its weight), the box the checkout
				// priced; it is forced below over any box the merchant chose, so quote and waybill match.
				$split_pack = $profile->largest_packaging();
			}
		}

		// Parcel description, invoice number and box size from the courier settings, unless chosen for this order.
		// The sale document is read once and only when something asks for it: the parcel description, or a
		// courier set to put its number on the waybill.
		$sale = 'invoice' === $profile->get( 'description_content' ) || 'document' === $profile->get( 'ref1_content' )
			? ( new \BulCommerce\Documents\DocumentRepository() )->latest_sale_record( $order->get_id() )
			: null;
		// What the courier calls the invoice number is the invoice itself; the reference on the waybill is
		// whichever document the sale got - an invoice for a company, a sales document for everyone else.
		$options['document_number'] = $sale ? $sale->formatted_number() : '';
		$invoice                    = $sale && \BulCommerce\Documents\DocumentType::INVOICE === $sale->type ? $sale : null;
		if ( '' === trim( $options['description'] ) ) {
			$described = match ( $profile->get( 'description_content' ) ) {
				'products' => self::products_text( $contents, $profile->yes( 'variant_attributes' ) ),
				'invoice'  => $invoice ? 'Фактура № ' . $invoice->formatted_number() : '',
				default    => '',
			};
			$options['description'] = '' !== $described ? $described : $options['description'];
		}
		if ( $invoice && '' === $options['invoice'] ) {
			$options['invoice'] = $invoice->formatted_number() . '/' . gmdate( 'd.m.Y', (int) strtotime( substr( $invoice->issued_at, 0, 10 ) . ' 00:00:00 UTC' ) );
		}
		// What the parcel holds, line by line, for a courier that asks for a packing list.
		$options['packing_items'] = array();
		foreach ( $contents as [ $line, $quantity ] ) {
			$product                    = $line->get_product();
			$options['packing_items'][] = array(
				'name'       => $line->get_name(),
				'sku'        => $product ? ( (string) $product->get_sku() ?: (string) $product->get_id() ) : (string) $line->get_id(),
				'quantity'   => (int) ceil( $quantity ),
				// What this line costs the buyer for the quantity sent (with VAT, after discounts).
				'line_minor' => $line->get_quantity() > 0 ? (int) round( Money::to_minor( (float) $line->get_total() + (float) $line->get_total_tax() ) * $quantity / $line->get_quantity() ) : 0,
				'weight_kg'  => $weights[ $line->get_variation_id() ?: $line->get_product_id() ] ?? 0.0,
			);
		}
		if ( null !== $cod && $profile->supports( 'cod_receipt' ) && $profile->yes( 'cod_fiscal_receipt' ) ) {
			$options['cod_items'] = self::receipt_items( $order, $cod );
		}
		// The packaging chosen for the order: its size unless one was typed, its own weight added to the products'.
		// For a split, every parcel is the largest packaging; otherwise the one the merchant chose for the order.
		$packaging = $split_pack ?? Packaging::find( $profile->packagings(), (string) $options['packaging'] );
		if ( $packaging ) {
			// A split forces the box over anything chosen or typed (each parcel is that box), matching the
			// checkout quote; otherwise the chosen packaging fills the size only when none was typed.
			if ( null !== $split_pack || '' === $options['length'] . $options['width'] . $options['height'] ) {
				[ $options['length'], $options['width'], $options['height'] ] = array( (string) $packaging['l'], (string) $packaging['w'], (string) $packaging['h'] );
			}
			if ( '' === $options['weight'] && $packaging['tare'] > 0 ) {
				$weight   += $packaging['tare'] * max( 1, $packs );
				$by_parcel = array_map( static fn( float $kg ): float => $kg + $packaging['tare'], $by_parcel );
			}
		}
		if ( $profile->supports( 'dimensions' ) && '' === $options['length'] . $options['width'] . $options['height'] ) {
			// Calculated from the products, otherwise the default box of the courier settings. A split parcel
			// is one box, not the whole order, so its box is never the order's calculated box (the checkout
			// used the default box for a split without a packaging too).
			$box     = ! $did_split && $profile->yes( 'auto_dimensions' ) ? self::box( $contents ) : null;
			$default = array_map( static fn( $key ) => (float) str_replace( ',', '.', $profile->get( $key ) ), array( 'default_length', 'default_width', 'default_height' ) );
			$box     = $box ?? ( min( $default ) > 0 ? $default : null );
			if ( $box ) {
				[ $options['length'], $options['width'], $options['height'] ] = array_map( 'strval', $box );
			}
		}

		// Receiver pays a fixed part of the courier fee (the shop covers the rest): the buyer pays exactly
		// what the checkout quoted, so the courier collects that from them and bills us the difference.
		if ( 'receiver_fixed' === $profile->get( 'payer' ) && ShipmentRequest::PAYER_SENDER !== (string) ( $options['payer'] ?? '' ) ) {
			foreach ( $order->get_items( 'shipping' ) as $ship ) {
				$fixed = Money::to_minor( (float) $ship->get_meta( '_bulcom_courier_fee' ) );
				if ( $fixed > 0 ) {
					$options['receiver_fixed_minor'] = $fixed;
					break;
				}
			}
		}

		return $profile->request(
			array(
				'name'    => $name,
				'phone'   => $phone,
				'email'   => (string) $order->get_billing_email(),
				'company' => $company,
			),
			$delivery->type,
			$delivery->office_code,
			$profile->delivery_address( $delivery ),
			$weight,
			$cod,
			self::goods_value( $order, $contents ),
			$order->get_currency(),
			(string) $order->get_order_number(),
			$delivery->is_locker || ! empty( $office['is_locker'] ),
			count( self::history( $order ) ) + 1, // a new waybill after a cancelled or removed one
			$packs,
			$by_parcel,
			$options
		);
	}

	/**
	 * The order's lines with their VAT for a receipt the courier issues for the cash on delivery;
	 * none when they do not add up to exactly that amount (e.g. a partly refunded order).
	 *
	 * @return array<int,array{name:string,rate_bp:int,net_minor:int,gross_minor:int}>
	 */
	public static function receipt_items( \WC_Order $order, int $cod_minor ): array {
		try {
			$input  = ( new \BulCommerce\Documents\OrderLines() )->for_order( $order );
			$totals = ( new \BulCommerce\Vat\TotalsCalculator() )->calculate( $input['lines'], $input['authoritative_vat'] );
		} catch ( \Throwable $e ) {
			// No VAT breakdown on the courier receipt when the lines don't reconcile (a partial refund).
			// Log it so a genuine calculator bug is not indistinguishable from that expected case.
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->debug(
					sprintf( 'BulCommerce: no COD receipt VAT breakdown for order #%d: %s', $order->get_id(), $e->getMessage() ),
					array( 'source' => 'bulcommerce' )
				);
			}
			return array();
		}
		$items = array();
		foreach ( $totals->lines as $line ) {
			if ( (int) $line['gross_minor'] > 0 ) {
				$items[] = array(
					'name'        => (string) $line['name'],
					'rate_bp'     => (int) $line['rate_bp'],
					'net_minor'   => (int) $line['net_minor'],
					'gross_minor' => (int) $line['gross_minor'],
				);
			}
		}
		$sum = array_sum( array_column( $items, 'gross_minor' ) );
		if ( $items && $sum !== $cod_minor && function_exists( 'wc_get_logger' ) ) {
			// The lines reconciled but do not add up to the cash collected (e.g. per-line vs order-level tax
			// rounding, or shipping added to the cash on delivery): omit the receipt rather than send a wrong
			// one, but log it plainly so a genuine mismatch is not mistaken for the expected partial-refund case.
			wc_get_logger()->warning(
				sprintf( 'BulCommerce: COD receipt lines (%d) do not match the cash on delivery (%d) for order #%d; no VAT breakdown sent.', $sum, $cod_minor, $order->get_id() ),
				array( 'source' => 'bulcommerce' )
			);
		}
		return $sum === $cod_minor ? $items : array();
	}

	/**
	 * The products going with the courier as a parcel description: "Name ×2, Other (Size: M)".
	 *
	 * @param array<int,array{0:\WC_Order_Item_Product,1:float|int}> $contents
	 */
	public static function products_text( array $contents, bool $variant_details ): string {
		$parts = array();
		foreach ( $contents as [ $item, $quantity ] ) {
			$name = trim( wp_strip_all_tags( $item->get_name() ) );
			if ( $variant_details ) {
				$details = array();
				foreach ( $item->get_formatted_meta_data( '_', true ) as $meta ) {
					$value = trim( wp_strip_all_tags( (string) $meta->display_value ) );
					if ( '' !== $value && ! str_contains( mb_strtolower( $name ), mb_strtolower( $value ) ) ) {
						$details[] = trim( wp_strip_all_tags( (string) $meta->display_key ) ) . ': ' . $value;
					}
				}
				$name .= $details ? ' (' . implode( ', ', $details ) . ')' : '';
			}
			$parts[] = $name . ( $quantity > 1 ? ' ×' . ( floor( $quantity ) == $quantity ? (int) $quantity : $quantity ) : '' ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- whole quantities without decimals.
		}
		return implode( ', ', $parts );
	}

	/**
	 * Outer size in cm of the products side by side and stacked: the longest and widest
	 * product, the heights added up. Null when a product has no dimensions.
	 *
	 * @param array<int,array{0:\WC_Order_Item_Product,1:float|int}> $contents
	 * @return array{0:float,1:float,2:float}|null
	 */
	public static function box( array $contents ): ?array {
		$products = array();
		foreach ( $contents as [ $item, $quantity ] ) {
			$products[] = array( $item->get_product(), (float) $quantity );
		}
		return self::box_from_products( $products );
	}

	/**
	 * The parcel box (length, width, height in cm) for products laid side by side and stacked, or null
	 * unless every product has all three dimensions. Shared by the waybill (order items) and the
	 * checkout quote (cart products), so both price the same box.
	 *
	 * @param array<int,array{0:?\WC_Product,1:float}> $products product and quantity
	 * @return array{0:float,1:float,2:float}|null
	 */
	/** The cm-per-unit factor for the store's dimension unit (cm = 1). */
	private static function dimension_factor(): float {
		return match ( (string) get_option( 'woocommerce_dimension_unit', 'cm' ) ) {
			'm'  => 100.0,
			'mm' => 0.1,
			'in' => 2.54,
			'yd' => 91.44,
			default => 1.0,
		};
	}

	/**
	 * The total volume of the products in cm3 (each product's box times its quantity), for deciding how
	 * many parcels an order needs. Products without all three dimensions add nothing, so the count then
	 * rests on weight alone.
	 *
	 * @param array<int,array{0:?\WC_Product,1:float}> $products product and quantity
	 */
	public static function products_volume_cm3( array $products ): float {
		$factor = self::dimension_factor();
		$total  = 0.0;
		foreach ( $products as [ $product, $quantity ] ) {
			$sizes = $product ? array_map( static fn( $v ) => (float) str_replace( ',', '.', (string) $v ) * $factor, array( $product->get_length(), $product->get_width(), $product->get_height() ) ) : array();
			if ( 3 === count( array_filter( $sizes, static fn( $v ) => $v > 0 ) ) ) {
				$total += $sizes[0] * $sizes[1] * $sizes[2] * max( 0.0, (float) $quantity );
			}
		}
		return $total;
	}

	public static function box_from_products( array $products ): ?array {
		$factor = self::dimension_factor();
		$length = 0.0;
		$width  = 0.0;
		$height = 0.0;
		foreach ( $products as [ $product, $quantity ] ) {
			$sizes = $product ? array_map( static fn( $v ) => (float) str_replace( ',', '.', (string) $v ) * $factor, array( $product->get_length(), $product->get_width(), $product->get_height() ) ) : array();
			if ( 3 !== count( array_filter( $sizes, static fn( $v ) => $v > 0 ) ) ) {
				return null;
			}
			rsort( $sizes );
			$length  = max( $length, $sizes[0] );
			$width   = max( $width, $sizes[1] );
			$height += $sizes[2] * $quantity;
		}
		return $length > 0 ? array( round( $length, 1 ), round( $width, 1 ), round( $height, 1 ) ) : null;
	}

	/**
	 * Value of the goods in the parcel as the buyer paid for them: with VAT, after discounts,
	 * without delivery, for the quantities sent (refunds, other couriers' parcels and items
	 * that are not shipped left out).
	 *
	 * @param array<int,array{0:\WC_Order_Item_Product,1:float}>|null $contents order line and quantity sent
	 */
	public static function goods_value( \WC_Order $order, ?array $contents = null ): int {
		$total = 0;
		if ( null === $contents ) {
			$contents = array();
			foreach ( $order->get_items() as $item ) {
				if ( $item instanceof \WC_Order_Item_Product ) {
					$contents[] = array( $item, (float) $item->get_quantity() );
				}
			}
		}
		foreach ( $contents as [ $item, $quantity ] ) {
			if ( $item->get_quantity() > 0 ) {
				$total += (int) round( Money::to_minor( (float) $item->get_total() + (float) $item->get_total_tax() ) * $quantity / $item->get_quantity() );
			}
		}
		return $total;
	}

	/**
	 * Who pays the courier according to the order's checkout: "receiver" when the buyer was
	 * told to pay the courier on delivery, "sender" when the price was in the order or the
	 * delivery was free; null for orders without that record.
	 */
	public static function checkout_payer( \WC_Order $order, CourierProfile $profile ): ?string {
		foreach ( $order->get_items( 'shipping' ) as $shipping ) {
			if ( $profile->id() !== (string) $shipping->get_meta( '_bulcom_courier' ) ) {
				continue;
			}
			$recorded = (string) $shipping->get_meta( '_bulcom_receiver_pays' );
			if ( '' !== $recorded ) {
				return 'yes' === $recorded ? ShipmentRequest::PAYER_RECEIVER : ShipmentRequest::PAYER_SENDER;
			}
		}
		return null;
	}

	/**
	 * Packages of the order sent with this courier: their number (one parcel each)
	 * and, when the checkout recorded them, the quantities they carry.
	 *
	 * @return array{count:int,lines:?array<int,float>,parcels:array<int,array<int,float>>}
	 */
	public static function courier_packages( \WC_Order $order, CourierProfile $profile ): array {
		$count    = 0;
		$lines    = array();
		$parcels  = array();
		$complete = true;
		foreach ( $order->get_items( 'shipping' ) as $shipping ) {
			if ( $profile->id() !== (string) $shipping->get_meta( '_bulcom_courier' ) ) {
				continue;
			}
			++$count;
			$recorded = $shipping->get_meta( self::PACKAGE_META );
			if ( ! is_array( $recorded ) ) {
				$complete = false;
				continue;
			}
			$parcel = array();
			foreach ( $recorded as $line ) {
				$key            = (int) ( $line['variation_id'] ?? 0 ) ?: (int) ( $line['product_id'] ?? 0 );
				$lines[ $key ]  = ( $lines[ $key ] ?? 0 ) + (float) ( $line['quantity'] ?? 0 );
				$parcel[ $key ] = ( $parcel[ $key ] ?? 0 ) + (float) ( $line['quantity'] ?? 0 );
			}
			$parcels[] = $parcel;
		}
		$other_shipping = count( $order->get_items( 'shipping' ) ) > $count;
		return array(
			'count'   => max( 1, $count ),
			// Without other shipping lines every shippable item goes with the courier.
			'lines'   => $count > 0 && $complete && $other_shipping ? $lines : null,
			'parcels' => $complete ? $parcels : array(),
		);
	}

	private function report( \WC_Order $order, string $what, CourierError $e ): void {
		try {
			Alerts::raise( $what . ': ' . $e->getMessage(), $order );
			// phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- deliberate: see below.
		} catch ( \Throwable ) {
			// Reporting must never mask the original error.
		}
	}
}
