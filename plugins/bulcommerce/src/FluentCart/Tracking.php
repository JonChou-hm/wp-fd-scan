<?php
/**
 * What FluentCart can say about a parcel, and how a buyer finds their own order here.
 *
 * The two pages a buyer opens - the shipment tracking page and the right-of-withdrawal page - are the
 * plugin's own and know nothing about either shop. This is the FluentCart half of what they ask:
 * where the courier's last word is kept, when a parcel counts as delivered, and how an order is found
 * by the number and the e-mail a buyer types.
 *
 * The courier's news is not kept twice. It goes to FluentCart, which holds it on the shipment row it
 * made - the state in this plugin's own vocabulary beside the one in FluentCart's - so that row is
 * read rather than a history of our own being built beside it.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\FluentCart\Documents\FluentOrder;
use BulCommerce\Orders\SaleOrder;
use BulCommerce\Orders\Withdrawal\WithdrawalPage;
use BulCommerce\Shipping\Tracking\TrackingPage;
use BulCommerce\Shipping\TrackingStatus;

final class Tracking {

	public function register(): void {
		// When a parcel arrives, the buyer's two weeks to change their mind start. FluentCart says so
		// twice - the shipment is delivered, or the order is completed - and the first of them that
		// happens opens the window; the mark is written once and never moved.
		add_action( 'fluent_cart/order_shipment_status_changed', array( $this, 'on_shipment' ), 20 );
		add_action( 'fluent_cart/order_status_changed_to_completed', array( $this, 'on_completed' ), 20 );
		// The two links on the buyer's own order page in FluentCart, which is where they look for them.
		add_filter( 'fluent_cart/customer/order_details_section_parts', array( $this, 'customer_links' ), 20, 2 );
	}

	/**
	 * "Where is my parcel" and "I am withdrawing from this" on the buyer's own order page.
	 *
	 * FluentCart has already checked whose order this is by the time it asks, so the links carry the
	 * order's own key and the buyer is not asked for anything again. Each appears only when there is
	 * something behind it: a parcel to follow, and a window still open.
	 *
	 * @param mixed $parts   the sections FluentCart will print, by name
	 * @param mixed $context the order it is printing
	 * @return mixed
	 */
	public function customer_links( $parts, $context = array() ) {
		if ( ! is_array( $parts ) ) {
			return $parts;
		}
		$raw   = is_array( $context ) ? ( $context['order'] ?? null ) : null;
		$id    = is_object( $raw ) ? (int) ( $raw->id ?? 0 ) : 0;
		$order = $id > 0 ? FluentOrder::find( $id ) : null;
		if ( ! $order ) {
			return $parts;
		}
		$links = array();
		if ( \BulCommerce\Shipping\Tracking\Parcel::waybill( $order ) ) {
			$track = TrackingPage::url( $order );
			if ( '' !== $track ) {
				$links[] = '<a href="' . esc_url( $track ) . '">' . esc_html__( 'Track shipment', 'bulcommerce' ) . '</a>';
			}
		}
		$withdraw = WithdrawalPage::link_url( $order );
		if ( '' !== $withdraw ) {
			$links[] = '<a href="' . esc_url( $withdraw ) . '">' . esc_html__( 'Withdraw from this order', 'bulcommerce' ) . '</a>';
		}
		if ( ! $links ) {
			return $parts;
		}
		$parts['end_of_order'] = (string) ( $parts['end_of_order'] ?? '' )
			. '<p class="bulcom-fc-links" style="display:flex;gap:16px;flex-wrap:wrap;margin:16px 0 0">' . implode( '', $links ) . '</p>';
		return $parts;
	}

	/**
	 * What the courier has said about this order's parcel, in the shape the tracking page reads.
	 *
	 * @return array<int,array{state:string,text:string,place:string,at:string}>
	 */
	public static function log( SaleOrder $order ): array {
		$row = self::shipment( $order->get_id() );
		if ( ! $row ) {
			return array();
		}
		$meta  = is_array( $row->meta ) ? $row->meta : array();
		$state = (string) ( $meta['tracking_status'] ?? '' );
		if ( '' === $state ) {
			$state = self::our_state( (string) ( $row->status ?? '' ) );
		}
		if ( '' === $state ) {
			return array();
		}
		return array(
			array(
				'state' => $state,
				'text'  => trim( (string) ( $meta['tracking_status_details'] ?? '' ) ),
				'place' => '',
				'at'    => self::utc( (string) ( $meta['tracking_status_date'] ?? '' ) ) ?: self::utc( (string) ( $row->updated_at ?? '' ) ),
			),
		);
	}

	/** When FluentCart recorded this parcel as delivered, as a unix moment, or 0. */
	public static function delivered_at( SaleOrder $order ): int {
		$row = self::shipment( $order->get_id() );
		if ( ! $row || 'delivered' !== (string) ( $row->status ?? '' ) ) {
			return 0;
		}
		$meta = is_array( $row->meta ) ? $row->meta : array();
		$at   = self::utc( (string) ( $meta['tracking_status_date'] ?? '' ) ) ?: self::utc( (string) ( $row->updated_at ?? '' ) );
		$time = '' !== $at ? strtotime( $at . ' UTC' ) : false;
		return false === $time ? 0 : (int) $time;
	}

	/**
	 * The FluentCart order of this number with this e-mail on it, or null.
	 *
	 * The number is what the shop calls the order - its invoice number when it has one, its id
	 * otherwise - and the e-mail is the customer's. Both have to match, and nothing is said about
	 * which of the two did not.
	 */
	public static function by_number_and_email( string $number, string $email ): ?FluentOrder {
		$email = strtolower( trim( $email ) );
		if ( '' === $number || '' === $email ) {
			return null;
		}
		// Every order the number could mean, each tried against the e-mail. One query that matched the
		// invoice number or the id and took the first row was wrong: a shop numbering its orders
		// "INV-12" also has an order with id 12, and the one the database answered with first decided
		// whether a buyer could find their own parcel at all.
		foreach ( self::candidates( $number ) as $row ) {
			$found = strtolower( trim( (string) ( $row->customer->email ?? '' ) ) );
			if ( '' !== $found && hash_equals( $found, $email ) ) {
				return FluentOrder::find( (int) $row->id );
			}
		}
		return null;
	}

	/**
	 * The orders a typed number could mean.
	 *
	 * A buyer types what they were given, and FluentCart gives them two things: its own "Order #",
	 * which is the order's uuid, and its "Receipt #", which is the invoice number. The documents this
	 * plugin issues call an order by its invoice number too, or by its id while it has none - which is
	 * what an unpaid order looks like, because FluentCart only numbers an order when it is paid. So all
	 * three are accepted, and each is tried against the e-mail in turn.
	 *
	 * @return array<int,object>
	 */
	private static function candidates( string $number ): array {
		if ( ! class_exists( '\FluentCart\App\Models\Order' ) ) {
			return array();
		}
		$number = trim( $number );
		$out    = array();
		$seen   = array();
		$add    = static function ( $row ) use ( &$out, &$seen ): void {
			$id = is_object( $row ) ? (int) ( $row->id ?? 0 ) : 0;
			if ( $id > 0 && ! isset( $seen[ $id ] ) ) {
				$seen[ $id ] = true;
				$out[]       = $row;
			}
		};
		// The invoice number first: it is what the shop's own documents and FluentCart's "Receipt #"
		// show. More than one order can carry it only on a shop whose numbering was broken once.
		foreach ( self::by( 'invoice_no', $number ) as $row ) {
			$add( $row );
		}
		// Then the "Order #" of FluentCart's own e-mails, which is the uuid. Accepting it gives nothing
		// away: it is the same secret the tracking link in that e-mail already carries, and the e-mail
		// address still has to match.
		foreach ( self::by( 'uuid', $number ) as $row ) {
			$add( $row );
		}
		$digits = (string) preg_replace( '/\D/', '', $number );
		if ( '' !== $digits && (int) $digits > 0 ) {
			$row = \FluentCart\App\Models\Order::query()->with( array( 'customer' ) )->find( (int) $digits );
			// A bare run of digits can only mean the id, so it is taken as the id whatever the order is
			// called now - an order placed unpaid is given its number later, and the buyer still has the
			// one they were sent. A number with anything else in it is not an id in disguise: "INV-53"
			// is somebody's invoice number, never another way of asking for order 53.
			$named = is_object( $row ) ? trim( (string) ( $row->invoice_no ?? '' ) ) : '';
			if ( ctype_digit( $number ) || '' === $named || $number === $named ) {
				$add( $row );
			}
		}
		return $out;
	}

	/**
	 * The orders whose given column holds this value, with their customer.
	 *
	 * @return array<int,object>
	 */
	private static function by( string $column, string $value ): array {
		$rows = \FluentCart\App\Models\Order::query()
			->with( array( 'customer' ) )
			->where( $column, $value )
			->limit( 5 )
			->get();
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * How this order is being delivered, in the words the buyer chose at the checkout: the courier and
	 * the kind of delivery, or what FluentCart itself recorded on the shipment.
	 */
	public static function method( SaleOrder $order ): string {
		$data     = $order->get_meta( \BulCommerce\Shipping\Delivery::ORDER_META );
		$delivery = \BulCommerce\Shipping\Delivery::from_array( is_array( $data ) ? $data : null );
		if ( $delivery ) {
			$profile = \BulCommerce\Shipping\CourierProfiles::all()[ $delivery->courier ] ?? null;
			$name    = $profile ? $profile->display_name() : $delivery->courier;
			// A locker is an office delivery with a locker chosen, and it is called by its own name.
			$type = $delivery->is_locker ? Rate::LOCKER : $delivery->type;
			return trim( $name . ' - ' . mb_strtolower( Rate::type_label( $type ) ), ' -' );
		}
		$row = self::shipment( $order->get_id() );
		return $row ? trim( (string) ( $row->carrier_name ?? '' ) ) : '';
	}

	/* ------------------------------------------------------------------ the window opening */

	/**
	 * A shipment moved: when it has arrived, the buyer's window starts.
	 *
	 * @param mixed $payload FluentCart's own event payload
	 */
	public function on_shipment( $payload ): void {
		$data     = is_array( $payload ) ? $payload : array();
		$shipment = $data['shipment'] ?? null;
		$status   = (string) ( $data['new_status'] ?? ( is_object( $shipment ) ? ( $shipment->status ?? '' ) : '' ) );
		$order_id = (int) ( is_object( $shipment ) ? ( $shipment->order_id ?? 0 ) : 0 );
		if ( 'delivered' !== $status || $order_id < 1 ) {
			return;
		}
		self::mark_delivered( $order_id );
	}

	/**
	 * The order was completed. A shop that marks its orders completed when the parcel is handed over
	 * uses that as the moment, which is what the WooCommerce side does too.
	 *
	 * @param mixed $payload
	 */
	public function on_completed( $payload ): void {
		$order    = is_array( $payload ) ? ( $payload['order'] ?? null ) : $payload;
		$order_id = is_object( $order ) ? (int) ( $order->id ?? 0 ) : 0;
		if ( $order_id > 0 ) {
			self::mark_delivered( $order_id );
		}
	}

	/** Write the moment the window opened, once. */
	private static function mark_delivered( int $order_id ): void {
		if ( ! WithdrawalPage::enabled() ) {
			return;
		}
		$order = FluentOrder::find( $order_id );
		if ( ! $order || (int) $order->get_meta( WithdrawalPage::META_DELIVERED ) > 0 ) {
			return;
		}
		$order->update_meta_data( WithdrawalPage::META_DELIVERED, (string) time() );
		$order->save();
	}

	/* ------------------------------------------------------------------ reading FluentCart */

	/**
	 * The newest shipment row of this order.
	 *
	 * @return object|null
	 */
	private static function shipment( int $order_id ) {
		if ( $order_id < 1 || ! class_exists( '\FluentCart\App\Models\Shipment' ) ) {
			return null;
		}
		return \FluentCart\App\Models\Shipment::query()
			->where( 'order_id', $order_id )
			->orderBy( 'id', 'desc' )
			->first();
	}

	/**
	 * Where this FluentCart parcel has got to, in this plugin's vocabulary, or '' when nothing is known.
	 *
	 * The shipment row is FluentCart's own, kept by it and by whoever marks a parcel delivered. Read
	 * from here so that the parts which only need the state - the cash-on-delivery risk network among
	 * them - do not each learn where FluentCart writes it.
	 */
	public static function state_of( int $order_id ): string {
		$row = self::shipment( $order_id );
		if ( ! $row ) {
			return '';
		}
		$meta  = is_array( $row->meta ) ? $row->meta : array();
		$state = (string) ( $meta['tracking_status'] ?? '' );
		return '' !== $state ? $state : self::our_state( (string) ( $row->status ?? '' ) );
	}

	/** FluentCart's own word for a shipment, in this plugin's vocabulary. */
	private static function our_state( string $status ): string {
		return match ( $status ) {
			'delivered'  => TrackingStatus::DELIVERED,
			'returned'   => TrackingStatus::RETURNED,
			'failed'     => TrackingStatus::PROBLEM,
			'in_transit' => TrackingStatus::IN_TRANSIT,
			'dispatched' => TrackingStatus::IN_TRANSIT,
			default      => '',
		};
	}

	/**
	 * A FluentCart timestamp as a plain UTC 'Y-m-d H:i:s', which is how every reader here takes one.
	 *
	 * Whatever shape it arrives in is turned into that one, rather than handed on as it came: a stamp
	 * written by FluentCart itself or by another carrier can carry its own time zone, and a reader that
	 * then reads it as UTC - or fails to read it at all - would move the day a parcel arrived, which is
	 * the day the buyer's two weeks to change their mind start counting from.
	 */
	private static function utc( $value ): string {
		if ( $value instanceof \DateTimeInterface ) {
			return gmdate( 'Y-m-d H:i:s', $value->getTimestamp() );
		}
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		// Already the plain form, which WordPress's own time zone (UTC) reads as it stands.
		if ( preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $value ) ) {
			return $value;
		}
		$time = strtotime( $value );
		return false === $time ? '' : gmdate( 'Y-m-d H:i:s', (int) $time );
	}
}
