<?php
/**
 * Sales of goods to buyers in other EU countries, counted on the FluentCart side.
 *
 * The EUR 10,000 distance-selling threshold is a figure about the shop, not about one plugin it sells
 * through: a shop that sells through FluentCart crosses it with FluentCart's own orders, and the
 * warning that says so was summing WooCommerce alone - on a FluentCart-only shop it summed nothing at
 * all and the merchant was quietly told, all year, that they are nowhere near a threshold they had
 * already passed. See EuDistanceThreshold, which this is the other half of.
 *
 * What counts is the same as there: an order to an EU country other than Bulgaria, really sold and
 * really kept, net of VAT, converted to euro at the order's own currency and date, and never one that
 * went out under the B2B intra-Community rule, which is a different mechanism of its own.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\FluentCart\Documents\FluentOrder;
use BulCommerce\FluentCart\Documents\FluentRegime;
use BulCommerce\Vat\CurrencyConversion;
use BulCommerce\Vat\EuVatRegime;
use BulCommerce\Vat\Money;
use BulCommerce\Support\EcbRates;

final class EuSales {

	/** Orders read in one year, as the WooCommerce side caps its own reporting. */
	private const MAX_ORDERS = 20000;

	/** Statuses that are not a sale the shop keeps. */
	private const IGNORED = array( 'canceled', 'cancelled', 'failed', 'draft', 'trash', 'refunded' );

	/**
	 * This year's EU distance sales through FluentCart, in EUR minor units.
	 *
	 * @param int           $year  calendar year in the shop's own time
	 * @param EcbRates|null $rates reuse the caller's rates, so one year costs one set of lookups
	 */
	public static function year_total( int $year, ?EcbRates $rates = null ): int {
		if ( ! \BulCommerce\Store::has_fluent() || ! class_exists( '\FluentCart\App\Models\Order' ) ) {
			return 0;
		}
		$rates = $rates ?? new EcbRates();
		$total = 0;
		foreach ( self::orders( $year ) as $order ) {
			$net = self::net( $order );
			if ( $net <= 0 || ! self::counts( $order ) ) {
				continue;
			}
			$currency = strtoupper( $order->get_currency() );
			if ( 'EUR' === $currency ) {
				$total += $net;
				continue;
			}
			try {
				$found       = $rates->rate( $currency, substr( $order->created_date(), 0, 10 ) );
				$conversion  = new CurrencyConversion( $currency, (string) $found['rate'], (string) $found['date'] );
				$total      += $conversion->to_eur( $net );
			} catch ( \Throwable $e ) {
				continue; // no rate for that day: left out rather than guessed, as on the other shop
			}
		}
		return $total;
	}

	/**
	 * The year's candidate orders, by the country in the database rather than in PHP.
	 *
	 * Generous on purpose: either address in a counting country makes an order a candidate, and
	 * counts() then decides. It must not miss one and it is free to offer too many.
	 *
	 * @return FluentOrder[]
	 */
	private static function orders( int $year ): array {
		$countries = array_values( array_diff( EuVatRegime::member_states(), array( 'BG' ) ) );
		$model     = '\FluentCart\App\Models\Order';
		$rows      = $model::query()
			->whereNotIn( 'status', self::IGNORED )
			->whereBetween( 'created_at', array( FluentOrder::utc_start( $year . '-01-01' ), FluentOrder::utc_end( $year . '-12-31' ) ) )
			->whereHas(
				'order_addresses',
				static function ( $query ) use ( $countries ) {
					$query->whereIn( 'country', $countries );
				}
			)
			->limit( self::MAX_ORDERS )
			->get();
		$out = array();
		foreach ( $rows as $row ) {
			if ( is_object( $row ) ) {
				$out[] = new FluentOrder( $row );
			}
		}
		return $out;
	}

	/** Whether this order is the kind that counts towards the threshold at all. */
	private static function counts( FluentOrder $order ): bool {
		$native = $order->native();
		$status = strtolower( (string) ( $native->status ?? '' ) );
		if ( in_array( $status, self::IGNORED, true ) ) {
			return false;
		}
		// Money the shop has, or money the courier is bringing it: an unpaid card order is not a sale yet.
		$payment = strtolower( (string) ( $native->payment_status ?? '' ) );
		if ( ! in_array( $payment, array( 'paid', 'partially_refunded' ), true ) && ! Payments::is_cod( (string) ( $native->payment_method ?? '' ) ) ) {
			return false;
		}
		$country = self::country( $native );
		if ( '' === $country || 'BG' === $country || ! EuVatRegime::is_member_state( $country ) ) {
			return false;
		}
		return ! FluentRegime::reverse_charged( $native );
	}

	/** Where the order went: the delivery address, or the billing one when there is none. */
	private static function country( $native ): string {
		foreach ( array( 'shipping_address', 'billing_address' ) as $relation ) {
			$row     = is_object( $native ) ? ( $native->{$relation} ?? null ) : null;
			$country = strtoupper( trim( (string) ( $row->country ?? '' ) ) );
			if ( '' !== $country ) {
				return $country;
			}
		}
		return '';
	}

	/**
	 * What the buyer kept, net of VAT, in the order's own currency, in minor units.
	 *
	 * FluentCart keeps every figure in minor units already. A partly refunded order counts only what
	 * was kept, and the refund is taken net in the same proportion as the order itself - FluentCart
	 * records a refund as one sum, without saying how much of it was VAT.
	 */
	private static function net( FluentOrder $order ): int {
		$native = $order->native();
		$gross  = (int) round( (float) ( $native->total_amount ?? 0 ) );
		$tax    = (int) round( (float) ( $native->tax_total ?? 0 ) );
		$net    = $gross - $tax;
		$refund = (int) round( (float) ( $native->total_refund ?? 0 ) );
		if ( $refund > 0 && $gross > 0 ) {
			$net -= Money::div_round( $refund * $net, $gross );
		}
		return max( 0, $net );
	}
}
