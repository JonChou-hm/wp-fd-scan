<?php
/**
 * The waybill, from a FluentCart order.
 *
 * FluentCart dispatches a shipment through the carrier that is on it: it hands over the order, the
 * items going out and the admin's form, and takes back a tracking number, a label and what the label
 * cost. What makes the waybill underneath is the plugin's own courier, the same one the WooCommerce
 * side calls, with the same account and the same rules; only the shipment this asks it for is built
 * from a FluentCart order instead of a WooCommerce one.
 *
 * Nothing here decides anything about a courier. It reads what the buyer chose at the checkout, puts
 * it in the courier's terms, and refuses plainly when the order does not carry enough to be sent -
 * because a waybill made from a half-known address is a parcel that comes back.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\FluentCart\Documents\FluentOrder;
use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\CourierProfile;
use BulCommerce\Shipping\Delivery;
use BulCommerce\Shipping\ShipmentRequest;
use BulCommerce\Shipping\Waybill;
use BulCommerce\Shipping\WaybillService;
use BulCommerce\Vat\Money;

final class Shipment {

	/** The waybill this plugin made, kept on the FluentCart order beside FluentCart's own shipment row. */
	public const META = '_bulcom_waybill';

	/**
	 * Make the waybill for a shipment FluentCart is about to record.
	 *
	 * @param mixed $instance FluentCart's ShipmentInstance
	 * @return array<string,mixed>|\WP_Error what FluentCart keeps, or why it cannot be made
	 */
	public static function create( CourierProfile $profile, $instance ) {
		$order = is_object( $instance ) && isset( $instance->order ) ? $instance->order : null;
		if ( ! is_object( $order ) ) {
			return new \WP_Error( 'bulcom_no_order', __( 'This shipment has no order to send.', 'bulcommerce' ) );
		}

		$delivery = self::delivery( $order, $profile );
		if ( $delivery instanceof \WP_Error ) {
			return $delivery;
		}

		$weight = self::weight( $instance, $profile );
		$cod    = self::cod_minor( $order );
		$goods  = max( 0, (int) round( (float) ( $order->subtotal ?? $order->total_amount ?? 0 ) ) );

		try {
			$request = self::request( $profile, $order, $delivery, $weight, $cod, $goods, $instance );
			$waybill = $profile->courier()->create( $request );
		} catch ( CourierError $e ) {
			// The courier's own words: it knows why it refused better than this plugin does.
			return new \WP_Error( 'bulcom_courier', self::note_uncertain( $order, $e ) );
		} catch ( \Throwable $e ) {
			return new \WP_Error( 'bulcom_courier', $e->getMessage() );
		}

		// What the courier was actually told, as the WooCommerce side records it. A courier that adds the
		// delivery price to the cash on delivery collects goods plus that price: recording the goods alone
		// made every such payout look short in the report of what the couriers owe the shop. And who pays
		// the courier, because the month's "deliveries at our expense" is counted by exactly that.
		$folded = $profile->folds_delivery_into_cod( $request );
		$payer  = $folded ? ShipmentRequest::PAYER_SENDER : $request->payer;
		self::remember( $order, $waybill, $delivery, (int) $cod + ( $folded ? (int) ( $waybill->price_minor ?? 0 ) : 0 ), $payer );
		if ( $folded ) {
			self::say_folded_delivery( $order, $waybill );
		}

		// The same announcement the WooCommerce side makes, so what listens to a waybill being made
		// listens for both shops: the cash-on-delivery risk network is told what this shop ships,
		// not only half of it. A listener that fails must not undo a waybill that already exists.
		$sale = \BulCommerce\Orders\SaleOrders::of( $order );
		if ( $sale ) {
			try {
				do_action( 'bulcommerce_waybill_created', $sale, $waybill );
			} catch ( \Throwable $e ) {
				\BulCommerce\Support\Alerts::raise_once(
					'fluent_waybill_listener',
					sprintf( 'bulcommerce_waybill_created listener failed: %s', $e->getMessage() )
				);
			}
		}

		return array(
			'tracking_number' => $waybill->number,
			'tracking_url'    => '' !== $waybill->number ? $profile->tracking_url( $waybill->number ) : '',
			'service_name'    => $profile->name() . ' - ' . mb_strtolower( Rate::type_label( $delivery->type ) ),
			// The courier's own reference for the request, which is what a cancel is made with.
			'transaction_id'  => '' !== $waybill->reference ? $waybill->reference : $waybill->number,
			'label_url'       => Label::url( (int) $order->id ),
			'cost'            => null === $waybill->price_minor ? 0 : (int) $waybill->price_minor,
			'currency'        => '' !== $waybill->currency ? $waybill->currency : (string) ( $order->currency ?? '' ),
		);
	}

	/**
	 * Cancel a waybill whose shipment is being deleted.
	 *
	 * @param mixed $instance FluentCart's ShipmentInstance
	 * @return bool|\WP_Error|null true when it was cancelled, null when there was nothing to cancel
	 */
	public static function cancel( CourierProfile $profile, $instance ) {
		$order  = is_object( $instance ) && isset( $instance->order ) ? $instance->order : null;
		$number = self::number( $instance );
		if ( ! is_object( $order ) || '' === $number ) {
			return null;
		}
		$outcome = $profile->courier()->cancel( $number );
		if ( \BulCommerce\Shipping\CancelOutcome::CONFIRMED !== $outcome->result ) {
			// A courier that refuses is answering a question, not failing: it has usually taken the parcel
			// already. Only a confirmed cancellation lets the waybill be forgotten, exactly as on the
			// WooCommerce side; anything else is told to the merchant in the courier's own words.
			return new \WP_Error( 'bulcom_not_cancelled', '' !== $outcome->message ? $outcome->message : __( 'The courier did not cancel this waybill.', 'bulcommerce' ) );
		}
		if ( method_exists( $order, 'updateMeta' ) ) {
			$order->updateMeta( self::META, array() );
		}
		return true;
	}

	/**
	 * The courier's own status for a waybill, in FluentCart's words.
	 *
	 * @return array<string,string> empty when the courier said nothing FluentCart has a word for
	 */
	public static function tracking( CourierProfile $profile, string $number ): array {
		$status = self::tracking_status( $profile, $number );
		return $status ? self::fluent_fields( $status ) : array();
	}

	/**
	 * The same answer as the courier itself gave it, for whoever needs more than FluentCart's five words.
	 *
	 * FluentCart knows five states and the couriers between them know nine, so the mapped word cannot say
	 * which of them it was: a parcel on its way back and one still travelling are both "in transit"
	 * there. The letter to the buyer is written for the courier's own state, so it is kept here.
	 */
	public static function tracking_status( CourierProfile $profile, string $number ): ?\BulCommerce\Shipping\TrackingStatus {
		if ( '' === $number ) {
			return null;
		}
		try {
			$statuses = $profile->courier()->track( array( $number ) );
		} catch ( \Throwable $e ) {
			return null;
		}
		$status = $statuses[ $number ] ?? null;
		if ( ! $status instanceof \BulCommerce\Shipping\TrackingStatus || '' === self::fluent_status( $status->state ) ) {
			return null;
		}
		return $status;
	}

	/**
	 * The courier's answer in the fields FluentCart keeps on its shipment.
	 *
	 * @return array<string,string>
	 */
	public static function fluent_fields( \BulCommerce\Shipping\TrackingStatus $status ): array {
		return array(
			'status'                  => self::fluent_status( $status->state ),
			'tracking_status'         => $status->state,
			'tracking_status_date'    => $status->checked_at,
			'tracking_status_details' => $status->courier_text,
		);
	}

	/**
	 * The courier's state in FluentCart's own vocabulary.
	 *
	 * The two lists are not the same length, which is why this is written out rather than passed
	 * through: FluentCart knows five states, the couriers between them know nine. A parcel on its way
	 * back is "returned" only once it is back; until then it is still travelling. A state with no
	 * counterpart - the parcel is only prepared, or nobody knows yet - is no news at all, and reporting
	 * it as something would move a shipment backwards.
	 */
	private static function fluent_status( string $state ): string {
		$map = array(
			\BulCommerce\Shipping\TrackingStatus::IN_TRANSIT => 'in_transit',
			\BulCommerce\Shipping\TrackingStatus::WAITING    => 'in_transit',
			\BulCommerce\Shipping\TrackingStatus::RETURNING  => 'in_transit',
			\BulCommerce\Shipping\TrackingStatus::DELIVERED  => 'delivered',
			\BulCommerce\Shipping\TrackingStatus::RETURNED   => 'returned',
			\BulCommerce\Shipping\TrackingStatus::CANCELLED  => 'failed',
			\BulCommerce\Shipping\TrackingStatus::PROBLEM    => 'failed',
		);
		return $map[ $state ] ?? '';
	}

	/* ------------------------------------------------------------------ what the order says */

	/**
	 * The buyer's delivery choice, in the courier's terms.
	 *
	 * @param mixed $order
	 * @return Delivery|\WP_Error
	 */
	private static function delivery( $order, CourierProfile $profile ) {
		$saved    = method_exists( $order, 'getMeta' ) ? $order->getMeta( Delivery::ORDER_META ) : null;
		$delivery = Delivery::from_array( is_array( $saved ) ? $saved : null );
		if ( $delivery && $delivery->courier === $profile->id() ) {
			if ( $delivery->is_complete() ) {
				return $delivery;
			}
			return new \WP_Error(
				'bulcom_incomplete',
				ShipmentRequest::TO_OFFICE === $delivery->type
					? __( 'This order has no office chosen, so there is nowhere to send it. Choose one on the order before making the waybill.', 'bulcommerce' )
					: __( 'This order has no delivery address the courier can use. Fill it in on the order before making the waybill.', 'bulcommerce' )
			);
		}

		// Nothing of ours on the order: it was placed before this was set up, or through another
		// carrier. The shipping address can still make an address delivery, and an office cannot be
		// guessed from one, so that is said rather than worked around.
		return self::from_address( $order, $profile );
	}

	/**
	 * An address delivery built from the order's own shipping address.
	 *
	 * @param mixed $order
	 * @return Delivery|\WP_Error
	 */
	private static function from_address( $order, CourierProfile $profile ) {
		$address = self::address_row( $order );
		$city    = Destination::city_id(
			$profile,
			array(
				'country'  => (string) ( $address['country'] ?? '' ),
				'city'     => (string) ( $address['city'] ?? '' ),
				'postcode' => (string) ( $address['postcode'] ?? '' ),
			)
		);
		$found = $city > 0 ? $profile->nomenclature()->city( $city ) : null;
		$line  = trim( (string) ( $address['address_1'] ?? '' ) . ' ' . (string) ( $address['address_2'] ?? '' ) );
		if ( ! $found || '' === $line ) {
			return new \WP_Error(
				'bulcom_unknown_address',
				__( 'This order carries no delivery chosen through BulCommerce, and its address is not one this courier knows. Make the waybill from the order screen, where the town and the address can be chosen.', 'bulcommerce' )
			);
		}
		return new Delivery(
			$profile->id(),
			ShipmentRequest::TO_ADDRESS,
			(int) $found['id'],
			(string) $found['name'],
			(string) $found['post_code'],
			'',
			'',
			$line,
			strtoupper( (string) ( $address['country'] ?? 'BG' ) ) ?: 'BG',
			(string) ( $found['region'] ?? '' )
		);
	}

	/**
	 * The shipping address of the order, falling back to the billing one.
	 *
	 * @param mixed $order
	 * @return array<string,string>
	 */
	private static function address_row( $order ): array {
		foreach ( array( 'shipping_address', 'billing_address' ) as $relation ) {
			$row = $order->{$relation} ?? null;
			if ( is_object( $row ) ) {
				return array(
					'name'      => (string) ( $row->name ?? '' ),
					'phone'     => (string) ( $row->phone ?? '' ),
					'address_1' => (string) ( $row->address_1 ?? '' ),
					'address_2' => (string) ( $row->address_2 ?? '' ),
					'city'      => (string) ( $row->city ?? '' ),
					'postcode'  => (string) ( $row->postcode ?? '' ),
					'country'   => (string) ( $row->country ?? '' ),
				);
			}
		}
		return array();
	}

	/**
	 * What the courier is told it is carrying.
	 *
	 * FluentCart measures the shipment itself, parcel by parcel, out of the packaging each item is set
	 * to. Its own answer is used when it has one, because that is what the merchant set up there; a
	 * shipment with nothing measured falls back to the courier's own default item weight, which is the
	 * same guess the WooCommerce side makes and the same reason the shop is nagged to fill weights in.
	 *
	 * @param mixed $instance
	 */
	private static function weight( $instance, CourierProfile $profile ): float {
		$total = 0.0;
		if ( is_object( $instance ) && method_exists( $instance, 'getPackages' ) ) {
			foreach ( (array) $instance->getPackages() as $package ) {
				$qty    = max( 1, (int) ( $package['qty'] ?? 1 ) );
				$weight = Cart::to_kilograms( (float) ( $package['weight'] ?? 0 ), Cart::unit_of( $package, 'weight_unit', Cart::store_weight_unit() ) );
				$total += $weight * $qty;
			}
		}
		return $total > 0 ? round( $total, 3 ) : max( 0.1, $profile->default_item_weight() );
	}

	/**
	 * What the courier collects on delivery, in minor units, or null when there is nothing to collect.
	 *
	 * Only an order that has not been paid: a card payment that went through is money the shop already
	 * has, and asking the courier to collect it again is how a buyer pays twice.
	 *
	 * @param mixed $order
	 */
	private static function cod_minor( $order ): ?int {
		$method = strtolower( (string) ( $order->payment_method ?? '' ) );
		$status = strtolower( (string) ( $order->payment_status ?? '' ) );
		if ( ! Payments::is_cod( $method ) || in_array( $status, array( 'paid', 'partially_refunded', 'refunded' ), true ) ) {
			return null;
		}
		$due = (int) round( (float) ( $order->total_amount ?? 0 ) ) - (int) round( (float) ( $order->total_paid ?? 0 ) );
		return $due > 0 ? $due : null;
	}

	/**
	 * The shipment, in the courier's terms.
	 *
	 * @param mixed $order
	 * @param mixed $instance
	 */
	private static function request( CourierProfile $profile, $order, Delivery $delivery, float $weight, ?int $cod, int $goods, $instance ): ShipmentRequest {
		$address = self::address_row( $order );
		$name    = trim( (string) ( $address['name'] ?? '' ) );
		$phone   = trim( (string) ( $address['phone'] ?? '' ) );
		$email   = (string) ( $order->customer->email ?? '' );

		// The courier's own answer, not an address built here. Each courier that can send a parcel out of
		// the country answers this one with the buyer's country, and a courier reads the country to know
		// which waybill it is making at all: built here with Bulgaria written in, a parcel to Greece went
		// out of the domestic door, where the courier then wanted a Bulgarian locality for it. One seam,
		// both shops - which is the whole point of this module.
		$to = $profile->delivery_address( $delivery );

		$packages = is_object( $instance ) && method_exists( $instance, 'getPackages' ) ? (array) $instance->getPackages() : array();
		$box      = array();
		if ( $packages ) {
			// In centimetres, which is the only unit a courier is asked in. FluentCart keeps a packaging's
			// size in the unit the merchant typed it in, millimetres and inches included, and the number
			// was being handed over bare: a 300 mm box was offered to the courier as a 300 cm one, which
			// is an oversized parcel at every one of them.
			$unit = Cart::unit_of( $packages[0], 'dimension_unit', Cart::store_dimension_unit() );
			foreach ( array( 'length', 'width', 'height' ) as $side ) {
				$size          = Cart::to_centimetres( (float) ( $packages[0][ $side ] ?? 0 ), $unit );
				$box[ $side ] = $size > 0 ? (string) $size : '';
			}
		}

		// The shop pays the courier for a FluentCart parcel, whatever the courier's "paid by" setting says.
		// That setting belongs to the WooCommerce checkout, which offers such a delivery at 0.00 and tells
		// the buyer what the courier will want at the door. FluentCart's own checkout charges the delivery
		// in the order, in the price this plugin quoted it - so with the setting left at "the receiver
		// pays", the courier was also collecting its fee from the buyer on top: the buyer paid the
		// delivery twice and nothing anywhere said so. The shop has the money, so the shop is billed.
		$box['payer'] = ShipmentRequest::PAYER_SENDER;
		// And the order did charge for the delivery (or it was free), so there is nothing for a courier to
		// add to the cash on delivery.
		$box['delivery_unpaid'] = 'no';

		return $profile->request(
			array( 'name' => '' !== $name ? $name : __( 'Customer', 'bulcommerce' ), 'phone' => $phone, 'email' => $email ),
			$delivery->type,
			$delivery->office_code,
			$to,
			$weight,
			$cod,
			$goods,
			strtoupper( (string) ( $order->currency ?? '' ) ),
			(string) ( $order->receipt_number ?? $order->id ?? '' ),
			$delivery->is_locker,
			1,
			1,
			array(),
			$box
		);
	}

	/**
	 * Keep the waybill on the order, so the label, the tracking and the order screens have it.
	 *
	 * @param mixed $order
	 */
	private static function remember( $order, Waybill $waybill, Delivery $delivery, ?int $cod = null, string $payer = '' ): void {
		if ( ! method_exists( $order, 'updateMeta' ) ) {
			return;
		}
		if ( '' !== $payer ) {
			$order->updateMeta( \BulCommerce\Shipping\ShippingCosts::PAYER_META, $payer );
		}
		// The cash on delivery as well, because it is what the courier was told to collect and the
		// report of what the couriers owe the shop is settled against that figure, not against the
		// order's total: a part refund afterwards does not change what the courier is carrying.
		$order->updateMeta( self::META, $waybill->to_array() + array( 'type' => $delivery->type, 'cod' => (int) $cod ) );
		// There is a waybill now, so an earlier attempt nobody knew the outcome of is answered.
		if ( method_exists( $order, 'deleteMeta' ) ) {
			$order->deleteMeta( WaybillService::UNCERTAIN_META );
		}
	}

	/**
	 * Remember a create attempt whose outcome nobody knows, and say so.
	 *
	 * A refusal is an answer: the courier has nothing. A connection that broke after the request went
	 * out is not - the courier may well have made the waybill, and a second attempt makes a second
	 * parcel the shop pays for and nobody collects. The WooCommerce side has recorded this since the
	 * beginning and the dashboard lists it under "Needs attention"; the FluentCart side only said
	 * "could not", and the merchant pressed the button again.
	 *
	 * @param mixed $order the FluentCart order
	 * @return string what to tell the merchant
	 */
	private static function note_uncertain( $order, CourierError $e ): string {
		$sent = in_array( $e->kind, array( CourierError::TRANSPORT, CourierError::UNEXPECTED ), true ) && CourierError::NOT_SENT !== $e->detail;
		if ( ! $sent || ! method_exists( $order, 'updateMeta' ) ) {
			return $e->getMessage();
		}
		$order->updateMeta(
			WaybillService::UNCERTAIN_META,
			array(
				'time'    => time(),
				'message' => $e->getMessage(),
			)
		);
		\BulCommerce\Admin\DashboardData::forget();
		return $e->getMessage() . ' ' . __( 'The courier may still have created the waybill - check its system before trying again.', 'bulcommerce' );
	}

	/**
	 * The courier will collect the delivery with the cash on delivery, so say so plainly.
	 *
	 * On the WooCommerce side the delivery is added to the order itself, so the document reports what the
	 * buyer really pays. A FluentCart order's totals are FluentCart's own to keep - a line added behind
	 * its back would leave its screens, its e-mails and its payment figures disagreeing with themselves -
	 * so the merchant is told, with the amount, and puts it on the order.
	 *
	 * @param mixed $order the FluentCart order
	 */
	private static function say_folded_delivery( $order, Waybill $waybill ): void {
		$gross = (int) ( $waybill->price_minor ?? 0 );
		if ( $gross <= 0 ) {
			return;
		}
		$text = sprintf(
			/* translators: 1: amount, 2: currency */
			__( 'The courier collects the delivery of %1$s %2$s together with the cash on delivery. FluentCart keeps this order\'s totals itself, so the amount is not added to it here: add the delivery to the order before its document is issued.', 'bulcommerce' ),
			(string) Money::to_decimal( $gross ),
			(string) ( '' !== trim( (string) $waybill->currency ) ? $waybill->currency : ( $order->currency ?? '' ) )
		);
		// Alerts turns the order into one of either shop itself, and says it without one when it cannot.
		\BulCommerce\Support\Alerts::raise_about_order( 'fluent_folded_delivery', $text, $order );
	}

	/**
	 * The waybill number on this shipment: FluentCart's own row when there is one, the order otherwise.
	 *
	 * @param mixed $instance
	 */
	public static function number( $instance ): string {
		$shipment = is_object( $instance ) && isset( $instance->shipment ) ? $instance->shipment : null;
		$number   = is_object( $shipment ) ? (string) ( $shipment->tracking_number ?? '' ) : '';
		if ( '' !== $number ) {
			return $number;
		}
		$order = is_object( $instance ) && isset( $instance->order ) ? $instance->order : null;
		$saved = is_object( $order ) && method_exists( $order, 'getMeta' ) ? $order->getMeta( self::META ) : null;
		return is_array( $saved ) ? (string) ( $saved['number'] ?? '' ) : '';
	}

	/**
	 * The waybill kept on an order, as the object it was.
	 *
	 * @param mixed $order
	 */
	public static function saved( $order ): ?Waybill {
		return self::from_meta( is_object( $order ) && method_exists( $order, 'getMeta' ) ? $order->getMeta( self::META ) : null );
	}

	/**
	 * The same waybill out of the meta value itself, for a caller that has already read it.
	 *
	 * FluentCart answers getMeta() with a query every time, so a screen that read the meta of three
	 * hundred orders in one go hands the value over rather than asking again.
	 *
	 * @param mixed $data
	 */
	public static function from_meta( $data ): ?Waybill {
		if ( ! is_array( $data ) || empty( $data['number'] ) ) {
			return null;
		}
		return new Waybill(
			(string) ( $data['courier'] ?? '' ),
			(string) $data['number'],
			(string) ( $data['label_url'] ?? '' ),
			is_numeric( $data['price_minor'] ?? null ) ? (int) $data['price_minor'] : null,
			(string) ( $data['currency'] ?? '' ),
			(string) ( $data['created_at'] ?? '' ),
			null,
			array_map( 'strval', (array) ( $data['parcels'] ?? array() ) ),
			(string) ( $data['reference'] ?? '' ),
			(string) ( $data['expected_delivery'] ?? '' )
		);
	}

	/**
	 * The FluentCart orders a waybill number belongs to.
	 *
	 * The other shop can be asked this by a meta query; FluentCart keeps the whole waybill as one meta
	 * value, so the number is looked for inside it and every candidate is then read properly and made
	 * to prove that it is this courier's waybill and that the number is really one of its parcels.
	 *
	 * Two things need the answer. A courier that pushes a status (BOX NOW does) says only "parcel X has
	 * moved", and without this the push found no order at all on a FluentCart shop. And attaching a
	 * waybill that was made outside the plugin refuses a number that is already on another order - a
	 * check that saw half the shop would let the same number sit on two orders at once.
	 *
	 * @return FluentOrder[]
	 */
	public static function orders_by_waybill( string $courier, string $number ): array {
		$number = strtoupper( trim( $number ) );
		// Only what a waybill number can be: the value goes into a LIKE, and a number is letters,
		// digits and dashes at every courier this plugin talks to.
		if ( '' === $courier || ! preg_match( '/^[A-Z0-9-]{1,40}$/', $number ) ) {
			return array();
		}
		if ( ! class_exists( '\FluentCart\App\Models\OrderMeta' ) || ! class_exists( '\FluentCart\App\Models\Order' ) ) {
			return array();
		}
		$found = \FluentCart\App\Models\OrderMeta::query()
			->where( 'meta_key', self::META )
			->where( 'meta_value', 'LIKE', '%' . $number . '%' )
			->orderBy( 'order_id', 'desc' )
			->limit( 20 )
			->get();
		$ids = array();
		foreach ( $found as $row ) {
			$id = absint( $row->order_id ?? 0 );
			if ( $id > 0 ) {
				$ids[ $id ] = $id;
			}
		}
		$out = array();
		foreach ( $ids as $id ) {
			$order   = FluentOrder::find( $id );
			$waybill = $order ? self::saved( $order->native() ) : null;
			// The meta said the number was in there somewhere; this says it is the waybill's own number
			// (or one of its parcels') and that this courier made it.
			if ( $waybill && $waybill->courier === $courier && in_array( $number, array_map( 'strtoupper', $waybill->parcel_numbers() ), true ) ) {
				$out[] = $order;
			}
		}
		return $out;
	}

	/** Money as a courier reads it, for the few places that show it. */
	public static function amount( ?int $minor ): string {
		return null === $minor ? '' : Money::to_decimal( $minor );
	}
}
