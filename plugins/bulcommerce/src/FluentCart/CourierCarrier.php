<?php
/**
 * A Bulgarian courier as a FluentCart carrier.
 *
 * One of these per courier the shop has set up. Everything behind it is the plugin's own courier layer,
 * the same one the WooCommerce side uses: the same account, the same towns and offices, the same live
 * price from the courier's API, the same price table when the API cannot answer. Only the shell is new,
 * because FluentCart asks for a price in its own shape.
 *
 * Each way of delivering is a rate of its own - to an office, to an address, to a parcel locker - since
 * that is what the buyer is really choosing between and the courier prices them differently.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\CourierProfile;
use BulCommerce\Shipping\PriceTable;
use BulCommerce\Shipping\Quote;
use BulCommerce\Shipping\QuoteFailures;
use BulCommerce\Shipping\QuoteResolver;
use BulCommerce\Shipping\ShipmentRequest;

final class CourierCarrier extends \FluentCart\App\Modules\Shipping\Carriers\Core\AbstractShippingCarrier {

	public function __construct( private CourierProfile $profile, CarrierSettings $settings ) {
		parent::__construct( $settings );
	}

	public function meta(): array {
		return array(
			'slug'        => Rate::slug_for( $this->profile ),
			'name'        => $this->profile->name(),
			'description' => __( 'Live prices, waybills and tracking through your own courier account, set up in BulCommerce.', 'bulcommerce' ),
			'supports'    => array( 'rates', 'labels', 'tracking' ),
		);
	}

	/**
	 * What belongs to this shop's delivery rather than to the courier's account. The account itself is
	 * filled in once in BulCommerce and prints the waybills; repeating it here would be two places to
	 * keep the same password.
	 */
	public function fields(): array {
		$fields = array(
			array(
				'key'   => 'is_active',
				'type'  => 'toggle',
				'label' => sprintf( /* translators: %s: courier name */ __( 'Offer %s at the checkout', 'bulcommerce' ), $this->profile->name() ),
				'hint'  => __( 'The courier account itself is set up in BulCommerce, under Shipping methods.', 'bulcommerce' ),
			),
			array(
				'key'   => 'live_price',
				'type'  => 'toggle',
				'label' => __( 'Ask the courier for the price', 'bulcommerce' ),
				'hint'  => __( 'The real price for this cart and this town. With it off, or when the courier cannot be reached, the table below is used.', 'bulcommerce' ),
			),
			array(
				'key'   => 'price_table',
				'type'  => 'text',
				'label' => __( 'Your own prices by weight', 'bulcommerce' ),
				'hint'  => __( 'Up to this many kilograms, this price; one tier after another, separated by semicolons. For example: 3=4.90; 10=6.90; 20=9.90', 'bulcommerce' ),
			),
			array(
				'key'   => 'free_over',
				'type'  => 'text',
				'label' => __( 'Free delivery over', 'bulcommerce' ),
				'hint'  => __( 'An order total above which the delivery is free. Leave empty for never.', 'bulcommerce' ),
			),
		);
		foreach ( Rate::types_for( $this->profile ) as $type ) {
			$fields[] = array(
				'key'   => 'to_' . $type,
				'type'  => 'toggle',
				'label' => Rate::type_label( $type ),
			);
		}
		return $fields;
	}

	/**
	 * This courier's prices for the address FluentCart is asking about.
	 *
	 * An empty answer is a courier that is not offered, which is the right answer in more cases than it
	 * looks: the country is not one it delivers to, the town could not be told from what is typed in so
	 * far, or neither the courier nor the table can price this parcel. FluentCart shows what is left.
	 *
	 * @param array<string,mixed> $args
	 * @return array<int,array<string,mixed>>
	 */
	public function getRates( array $args ): array {
		if ( ! $this->isEnabled() || ! $this->profile->configured() ) {
			return array();
		}
		$settings = $this->settings();
		$currency = strtoupper( (string) ( $args['currency'] ?? '' ) );
		if ( '' === $currency ) {
			return array();
		}
		// The country decides whether this courier is offered at all. The town decides what it costs, and
		// it is not known yet: FluentCart asks for the delivery options while the address is still being
		// typed, and a shop that saw "no shipping options" over an empty town field would think nothing
		// was set up. The WooCommerce side never waited for a town either - the price falls back to the
		// merchant's table and settles when the town is there - and the two have to answer alike.
		if ( ! $this->profile->delivers_to( strtoupper( trim( (string) ( $args['country'] ?? '' ) ) ) ) ) {
			return array();
		}
		$city_id = Destination::city_id( $this->profile, $args );

		$items  = is_array( $args['items'] ?? null ) ? $args['items'] : array();
		$weight = Cart::weight_kg( $items, $this->profile->default_item_weight() );
		$goods  = Cart::goods_minor( $items );
		$max    = $this->profile->max_weight_kg();
		if ( null !== $max && $weight > $max ) {
			return array(); // over what this courier carries at all
		}

		$parsed = PriceTable::parse( $settings->table_definition(), $settings->text( 'free_over' ) );
		$rates  = array();
		foreach ( Rate::types_for( $this->profile ) as $type ) {
			if ( ! $settings->yes( 'to_' . $type ) ) {
				continue;
			}
			$live  = $settings->yes( 'live_price' );
			$quote = $this->price( $type, $city_id, $weight, $goods, $currency, $parsed['table'], $live, $items );
			if ( ! $quote instanceof Quote ) {
				// No price from the courier and no table to fall back on. The WooCommerce side offers the
				// courier at zero here rather than taking it away, and for the same reason: the price
				// settles when the courier can be reached again, or on the waybill, while a method that
				// disappears mid-checkout empties the delivery section and loses the order. A courier
				// that was never meant to be offered at all was already turned away further up.
				if ( ! $live ) {
					continue;
				}
				$quote = new Quote( 0, $currency, Quote::SOURCE_TABLE );
			}
			$rates[] = array(
				'id'             => Rate::id( $this->profile->id(), $type ),
				'title'          => $this->profile->name() . ' - ' . mb_strtolower( Rate::type_label( $type ) ),
				'cost'           => $quote->price_minor,
				'currency'       => $currency,
				'states'         => array(),
				'description'    => self::note( $type, $city_id > 0 ),
				'estimated_days' => 0,
			);
		}
		return $rates;
	}

	/** What the rate says under its name: what is still to be chosen, and what that will settle. */
	private static function note( string $type, bool $known_town ): string {
		if ( ! $known_town ) {
			return Rate::ADDRESS === $type
				? __( 'The price is settled once the town is filled in.', 'bulcommerce' )
				: __( 'You choose the town and the exact point at the next step, and the price is settled with them.', 'bulcommerce' );
		}
		return Rate::ADDRESS === $type ? '' : __( 'You choose the exact point at the next step.', 'bulcommerce' );
	}

	/**
	 * One way of delivering, priced.
	 *
	 * The buyer has not picked an office yet - that comes after a rate is chosen - but a courier prices
	 * a destination, not a town, and refuses a request without one. So a point of the right kind in that
	 * town stands in for the one they will pick, exactly as the WooCommerce side does: a town's offices
	 * are priced alike, and the price settles on the waybill in any case. Without it an office rate was
	 * never priced live at all - the request could not even be built - and the buyer saw the merchant's
	 * table, or nothing, while the courier would have answered.
	 *
	 * QuoteResolver decides between the live price and the table, exactly as it does for a WooCommerce
	 * cart, so the two checkouts cannot answer differently.
	 *
	 * @param array<int,array<string,mixed>> $items
	 */
	private function price( string $type, int $city_id, float $weight, int $goods, string $currency, PriceTable $table, bool $live, array $items ): ?Quote {
		$profile = $this->profile;
		$city    = $city_id > 0 ? $profile->nomenclature()->city( $city_id ) : null;
		if ( ! $city ) {
			// Without a town there is nothing to ask the courier about: a courier prices a destination,
			// not a country. The merchant's table can still price it, and that is what the buyer sees
			// until the town is there. Asked with live pricing on and no table, QuoteResolver answers
			// nothing and the caller offers the courier at zero, as the WooCommerce side does.
			return QuoteResolver::resolve( false, static fn (): Quote => new Quote( 0, $currency, Quote::SOURCE_TABLE ), $table, $weight, $goods, $currency );
		}
		$to_locker  = 'locker' === $type;
		$destination = 'address' === $type ? ShipmentRequest::TO_ADDRESS : ShipmentRequest::TO_OFFICE;
		$office      = ShipmentRequest::TO_OFFICE === $destination ? self::stand_in_office( $profile, (int) $city['id'], $to_locker ) : '';
		if ( ShipmentRequest::TO_OFFICE === $destination && '' === $office ) {
			// This courier has no point of that kind in that town; the table answers, or nothing does.
			return QuoteResolver::resolve( false, static fn (): Quote => new Quote( 0, $currency, Quote::SOURCE_TABLE ), $table, $weight, $goods, $currency );
		}

		$quote_live = function () use ( $profile, $city, $destination, $office, $to_locker, $weight, $goods, $currency, $items ): Quote {
			$box     = Cart::box_cm( $items );
			$options = $box ? array( 'length' => (string) $box['l'], 'width' => (string) $box['w'], 'height' => (string) $box['h'] ) : array();
			$request = $profile->request(
				// The courier prices a town and a service; who the receiver is does not change the price.
				array( 'name' => 'Клиент', 'phone' => (string) $profile->get( 'sender_phone' ), 'email' => '' ),
				$destination,
				$office,
				ShipmentRequest::TO_ADDRESS === $destination ? new \BulCommerce\Shipping\Address( (string) $city['name'], (string) $city['post_code'], '', '', '', '', 'BGR', (int) $city['id'] ) : null,
				$weight,
				null,
				$goods,
				$currency,
				'quote',
				$to_locker,
				1,
				1,
				array(),
				$options
			);
			return $profile->courier()->quote( $request );
		};

		// The same record the WooCommerce side keeps: a courier that will not price a delivery still
		// leaves it on offer, so without this the merchant would see a rate with no price in FluentCart
		// and nothing anywhere saying what the courier answered.
		$watched = function () use ( $quote_live, $type ) {
			try {
				$quote = $quote_live();
			} catch ( \Throwable $e ) {
				QuoteFailures::remember( $this->failure_id( $type ), $this->failure_title( $type ), $this->profile->id(), $e instanceof CourierError ? $e->kind : CourierError::UNEXPECTED, $e->getMessage() );
				throw $e;
			}
			QuoteFailures::forget( $this->failure_id( $type ) );
			return $quote;
		};

		return QuoteResolver::resolve( $live && $profile->supports( 'live_quote' ), $watched, $table, $weight, $goods, $currency );
	}

	/**
	 * A point of this kind in this town, to price against until the buyer picks their own.
	 *
	 * The first one the courier lists is as good as any: what is being asked is what delivering to a
	 * point in that town costs, and a courier charges the same for each of them.
	 */
	private static function stand_in_office( CourierProfile $profile, int $city_id, bool $locker ): string {
		$points = $profile->nomenclature()->offices_in_city( $city_id, $locker, ! $locker );
		return (string) ( $points[0]['code'] ?? '' );
	}

	/** What this way of delivering is called in the record of refusals; FluentCart's own rate id. */
	private function failure_id( string $type ): string {
		return Rate::id( $this->profile->id(), $type );
	}

	/** And how it is named to the merchant, who has the same courier in two checkouts. */
	private function failure_title( string $type ): string {
		/* translators: 1: delivery method name, 2: the shop it is offered in */
		return sprintf( __( '%1$s (%2$s)', 'bulcommerce' ), $this->profile->name() . ' - ' . mb_strtolower( Rate::type_label( $type ) ), 'FluentCart' );
	}

	/* ------------------------------------------------------------------ the waybill */

	/**
	 * Make the waybill for a shipment FluentCart is recording.
	 *
	 * Called before the row is written and outside any transaction, so a refusal leaves nothing behind:
	 * the courier is asked first, and FluentCart records the shipment only once there is a waybill.
	 *
	 * @param mixed $instance
	 * @return array<string,mixed>|\WP_Error
	 */
	public function makeShipmentFromShipmentInstance( $instance ) {
		return Shipment::create( $this->profile, $instance );
	}

	/**
	 * Cancel the waybill of a shipment being deleted.
	 *
	 * @param mixed $instance
	 * @return bool|\WP_Error|null
	 */
	public function cancelShipmentFromShipmentInstance( $instance ) {
		return Shipment::cancel( $this->profile, $instance );
	}

	/**
	 * What the courier says about a shipment now.
	 *
	 * @param mixed $instance
	 * @return bool|\WP_Error|null
	 */
	public function syncTrackingFromShipmentInstance( $instance ) {
		$number = Shipment::number( $instance );
		if ( '' === $number ) {
			return null;
		}
		$status = Shipment::tracking( $this->profile, $number );
		$row    = is_object( $instance ) && isset( $instance->shipment ) ? $instance->shipment : null;
		if ( ! $status || ! is_object( $row ) ) {
			return false;
		}
		// FluentCart takes the news, not the decision: it keeps the row's own guards about replayed and
		// out-of-order events, and about a shipment that has already arrived.
		return \FluentCart\App\Services\ShipmentService::applyTrackingUpdate(
			$row,
			$status['status'],
			array(
				'tracking_status'         => $status['tracking_status'] ?? '',
				'tracking_status_date'    => $status['tracking_status_date'] ?? '',
				'tracking_status_details' => $status['tracking_status_details'] ?? '',
			)
		);
	}

	public function supportsTrackingSync(): bool {
		return true;
	}

	// The parameter name is FluentCart's, from the interface this class implements.
	// phpcs:disable WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
	public function getTrackingUrl( string $trackingNumber ): string {
		return $this->profile->tracking_url( $trackingNumber );
	}

	public function getTrackingInfo( string $trackingNumber ): array {
		return Shipment::tracking( $this->profile, $trackingNumber );
	}
	// phpcs:enable WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase

	private function settings(): CarrierSettings {
		$settings = $this->getSettings();
		return $settings instanceof CarrierSettings ? $settings : new CarrierSettings( $this->profile->id() );
	}
}
