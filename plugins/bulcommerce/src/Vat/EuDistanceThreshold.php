<?php
/**
 * The EUR 10,000 combined EU distance-selling threshold (art. 20б of the VAT Act / art. 59c of the
 * VAT Directive). Below it, B2C sales of goods to buyers in other EU member states may stay at
 * Bulgarian VAT; at or above it — in this calendar year or the last one — VAT is due in the buyer's
 * own country instead, through OSS or a registration there. This only counts and warns: it never
 * changes what VAT an order is charged, and crossing the threshold is the merchant's own call to make
 * with their accountant.
 *
 * What counts: orders shipped to an EU member state other than Bulgaria, charged Bulgarian VAT —
 * never one already under EuVatRegime's own B2B reverse-charge / intra-Community-supply rule, which
 * is a different mechanism and never counts towards this consumer threshold — with a paid or
 * cash-on-delivery status, net of VAT, converted to euro at each order's own currency and date. Sales
 * of electronically supplied services count towards the same combined threshold too (art. 20б); those
 * are a separate setting (DigitalServices) and are not summed here — a shop selling both should add
 * its digital-services total by hand when judging how close it is to the limit.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Vat;

use BulCommerce\Settings;
use BulCommerce\Support\Alerts;
use BulCommerce\Support\EcbRates;

final class EuDistanceThreshold {

	public const THRESHOLD_MINOR = 1000000; // EUR 10,000.00

	/** Order statuses that never represent a real, counted sale. */
	private const IGNORED_STATUSES = array( 'failed', 'cancelled', 'checkout-draft', 'pending', 'refunded', 'trash' );

	/** Share of the threshold at which to warn, checked from the highest down so only one alert fires. */
	private const LEVELS = array( 1.0, 0.8 );

	/** Background re-check of the year's total, scheduled off the order-save request. */
	public const RECHECK_HOOK = 'bulcom_eu_distance_recheck';

	/** The day the admin safety net last refreshed the total, so it runs at most once a day. */
	private const CHECKED_OPTION = 'bulcom_eu_distance_checked';

	public function register(): void {
		add_action( 'woocommerce_order_status_changed', array( $this, 'after_status_change' ), 20, 4 );
		add_action( self::RECHECK_HOOK, array( self::class, 'check' ) );
		add_action( 'admin_init', array( self::class, 'daily_safety_net' ) );
		// The same moments on the other shop. A FluentCart sale counts towards the very same threshold,
		// so it must also make the year's total stale - otherwise the figure is an hour old at best and,
		// on a shop that sells only through FluentCart, a whole day old through the safety net alone.
		if ( \BulCommerce\Store::has_fluent() ) {
			foreach ( array( 'fluent_cart/order_paid_done', 'fluent_cart/order_refunded', 'fluent_cart/order_partially_refunded', 'fluent_cart/order_status_changed_to_canceled', 'fluent_cart/order_completed' ) as $hook ) {
				add_action( $hook, array( $this, 'after_fluent_order' ), 20 );
			}
		}
	}

	/**
	 * A FluentCart order has changed in a way that could change the year's total.
	 *
	 * @param mixed $payload the order, or whatever FluentCart hands this particular hook
	 */
	public function after_fluent_order( $payload = null ): void {
		if ( ! Settings::vat_registered() ) {
			return;
		}
		$order   = is_object( $payload ) ? $payload : null;
		$created = (string) ( $order->created_at ?? '' );
		$year    = '' !== $created ? (int) substr( $created, 0, 4 ) : (int) current_datetime()->format( 'Y' );
		$this->restate( $year > 2000 ? $year : (int) current_datetime()->format( 'Y' ) );
	}

	/** Throw away the year's total and have it summed again, off this request. */
	private function restate( int $year ): void {
		delete_transient( self::cache_key( $year ) );
		if ( function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::RECHECK_HOOK, array( $year ) ) ) {
			wp_schedule_single_event( time() + 30, self::RECHECK_HOOK, array( $year ) );
		}
	}

	/**
	 * A safety net for sites whose WP-Cron does not run: the background re-check would never fire there, so
	 * once a day, on an admin request, make sure this year's total is refreshed and its warning raised.
	 * Cheap when the cron did run (the hour-long cache is still warm); it re-sums only when it is stale.
	 */
	public static function daily_safety_net(): void {
		if ( ! Settings::vat_registered() ) {
			return;
		}
		$today = current_datetime()->format( 'Y-m-d' );
		if ( (string) get_option( self::CHECKED_OPTION ) === $today ) {
			return;
		}
		update_option( self::CHECKED_OPTION, $today );
		self::check( (int) current_datetime()->format( 'Y' ) );
	}

	/**
	 * @param int                $order_id
	 * @param string             $old_status
	 * @param string             $new_status
	 * @param \WC_Order|int|null $order
	 */
	public function after_status_change( $order_id, $old_status = '', $new_status = '', $order = null ): void {
		if ( ! Settings::vat_registered() ) {
			return;
		}
		$order = $order instanceof \WC_Order ? $order : wc_get_order( (int) $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		// An order that has just stopped counting - cancelled, refunded - matters as much as one that has
		// started. Returning here on that left the hour-old total still holding money the shop never kept,
		// and a reading in that window could cross the threshold on it; the alert is then raised once and
		// silenced for the rest of the year, so the correction never reaches the merchant.
		$created = $order->get_date_created();
		$year    = $created ? (int) $created->date( 'Y' ) : (int) current_datetime()->format( 'Y' );
		// Re-summing every order of the year is heavy, so it runs off the order-save request, in the
		// background. WordPress de-duplicates identical single events within ten minutes, so a batch of
		// status changes coalesces into one re-check.
		$this->restate( $year );
	}

	/** Whether this order is the kind that counts towards the threshold at all. */
	private static function counts( \WC_Order $order ): bool {
		if ( in_array( $order->get_status(), self::IGNORED_STATUSES, true ) ) {
			return false;
		}
		if ( ! in_array( $order->get_status(), wc_get_is_paid_statuses(), true ) && 'cod' !== $order->get_payment_method() ) {
			return false;
		}
		$country = strtoupper( (string) ( $order->get_shipping_country() ?: $order->get_billing_country() ) );
		if ( '' === $country || 'BG' === $country || ! function_exists( 'WC' ) || ! WC()->countries ) {
			return false;
		}
		if ( ! in_array( $country, WC()->countries->get_european_union_countries( 'eu_vat' ), true ) ) {
			return false;
		}
		return ! EuVatRegime::applies( EuVatRegime::for_order( $order ) );
	}

	/** This year's running total, in EUR minor units — cached, since it sums every matching order. */
	public static function year_total( int $year = 0 ): int {
		$year   = $year > 0 ? $year : (int) current_datetime()->format( 'Y' );
		$cached = get_transient( self::cache_key( $year ) );
		if ( false !== $cached ) {
			// Without a persistent object cache the value round-trips through the options table and comes
			// back as a numeric string, so compare against false and cast, rather than checking is_int().
			return (int) $cached;
		}
		$total = self::compute( $year );
		set_transient( self::cache_key( $year ), $total, HOUR_IN_SECONDS );
		return $total;
	}

	private static function cache_key( int $year ): string {
		return 'bulcom_eu_distance_total_' . $year;
	}

	/**
	 * The orders that could possibly count, by id. Only distance sales count, so the country does the work
	 * here in the database rather than in PHP: a shop selling inside Bulgaria has no candidates at all and
	 * this costs one indexed query, where loading the year's orders to then discard almost every one of them
	 * cost a shop with tens of thousands of them its memory limit, on an ordinary admin page load.
	 *
	 * Deliberately generous: a row for either address in a counting country makes an order a candidate, and
	 * counts() then decides. It must not miss one, and it is free to offer too many.
	 *
	 * @return int[]
	 */
	private static function candidate_ids( int $year ): array {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! function_exists( 'wc_get_order_statuses' ) || ! function_exists( 'WC' ) || ! WC()->countries ) {
			return array();
		}
		$countries = array_values( array_diff( (array) WC()->countries->get_european_union_countries( 'eu_vat' ), array( 'BG' ) ) );
		$statuses  = array_values( array_diff( array_keys( wc_get_order_statuses() ), array_map( static fn( string $s ): string => 'wc-' . $s, self::IGNORED_STATUSES ) ) );
		if ( ! $countries || ! $statuses ) {
			return array();
		}
		$country_places = implode( ',', array_fill( 0, count( $countries ), '%s' ) );
		$status_places  = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		// The threshold is a calendar year in the shop's own time, but the columns compared below are the
		// GMT ones (date_created_gmt / post_date_gmt), so the year's local bounds are converted to GMT.
		// Writing them as GMT directly would shift the year edges by the shop's offset - on a Sofia shop a
		// sale just after local New Year lands in GMT December and would fall in the wrong year.
		$from = get_gmt_from_date( $year . '-01-01 00:00:00' );
		$to   = get_gmt_from_date( $year . '-12-31 23:59:59' );
		$hpos           = class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		if ( $hpos ) {
			$orders    = $wpdb->prefix . 'wc_orders';
			$addresses = $wpdb->prefix . 'wc_order_addresses';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names and placeholder lists are code-built, values are bound via prepare.
			$sql = "SELECT DISTINCT o.id FROM `$orders` o INNER JOIN `$addresses` a ON a.order_id = o.id WHERE o.type = 'shop_order' AND o.status IN ($status_places) AND o.date_created_gmt >= %s AND o.date_created_gmt <= %s AND a.country IN ($country_places)";
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names and placeholder lists are code-built, values are bound via prepare.
			$sql = "SELECT DISTINCT p.ID FROM `{$wpdb->posts}` p INNER JOIN `{$wpdb->postmeta}` pm ON pm.post_id = p.ID WHERE p.post_type = 'shop_order' AND p.post_status IN ($status_places) AND p.post_date_gmt >= %s AND p.post_date_gmt <= %s AND pm.meta_key IN ('_shipping_country','_billing_country') AND pm.meta_value IN ($country_places)";
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reporting query behind the hour-long transient in year_total(); values bound below.
		$ids = $wpdb->get_col( $wpdb->prepare( $sql, array_merge( $statuses, array( $from, $to ), $countries ) ) );
		return array_map( 'intval', (array) $ids );
	}

	private static function compute( int $year ): int {
		$rates = new EcbRates();
		// Both shops, into one figure: the threshold is about the shop, not about the plugin a sale came
		// through, and a shop selling through both passes it on the two of them together.
		$total = \BulCommerce\FluentCart\EuSales::year_total( $year, $rates );
		if ( ! function_exists( 'wc_get_order' ) ) {
			return $total;
		}
		// One order in hand at a time: each is let go of on the next turn of the loop, so the cost no longer
		// grows with the size of the year.
		foreach ( self::candidate_ids( $year ) as $id ) {
			$order = wc_get_order( $id );
			if ( ! $order instanceof \WC_Order || ! self::counts( $order ) ) {
				continue;
			}
			// Net of the goods, less any partial refund: a fully refunded order is already excluded by its
			// status, but a partly refunded one must count only what the buyer kept toward the threshold.
			$net = (float) $order->get_total() - (float) $order->get_total_tax()
				- ( (float) $order->get_total_refunded() - (float) $order->get_total_tax_refunded() );
			$currency = $order->get_currency();
			if ( 'EUR' !== $currency ) {
				$date = $order->get_date_created();
				try {
					$found      = $rates->rate( $currency, $date ? $date->date( 'Y-m-d' ) : current_datetime()->format( 'Y-m-d' ) );
					$conversion = new CurrencyConversion( $currency, (string) $found['rate'], (string) $found['date'] );
					$total     += $conversion->to_eur( Money::to_minor( $net ) );
				} catch ( \Throwable $e ) {
					continue; // no rate available for that date: left out rather than guessed
				}
				continue;
			}
			$total += Money::to_minor( $net );
		}
		return $total;
	}

	/** Raises at most one alert a year, at the highest level reached. Run in the background (see register()). */
	public static function check( int $year ): void {
		$total = self::year_total( $year );
		foreach ( self::LEVELS as $level ) {
			if ( $total < (int) round( self::THRESHOLD_MINOR * $level ) ) {
				continue;
			}
			$key = 'eu_distance_threshold_' . $year . '_' . ( 1.0 === $level ? 'over' : 'near' );
			Alerts::raise_once( $key, self::message( $level, $total ), YEAR_IN_SECONDS );
			return;
		}
	}

	private static function message( float $level, int $total_minor ): string {
		// The shop's own way of writing money, not wc_price(): on a shop that sells only through
		// FluentCart there is no such function, and the warning that the threshold has been passed would
		// have died trying to say so.
		$total = \BulCommerce\Store::money( $total_minor, 'EUR' );
		if ( $level >= 1.0 ) {
			/* translators: %s: this year's running total of EU distance sales, in euro */
			return sprintf( __( 'Sales of goods to buyers in other EU countries this year have reached %s - at or above the EUR 10,000 combined threshold (art. 20б VAT Act), VAT on these sales is due in the buyer\'s own country instead of Bulgaria\'s. Talk to your accountant about registering for OSS, or in each country.', 'bulcommerce' ), $total );
		}
		/* translators: %s: this year's running total of EU distance sales, in euro */
		return sprintf( __( 'Sales of goods to buyers in other EU countries this year have reached %s - getting close to the EUR 10,000 combined threshold (art. 20б VAT Act), above which VAT is due in the buyer\'s own country instead of Bulgaria\'s.', 'bulcommerce' ), $total );
	}
}
