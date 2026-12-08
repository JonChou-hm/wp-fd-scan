<?php
/**
 * Report engine.
 *
 * @package SalesLens
 */

namespace SalesLens;

defined( 'ABSPATH' ) || exit;

/**
 * Builds sales reports for any range, with a comparison range, chart series and breakdowns.
 *
 * Metric definitions (aligned with common ecommerce reporting):
 * - Gross sales   = product subtotals before discounts (excl. tax and shipping).
 * - Discounts     = coupon / discount amounts.
 * - Refunds       = refunds issued in the period (counted on the refund date).
 * - Net sales     = gross sales − discounts − refunds.
 * - Shipping, Taxes as charged on orders.
 * - Total sales   = order totals (incl. shipping, tax, fees) − refunds.
 * - Avg. order value = (gross sales − discounts) ÷ orders.
 */
class Report {

	const BATCH = 200;

	/**
	 * KPI keys exposed to the UI, in display order.
	 */
	const KPIS = array( 'total_sales', 'net_sales', 'orders', 'aov', 'items', 'items_per_order', 'customers', 'returning_rate', 'gross_sales', 'discounts', 'refunds', 'shipping', 'taxes', 'refund_rate', 'discounted_rate' );

	/**
	 * KPIs that are percentages (change shown in percentage points).
	 */
	const RATE_KPIS = array( 'returning_rate', 'refund_rate', 'discounted_rate' );

	/**
	 * Per-request category cache.
	 *
	 * @var array
	 */
	private static $cat_cache = array();

