<?php
/**
 * The EU VAT regime of a FluentCart order.
 *
 * A sale to a company in another member state is not a Bulgarian sale: a service is reverse charged to
 * the buyer and goods leave as an intra-Community supply, each at 0% and each under its own article,
 * which the invoice has to name. On the WooCommerce side this plugin decides that itself at the
 * checkout and writes it on the order. FluentCart decides it itself: it asks for the buyer's VAT
 * number, confirms it, and charges no VAT when it holds.
 *
 * So nothing is decided twice here. What FluentCart recorded - the number, that it was confirmed, and
 * where the parcel goes - is read and put through the same rule the WooCommerce side is put through,
 * so the invoice of such an order says the same thing whichever cart took it. If the rule comes out
 * domestic while FluentCart charged no VAT, the document is refused rather than printed at 0% with no
 * basis under it: an invoice that cannot say why there is no VAT on it is worse than no invoice.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart\Documents;

use BulCommerce\Company\VatNumber;
use BulCommerce\Company\ViesResult;
use BulCommerce\Vat\EuVatRegime;
use BulCommerce\Vat\Line;

final class FluentRegime {

	/** @var \WeakMap<object,array<string,mixed>>|null what was decided for each order still in memory */
	private static ?\WeakMap $decided = null;

	/**
	 * The regime of this order, in the shape every document reads.
	 *
	 * @param object $order a FluentCart order
	 * @return array{services:string,goods:string,source:string,vat_number:string,vies:string,ship_country:string,at:string,rule:array<string,string>}
	 */
	public static function of( $order ): array {
		// Decided once per order: the documents ask for it, and the lines ask again whether it can be
		// stated at all, each of which reads FluentCart's business details and its tax rate.
		if ( null === self::$decided ) {
			self::$decided = new \WeakMap();
		}
		if ( is_object( $order ) && isset( self::$decided[ $order ] ) ) {
			return self::$decided[ $order ];
		}
		$ship = self::ship_country( $order );
		$base = array(
			'services'     => EuVatRegime::DOMESTIC,
			'goods'        => EuVatRegime::DOMESTIC,
			'source'       => EuVatRegime::AUTO,
			'vat_number'   => '',
			'vies'         => '',
			'ship_country' => $ship,
			// Nothing is stored for a FluentCart order, so there is no moment it was decided at: it is
			// read off the order every time, out of what FluentCart itself recorded.
			'at'           => '',
			'rule'         => array(),
		);
		$vat = self::vat_number( $order );
		if ( ! $vat || ! EuVatRegime::enabled() ) {
			return self::remember( $order, $base );
		}
		$confirmed = self::confirmed( $order );
		$full      = EuVatRegime::decide( $vat->country, $confirmed, $ship );
		$rule = $full;
		// Only what the order holds: a services-only order is no intra-Community supply, and the other
		// way round. The rule for both kinds is kept beside it, as on the WooCommerce side.
		$kinds = self::kinds( $order );
		if ( ! $kinds['services'] ) {
			$rule['services'] = EuVatRegime::DOMESTIC;
		}
		if ( ! $kinds['goods'] ) {
			$rule['goods'] = EuVatRegime::DOMESTIC;
		}
		return self::remember(
			$order,
			$rule + array(
				'rule'         => $full,
				'source'       => EuVatRegime::AUTO,
				'vat_number'   => (string) $vat,
				// FluentCart confirms the number in VIES itself and will not drop the VAT until it has;
				// its answer is what this says, and this plugin does not ask VIES again at invoicing time.
				'vies'         => $confirmed ? ViesResult::VALID : '',
				'ship_country' => $ship,
				'at'           => '',
			)
		);
	}

	/**
	 * Keep what was decided for this order, and hand it back.
	 *
	 * @param object|mixed        $order
	 * @param array<string,mixed> $regime
	 * @return array<string,mixed>
	 */
	private static function remember( $order, array $regime ): array {
		if ( is_object( $order ) && null !== self::$decided ) {
			self::$decided[ $order ] = $regime;
		}
		return $regime;
	}

	/**
	 * The regime of one document line: products by their nature, delivery and fees with the goods.
	 *
	 * @param object               $order
	 * @param array<string,mixed>  $line  a document line
	 * @param array<string,string> $regime
	 */
	public static function line( $order, array $line, array $regime ): string {
		$services = (string) ( $regime['services'] ?? EuVatRegime::DOMESTIC );
		$goods    = (string) ( $regime['goods'] ?? EuVatRegime::DOMESTIC );
		$ref      = (string) ( $line['ref'] ?? '' );
		$item     = Line::KIND_PRODUCT === ( $line['kind'] ?? '' ) && '' !== $ref ? self::item( $order, $ref ) : null;
		if ( $item ) {
			return self::is_service( $item ) ? $services : $goods;
		}
		// Delivery, a fee, or a line of a credit note that names no order line: it goes with the goods,
		// unless the order has none at all.
		return self::kinds( $order )['goods'] ? $goods : $services;
	}

	/** Whether FluentCart took this order under the reverse charge, so there is no VAT on it. */
	public static function reverse_charged( $order ): bool {
		return is_object( $order ) && method_exists( $order, 'isReverseChargeTaxOrder' ) && (bool) $order->isReverseChargeTaxOrder();
	}

	/** Whether this plugin can say under which article such an order is at 0%. */
	public static function statable( $order ): bool {
		return EuVatRegime::applies( self::of( $order ) );
	}

	/** The buyer's VAT number as FluentCart recorded it, from its own business details or the address. */
	public static function vat_number( $order ): ?VatNumber {
		$info   = is_object( $order ) && method_exists( $order, 'getBusinessInfo' ) ? (array) $order->getBusinessInfo() : array();
		$number = trim( (string) ( $info['tax_number'] ?? '' ) );
		if ( '' === $number ) {
			$billing = self::address( $order );
			$number  = trim( (string) ( $billing->vat_number ?? '' ) );
		}
		return '' === $number ? null : VatNumber::parse( $number );
	}

	/** Whether FluentCart confirmed that number. Unconfirmed, the sale is a Bulgarian sale. */
	private static function confirmed( $order ): bool {
		if ( is_object( $order ) && method_exists( $order, 'hasValidatedCustomerTaxNumber' ) ) {
			return (bool) $order->hasValidatedCustomerTaxNumber();
		}
		$info = is_object( $order ) && method_exists( $order, 'getBusinessInfo' ) ? (array) $order->getBusinessInfo() : array();
		return ! empty( $info['tax_number_validated'] );
	}

	/** Where the order goes: the delivery address, or the billing one when there is none. */
	private static function ship_country( $order ): string {
		$shipping = is_object( $order ) ? ( $order->shipping_address ?? null ) : null;
		$country  = trim( (string) ( $shipping->country ?? '' ) );
		if ( '' === $country ) {
			$country = trim( (string) ( self::address( $order )->country ?? '' ) );
		}
		return strtoupper( $country );
	}

	/** The billing address row, or an empty stand-in. */
	private static function address( $order ): object {
		$billing = is_object( $order ) ? ( $order->billing_address ?? null ) : null;
		if ( ! $billing ) {
			$billing = is_object( $order ) ? ( $order->shipping_address ?? null ) : null;
		}
		return is_object( $billing ) ? $billing : new \stdClass();
	}

	/**
	 * Which kinds of product the order holds.
	 *
	 * @return array{services:bool,goods:bool}
	 */
	private static function kinds( $order ): array {
		$kinds = array( 'services' => false, 'goods' => false );
		foreach ( self::items( $order ) as $item ) {
			$kinds[ self::is_service( $item ) ? 'services' : 'goods' ] = true;
		}
		return $kinds;
	}

	/**
	 * Whether this line is a service rather than goods.
	 *
	 * FluentCart says per line whether it is fulfilled physically or digitally. A digital one is a
	 * service; anything else, a line that says nothing included, is goods - which is what a Bulgarian
	 * shop sells and what the invoice would have to be corrected for if it were guessed the other way.
	 *
	 * @param object $item
	 */
	private static function is_service( $item ): bool {
		return 'digital' === strtolower( trim( (string) ( $item->fulfillment_type ?? '' ) ) );
	}

	/**
	 * The order's own lines.
	 *
	 * @return array<int,object>
	 */
	private static function items( $order ): array {
		$items = is_object( $order ) ? ( $order->order_items ?? array() ) : array();
		$out   = array();
		foreach ( $items as $item ) {
			if ( is_object( $item ) ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * One line of the order, by its id.
	 *
	 * @return object|null
	 */
	private static function item( $order, string $ref ) {
		foreach ( self::items( $order ) as $item ) {
			if ( (string) ( $item->id ?? '' ) === $ref ) {
				return $item;
			}
		}
		return null;
	}
}
