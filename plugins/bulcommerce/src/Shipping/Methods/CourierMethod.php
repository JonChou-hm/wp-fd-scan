<?php
/**
 * Base WooCommerce shipping method for a courier delivery type.
 *
 * Price: the merchant's weight table, or a live courier quote with the table
 * as fallback. Who pays the courier decides what goes into the order:
 *  - the shop pays the courier → the price is charged in the order (the VAT
 *    inside it is split out when WooCommerce taxes are on, so the total the
 *    customer sees does not change);
 *  - the receiver pays the courier on delivery → the order carries 0 and the
 *    label shows the expected courier fee, so the customer is never charged twice.
 *
 * Everything that changes the price is part of the shipping package, because
 * WooCommerce caches rates per package: the delivery selection, cash on
 * delivery, and whether this is the block or the classic checkout.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Methods;

use BulCommerce\Shipping\Checkout\SharedDestination;
use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\DeliveryCap;
use BulCommerce\Shipping\PriceTable;
use BulCommerce\Shipping\Quote;
use BulCommerce\Shipping\QuoteResolver;
use BulCommerce\Shipping\ShipmentRequest;
use BulCommerce\Shipping\Weight;
use BulCommerce\Support\Alerts;
use BulCommerce\Vat\Money;

abstract class CourierMethod extends \WC_Shipping_Method {

	abstract public function courier_id(): string;

	/** Name of the option at the checkout (and on the order's shipping line). */
	protected function display_title(): string {
		return (string) $this->title;
	}

	/** ShipmentRequest::TO_OFFICE or TO_ADDRESS */
	abstract public function destination_type(): string;

	abstract protected function courier_ready(): bool;

	abstract protected function default_item_weight(): float;

	abstract protected function receiver_pays_courier(): bool;

	/** Whether this courier charges the delivery in the order when the buyer pays for it online. */
	protected function charges_when_prepaid(): bool {
		return false;
	}

	/**
	 * Whether the buyer pays the courier at the door for THIS order, rather than the shop.
	 *
	 * The setting says who pays; the order says whether anyone will be at the door with the money. A
	 * shop that keeps the delivery out of its turnover can still ask to collect it when the order is
	 * paid online, because there is no courier then to collect anything.
	 *
	 * @param array<string,mixed> $package
	 */
	protected function receiver_pays_now( array $package ): bool {
		return $this->receiver_pays_courier() && ! ( $this->charges_when_prepaid() && ! empty( $package['bulcom_prepaid'] ) );
	}

	/** The buyer pays a fixed courier fee (the shop's price) and the shop is billed the rest. */
	protected function fixed_receiver(): bool {
		return false;
	}

	/** The courier is set to collect its own price together with the cash on delivery. */
	protected function folds_into_cod(): bool {
		return false;
	}

	/**
	 * The shipment request a live quote is made for.
	 *
	 * @throws CourierError
	 */
	/**
	 * What the package being priced holds, for a courier that wants a packing list with the price.
	 *
	 * @var array<int,array{name:string,sku:string,quantity:int,line_minor:int,weight_kg:float}>
	 */
	protected array $quote_items = array();

	/**
	 * The parcel box to price the checkout quote with (length, width, height), from the cart's products,
	 * so the quote matches the waybill. Empty unless the courier prices by size and accurate pricing is on.
	 *
	 * @var array{length?:string,width?:string,height?:string}
	 */
	protected array $quote_box = array();

	/** Parcels the checkout quote is for (1 unless the order is split into several). */
	protected int $quote_packs = 1;

	/** @var array<int,float> Weight of each parcel the quote is for; empty when it is one parcel. */
	protected array $quote_parcel_weights = array();

	abstract protected function quote_request( float $weight_kg, ?int $cod_minor, int $goods_minor, array $selection ): ShipmentRequest;

	/**
	 * The box to price the checkout quote with, from the package's products; empty to use the method's
	 * default box. Overridden where the courier prices by size and the merchant opted into accurate
	 * checkout pricing, so the quoted size matches the waybill.
	 *
	 * @param array<string,mixed> $package
	 * @return array{length?:string,width?:string,height?:string}
	 */
	protected function quote_box_for( array $package ): array {
		return array();
	}

	/**
	 * How many parcels this package needs and the weight of each, when the order is too heavy or too large
	 * for one box. One parcel by default; overridden where the courier carries multi-parcel waybills and
	 * the merchant turned splitting on.
	 *
	 * @param array<string,mixed> $package
	 * @return array{packs:int,weights:array<int,float>}
	 */
	protected function split_plan( array $package, float $weight ): array {
		return array( 'packs' => 1, 'weights' => array() );
	}

	/**
	 * One parcel's box when an order is split into several (length, width, height); empty for none.
	 * Overridden where the courier prices by size.
	 *
	 * @return array{length?:string,width?:string,height?:string}
	 */
	protected function split_box(): array {
		return array();
	}

	/** @throws CourierError */
	abstract protected function quote_with( ShipmentRequest $request ): Quote;

	/** Stable identity of the request for caching (payload + environment). */
	abstract protected function quote_cache_identity( ShipmentRequest $request ): string;

	/** The buyer chooses a locality/office in the plugin's own picker (classic checkout only). */
	protected function needs_picker(): bool {
		return true;
	}

	/** The expected delivery date the courier gives with its live price is shown to the buyer. */
	protected function shows_delivery_date(): bool {
		return false;
	}

	/**
	 * The date this method expects, when it does not come with a live price. The destination is
	 * the buyer's chosen one; an empty string means there is nothing to show.
	 *
	 * @param array<string,mixed> $selection
	 */
	protected function own_delivery_date( array $selection ): string {
		return '';
	}

	/** Text shown to the buyer for the delivery date the courier expects. */
	protected function delivery_date_text( string $date, array $selection ): string {
		return '';
	}

	/** The courier has a price API. */
	protected function supports_live_quote(): bool {
		return true;
	}

	/** Heaviest parcel the courier accepts, if limited. */
	protected function max_weight_kg(): ?float {
		return null;
	}

	/**
	 * The largest single parcel this delivery point accepts (cm, in any order), or null when it has no
	 * size limit. A point with a hard compartment, such as a Speedy automat, sets one so an order that
	 * cannot fit is hidden instead of becoming a waybill the courier refuses.
	 *
	 * @return array{0:float,1:float,2:float}|null
	 */
	protected function max_parcel_dimensions_cm(): ?array {
		return null;
	}

	/**
	 * The box of the single parcel this package would ship as (cm), for the size-limit check, or null
	 * when it cannot be told (no product dimensions and no configured box).
	 *
	 * @param array<string,mixed> $package
	 * @return array{0:float,1:float,2:float}|null
	 */
	protected function parcel_box_cm( array $package ): ?array {
		return null;
	}

	/**
	 * An axis-aligned box fits a limit when, laid on any face, each of its sides is within the limit:
	 * both are measured largest side first and compared side by side.
	 *
	 * @param array{0:float,1:float,2:float} $box
	 * @param array{0:float,1:float,2:float} $limit
	 */
	protected static function box_fits( array $box, array $limit ): bool {
		rsort( $box );
		rsort( $limit );
		return $box[0] <= $limit[0] && $box[1] <= $limit[1] && $box[2] <= $limit[2];
	}

	/** Cash on delivery the courier accepts, if limited (minor units, exclusive). */
	protected function max_cod_minor(): ?int {
		return null;
	}

	public function __construct( $instance_id = 0 ) {
		$this->instance_id = absint( $instance_id );
		$this->supports    = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal' );
		$this->init_instance_form_fields();
		$this->init_settings();
		$this->title = $this->get_option( 'title', $this->method_title );
		add_action( 'woocommerce_update_options_shipping_' . $this->id, array( $this, 'process_admin_options' ) );
	}

	protected function init_instance_form_fields(): void {
		$live_capable = $this->supports_live_quote();
		$fields       = array(
			'title'              => array(
				'title'   => __( 'Title', 'bulcommerce' ),
				'type'    => 'text',
				'default' => $this->method_title,
			),
			'bulcom_description' => array(
				'title'       => __( 'Description', 'bulcommerce' ),
				'type'        => 'text',
				'description' => __( 'Optional. One line about this service, shown to the buyer under its name at the checkout and in the order summary - e.g. "Delivered by 18:00, signature on collection".', 'bulcommerce' ),
				'default'     => '',
			),
		);
		// Where the courier can price a parcel itself, that is the leading price and the table is optional.
		if ( $live_capable ) {
			$fields['live_quote'] = array(
				'title'   => __( 'Courier price', 'bulcommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Ask the courier for its real price (recommended). The price table below is only a fallback.', 'bulcommerce' ),
				'default' => 'yes',
			);
		}
		$fields['prices'] = array(
			'title'       => $live_capable ? __( 'Price table (optional)', 'bulcommerce' ) : __( 'Prices by weight', 'bulcommerce' ),
			'type'        => 'textarea',
			'description' => $live_capable
				? __( 'Optional. Used when "Courier price" is off, or as a fallback when the courier cannot price the parcel. Leave it empty to offer the method only when the courier prices it. One tier per line as "up to kg=price", e.g. 2=4.50. When the receiver pays the courier (courier settings), this is only shown as the expected fee and is not added to the order.', 'bulcommerce' )
				: __( 'One tier per line as "up to kg=price", e.g. 2=4.50. Parcels heavier than the last tier are not offered this method. When the receiver pays the courier (courier settings), this is only shown as the expected fee and is not added to the order.', 'bulcommerce' ),
			'default'     => "2=4.50\n5=6.00\n10=8.00\n20=11.00",
			'css'         => 'min-height:110px;font-family:monospace',
			'class'       => 'bulcom-pricetable', // progressive-enhanced into a table of rows with an add button (pricetable.js)
		);
		$fields['free_over']    = array(
			'title'       => __( 'Free shipping from', 'bulcommerce' ),
			'type'        => 'text',
			'description' => __( 'Cart total (incl. VAT) from which shipping is free. Empty = never.', 'bulcommerce' ),
			'default'     => '',
		);
		// A ceiling on what the buyer is charged for the courier price: the buyer pays at most this, the shop
		// covers the rest. Only meaningful when the courier prices the parcel (the fixed table is already a set price).
		if ( $live_capable ) {
			$fields['price_cap'] = array(
				'title'       => __( 'Maximum the buyer pays', 'bulcommerce' ),
				'type'        => 'text',
				'description' => __( 'Optional. A ceiling on the delivery the buyer is charged when "Courier price" is on: the buyer pays at most this and the shop covers the difference (the courier is still paid its real price on the waybill). Empty = no ceiling. Not applied to free shipping or when the receiver pays the courier.', 'bulcommerce' ),
				'default'     => '',
			);
		}
		$fields['free_coupons'] = array(
			'title'   => __( 'Free shipping coupons', 'bulcommerce' ),
			'type'    => 'checkbox',
			'label'   => __( 'A coupon that grants free shipping makes this method free (the shop pays the courier)', 'bulcommerce' ),
			'default' => 'yes',
		);
		$this->instance_form_fields = $fields + $this->extra_form_fields();
	}

	/** @return array<string,array> */
	protected function extra_form_fields(): array {
		return array();
	}

	/** Reject an invalid price table on save instead of silently pricing wrong. */
	public function validate_prices_field( $key, $value ) {
		$value  = trim( (string) $value );
		$parsed = PriceTable::parse( $value );
		if ( $parsed['errors'] ) {
			throw new \Exception( esc_html( __( 'Prices by weight:', 'bulcommerce' ) . ' ' . implode( ' ', $parsed['errors'] ) ) );
		}
		// A live-capable courier may leave the table empty (courier-only pricing); others need a tier.
		if ( $parsed['table']->is_empty() && ! $this->supports_live_quote() ) {
			throw new \Exception( esc_html__( 'Prices by weight: add at least one tier, e.g. 5=6.00.', 'bulcommerce' ) );
		}
		return $value;
	}

	public function validate_free_over_field( $key, $value ) {
		$value  = trim( (string) $value );
		$parsed = PriceTable::parse( '1=0', $value );
		if ( $parsed['errors'] ) {
			throw new \Exception( esc_html( __( 'Free shipping from:', 'bulcommerce' ) . ' ' . implode( ' ', $parsed['errors'] ) ) );
		}
		return $value;
	}

	/** Reject a malformed ceiling on save (same money format as the other amount fields). */
	public function validate_price_cap_field( $key, $value ) {
		$value = trim( (string) $value );
		if ( '' !== $value && null === DeliveryCap::amount_minor( $value ) ) {
			throw new \Exception( esc_html__( 'Maximum the buyer pays: enter an amount like 6.50, or leave it empty.', 'bulcommerce' ) );
		}
		return $value;
	}

	/** The buyer-paid ceiling in minor units, or null when none is set. */
	protected function price_cap_minor(): ?int {
		return DeliveryCap::amount_minor( (string) $this->get_option( 'price_cap' ) );
	}

	/** Why the method is never shown at the checkout although it is switched on in its zone ('' when it is). */
	public function not_offered_because(): string {
		return '';
	}

	public function is_available( $package ) {
		if ( ! $this->courier_ready() ) {
			return false;
		}
		// Carts split into several packages are offered too: each package is priced on
		// its own, and the checkout requires the same courier delivery for all of them
		// (one waybill with one parcel per package).
		return parent::is_available( $package );
	}

	public function calculate_shipping( $package = array() ) {
		// Reset the per-package quote state (the same instance prices every package in the cart), so a
		// split or a computed box never leaks from one package to the next.
		$this->quote_packs          = 1;
		$this->quote_parcel_weights = array();
		$this->quote_box            = array();
		$currency = get_woocommerce_currency();
		$parsed   = PriceTable::parse( (string) $this->get_option( 'prices' ), (string) $this->get_option( 'free_over' ) );
		if ( $parsed['errors'] ) {
			Alerts::raise_once( 'prices-' . $this->get_instance_option_key(), sprintf( /* translators: 1: method title, 2: errors */ __( 'Shipping method "%1$s" is not offered because its price table has errors: %2$s', 'bulcommerce' ), $this->title, implode( ' ', $parsed['errors'] ) ) );
			return;
		}
		$weight = $this->package_weight( $package );
		$split  = $this->split_plan( $package, $weight );
		$this->quote_packs          = max( 1, (int) $split['packs'] );
		$this->quote_parcel_weights = $split['weights'];
		if ( null !== $this->max_weight_kg() ) {
			// Over the courier's per-parcel weight: when the method splits the order, each parcel is within
			// the limit, so it is offered split instead of hidden; otherwise it is hidden as before.
			$heaviest = $this->quote_parcel_weights ? max( $this->quote_parcel_weights ) : $weight;
			if ( $heaviest > $this->max_weight_kg() ) {
				return; // too heavy for one parcel and it cannot be split within the limit
			}
		}
		$point_size = $this->max_parcel_dimensions_cm();
		if ( null !== $point_size ) {
			// A delivery point with a hard compartment (a Speedy automat): hide it when the parcel is larger
			// than the compartment, rather than send a waybill the courier refuses.
			$box = $this->parcel_box_cm( $package );
			if ( $box && ! self::box_fits( $box, $point_size ) ) {
				return;
			}
		}
		$goods     = $this->package_total_minor( $package );
		$selection = is_array( $package['bulcom_delivery'][ $this->courier_id() ] ?? null ) ? $package['bulcom_delivery'][ $this->courier_id() ] : array();
		// The courier is set to be priced before the buyer picks a destination for it: this method's own
		// stand-in point in the town SharedDestination named — its own kind of point, since a locker and
		// an office of the same courier are not priced alike.
		$estimate  = false;
		$stand_in  = SharedDestination::stand_in_city( $selection );
		if ( $stand_in > 0 && ! $this->selection_complete( $selection ) ) {
			$guess = $this->stand_in_selection( $stand_in );
			if ( $this->selection_complete( $guess ) ) {
				$selection = $guess;
				$estimate  = true;
			}
		}
		$cod       = ! empty( $package['bulcom_cod'] ) ? $goods : null;
		if ( null !== $cod && null !== $this->max_cod_minor() && $cod >= $this->max_cod_minor() ) {
			return; // the courier would refuse to collect this much cash on delivery
		}

		// A fixed receiver fee is the shop's own price: use the price table, not the courier's live tariff.
		$live   = $this->supports_live_quote() && 'yes' === $this->get_option( 'live_quote' ) && ! $this->fixed_receiver();
		$this->quote_items = $live ? $this->package_items( $package ) : array();
		// One split parcel is one box (the packaging), not the whole order's bounding box; a single parcel
		// keeps the accurate-pricing box.
		$this->quote_box   = $live ? ( $this->quote_packs > 1 ? $this->split_box() : $this->quote_box_for( $package ) ) : array();
		$coupon = 'yes' === $this->get_option( 'free_coupons', 'yes' ) && self::free_shipping_coupon( $package );
		$quote  = $coupon
			? new Quote( 0, $currency, Quote::SOURCE_TABLE )
			: QuoteResolver::resolve(
				$live,
				fn() => $this->live_quote( $weight, $cod, $goods, $selection ),
				$parsed['table'],
				$weight,
				$this->cart_goods_minor( $package, $goods ),
				$currency,
				$this->quote_parcel_weights
			);
		$provisional = false;
		if ( ! $quote ) {
			// Live pricing is on and nothing could price the parcel: either the destination is not chosen
			// yet (no picker on a compact checkout, or the buyer has not reached it), or it is chosen but
			// the courier did not answer - a timeout, a credit-agreement gap, a momentary outage - and the
			// table has no tier to fall back on. In every one of these the method is offered with a
			// "calculated later" price rather than taken away: the courier prices it once it is reachable
			// (or on the waybill), and otherwise bills the shop its own tariff.
			//
			// This matters most for the destination the buyer has just picked: removing the method there
			// empties the delivery section mid-checkout and leaves "no delivery methods", so a courier that
			// is briefly unreachable loses the order. The method stays; the price settles when it can.
			if ( $live && ! $coupon ) {
				$quote       = new Quote( 0, $currency, Quote::SOURCE_TABLE );
				$provisional = true;
			} else {
				return;
			}
		}

		$label = $this->display_title();
		$cost  = $quote->price_minor / 100;
		// Free shipping is free for the buyer: the shop pays the courier, whoever pays otherwise.
		$receiver_pays = $this->receiver_pays_now( $package ) && ! $coupon && ! $parsed['table']->is_free( $this->cart_goods_minor( $package, $goods ) );
		// Ceiling on the courier price the buyer pays: charge at most the cap and let the shop cover the rest
		// (the courier is still paid its real price on the waybill). Only for the live courier price — a fixed
		// table is already a set price — and never on a free rate or when the receiver pays the courier directly
		// (there the buyer owes the courier the real fee, which the shop cannot absorb).
		// Judged on where this price actually came from, not on whether live pricing is switched on: with the
		// courier unreachable the quote falls back to the merchant's own table, and a table price is already a
		// set price - capping it would quietly make the shop absorb the difference on a price it never asked
		// to have capped.
		$cap_minor = $this->price_cap_minor();
		if ( Quote::SOURCE_LIVE === $quote->source && ! $receiver_pays && null !== $cap_minor ) {
			$cost = DeliveryCap::capped_cost_minor( $quote->price_minor, $cap_minor ) / 100;
		}
		if ( $receiver_pays ) {
			if ( $quote->price_minor > 0 ) {
				$amount = \BulCommerce\Shipping\ReceiverFee::approx( $estimate || Quote::SOURCE_LIVE !== $quote->source ) . html_entity_decode( wp_strip_all_tags( wc_price( $cost ) ), ENT_QUOTES, 'UTF-8' );
				// With the courier set to collect its price together with the cash on delivery, the buyer
				// does not hand it over separately: it is part of the one amount they pay on delivery.
				$label .= ' ' . ( null !== $cod && $this->folds_into_cod()
					/* translators: %s: expected courier fee */
					? sprintf( __( '(%s, collected with the cash on delivery)', 'bulcommerce' ), $amount )
					/* translators: %s: expected courier fee */
					: sprintf( __( '(%s, paid to the courier on delivery)', 'bulcommerce' ), $amount ) );
			}
			$cost = 0;
		}
		// Cash on delivery collects the delivery too when the shop charges for it: over the courier's limit, not offered.
		if ( null !== $cod && null !== $this->max_cod_minor() && $cod + Money::to_minor( (float) $cost ) >= $this->max_cod_minor() ) {
			return;
		}

		$rate = array(
			'id'        => $this->get_rate_id(),
			'label'     => $label,
			'cost'      => $cost,
			'package'   => $package,
			'meta_data' => array(
				'_bulcom_courier'       => $this->courier_id(),
				'_bulcom_price_source'  => $quote->source,
				'_bulcom_courier_fee'   => Money::to_decimal( $quote->price_minor ),
				'_bulcom_receiver_pays' => $receiver_pays ? 'yes' : 'no',
				'_bulcom_title'         => $this->title,
				// How many parcels this order is sent in (one unless it was split for being too heavy or large).
				'_bulcom_packs'         => max( 1, $this->quote_packs ),
				// The courier prices by destination: until it is chosen the price is only an estimate
				// (a provisional offer with no table to fall back on, or the table shown as a guess).
				'_bulcom_pending'       => $provisional || ( $live && ! $coupon && Quote::SOURCE_TABLE === $quote->source && $quote->price_minor > 0 && ! $this->selection_complete( $selection ) ) ? 'yes' : 'no',
				// Priced to a stand-in destination (see SharedDestination): a real courier price, but for
				// a point of that town the buyer has not picked yet, so it is shown as an estimate.
				'_bulcom_estimate'      => $estimate && Quote::SOURCE_LIVE === $quote->source ? 'yes' : 'no',
			),
		);
		// Kept on the order whenever the courier returns one, regardless of whether the checkout also
		// shows it: the "Expected delivery date" add-on (order-received page, account, e-mails, admin)
		// needs this value even when the merchant keeps the checkout itself free of a date estimate.
		$date = '' !== $quote->delivery_date ? $quote->delivery_date : $this->own_delivery_date( $selection );
		if ( '' !== $date ) {
			$rate['meta_data']['_bulcom_delivery_date'] = $date;
		}
		// is_taxable(), not the tax status alone: a VAT-exempt customer pays no VAT on delivery either.
		if ( $cost > 0 && $this->is_taxable() ) {
			$taxes         = \WC_Tax::calc_inclusive_tax( $cost, \WC_Tax::get_shipping_tax_rates() );
			$rate['cost']  = $cost - array_sum( $taxes );
			$rate['taxes'] = $taxes;
		}
		$this->add_rate( $rate );
		$time = trim( (string) $this->get_option( 'delivery_time' ) );
		if ( isset( $rate['meta_data']['_bulcom_delivery_date'] ) && $this->shows_delivery_date() ) {
			// The courier's own date says more than a fixed text — only when the checkout itself
			// should show one; the order is kept above regardless of this setting.
			$time = $this->delivery_date_text( $rate['meta_data']['_bulcom_delivery_date'], $selection ) ?: $time;
		}
		if ( '' !== $time && isset( $this->rates[ $rate['id'] ] ) && method_exists( $this->rates[ $rate['id'] ], 'set_delivery_time' ) ) {
			$this->rates[ $rate['id'] ]->set_delivery_time( $time );
		}
	}

	/** The cart has a coupon that grants free shipping (WooCommerce's "Allow free shipping"). */
	public static function free_shipping_coupon( array $package ): bool {
		foreach ( (array) ( $package['applied_coupons'] ?? array() ) as $code ) {
			$coupon = new \WC_Coupon( (string) $code );
			if ( $coupon->get_id() && $coupon->get_free_shipping() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The courier's price. With cash on delivery the buyer pays the delivery with the goods, so the
	 * waybill collects both and the courier's cash fee is on both: priced again on that amount until
	 * it settles (it moves by a fraction of a cent after the first round).
	 */
	private function live_quote( float $weight, ?int $cod, int $goods, array $selection ): Quote {
		$quote = $this->cached_live_quote( $weight, $cod, $goods, $selection );
		if ( null === $cod || $this->receiver_pays_courier() ) {
			return $quote;
		}
		try {
			for ( $round = 0; $round < 2 && $quote->price_minor > 0; $round++ ) {
				$again = $this->cached_live_quote( $weight, $cod + $quote->price_minor, $goods, $selection );
				if ( $again->price_minor === $quote->price_minor ) {
					break;
				}
				$quote = $again;
			}
		} catch ( \Throwable $e ) {
			// Whatever went wrong, the courier's price for the goods alone is still far closer than the table's.
			unset( $e );
		}
		return $quote;
	}

	private function cached_live_quote( float $weight, ?int $cod, int $goods, array $selection ): Quote {
		if ( ! $this->selection_complete( $selection ) ) {
			throw CourierError::config( 'destination not chosen yet' );
		}
		try {
			$request = $this->quote_request( $weight, $cod, $goods, $selection );
			$key     = 'bulcom_quote_' . md5( \BulCommerce\Settings::cache_version() . '|' . $this->quote_cache_identity( $request ) );
		} catch ( CourierError $e ) {
			$this->surface( $e );
			throw $e;
		}

		$cached = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached['error'] ) ) {
			// A recent failure: do not make every checkout refresh wait for the courier again.
			throw new CourierError( (string) $cached['kind'], (string) $cached['error'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( is_array( $cached ) ) {
			return new Quote( (int) $cached['price'], (string) $cached['currency'], Quote::SOURCE_LIVE, '', (string) ( $cached['date'] ?? '' ) );
		}

		try {
			$quote = $this->quote_with( $request );
			if ( get_woocommerce_currency() !== $quote->currency ) {
				throw CourierError::unexpected( sprintf( 'The courier priced in %1$s; the store sells in %2$s.', $quote->currency, get_woocommerce_currency() ) );
			}
		} catch ( CourierError $e ) {
			// Remember failures briefly (a refusal for less long), so checkout refreshes do not wait on the courier each time.
			set_transient(
				$key,
				array(
					'error' => $e->getMessage(),
					'kind'  => $e->kind,
				),
				CourierError::REFUSED === $e->kind ? 30 : 90
			);
			$this->surface( $e );
			throw $e;
		}
		set_transient(
			$key,
			array(
				'price'    => $quote->price_minor,
				'currency' => $quote->currency,
				'date'     => $quote->delivery_date,
			),
			15 * MINUTE_IN_SECONDS
		);
		// It prices again: whatever the courier was refusing is over.
		\BulCommerce\Shipping\QuoteFailures::forget( $this->id );
		return $quote;
	}

	/** Make a live-price problem visible to the merchant without flooding alerts. */
	private function surface( CourierError $e ): void {
		// Kept per method, in the courier's own words: the alerts below are deliberately rare, and a
		// refusal that repeats quietly on every checkout would otherwise be visible nowhere at all.
		\BulCommerce\Shipping\QuoteFailures::remember( $this->id, $this->title, $this->courier_id(), $e->kind, $e->getMessage() );
		if ( CourierError::CONFIG === $e->kind ) {
			Alerts::raise_once( 'quote-config-' . $this->id, sprintf( /* translators: 1: method, 2: error */ __( 'Live prices for "%1$s" cannot be requested, so the price table is used: %2$s', 'bulcommerce' ), $this->title, $e->getMessage() ) );
			return;
		}
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->warning( sprintf( '%s: live price unavailable, table price used (%s: %s)', $this->id, $e->kind, $e->getMessage() ), array( 'source' => 'bulcommerce-shipping' ) );
		}
		Alerts::count_failure( 'quote-' . $this->id, sprintf( /* translators: 1: method, 2: error */ __( 'Live prices for "%1$s" keep failing, so customers see the table price: %2$s', 'bulcommerce' ), $this->title, $e->getMessage() ), 5 );
	}

	/**
	 * A destination in this town for the courier to price against, when the buyer has picked none. The
	 * town is enough for a delivery to an address; a method that delivers to a point names one of its own
	 * kind in that town (see OfficeMethod), since the courier prices an office and a locker differently.
	 *
	 * @return array{city_id:int,office_code?:string}
	 */
	protected function stand_in_selection( int $city_id ): array {
		return array( 'city_id' => $city_id );
	}

	protected function selection_complete( array $selection ): bool {
		if ( empty( $selection['city_id'] ) ) {
			return false;
		}
		return ShipmentRequest::TO_OFFICE === $this->destination_type() ? ! empty( $selection['office_code'] ) : true;
	}

	protected function package_weight( array $package ): float {
		$unit  = (string) get_option( 'woocommerce_weight_unit', 'kg' );
		$items = array();
		foreach ( (array) ( $package['contents'] ?? array() ) as $line ) {
			$product = $line['data'] ?? null;
			if ( ! $product instanceof \WC_Product || ! $product->needs_shipping() ) {
				continue;
			}
			$items[] = array(
				'weight'   => Weight::to_kg( (string) $product->get_weight(), $unit ),
				'quantity' => (float) ( $line['quantity'] ?? 1 ),
			);
		}
		return Weight::parcel( $items, $this->default_item_weight() );
	}

	/**
	 * Goods value of the whole cart incl. VAT and discounts, for the free shipping threshold:
	 * a cart split into several packages reaches it as a whole.
	 */
	private function cart_goods_minor( array $package, int $package_total ): int {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return $package_total;
		}
		$total = 0;
		foreach ( WC()->cart->get_cart() as $line ) {
			$product = $line['data'] ?? null;
			// Every line counts toward the free-shipping threshold, not only the shippable ones: WooCommerce's
			// own free-shipping minimum is measured against the whole cart subtotal, so a cart taken over the
			// threshold by a downloadable or other virtual product must get free delivery too, not be charged
			// because its physical lines alone fall short.
			if ( $product instanceof \WC_Product && isset( $line['line_total'] ) ) {
				$total += Money::to_minor( (float) $line['line_total'] + (float) ( $line['line_tax'] ?? 0 ) );
			}
		}
		return max( $package_total, $total );
	}

	/** @return array<int,array{name:string,sku:string,quantity:int,line_minor:int,weight_kg:float}> the package's lines */
	private function package_items( array $package ): array {
		$unit  = (string) get_option( 'woocommerce_weight_unit', 'kg' );
		$items = array();
		foreach ( (array) ( $package['contents'] ?? array() ) as $line ) {
			$product = $line['data'] ?? null;
			if ( ! $product instanceof \WC_Product || ! $product->needs_shipping() ) {
				continue;
			}
			$items[] = array(
				'name'       => $product->get_name(),
				'sku'        => (string) $product->get_sku() ?: (string) $product->get_id(),
				'quantity'   => (int) ceil( (float) ( $line['quantity'] ?? 1 ) ),
				'line_minor' => Money::to_minor( (float) ( $line['line_total'] ?? 0 ) + (float) ( $line['line_tax'] ?? 0 ) ),
				'weight_kg'  => Weight::to_kg( (string) $product->get_weight(), $unit ),
			);
		}
		return $items;
	}

	/** Goods value of the package incl. VAT and discounts (what cash on delivery collects for the goods). */
	private function package_total_minor( array $package ): int {
		$total = 0;
		foreach ( (array) ( $package['contents'] ?? array() ) as $line ) {
			if ( isset( $line['line_total'] ) ) {
				$total += Money::to_minor( (float) $line['line_total'] + (float) ( $line['line_tax'] ?? 0 ) );
			} elseif ( ( $line['data'] ?? null ) instanceof \WC_Product ) {
				$total += Money::to_minor( (float) wc_get_price_including_tax( $line['data'], array( 'qty' => (float) ( $line['quantity'] ?? 1 ) ) ) );
			}
		}
		return $total;
	}
}