	/**
	 * Build (or load from cache) a full report.
	 *
	 * @param array $args {type, date, start, end, compare, compare_date, compare_start, compare_end, granularity}.
	 * @return array|\WP_Error
	 */
	public static function get( array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'type'          => 'month',
				'date'          => null,
				'start'         => null,
				'end'           => null,
				'compare'       => 'previous',
				'compare_date'  => null,
				'compare_start' => null,
				'compare_end'   => null,
				'granularity'   => null,
			)
		);

		$range = Range::resolve( $args['type'], $args['date'], $args['start'], $args['end'] );
		if ( is_wp_error( $range ) ) {
			return $range;
		}
		$cmp = Range::compare( $range, $args['compare'], $args['compare_date'], $args['compare_start'], $args['compare_end'] );
		if ( is_wp_error( $cmp ) ) {
			return $cmp;
		}

		$allowed = Range::allowed_granularities( $range );
		$gran    = in_array( $args['granularity'], $allowed, true ) ? $args['granularity'] : Range::default_granularity( $range );

		$statuses  = Settings::statuses();
		$cache_key = 'sales_lens_r_' . md5(
			wp_json_encode(
				array( $range['start'], $range['end'], (int) floor( $range['effective_end'] / 600 ), $cmp ? array( $cmp['start'], $cmp['end'], $cmp['mode'] ) : 0, $gran, $statuses, Plugin::cache_version(), get_option( 'start_of_week' ), Settings::customer_lookups(), get_locale() )
			)
		);
		// While a period is running the key changes every 10 minutes (effective_end is rounded).
		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$cur  = self::aggregate( $range['start'], $range['end'], $range['effective_end'], $gran, 2 );
		$prev = $cmp ? self::aggregate( $cmp['start'], $cmp['end'], $cmp['effective_end'], $gran, 1 ) : null;

		$kpis = array();
		foreach ( self::KPIS as $k ) {
			$v          = $cur['totals'][ $k ];
			$p          = $prev ? $prev['totals'][ $k ] : null;
			$is_rate    = in_array( $k, self::RATE_KPIS, true );
			$kpis[ $k ] = array(
				'value'    => $v,
				'previous' => $p,
				'change'   => null === $p ? null : ( $is_rate ? round( $v - $p, 1 ) : self::pct( $v, $p ) ),
				'unit'     => $is_rate ? 'pp' : 'pct',
			);
		}

		// Add previous values to product / category rows.
		if ( $prev ) {
			foreach ( array( 'products', 'categories' ) as $b ) {
				foreach ( $cur['breakdowns'][ $b ] as &$row ) {
					$p               = isset( $prev['breakdowns'][ $b ][ $row['id'] ] ) ? $prev['breakdowns'][ $b ][ $row['id'] ] : null;
					$row['prev_net'] = $p ? $p['net'] : 0.0;
					$row['prev_qty'] = $p ? $p['qty'] : 0;
					$row['change']   = self::pct( $row['net'], $row['prev_net'] );
				}
				unset( $row );
			}
		}

		$projection = null;
		if ( $range['in_progress'] ) {
			$frac = ( $range['effective_end'] - $range['start'] ) / max( 1, $range['end'] - $range['start'] );
			if ( $frac >= 0.05 && $frac < 1 ) {
				$projection = array(
					'total_sales' => self::money( $cur['totals']['total_sales'] / $frac ),
					'net_sales'   => self::money( $cur['totals']['net_sales'] / $frac ),
					'orders'      => (int) round( $cur['totals']['orders'] / $frac ),
					'elapsed_pct' => round( $frac * 100, 1 ),
				);
			}
		}

		$report             = array(
			'version'          => SALES_LENS_VERSION,
			'range'            => $range,
			'compare'          => $cmp,
			'granularity'      => $gran,
			'granularities'    => $allowed,
			'kpis'             => $kpis,
			'projection'       => $projection,
			'series'           => $cur['series'],
			'compare_series'   => $prev ? $prev['series'] : array(),
			'breakdowns'       => self::list_breakdowns( $cur['breakdowns'] ),
			'statuses'         => $cur['statuses'],
			'heatmap'          => $cur['heatmap'],
			'customers_meta'   => $cur['customers_meta'],
			'counted_statuses' => $statuses,
			'currency'         => get_woocommerce_currency(),
			'generated_at'     => Range::now()->format( DATE_ATOM ),
		);
		$report['insights'] = Insights::rules( $report );

		/**
		 * Filter the finished report before caching.
		 *
		 * @param array $report Report.
		 * @param array $args   Request args.
		 */
		$report = apply_filters( 'sales_lens_report', $report, $args );

		set_transient( $cache_key, $report, $range['in_progress'] ? 10 * MINUTE_IN_SECONDS : DAY_IN_SECONDS );
		return $report;
	}

	/**
	 * Trend: the last N periods of a type (e.g. last 12 months), for the trend chart.
	 *
	 * @param string      $type Type (not custom).
	 * @param string|null $date Anchor date.
	 * @return array|\WP_Error
	 */
	public static function trend( $type, $date = null ) {
		if ( ! is_string( $type ) || ! array_key_exists( $type, Range::TREND ) ) {
			return new \WP_Error( 'sales_lens_no_trend', __( 'Trend is not available for custom ranges.', 'sales-lens' ), array( 'status' => 400 ) );
		}
		$range = Range::resolve( $type, $date );
		if ( is_wp_error( $range ) ) {
			return $range;
		}
		$n     = Range::TREND[ $type ];
		$first = Range::step( ( new \DateTimeImmutable( '@' . $range['start'] ) )->setTimezone( Range::tz() ), $type, -( $n - 1 ) );

		$key    = 'sales_lens_t_' . md5( wp_json_encode( array( $type, $range['start'], (int) floor( $range['effective_end'] / 600 ), Settings::statuses(), Plugin::cache_version(), get_option( 'start_of_week' ) ) ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$agg  = self::aggregate( $first->getTimestamp(), $range['end'], $range['end'], $type, 0 );
		$rows = array();
		foreach ( $agg['series'] as $b ) {
			$rows[] = array(
				'label'       => $b['label'],
				'short'       => $b['short'],
				'date'        => wp_date( 'Y-m-d', $b['start'], Range::tz() ),
				'total_sales' => $b['total_sales'],
				'net_sales'   => $b['net_sales'],
				'orders'      => $b['orders'],
				'aov'         => $b['aov'],
				'items'       => $b['items'],
				'customers'   => $b['customers'],
			);
		}
		$out = array(
			'type'   => $type,
			'series' => $rows,
		);
		set_transient( $key, $out, $range['in_progress'] ? 10 * MINUTE_IN_SECONDS : DAY_IN_SECONDS );
		return $out;
	}

	/**
	 * One pass over orders (and refunds) in [start, end).
	 *
	 * @param int    $start  Start ts.
	 * @param int    $end    End ts (buckets run to here).
	 * @param int    $cutoff Totals/breakdowns only count orders before this ts ("to date").
	 * @param string $gran   Bucket granularity.
	 * @param int    $level  2 = everything (current range), 1 = totals + products/categories + customers (comparison), 0 = series only (trend).
	 * @return array
	 */
	private static function aggregate( $start, $end, $cutoff, $gran, $level ) {
		$full    = 2 === $level;
		$buckets = Range::buckets( $start, $end, $gran );
		$series  = array();
		foreach ( $buckets as $b ) {
			$series[] = array(
				'acc'  => self::empty_acc(),
				'cust' => array(),
			);
		}
		$totals    = self::empty_acc();
		$customers = array();
		$bd        = array(
			'products'   => array(),
			'categories' => array(),
			'payment'    => array(),
			'locations'  => array(),
			'coupons'    => array(),
			'customers'  => array(),
		);
		$heat      = array_fill( 0, 7, array_fill( 0, 24, array( 0, 0.0 ) ) );
		$sow       = (int) get_option( 'start_of_week', 1 );
		$tz        = Range::tz();
		$statuses  = Settings::statuses();

		$page = 1;
		do {
			$res = wc_get_orders(
				array(
					'type'         => 'shop_order',
					'status'       => $statuses,
					'date_created' => $start . '...' . ( $end - 1 ),
					'limit'        => self::BATCH,
					'page'         => $page,
					'paginate'     => true,
					'orderby'      => 'date',
					'order'        => 'ASC',
				)
			);
			foreach ( $res->orders as $order ) {
				if ( ! $order instanceof \WC_Order && ! method_exists( $order, 'get_subtotal' ) ) {
					continue;
				}
				$created = $order->get_date_created();
				if ( ! $created ) {
					continue;
				}
				$ts  = $created->getTimestamp();
				$idx = self::find( $buckets, $ts );

				$v    = array(
					'gross'     => (float) $order->get_subtotal(),
					'discounts' => (float) $order->get_discount_total(),
					'shipping'  => (float) $order->get_shipping_total(),
					'taxes'     => (float) $order->get_total_tax(),
					'total'     => (float) $order->get_total(),
					'items'     => (int) $order->get_item_count(),
				);
				$ckey = self::customer_key( $order );

				if ( null !== $idx ) {
					self::add( $series[ $idx ]['acc'], $v );
					$series[ $idx ]['cust'][ $ckey ] = true;
				}
				if ( $ts >= $cutoff || 0 === $level ) {
					continue;
				}

				self::add( $totals, $v );
				$net_line = $v['gross'] - $v['discounts'];

				if ( ! isset( $customers[ $ckey ] ) ) {
					$customers[ $ckey ] = array(
						'user_id' => (int) $order->get_customer_id(),
						'email'   => (string) $order->get_billing_email(),
					);
				}

				// Products & categories.
				foreach ( $order->get_items() as $item ) {
					if ( ! is_callable( array( $item, 'get_product_id' ) ) ) {
						continue;
					}
					$pid  = (int) $item->get_product_id();
					$qty  = (int) $item->get_quantity();
					$line = (float) $item->get_total();
					if ( ! isset( $bd['products'][ $pid ] ) ) {
						$bd['products'][ $pid ] = array(
							'id'     => $pid,
							'name'   => $item->get_name(),
							'qty'    => 0,
							'net'    => 0.0,
							'orders' => 0,
						);
					}
					$bd['products'][ $pid ]['qty'] += $qty;
					$bd['products'][ $pid ]['net'] += $line;
					++$bd['products'][ $pid ]['orders'];

					foreach ( self::categories( $pid ) as $cid => $cname ) {
						if ( ! isset( $bd['categories'][ $cid ] ) ) {
							$bd['categories'][ $cid ] = array(
								'id'   => $cid,
								'name' => $cname,
								'qty'  => 0,
								'net'  => 0.0,
							);
						}
						$bd['categories'][ $cid ]['qty'] += $qty;
						$bd['categories'][ $cid ]['net'] += $line;
					}
				}

				if ( ! $full ) {
					continue;
				}

				// Payment methods.
				$pm = $order->get_payment_method_title();
				$pm = $pm ? $pm : __( 'Other', 'sales-lens' );
				self::bump( $bd['payment'], $pm, array( 'name' => $pm ), $v['total'] );

				// Locations.
				$country = (string) $order->get_billing_country();
				$state   = (string) $order->get_billing_state();
				$lkey    = $country . '|' . $state;
				if ( ! isset( $bd['locations'][ $lkey ] ) ) {
					$bd['locations'][ $lkey ] = array(
						'id'      => $lkey,
						'country' => self::country_name( $country ),
						'state'   => self::state_name( $country, $state ),
						'orders'  => 0,
						'net'     => 0.0,
					);
				}
				++$bd['locations'][ $lkey ]['orders'];
				$bd['locations'][ $lkey ]['net'] += $v['total'];

				// Coupons.
				if ( is_callable( array( $order, 'get_items' ) ) ) {
					foreach ( $order->get_items( 'coupon' ) as $c ) {
						$code = is_callable( array( $c, 'get_code' ) ) ? strtolower( (string) $c->get_code() ) : '';
						if ( '' === $code ) {
							continue;
						}
						if ( ! isset( $bd['coupons'][ $code ] ) ) {
							$bd['coupons'][ $code ] = array(
								'id'       => $code,
								'name'     => $code,
								'orders'   => 0,
								'discount' => 0.0,
								'sales'    => 0.0,
							);
						}
						++$bd['coupons'][ $code ]['orders'];
						$bd['coupons'][ $code ]['discount'] += (float) $c->get_discount();
						$bd['coupons'][ $code ]['sales']    += $net_line;
					}
				}

				// Customers (admin-only view; never sent to AI).
				if ( ! isset( $bd['customers'][ $ckey ] ) ) {
					$name                     = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
					$bd['customers'][ $ckey ] = array(
						'id'      => $ckey,
						'name'    => '' !== $name ? $name : __( 'Guest', 'sales-lens' ),
						'email'   => (string) $order->get_billing_email(),
						'user_id' => (int) $order->get_customer_id(),
						'orders'  => 0,
						'net'     => 0.0,
						'last'    => 0,
					);
				}
				++$bd['customers'][ $ckey ]['orders'];
				$bd['customers'][ $ckey ]['net'] += $v['total'];
				$bd['customers'][ $ckey ]['last'] = max( $bd['customers'][ $ckey ]['last'], $ts );

				// Weekday × hour heatmap (weekday relative to "Week Starts On").
				$local = $created->setTimezone( $tz );
				$wd    = ( (int) $local->format( 'w' ) - $sow + 7 ) % 7;
				$hr    = (int) $local->format( 'G' );
				++$heat[ $wd ][ $hr ][0];
				$heat[ $wd ][ $hr ][1] += $v['total'];
			}
			$pages = (int) $res->max_num_pages;
			unset( $res );
			if ( $pages > 5 && function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime(); // Keep memory flat on large stores.
			}
			++$page;
		} while ( $page <= $pages );

		// Refunds, counted on the refund date.
		$refunded_parents = array();
		$page             = 1;
		do {
			$res = wc_get_orders(
				array(
					'type'         => 'shop_order_refund',
					'date_created' => $start . '...' . ( $end - 1 ),
					'limit'        => self::BATCH,
					'page'         => $page,
					'paginate'     => true,
				)
			);
			foreach ( $res->orders as $refund ) {
				$created = $refund->get_date_created();
				if ( ! $created ) {
					continue;
				}
				$ts     = $created->getTimestamp();
				$amount = abs( (float) $refund->get_amount() );
				$idx    = self::find( $buckets, $ts );
				if ( null !== $idx ) {
					$series[ $idx ]['acc']['refunds'] += $amount;
				}
				if ( $ts < $cutoff ) {
					$totals['refunds']                                 += $amount;
					$refunded_parents[ (int) $refund->get_parent_id() ] = true;
				}
			}
			$pages = (int) $res->max_num_pages;
			unset( $res );
			++$page;
		} while ( $page <= $pages );
		$totals['refunded_orders'] = count( $refunded_parents );

		// Returning customers: had a counted order before this range.
		$meta = $level > 0 ? self::returning( $customers, $start, $statuses ) : array(
			'returning' => 0,
			'new'       => 0,
			'checked'   => 0,
			'sampled'   => false,
		);

		// Finalise.
		$out_series = array();
		foreach ( $buckets as $i => $b ) {
			$m              = self::finalise( $series[ $i ]['acc'] );
			$m['customers'] = count( $series[ $i ]['cust'] );
			$out_series[]   = array_merge( $b, $m );
		}
		$t                        = self::finalise( $totals );
		$t['customers']           = count( $customers );
		$t['new_customers']       = $meta['new'];
		$t['returning_customers'] = $meta['returning'];
		$t['returning_rate']      = $t['customers'] ? round( $meta['returning'] / $t['customers'] * 100, 1 ) : 0.0;

		foreach ( array( 'products', 'categories', 'payment', 'locations', 'coupons', 'customers' ) as $k ) {
			foreach ( $bd[ $k ] as &$row ) {
				foreach ( array( 'net', 'discount', 'sales' ) as $f ) {
					if ( isset( $row[ $f ] ) ) {
						$row[ $f ] = self::money( $row[ $f ] );
					}
				}
			}
			unset( $row );
		}

		$heat_out = array();
		foreach ( $heat as $wd => $hours ) {
			foreach ( $hours as $hr => $cell ) {
				$heat_out[ $wd ][ $hr ] = array( $cell[0], self::money( $cell[1] ) );
			}
		}

		return array(
			'totals'         => $t,
			'series'         => $out_series,
			'breakdowns'     => $bd,
			'heatmap'        => array(
				'days'  => self::weekday_labels( $sow ),
				'cells' => $heat_out,
			),
			'statuses'       => $full ? self::status_counts( $start, $cutoff ) : array(),
			'customers_meta' => $meta,
		);
	}

	/**
	 * New vs returning customers, with a lookup cap for very large ranges.
	 *
	 * @param array $customers Unique customers in range.
	 * @param int   $start     Range start.
	 * @param array $statuses  Counted statuses.
	 * @return array
	 */
	private static function returning( array $customers, $start, array $statuses ) {
		$cap       = Settings::customer_lookups();
		$checked   = 0;
		$returning = 0;
		foreach ( $customers as $key => $c ) {
			if ( $checked >= $cap ) {
				break;
			}
			if ( 0 === strpos( $key, 'guest:' ) ) {
				++$checked; // Guest without email: treat as new.
				continue;
			}
			$q = array(
				'type'         => 'shop_order',
				'status'       => $statuses,
				'date_created' => '<' . $start,
				'limit'        => 1,
				'return'       => 'ids',
			);
			if ( $c['user_id'] > 0 ) {
				$q['customer_id'] = $c['user_id'];
			} else {
				$q['billing_email'] = $c['email'];
			}
			$found = wc_get_orders( $q );
			if ( ! empty( $found ) ) {
				++$returning;
			}
			++$checked;
		}
		$total   = count( $customers );
		$sampled = $checked < $total;
		if ( $sampled && $checked > 0 ) {
			$returning = (int) round( $returning / $checked * $total );
		}
		return array(
			'returning' => $returning,
			'new'       => max( 0, $total - $returning ),
			'checked'   => $checked,
			'sampled'   => $sampled,
		);
	}

	/**
	 * Count orders of every status in a range (operational view: cancelled, failed, pending…).
	 *
	 * @param int $start  Start.
	 * @param int $cutoff End (exclusive).
	 * @return array
	 */
	private static function status_counts( $start, $cutoff ) {
		$out = array();
		if ( $cutoff <= $start ) {
			return $out;
		}
		$counted = Settings::statuses();
		foreach ( wc_get_order_statuses() as $slug => $label ) {
			$s = 0 === strpos( $slug, 'wc-' ) ? substr( $slug, 3 ) : $slug;
			if ( 'checkout-draft' === $s ) {
				continue;
			}
			$res   = wc_get_orders(
				array(
					'type'         => 'shop_order',
					'status'       => array( $s ),
					'date_created' => $start . '...' . ( $cutoff - 1 ),
					'limit'        => 1,
					'paginate'     => true,
					'return'       => 'ids',
				)
			);
			$out[] = array(
				'id'      => $s,
				'name'    => $label,
				'orders'  => (int) $res->total,
				'counted' => in_array( $s, $counted, true ),
			);
		}
		return $out;
	}

	/**
	 * Sort breakdown maps into lists (top 100 each).
	 *
	 * @param array $bd Breakdowns.
	 * @return array
	 */
	private static function list_breakdowns( array $bd ) {
		$sort = array(
			'products'   => 'net',
			'categories' => 'net',
			'payment'    => 'net',
			'locations'  => 'net',
			'coupons'    => 'orders',
			'customers'  => 'net',
		);
		$out  = array();
		foreach ( $sort as $k => $field ) {
			$rows = array_values( $bd[ $k ] );
			usort(
				$rows,
				static function ( $a, $b ) use ( $field ) {
					return $b[ $field ] <=> $a[ $field ];
				}
			);
			$out[ $k ] = array_slice( $rows, 0, 100 );
		}
		foreach ( $out['customers'] as &$c ) {
			$c['last'] = $c['last'] ? wp_date( 'Y-m-d', $c['last'], Range::tz() ) : '';
		}
		unset( $c );
		return $out;
	}

	/**
	 * Stable customer key.
	 *
	 * @param \WC_Order $order Order.
	 * @return string
	 */
	private static function customer_key( $order ) {
		$uid = (int) $order->get_customer_id();
		if ( $uid > 0 ) {
			return 'user:' . $uid;
		}
		$email = strtolower( trim( (string) $order->get_billing_email() ) );
		return '' !== $email ? 'email:' . md5( $email ) : 'guest:' . $order->get_id();
	}

	/**
	 * Product categories (cached per request).
	 *
	 * @param int $pid Product ID.
	 * @return array term_id => name
	 */
	private static function categories( $pid ) {
		if ( ! $pid ) {
			return array();
		}
		if ( ! isset( self::$cat_cache[ $pid ] ) ) {
			$terms = get_the_terms( $pid, 'product_cat' );
			$list  = array();
			if ( is_array( $terms ) ) {
				foreach ( $terms as $t ) {
					$list[ (int) $t->term_id ] = $t->name;
				}
			}
			self::$cat_cache[ $pid ] = $list;
		}
		return self::$cat_cache[ $pid ];
	}

	/**
	 * Country name.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	private static function country_name( $code ) {
		if ( '' === $code ) {
			return __( 'Unknown', 'sales-lens' );
		}
		$list = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();
		return isset( $list[ $code ] ) ? html_entity_decode( $list[ $code ], ENT_QUOTES, 'UTF-8' ) : $code;
	}

	/**
	 * State / emirate name.
	 *
	 * @param string $country Country.
	 * @param string $state   State code.
	 * @return string
	 */
	private static function state_name( $country, $state ) {
		if ( '' === $state ) {
			return '';
		}
		$list = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_states( $country ) : array();
		return is_array( $list ) && isset( $list[ $state ] ) ? html_entity_decode( $list[ $state ], ENT_QUOTES, 'UTF-8' ) : $state;
	}

	/**
	 * Weekday labels starting at the site's first day of week.
	 *
	 * @param int $sow Start of week (0 = Sunday).
	 * @return string[]
	 */
	private static function weekday_labels( $sow ) {
		global $wp_locale;
		$out = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$d     = ( $sow + $i ) % 7;
			$out[] = isset( $wp_locale ) ? $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $d ) ) : gmdate( 'D', strtotime( "Sunday +{$d} days" ) );
		}
		return $out;
	}

	/**
	 * Increment a simple orders/net breakdown row.
	 *
	 * @param array  $map   Map (by reference).
	 * @param string $key   Key.
	 * @param array  $base  Base fields.
	 * @param float  $value Value.
	 */
	private static function bump( array &$map, $key, array $base, $value ) {
		if ( ! isset( $map[ $key ] ) ) {
			$map[ $key ] = array_merge(
				array( 'id' => $key ),
				$base,
				array(
					'orders' => 0,
					'net'    => 0.0,
				)
			);
		}
		++$map[ $key ]['orders'];
		$map[ $key ]['net'] += $value;
	}

	/**
	 * Binary search for the bucket containing $ts.
	 *
	 * @param array $buckets Buckets.
	 * @param int   $ts      Timestamp.
	 * @return int|null
	 */
	private static function find( array $buckets, $ts ) {
		$lo = 0;
		$hi = count( $buckets ) - 1;
		while ( $lo <= $hi ) {
			$mid = intdiv( $lo + $hi, 2 );
			if ( $ts < $buckets[ $mid ]['start'] ) {
				$hi = $mid - 1;
			} elseif ( $ts >= $buckets[ $mid ]['end'] ) {
				$lo = $mid + 1;
			} else {
				return $mid;
			}
		}
		return null;
	}

	/**
	 * Empty accumulator.
	 *
	 * @return array
	 */
	private static function empty_acc() {
		return array(
			'orders'            => 0,
			'gross'             => 0.0,
			'discounts'         => 0.0,
			'shipping'          => 0.0,
			'taxes'             => 0.0,
			'total'             => 0.0,
			'items'             => 0,
			'refunds'           => 0.0,
			'discounted_orders' => 0,
			'refunded_orders'   => 0,
		);
	}

	/**
	 * Add one order.
	 *
	 * @param array $acc Accumulator (by reference).
	 * @param array $v   Order values.
	 */
	private static function add( array &$acc, array $v ) {
		++$acc['orders'];
		$acc['gross']     += $v['gross'];
		$acc['discounts'] += $v['discounts'];
		$acc['shipping']  += $v['shipping'];
		$acc['taxes']     += $v['taxes'];
		$acc['total']     += $v['total'];
		$acc['items']     += $v['items'];
		if ( $v['discounts'] > 0 ) {
			++$acc['discounted_orders'];
		}
	}

	/**
	 * Derive the public metrics.
	 *
	 * @param array $a Accumulator.
	 * @return array
	 */
	private static function finalise( array $a ) {
		$o = (int) $a['orders'];
		return array(
			'orders'          => $o,
			'items'           => (int) $a['items'],
			'gross_sales'     => self::money( $a['gross'] ),
			'discounts'       => self::money( $a['discounts'] ),
			'refunds'         => self::money( $a['refunds'] ),
			'net_sales'       => self::money( $a['gross'] - $a['discounts'] - $a['refunds'] ),
			'shipping'        => self::money( $a['shipping'] ),
			'taxes'           => self::money( $a['taxes'] ),
			'total_sales'     => self::money( $a['total'] - $a['refunds'] ),
			'aov'             => $o ? self::money( ( $a['gross'] - $a['discounts'] ) / $o ) : 0.0,
			'items_per_order' => $o ? round( $a['items'] / $o, 2 ) : 0.0,
			'refund_rate'     => $a['gross'] > 0 ? round( $a['refunds'] / $a['gross'] * 100, 1 ) : 0.0,
			'discounted_rate' => $o ? round( $a['discounted_orders'] / $o * 100, 1 ) : 0.0,
			'refunded_orders' => (int) $a['refunded_orders'],
		);
	}

	/**
	 * Round money to store decimals.
	 *
	 * @param float $v Value.
	 * @return float
	 */
	public static function money( $v ) {
		return round( (float) $v, function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2 );
	}

	/**
	 * Percent change; null when there is no baseline.
	 *
	 * @param float $now  Current.
	 * @param float $prev Previous.
	 * @return float|null
	 */
	public static function pct( $now, $prev ) {
		if ( 0.0 === (float) $prev ) {
			return 0.0 === (float) $now ? 0.0 : null;
		}
		return round( ( $now - $prev ) / abs( $prev ) * 100, 1 );
	}
}
