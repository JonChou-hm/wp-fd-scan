<?php
/**
 * Figures for a period on the dashboard: revenue, order value, courier labels,
 * cash on delivery, refunds, couriers, payments, statuses, documents,
 * destinations, products and new or returning customers.
 *
 * Computed from the orders of the period (at most MAX_ORDERS, newest first)
 * and kept for five minutes; "Refresh" computes them again.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Documents\DocumentType;
use BulCommerce\Install\Schema;
use BulCommerce\Shipping\CodLedger;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\Delivery;
use BulCommerce\Shipping\WaybillService;
use BulCommerce\Vat\Money;

final class DashboardStats {

	public const RANGES = array( 'today', '7d', '30d' );

	private const MAX_ORDERS = 2000;

	private const CACHE_SECONDS = 300;

	/** Statuses that are not real sales. */
	private const IGNORED = array( 'failed', 'cancelled', 'checkout-draft', 'trash' );

	public static function cache_key( string $range ): string {
		return 'bulcom_dash_' . ( strlen( $range ) > 20 ? md5( $range ) : $range ) . '_' . \BulCommerce\Store::currency() . '_' . \BulCommerce\Settings::cache_version();
	}

	public static function forget(): void {
		foreach ( self::RANGES as $range ) {
			delete_transient( self::cache_key( $range ) );
		}
	}

	/**
	 * A period the dashboard may be asked for: one of the quick ranges, or two dates of the
	 * merchant's own as "custom:FROM:TO".
	 */
	public static function valid( string $range ): string {
		if ( in_array( $range, self::RANGES, true ) || self::dates( $range ) ) {
			return $range;
		}
		return '7d';
	}

	/** @return array{0:string,1:string}|null the two dates of a custom range, oldest first */
	public static function dates( string $range ): ?array {
		if ( ! preg_match( '/^custom:(\d{4}-\d{2}-\d{2}):(\d{4}-\d{2}-\d{2})$/', $range, $m ) ) {
			return null;
		}
		foreach ( array( $m[1], $m[2] ) as $date ) {
			[ $y, $mo, $d ] = array_map( 'intval', explode( '-', $date ) );
			if ( ! checkdate( $mo, $d, $y ) ) {
				return null;
			}
		}
		// Typed the other way round is still a period, not an error.
		return $m[1] <= $m[2] ? array( $m[1], $m[2] ) : array( $m[2], $m[1] );
	}

	/** @return array{0:int,1:int} start and end timestamps of the period */
	public static function period( string $range, ?int $now = null ): array {
		$now   = $now ?? time();
		$today = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( wp_timezone() )->setTime( 0, 0 )->getTimestamp();
		$dates = self::dates( $range );
		if ( $dates ) {
			$zone = wp_timezone();
			$from = ( new \DateTimeImmutable( $dates[0] . ' 00:00:00', $zone ) )->getTimestamp();
			// To the last second of the closing day, so a one-day period is that whole day.
			$to   = ( new \DateTimeImmutable( $dates[1] . ' 23:59:59', $zone ) )->getTimestamp();
			return array( $from, $to );
		}
		return match ( $range ) {
			'today' => array( $today, $now ),
			'30d'   => array( $today - 29 * DAY_IN_SECONDS, $now ),
			default => array( $today - 6 * DAY_IN_SECONDS, $now ),
		};
	}

	/**
	 * The figures for a period, kept for a few minutes.
	 *
	 * "Refresh" asks for them fresh instead of clearing the cache: a period of the merchant's own has
	 * a key of its own, and forget() can only name the quick ranges. Without this the button did
	 * nothing at all on a period of one's own - the same figures came back for five minutes and
	 * nothing on the screen said why.
	 */
	public function get( string $range, bool $fresh = false ): array {
		$range = self::valid( $range );
		if ( ! $fresh ) {
			$cached = get_transient( self::cache_key( $range ) );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		$stats = $this->compute( $range );
		set_transient( self::cache_key( $range ), $stats, self::CACHE_SECONDS );
		return $stats;
	}

	public function compute( string $range, ?int $now = null ): array {
		[ $from, $to ] = self::period( $range, $now );
		$length        = $to - $from;
		$orders        = $this->orders( $from, $to, self::MAX_ORDERS );
		$previous      = $this->orders( $from - max( $length, DAY_IN_SECONDS ), $from - 1, self::MAX_ORDERS );

		$paid_statuses = function_exists( 'wc_get_is_paid_statuses' ) ? wc_get_is_paid_statuses() : array();
		$out           = array(
			'range'        => $range,
			'from'         => $from,
			'to'           => $to,
			'computed_at'  => time(),
			'capped'       => count( $orders ) >= self::MAX_ORDERS,
			'orders'       => count( $orders ),
			'revenue'      => 0,
			'prev_revenue' => 0,
			'prev_orders'  => count( $previous ),
			'labels'       => 0,
			'need_label'   => 0,
			'courier_orders' => 0,
			'cod_total'    => 0,
			'cod_orders'   => 0,
			'couriers'     => array(),
			'payments'     => array( 'cod' => 0, 'prepaid' => 0 ),
			'statuses'     => array(),
			'destinations' => array(),
			'products'     => array(),
			'customers'    => array( 'new' => 0, 'returning' => 0 ),
		);

		$emails = array();
		foreach ( $orders as $order ) {
			$total = Money::to_minor( (float) $order->get_total() );
			if ( in_array( $order->get_status(), $paid_statuses, true ) || 'cod' === $order->get_payment_method() ) {
				$out['revenue'] += $total;
			}
			$status                     = wc_get_order_status_name( $order->get_status() );
			$out['statuses'][ $status ] = ( $out['statuses'][ $status ] ?? 0 ) + 1;

			if ( 'cod' === $order->get_payment_method() ) {
				++$out['payments']['cod'];
				++$out['cod_orders'];
				$out['cod_total'] += $total;
			} else {
				++$out['payments']['prepaid'];
			}

			$delivery = Delivery::from_order( $order );
			$waybill  = WaybillService::active( $order );
			// A waybill names its courier even when the order has no delivery details (e.g. created by hand).
			$courier = $delivery?->courier ?? ( $waybill ? $waybill->courier : $this->courier_of_shipping( $order ) );
			if ( '' !== $courier ) {
				++$out['courier_orders'];
				$out['couriers'][ $courier ] = ( $out['couriers'][ $courier ] ?? 0 ) + 1;
				if ( $waybill ) {
					++$out['labels'];
				} elseif ( in_array( $order->get_status(), array( 'processing', 'on-hold' ), true ) ) {
					++$out['need_label'];
				}
			} elseif ( $order->get_items( 'shipping' ) ) {
				$out['couriers']['other'] = ( $out['couriers']['other'] ?? 0 ) + 1;
			}

			$city = trim( (string) ( $delivery?->city_name ?: ( $order->get_shipping_city() ?: $order->get_billing_city() ) ) );
			if ( '' !== $city ) {
				$key                                = mb_strtolower( $city );
				$out['destinations'][ $key ]        ??= array( 'name' => mb_convert_case( $city, MB_CASE_TITLE ), 'orders' => 0 );
				++$out['destinations'][ $key ]['orders'];
			}

			foreach ( $order->get_items() as $item ) {
				if ( ! $item instanceof \WC_Order_Item_Product ) {
					continue;
				}
				$id                           = $item->get_variation_id() ?: $item->get_product_id();
				$out['products'][ $id ]     ??= array( 'name' => $item->get_name(), 'qty' => 0, 'total' => 0 );
				$out['products'][ $id ]['qty']   += (float) $item->get_quantity();
				$out['products'][ $id ]['total'] += Money::to_minor( (float) $item->get_total() + (float) $item->get_total_tax() );
			}

			$email = strtolower( trim( $order->get_billing_email() ) );
			if ( '' !== $email ) {
				$emails[ $email ] = true;
			}
		}
		// New-vs-returning in ONE query for the (capped) distinct customers, instead of a query per e-mail.
		$emails_list = array_slice( array_keys( $emails ), 0, 400 );
		$returning   = $this->returning_emails( $emails_list, $from );
		foreach ( $emails_list as $email ) {
			++$out['customers'][ isset( $returning[ $email ] ) ? 'returning' : 'new' ];
		}
		foreach ( $previous as $order ) {
			if ( in_array( $order->get_status(), $paid_statuses, true ) || 'cod' === $order->get_payment_method() ) {
				$out['prev_revenue'] += Money::to_minor( (float) $order->get_total() );
			}
		}

		arsort( $out['couriers'] );
		arsort( $out['statuses'] );
		uasort( $out['destinations'], static fn( $a, $b ) => $b['orders'] <=> $a['orders'] );
		$out['destinations'] = array_slice( array_values( $out['destinations'] ), 0, 5 );
		uasort( $out['products'], static fn( $a, $b ) => $b['total'] <=> $a['total'] );
		$out['products'] = array_slice( array_values( $out['products'] ), 0, 5 );

		$refunds             = $this->refunds( $from, $to );
		$out['refunds']      = $refunds['total'];
		$out['refund_count'] = $refunds['orders'];
		$out['documents']    = $this->documents( $from, $to );
		$out['cod']          = ( new CodLedger() )->totals( $from, $to );
		// A shop selling through FluentCart as well has cash on delivery there too, and it is the same
		// couriers carrying it: one figure for the shop, not one per plugin under it. The same goes for
		// the parcels - the waybills, what is still waiting for one and which courier carries how much
		// are this plugin's own work on both shops, and the screen says as much.
		if ( \BulCommerce\Store::has_fluent() ) {
			foreach ( ( new \BulCommerce\FluentCart\Cod() )->totals( $from, $to ) as $key => $value ) {
				$out['cod'][ $key ] = (int) ( $out['cod'][ $key ] ?? 0 ) + (int) $value;
			}
			$fluent = ( new \BulCommerce\FluentCart\ShippingStats() )->totals( $from, $to );
			foreach ( $fluent['couriers'] as $courier => $count ) {
				$out['couriers'][ $courier ] = ( $out['couriers'][ $courier ] ?? 0 ) + (int) $count;
			}
			foreach ( array( 'labels', 'need_label', 'courier_orders', 'cod_total', 'cod_orders' ) as $key ) {
				$out[ $key ] = (int) $out[ $key ] + (int) $fluent[ $key ];
			}
			arsort( $out['couriers'] );
		}
		return $out;
	}

	/** @return \WC_Order[] */
	private function orders( int $from, int $to, int $limit ): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array(); // no WooCommerce: its figures are not this shop's figures, and the screen says so
		}
		$statuses = array_diff( array_map( static fn( $s ) => preg_replace( '/^wc-/', '', $s ), array_keys( wc_get_order_statuses() ) ), self::IGNORED );
		return array_values(
			array_filter(
				wc_get_orders(
					array(
						'date_created' => $from . '...' . $to,
						'status'       => array_values( $statuses ),
						'type'         => 'shop_order',
						'limit'        => $limit,
						'orderby'      => 'date',
						'order'        => 'DESC',
					)
				),
				static fn( $o ) => $o instanceof \WC_Order
			)
		);
	}

	/**
	 * Which of these billing e-mails already had an order before $before — resolved in a single query
	 * (HPOS or the legacy posts store), instead of one wc_get_orders per e-mail.
	 *
	 * @param string[] $emails lowercased, unique
	 * @return array<string,true> keyed by the e-mails that are returning customers
	 */
	private function returning_emails( array $emails, int $before ): array {
		global $wpdb;
		$emails = array_values( array_filter( array_unique( $emails ) ) );
		if ( ! $emails ) {
			return array();
		}
		$place = implode( ',', array_fill( 0, count( $emails ), '%s' ) );
		$cut   = gmdate( 'Y-m-d H:i:s', $before );
		$hpos  = class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		if ( $hpos ) {
			$table = $wpdb->prefix . 'wc_orders';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name and placeholder list are code-built, values are bound via prepare.
			$sql = "SELECT DISTINCT LOWER(billing_email) FROM `$table` WHERE type = 'shop_order' AND date_created_gmt < %s AND LOWER(billing_email) IN ($place)";
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names and placeholder list are code-built, values are bound via prepare.
			$sql = "SELECT DISTINCT LOWER(pm.meta_value) FROM `{$wpdb->postmeta}` pm INNER JOIN `{$wpdb->posts}` p ON p.ID = pm.post_id WHERE pm.meta_key = '_billing_email' AND p.post_type = 'shop_order' AND p.post_date_gmt < %s AND LOWER(pm.meta_value) IN ($place)";
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- reporting query behind a 5-min transient; values bound below.
		$rows = $wpdb->get_col( $wpdb->prepare( $sql, array_merge( array( $cut ), $emails ) ) );
		return array_fill_keys( array_map( 'strval', (array) $rows ), true );
	}

	/** Courier of a delivery that uses the order address (no picker delivery saved). */
	private function courier_of_shipping( \WC_Order $order ): string {
		foreach ( $order->get_items( 'shipping' ) as $item ) {
			if ( preg_match( '/^bulcom_([a-z0-9]+)_/', (string) $item->get_method_id(), $m ) ) {
				return $m[1];
			}
		}
		return '';
	}

	/** @return array{total:int,orders:int} */
	private function refunds( int $from, int $to ): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array( 'total' => 0, 'orders' => 0 );
		}
		$refunds = wc_get_orders(
			array(
				'type'         => 'shop_order_refund',
				'date_created' => $from . '...' . $to,
				'limit'        => self::MAX_ORDERS,
			)
		);
		$total   = 0;
		$parents = array();
		foreach ( $refunds as $refund ) {
			if ( $refund instanceof \WC_Order_Refund ) {
				$total                                  += Money::to_minor( abs( (float) $refund->get_amount() ) );
				$parents[ $refund->get_parent_id() ] = true;
			}
		}
		return array(
			'total'  => $total,
			'orders' => count( $parents ),
		);
	}

	/** @return array<string,int> documents issued in the period by type */
	private function documents( int $from, int $to ): array {
		global $wpdb;
		$tz   = wp_timezone();
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT doc_type, COUNT(*) AS n FROM ' . Schema::documents_table() . ' WHERE issued_at BETWEEN %s AND %s GROUP BY doc_type', ( new \DateTimeImmutable( '@' . $from ) )->setTimezone( $tz )->format( 'Y-m-d H:i:s' ), ( new \DateTimeImmutable( '@' . $to ) )->setTimezone( $tz )->format( 'Y-m-d H:i:s' ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the plugin's own table.
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['doc_type'] ] = (int) $row['n'];
		}
		return $out;
	}

	/** Name of a courier id for display ("other" = any other delivery). */
	public static function courier_name( string $id ): string {
		if ( 'other' === $id ) {
			return __( 'Other delivery', 'bulcommerce' );
		}
		return ( CourierProfiles::all()[ $id ] ?? null )?->name() ?? $id;
	}

	public static function document_label( string $type ): string {
		return DocumentType::label( $type );
	}
}
