<?php
/**
 * GreenOrbStatistics_DB_Woo — WooCommerce query methods, extracted from class-database.php
 * for maintainability. Composed into GreenOrbStatistics_Database via `use`; the public API
 * (GreenOrbStatistics_Database::woo_*) is unchanged.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

trait GreenOrbStatistics_DB_Woo {

    // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Analytics DB layer: direct, uncached queries over the plugin's custom tables are intentional (live time-series aggregates are not object-cacheable and must hit the DB). All table names come from $wpdb->prefix via self::*_table() helpers (never user input); every dynamic value is bound through $wpdb->prepare() with %s/%d. The PreparedSQL / UnescapedDBParameter flags are false positives on that safe table-name interpolation, and the placeholder-count flags are false positives on prepare() calls whose argument lists are assembled conditionally at runtime.

    // ── WooCommerce query helpers ───────────────────────────────────────────


    /**
     * Aggregate revenue / order stats for the WooCommerce Overview page.
     *
     * Unique visitors is pulled from greenorb_statistics_visits so that the conversion
     * rate (orders ÷ unique_visitors) uses the same counting logic as the
     * rest of GreenOrb Statistics — distinct visitor_hash over the period.
     *
     * total_revenue is the headline Net figure (gross − refunds); gross_sales and
     * refunds are also returned so the Overview can show all three.
     *
     * @param string $from  Y-m-d inclusive start.
     * @param string $to    Y-m-d inclusive end.
     * @return object{total_revenue: float, gross_sales: float, refunds: float, net_sales: float, order_count: int, avg_order_value: float, unique_visitors: int, conversion_rate: float, earnings_per_visitor: float}
     */
    public static function woo_get_overview_stats( string $from, string $to ): object {
        global $wpdb;
        $orders  = self::woo_orders_table();
        $summary = self::woo_summary_table();

        $today     = current_time( 'Y-m-d' );
        $yesterday = gmdate( 'Y-m-d', (int) strtotime( $today . ' -1 day' ) );

        // Hybrid source so year-on-year comparison survives raw-order pruning:
        // completed days come from the permanent greenorb_statistics_woo_summary rollup,
        // today (still incomplete) is read live from raw orders, and they sum.
        // Gross and refunds are tracked separately so Net = Gross − Refunds.
        $gross_sales = 0.0;
        $refunds     = 0.0;
        $order_count = 0;

        if ( $from <= $yesterday && self::tbl_exists( $summary ) ) {
            $hist_to = ( $to < $yesterday ) ? $to : $yesterday;
            $h = $wpdb->get_row( $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT COALESCE( SUM(revenue), 0 )     AS revenue,
                        COALESCE( SUM(refunds), 0 )     AS refunds,
                        COALESCE( SUM(order_count), 0 ) AS orders
                 FROM {$summary}
                 WHERE summary_date BETWEEN %s AND %s",
                $from, $hist_to
            ) );
            if ( $h ) {
                $gross_sales += (float) $h->revenue;
                $refunds     += (float) $h->refunds;
                $order_count += (int) $h->orders;
            }
        }

        if ( $to >= $today ) {
            $t = $wpdb->get_row( $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT COALESCE( SUM(order_total), 0 )  AS revenue,
                        COALESCE( SUM(refund_total), 0 ) AS refunds,
                        COUNT(id)                         AS orders
                 FROM {$orders}
                 WHERE ordered_at BETWEEN %s AND %s
                   AND order_status NOT IN ('cancelled','refunded','failed','pending')",
                $today . ' 00:00:00', $today . ' 23:59:59'
            ) );
            if ( $t ) {
                $gross_sales += (float) $t->revenue;
                $refunds     += (float) $t->refunds;
                $order_count += (int) $t->orders;
            }
        }

        // Net is the headline figure: gross takings minus money refunded.
        $net_sales     = $gross_sales - $refunds;
        $total_revenue = $net_sales;

        // AOV = net revenue / orders — correctly weighted across the rollup + live split.
        $avg_order_value = $order_count > 0 ? ( $net_sales / $order_count ) : 0.0;

        $unique_visitors = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT( DISTINCT visitor_hash )
             FROM " . self::visits_table() . "
             WHERE visited_at BETWEEN %s AND %s
               AND visitor_hash != 'migrated'",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        $conversion_rate = $unique_visitors > 0
            ? round( ( $order_count / $unique_visitors ) * 100, 2 )
            : 0.0;

        // Earnings per visitor = net revenue spread across every unique visitor.
        $earnings_per_visitor = $unique_visitors > 0 ? ( $net_sales / $unique_visitors ) : 0.0;

        return (object) array(
            'total_revenue'        => $total_revenue,
            'gross_sales'          => $gross_sales,
            'refunds'              => $refunds,
            'net_sales'            => $net_sales,
            'order_count'          => $order_count,
            'avg_order_value'      => $avg_order_value,
            'unique_visitors'      => $unique_visitors,
            'conversion_rate'      => $conversion_rate,
            'earnings_per_visitor' => $earnings_per_visitor,
        );
    }

    /**
     * Daily net revenue totals for the Overview line chart (revenue = gross − refunds,
     * matching the Net Sales headline).
     * Returns array of objects with summary_date (Y-m-d), revenue, order_count.
     *
     * Hybrid source (see woo_get_overview_stats): completed days are served from
     * the permanent greenorb_statistics_woo_summary rollup so year-on-year trends survive
     * raw-order pruning; today is read live from raw orders.
     *
     * @param string $from  Y-m-d inclusive start.
     * @param string $to    Y-m-d inclusive end.
     */
    public static function woo_get_daily_revenue( string $from, string $to ): array {
        global $wpdb;
        $orders  = self::woo_orders_table();
        $summary = self::woo_summary_table();

        $today     = current_time( 'Y-m-d' );
        $yesterday = gmdate( 'Y-m-d', (int) strtotime( $today . ' -1 day' ) );

        $rows = array();

        // Completed days from the permanent rollup.
        if ( $from <= $yesterday && self::tbl_exists( $summary ) ) {
            $hist_to = ( $to < $yesterday ) ? $to : $yesterday;
            $hist = $wpdb->get_results( $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT summary_date,
                        GREATEST( revenue - refunds, 0 ) AS revenue,
                        order_count
                 FROM {$summary}
                 WHERE summary_date BETWEEN %s AND %s
                 ORDER BY summary_date ASC",
                $from, $hist_to
            ) );
            foreach ( $hist as $r ) {
                $rows[] = $r;
            }
        }

        // Today (incomplete day) live from raw orders.
        if ( $to >= $today ) {
            $t = $wpdb->get_row( $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT %s AS summary_date,
                        GREATEST( COALESCE( SUM(order_total), 0 ) - COALESCE( SUM(refund_total), 0 ), 0 ) AS revenue,
                        COUNT(id)                        AS order_count
                 FROM {$orders}
                 WHERE ordered_at BETWEEN %s AND %s
                   AND order_status NOT IN ('cancelled','refunded','failed','pending')",
                $today, $today . ' 00:00:00', $today . ' 23:59:59'
            ) );
            if ( $t && (int) $t->order_count > 0 ) {
                $rows[] = $t;
            }
        }

        return $rows;
    }

    /**
     * Hourly revenue for a single day (hour_of_day 0–23), from raw orders. Powers
     * the overview chart's single-day (hourly) mode. Mirrors the "today" branch of
     * woo_get_daily_revenue() but groups by HOUR(ordered_at). Hourly detail only
     * exists in the raw orders table (the rollup is daily), so a very old day whose
     * raw orders have been pruned returns no rows — fine for the Today/recent view.
     *
     * @param string $date Y-m-d.
     * @return \stdClass[] Objects with hour_of_day, revenue, order_count.
     */
    public static function woo_get_hourly_revenue( string $date ): array {
        global $wpdb;
        $orders = self::woo_orders_table();
        if ( ! self::tbl_exists( $orders ) ) {
            return array();
        }
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT HOUR(ordered_at)                AS hour_of_day,
                    GREATEST( COALESCE( SUM(order_total), 0 ) - COALESCE( SUM(refund_total), 0 ), 0 ) AS revenue,
                    COUNT(id)                        AS order_count
             FROM {$orders}
             WHERE ordered_at BETWEEN %s AND %s
               AND order_status NOT IN ('cancelled','refunded','failed','pending')
             GROUP BY HOUR(ordered_at)
             ORDER BY hour_of_day ASC",
            $date . ' 00:00:00', $date . ' 23:59:59'
        ) );
        return is_array( $rows ) ? $rows : array();
    }

    /**
     * Rebuild the daily revenue rollup (greenorb_statistics_woo_summary) for a date range
     * from raw orders. Upserts one row per day that has qualifying orders, then
     * drops rollup rows in the window whose day no longer has any (e.g. the day's
     * only order was later refunded). Self-guards when Woo tracking is inactive.
     *
     * @param string $from_date Y-m-d inclusive start.
     * @param string $to_date   Y-m-d inclusive end.
     */
    public static function woo_rebuild_summary_for_range( string $from_date, string $to_date ): void {
        global $wpdb;
        $orders  = self::woo_orders_table();
        $summary = self::woo_summary_table();
        if ( $from_date > $to_date || ! self::tbl_exists( $orders ) || ! self::tbl_exists( $summary ) ) {
            return;
        }

        $from = $from_date . ' 00:00:00';
        $to   = $to_date . ' 23:59:59';

        // 1. Upsert each day that has qualifying orders.
        $wpdb->query( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "INSERT INTO {$summary}
                (summary_date, revenue, refunds, order_count, item_count, tax_total, shipping_total)
             SELECT DATE(ordered_at),
                    COALESCE( SUM(order_total), 0 ),
                    COALESCE( SUM(refund_total), 0 ),
                    COUNT(id),
                    COALESCE( SUM(product_count), 0 ),
                    COALESCE( SUM(total_tax), 0 ),
                    COALESCE( SUM(shipping_total), 0 )
             FROM {$orders}
             WHERE ordered_at BETWEEN %s AND %s
               AND order_status NOT IN ('cancelled','refunded','failed','pending')
             GROUP BY DATE(ordered_at)
             ON DUPLICATE KEY UPDATE
                revenue        = VALUES(revenue),
                refunds        = VALUES(refunds),
                order_count    = VALUES(order_count),
                item_count     = VALUES(item_count),
                tax_total      = VALUES(tax_total),
                shipping_total = VALUES(shipping_total)",
            $from, $to
        ) );

        // 2. Remove rollup rows in the window that no longer have any order.
        $wpdb->query( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "DELETE FROM {$summary}
             WHERE summary_date BETWEEN %s AND %s
               AND summary_date NOT IN (
                   SELECT DISTINCT DATE(ordered_at)
                   FROM {$orders}
                   WHERE ordered_at BETWEEN %s AND %s
                     AND order_status NOT IN ('cancelled','refunded','failed','pending')
               )",
            $from_date, $to_date, $from, $to
        ) );
    }

    /**
     * One-time full backfill of the revenue rollup from every existing raw
     * order — covers the whole order history (even days older than the retention
     * window) so they become permanent before the next prune. Idempotent: the
     * underlying rebuild upserts. No-op when there are no orders yet.
     */
    public static function woo_backfill_summary_all(): void {
        global $wpdb;
        $orders  = self::woo_orders_table();
        $summary = self::woo_summary_table();
        if ( ! self::tbl_exists( $orders ) || ! self::tbl_exists( $summary ) ) {
            return;
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $min = $wpdb->get_var( "SELECT DATE( MIN(ordered_at) ) FROM {$orders}" );
        if ( empty( $min ) ) {
            return; // no orders yet — nothing to roll up
        }
        $yesterday = gmdate( 'Y-m-d', (int) strtotime( current_time( 'Y-m-d' ) . ' -1 day' ) );
        if ( $min > $yesterday ) {
            $min = $yesterday;
        }
        self::woo_rebuild_summary_for_range( (string) $min, $yesterday );
    }

    /**
     * Top traffic sources by revenue — referrer_host + total revenue + order count.
     * Direct traffic (no referrer) is returned as referrer_host = '' so the
     * template can label it "Direct".
     *
     * @param string $from   Y-m-d inclusive start.
     * @param string $to     Y-m-d inclusive end.
     * @param int    $limit  Max rows (1–100).
     */
    public static function woo_get_top_referrers_by_revenue( string $from, string $to, int $limit = 10 ): array {
        global $wpdb;
        $limit    = max( 1, min( 100, $limit ) );
        $orders   = self::woo_orders_table();
        $referrers = self::referrers_table();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                COALESCE( r.referrer_host, '' ) AS referrer_host,
                COALESCE( r.referrer_type, 'direct' ) AS referrer_type,
                SUM(o.order_total)              AS revenue,
                COUNT(o.id)                     AS order_count,
                COUNT(DISTINCT " . self::woo_customer_identity( 'o' ) . ")  AS unique_customers
             FROM {$orders} o
             LEFT JOIN {$referrers} r ON o.referrer_id = r.id
             WHERE o.ordered_at BETWEEN %s AND %s
               AND o.order_status NOT IN ('cancelled','refunded','failed','pending')
             GROUP BY o.referrer_id
             ORDER BY revenue DESC
             LIMIT %d",
            $from . ' 00:00:00', $to . ' 23:59:59', $limit
        ) );

        return $rows ?: array();
    }

    /**
     * Revenue and order count split by device type.
     * Returns array of objects with device_type, revenue, order_count.
     *
     * @param string $from  Y-m-d inclusive start.
     * @param string $to    Y-m-d inclusive end.
     */
    public static function woo_get_device_breakdown( string $from, string $to ): array {
        global $wpdb;
        $orders = self::woo_orders_table();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                COALESCE( device_type, 'unknown' ) AS device_type,
                SUM(order_total)                   AS revenue,
                COUNT(id)                          AS order_count
             FROM {$orders}
             WHERE ordered_at BETWEEN %s AND %s
               AND order_status NOT IN ('cancelled','refunded','failed','pending')
             GROUP BY device_type
             ORDER BY order_count DESC",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        return $rows ?: array();
    }

    /**
     * Revenue, orders, and AOV grouped by country, for the Overview
     * "Revenue by Country" panel.
     *
     * Reads woo_orders.country_code (ISO-3166 alpha-2, captured from the order's
     * session attribution; indexed via idx_country). NULL / empty codes are
     * merged into a single '??' bucket (rendered as "Unknown" — no geo DB,
     * localhost, or unattributed orders). Uses the standard "counted order"
     * status filter (see #22) so the column totals reconcile with the Overview
     * Total Revenue card.
     *
     * @param string $from  Y-m-d inclusive start.
     * @param string $to    Y-m-d inclusive end.
     * @param int    $limit Max rows (1–100).
     * @return array<int,object>  { country_code, order_count, revenue, avg_order_value }
     */
    public static function woo_get_revenue_by_country( string $from, string $to, int $limit = 20 ): array {
        global $wpdb;
        $limit  = max( 1, min( 100, $limit ) );
        $orders = self::woo_orders_table();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                COALESCE( NULLIF( country_code, '' ), '??' ) AS country_code,
                COUNT(id)                                    AS order_count,
                COUNT(DISTINCT " . self::woo_customer_identity() . ")                 AS unique_customers,
                COALESCE( SUM(order_total), 0 )              AS revenue,
                COALESCE( AVG(order_total), 0 )              AS avg_order_value
             FROM {$orders}
             WHERE ordered_at BETWEEN %s AND %s
               AND order_status NOT IN ('cancelled','refunded','failed','pending')
             GROUP BY COALESCE( NULLIF( country_code, '' ), '??' )
             ORDER BY revenue DESC
             LIMIT %d",
            $from . ' 00:00:00', $to . ' 23:59:59', $limit
        ) );

        return $rows ?: array();
    }

    /**
     * Revenue / orders / AOV grouped by UTM source-medium-campaign, for the
     * Overview "Revenue by Campaign" panel.
     *
     * Only orders whose visitor arrived via a UTM-tagged link are included (at
     * least one of source / medium / campaign is set), so this is the
     * campaign-attributed *subset* of revenue — it intentionally does not sum to
     * Total Revenue. NULL / empty sub-fields collapse to '(none)'. Same status
     * filter as #22. utm_* are unindexed, but the orders table is tiny.
     *
     * @param string $from  Y-m-d inclusive start.
     * @param string $to    Y-m-d inclusive end.
     * @param int    $limit Max rows (1–100).
     * @return array<int,object> { utm_source, utm_medium, utm_campaign, order_count, revenue, avg_order_value }
     */
    public static function woo_get_revenue_by_campaign( string $from, string $to, int $limit = 20 ): array {
        global $wpdb;
        $limit  = max( 1, min( 100, $limit ) );
        $orders = self::woo_orders_table();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                COALESCE( NULLIF( utm_source,   '' ), '(none)' ) AS utm_source,
                COALESCE( NULLIF( utm_medium,   '' ), '(none)' ) AS utm_medium,
                COALESCE( NULLIF( utm_campaign, '' ), '(none)' ) AS utm_campaign,
                COUNT(id)                       AS order_count,
                COUNT(DISTINCT " . self::woo_customer_identity() . ")    AS unique_customers,
                COALESCE( SUM(order_total), 0 ) AS revenue,
                COALESCE( AVG(order_total), 0 ) AS avg_order_value
             FROM {$orders}
             WHERE ordered_at BETWEEN %s AND %s
               AND order_status NOT IN ('cancelled','refunded','failed','pending')
               AND ( COALESCE(utm_source,'') <> '' OR COALESCE(utm_medium,'') <> '' OR COALESCE(utm_campaign,'') <> '' )
             GROUP BY
                COALESCE( NULLIF( utm_source,   '' ), '(none)' ),
                COALESCE( NULLIF( utm_medium,   '' ), '(none)' ),
                COALESCE( NULLIF( utm_campaign, '' ), '(none)' )
             ORDER BY revenue DESC
             LIMIT %d",
            $from . ' 00:00:00', $to . ' 23:59:59', $limit
        ) );

        return $rows ?: array();
    }

    /**
     * Order counts + revenue bucketed by hour-of-day (0–23) and day-of-week, for
     * the Overview "Peak Purchase Times" panels.
     *
     * Buckets use the site timezone (ordered_at is stored in site-local time), so
     * they reflect the merchant's local business hours. Missing hours/days are
     * zero-filled by the template. Same status filter as #22.
     *
     * @param string $from  Y-m-d inclusive start.
     * @param string $to    Y-m-d inclusive end.
     * @return object { by_hour: array<int,object{hour,order_count,revenue}>,
     *                  by_dow:  array<int,object{dow,order_count,revenue}> }  (dow: 1=Sun..7=Sat)
     */
    public static function woo_get_purchase_times( string $from, string $to ): object {
        global $wpdb;
        $orders = self::woo_orders_table();
        $status = "order_status NOT IN ('cancelled','refunded','failed','pending')";

        $by_hour = $wpdb->get_results( $wpdb->prepare(
            "SELECT HOUR(ordered_at) AS hour, COUNT(id) AS order_count, COALESCE(SUM(order_total),0) AS revenue
             FROM {$orders}
             WHERE ordered_at BETWEEN %s AND %s AND {$status}
             GROUP BY HOUR(ordered_at) ORDER BY hour",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        $by_dow = $wpdb->get_results( $wpdb->prepare(
            "SELECT DAYOFWEEK(ordered_at) AS dow, COUNT(id) AS order_count, COALESCE(SUM(order_total),0) AS revenue
             FROM {$orders}
             WHERE ordered_at BETWEEN %s AND %s AND {$status}
             GROUP BY DAYOFWEEK(ordered_at) ORDER BY dow",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        return (object) array(
            'by_hour' => $by_hour ?: array(),
            'by_dow'  => $by_dow  ?: array(),
        );
    }

    /**
     * New-vs-returning customer split for the selected period, with each segment's
     * order count and revenue, for the Overview "Customers" panel.
     *
     * A buyer in [from, to] is "returning" if their *first-ever* confirmed order
     * predates `from`, otherwise "new". Classification uses lifetime history (the
     * subquery is unfiltered by date); the outer counts/revenue are for the period
     * only. Only attributed orders (visitor_hash NOT NULL) are considered —
     * unattributed / backfilled orders have no identity to track. Same status
     * filter as #22.
     *
     * NOTE: identity is woo_customer_identity() — the stable customer_hash
     * (account, else billing email), so one shopper across devices counts once.
     * Only orders recorded before DB v26 fall back to the browser visitor_hash.
     *
     * @param string $from  Y-m-d inclusive start.
     * @param string $to    Y-m-d inclusive end.
     * @return object { new: object{customers,orders,revenue}, returning: object{customers,orders,revenue} }
     */
    /**
     * SQL expression identifying a CUSTOMER across time.
     *
     * visitor_hash is a browser identity that rotates on the 1st of each month
     * (sha256 of salt+IP+UA+YYYY-MM — see GreenOrbStatistics_GDPR), and also differs
     * per device. Keying customer analytics on it splits one real customer into
     * several, so repeat buyers read as "new" and lifetime value is understated.
     *
     * customer_hash (DB v26) is the stable identity: an HMAC of the WooCommerce
     * user ID, or of the billing email for guests. It is NULL on orders recorded
     * before that column existed (and on synthetic fixtures), so we fall back to
     * visitor_hash — never worse than the old behaviour, materially better
     * wherever the stable hash is present.
     *
     * @param  string $alias Optional table alias (e.g. 'o').
     * @return string
     */
    private static function woo_customer_identity( string $alias = '' ): string {
        $p = $alias !== '' ? $alias . '.' : '';
        return "COALESCE({$p}customer_hash, {$p}visitor_hash)";
    }

    public static function woo_get_customer_segments( string $from, string $to ): object {
        global $wpdb;
        $orders = self::woo_orders_table();
        $status = "order_status NOT IN ('cancelled','refunded','failed','pending')";
        $ident  = self::woo_customer_identity( 'o' );
        $ident_sub = self::woo_customer_identity();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                CASE WHEN fo.first_order < %s THEN 'returning' ELSE 'new' END AS segment,
                COUNT(DISTINCT {$ident}) AS customers,
                COUNT(o.id)                    AS orders,
                COALESCE(SUM(o.order_total),0) AS revenue
             FROM {$orders} o
             INNER JOIN (
                 SELECT {$ident_sub} AS cust_id, MIN(ordered_at) AS first_order
                 FROM {$orders}
                 WHERE visitor_hash IS NOT NULL AND {$status}
                 GROUP BY {$ident_sub}
             ) fo ON fo.cust_id = {$ident}
             WHERE o.visitor_hash IS NOT NULL
               AND o.ordered_at BETWEEN %s AND %s
               AND o.{$status}
             GROUP BY segment",
            $from . ' 00:00:00', $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        $out = array(
            'new'       => (object) array( 'customers' => 0, 'orders' => 0, 'revenue' => 0.0 ),
            'returning' => (object) array( 'customers' => 0, 'orders' => 0, 'revenue' => 0.0 ),
        );
        foreach ( $rows ?: array() as $r ) {
            if ( isset( $out[ $r->segment ] ) ) {
                $out[ $r->segment ] = (object) array(
                    'customers' => (int) $r->customers,
                    'orders'    => (int) $r->orders,
                    'revenue'   => (float) $r->revenue,
                );
            }
        }
        return (object) $out;
    }

    /**
     * Basket-size stats (products per order) for the Insights page.
     * product_count = distinct line items per order. Same status filter as #22.
     *
     * @param string $from  Y-m-d inclusive start.
     * @param string $to    Y-m-d inclusive end.
     * @return object { avg_items: float, orders: int, distribution: array<int,object{bucket,orders}> }
     *                 bucket: 1,2,3,4 (4 = "4 or more")
     */
    public static function woo_get_basket_stats( string $from, string $to ): object {
        global $wpdb;
        $orders = self::woo_orders_table();
        $status = "order_status NOT IN ('cancelled','refunded','failed','pending')";

        $agg = $wpdb->get_row( $wpdb->prepare(
            "SELECT COALESCE(AVG(product_count),0) AS avg_items, COUNT(*) AS orders
             FROM {$orders}
             WHERE ordered_at BETWEEN %s AND %s AND {$status}",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        $dist = $wpdb->get_results( $wpdb->prepare(
            "SELECT LEAST(product_count, 4) AS bucket, COUNT(*) AS orders
             FROM {$orders}
             WHERE ordered_at BETWEEN %s AND %s AND {$status} AND product_count >= 1
             GROUP BY LEAST(product_count, 4)
             ORDER BY bucket",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        return (object) array(
            'avg_items'    => (float) ( $agg->avg_items ?? 0 ),
            'orders'       => (int) ( $agg->orders ?? 0 ),
            'distribution' => $dist ?: array(),
        );
    }

    /**
     * Lifetime (all-time, date-independent) customer-value stats for the Insights
     * page: distinct attributed customers, avg orders/customer, avg lifetime
     * revenue (LTV), and repeat rate. Same status filter as #22; attributed orders
     * only (visitor_hash NOT NULL). Customers keyed by woo_customer_identity().
     *
     * @return object { customers:int, avg_orders:float, avg_ltv:float, repeat_customers:int,
     *                  repeat_rate:float, avg_days_between:float }
     */
    public static function woo_get_customer_lifetime_stats(): object {
        global $wpdb;
        $orders = self::woo_orders_table();
        $status = "order_status NOT IN ('cancelled','refunded','failed','pending')";

        // No date filter (lifetime) and no user input → safe to run without prepare().
        // avg_days_between: mean inter-order interval, averaged over repeat customers
        // only (each customer's span / (orders-1)); single-order customers are NULL
        // in the CASE and ignored by AVG.
        $row = $wpdb->get_row(
            "SELECT
                COUNT(*)                      AS customers,
                COALESCE(AVG(order_count), 0) AS avg_orders,
                COALESCE(AVG(revenue), 0)     AS avg_ltv,
                COALESCE(SUM(CASE WHEN order_count > 1 THEN 1 ELSE 0 END), 0) AS repeat_customers,
                COALESCE(AVG(CASE WHEN order_count > 1 THEN span_days / (order_count - 1) END), 0) AS avg_days_between
             FROM (
                 SELECT " . self::woo_customer_identity() . " AS cust_id,
                        COUNT(*)         AS order_count,
                        SUM(order_total) AS revenue,
                        DATEDIFF(MAX(ordered_at), MIN(ordered_at)) AS span_days
                 FROM {$orders}
                 WHERE visitor_hash IS NOT NULL AND {$status}
                 GROUP BY " . self::woo_customer_identity() . "
             ) c"
        );

        $customers = (int) ( $row->customers ?? 0 );
        $repeat    = (int) ( $row->repeat_customers ?? 0 );
        return (object) array(
            'customers'        => $customers,
            'avg_orders'       => (float) ( $row->avg_orders ?? 0 ),
            'avg_ltv'          => (float) ( $row->avg_ltv ?? 0 ),
            'repeat_customers' => $repeat,
            'repeat_rate'      => $customers > 0 ? ( $repeat / $customers ) * 100 : 0.0,
            'avg_days_between' => (float) ( $row->avg_days_between ?? 0 ),
        );
    }

    /**
     * Payment-method breakdown + guest/registered split + tax collected, for the
     * Insights "Payments & Checkout" panel (Phase-1b capture columns). Rows not yet
     * field-backfilled (payment_method / is_guest NULL) bucket as "unknown". Same
     * status filter as #22.
     *
     * @param string $from  Y-m-d inclusive start.
     * @param string $to    Y-m-d inclusive end.
     * @return object { payments: array<int,object{method,orders,revenue}>,
     *                  guest_orders:int, account_orders:int, unknown_orders:int,
     *                  guest_revenue:float, account_revenue:float, total_tax:float }
     */
    /**
     * Strip customer-identifying tokens from a payment-method label — the fix
     * is shape-based, not gateway-based, so it covers any gateway. Known
     * real-world shapes: PayPal integrations writing the payer's EMAIL into
     * the title ("PayPal (payer@example.com)"), and Stripe/WooPayments-style
     * CARD FRAGMENTS ("Visa ending in 4242", "•••• 4242", masked PANs).
     * Either would put per-customer data at rest in an analytics table that
     * must never hold it, and fragment the Payments & Checkout breakdown into
     * per-customer rows. Applied at order capture and once retroactively by
     * the woo_orders_scrub_payment_emails migration.
     *
     * @param  string $label Raw gateway title from get_payment_method_title().
     * @return string Label with emails / card fragments removed (may be '' if
     *                nothing else remained — the breakdown buckets '' as unknown).
     */
    public static function woo_sanitize_payment_label( string $label ): string {
        // Fast path: no '@' and no digit pair = no email, no card fragment.
        if ( strpos( $label, '@' ) === false && ! preg_match( '/[0-9]{2}/', $label ) ) {
            return trim( $label );
        }
        $clean = $label;
        // Emails — "PayPal (payer@example.com)".
        $clean = (string) preg_replace( '/[^\s()<>,;:]+@[^\s()<>,;:]+/', '', $clean );
        // Card fragments spelled out — "Visa ending in 4242", "last 4: 4242".
        $clean = (string) preg_replace( '/\b(?:ending(?:\s+in)?|last\s*4)\s*:?\s*[0-9]{4}\b/i', '', $clean );
        // Masked digits with a mask run adjacent to real digits — "•••• 4242",
        // "**** 1234", "xxxx-4242", "4111********1111". Requiring digits on one
        // side keeps names like "Maxx" safe.
        $clean = (string) preg_replace( '/(?:[0-9]{2,}[\s-]?(?:[•·✱*xX][\s-]?){2,}[0-9]*|(?:[•·✱*xX][\s-]?){2,}[\s-]?[0-9]{2,})/u', '', $clean );
        // Full or spaced PANs and any long digit run.
        $clean = (string) preg_replace( '/\b[0-9]{4}(?:[\s-]?[0-9]{4,6}){2,3}\b/', '', $clean );
        $clean = (string) preg_replace( '/\b[0-9]{8,}\b/', '', $clean );
        // Tidy what the scrubbing left behind.
        $clean = (string) preg_replace( '/\(\s*\)|<\s*>|\[\s*\]/', '', $clean );
        $clean = (string) preg_replace( '/\s{2,}/', ' ', $clean );
        return trim( $clean, " \t\n\r-\xE2\x80\x93\xE2\x80\x94:,;" );
    }

    public static function woo_get_order_extras( string $from, string $to ): object {
        global $wpdb;
        $orders = self::woo_orders_table();
        $status = "order_status NOT IN ('cancelled','refunded','failed','pending')";

        $payments = $wpdb->get_results( $wpdb->prepare(
            "SELECT COALESCE(NULLIF(payment_method,''),'(unknown)') AS method,
                    COUNT(*)                     AS orders,
                    COALESCE(SUM(order_total),0) AS revenue
             FROM {$orders}
             WHERE ordered_at BETWEEN %s AND %s AND {$status}
             GROUP BY COALESCE(NULLIF(payment_method,''),'(unknown)')
             ORDER BY revenue DESC",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        $agg = $wpdb->get_row( $wpdb->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN is_guest = 1 THEN 1 ELSE 0 END),0)           AS guest_orders,
                COALESCE(SUM(CASE WHEN is_guest = 0 THEN 1 ELSE 0 END),0)           AS account_orders,
                COALESCE(SUM(CASE WHEN is_guest IS NULL THEN 1 ELSE 0 END),0)       AS unknown_orders,
                COALESCE(SUM(CASE WHEN is_guest = 1 THEN order_total ELSE 0 END),0) AS guest_revenue,
                COALESCE(SUM(CASE WHEN is_guest = 0 THEN order_total ELSE 0 END),0) AS account_revenue,
                COALESCE(SUM(total_tax),0)                                         AS total_tax,
                COALESCE(SUM(shipping_total),0)                                    AS total_shipping
             FROM {$orders}
             WHERE ordered_at BETWEEN %s AND %s AND {$status}",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        $shipping = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                CASE WHEN shipping_method IS NULL THEN '(unknown)'
                     WHEN shipping_method = ''   THEN '(no shipping)'
                     ELSE shipping_method END       AS method,
                COUNT(*)                            AS orders,
                COALESCE(SUM(shipping_total),0)     AS shipping_revenue
             FROM {$orders}
             WHERE ordered_at BETWEEN %s AND %s AND {$status}
             GROUP BY method
             ORDER BY orders DESC",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        return (object) array(
            'payments'         => $payments ?: array(),
            'shipping_methods' => $shipping ?: array(),
            'guest_orders'    => (int) ( $agg->guest_orders ?? 0 ),
            'account_orders'  => (int) ( $agg->account_orders ?? 0 ),
            'unknown_orders'  => (int) ( $agg->unknown_orders ?? 0 ),
            'guest_revenue'   => (float) ( $agg->guest_revenue ?? 0 ),
            'account_revenue' => (float) ( $agg->account_revenue ?? 0 ),
            'total_tax'       => (float) ( $agg->total_tax ?? 0 ),
            'total_shipping'  => (float) ( $agg->total_shipping ?? 0 ),
        );
    }

    /**
     * Coupon-usage breakdown for the Insights "Coupons" panel: per code, the number
     * of orders that used it and the total discount given, within the period. Joins
     * woo_order_coupons to woo_orders for the date + status filter (see #22). Returns
     * empty if the table doesn't exist yet (schema upgrade pending).
     *
     * @param string $from  Y-m-d inclusive start.
     * @param string $to    Y-m-d inclusive end.
     * @param int    $limit Max rows (1–100).
     * @return array<int,object> { code, orders, discount }
     */
    public static function woo_get_coupon_breakdown( string $from, string $to, int $limit = 20 ): array {
        global $wpdb;
        $coupons = self::woo_order_coupons_table();
        $orders  = self::woo_orders_table();
        if ( ! $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $coupons ) ) ) {
            return array();
        }
        $limit = max( 1, min( 100, $limit ) );

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT c.code,
                    COUNT(DISTINCT c.order_id)         AS orders,
                    COALESCE(SUM(c.discount_amount),0) AS discount
             FROM {$coupons} c
             INNER JOIN {$orders} o ON o.order_id = c.order_id
             WHERE o.ordered_at BETWEEN %s AND %s
               AND o.order_status NOT IN ('cancelled','refunded','failed','pending')
             GROUP BY c.code
             ORDER BY orders DESC, discount DESC
             LIMIT %d",
            $from . ' 00:00:00', $to . ' 23:59:59', $limit
        ) );

        return $rows ?: array();
    }

    /**
     * First-touch vs last-touch revenue by channel, for the Insights "Attribution"
     * panel. Last-touch is the channel attributed to the order itself; first-touch
     * is the channel of the ordering customer's *earliest* recorded visit.
     *
     * Channel = the referrer's type ('search'|'social'|'ai'|'other') or 'direct'
     * when there is no referrer. Both touches are **order-only**: last-touch is the
     * order's `referrer_id`; first-touch is `first_referrer_id`, captured once at
     * order time (and backfilled), so the report avoids a per-report visits scan —
     * the live-computed version was ~3 s on 1M visits (stress test). Restricted to
     * attributed orders so first / last cover the same set.
     *
     * NOTE: first-touch is bounded by visit retention — a customer whose true first
     * visit predates the retention window shows their earliest *retained* visit.
     * Cookie-identity caveat applies (attributed orders only).
     *
     * @param string $from  Y-m-d inclusive start.
     * @param string $to    Y-m-d inclusive end.
     * @return array<int,object> { channel, first_orders, first_revenue, last_orders, last_revenue }
     */
    public static function woo_get_attribution_comparison( string $from, string $to ): array {
        global $wpdb;
        $orders = self::woo_orders_table();
        $refs   = self::referrers_table();
        $status = "order_status NOT IN ('cancelled','refunded','failed','pending')";
        $where  = "o.visitor_hash IS NOT NULL AND o.ordered_at BETWEEN %s AND %s AND o.{$status}";

        // Last-touch: the order's own attributed referrer.
        $last = $wpdb->get_results( $wpdb->prepare(
            "SELECT COALESCE(r.referrer_type,'direct') AS channel, COUNT(*) AS orders, COALESCE(SUM(o.order_total),0) AS revenue
             FROM {$orders} o
             LEFT JOIN {$refs} r ON r.id = o.referrer_id
             WHERE {$where}
             GROUP BY channel",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        // First-touch: the referrer captured at order time (first_referrer_id).
        $first = $wpdb->get_results( $wpdb->prepare(
            "SELECT COALESCE(r.referrer_type,'direct') AS channel, COUNT(*) AS orders, COALESCE(SUM(o.order_total),0) AS revenue
             FROM {$orders} o
             LEFT JOIN {$refs} r ON r.id = o.first_referrer_id
             WHERE {$where}
             GROUP BY channel",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        $map = array();
        foreach ( $last as $r )  { $map[ $r->channel ]['last_orders']  = (int) $r->orders; $map[ $r->channel ]['last_revenue']  = (float) $r->revenue; }
        foreach ( $first as $r ) { $map[ $r->channel ]['first_orders'] = (int) $r->orders; $map[ $r->channel ]['first_revenue'] = (float) $r->revenue; }
        $rows = array();
        foreach ( $map as $channel => $d ) {
            $rows[] = (object) array(
                'channel'       => $channel,
                'first_orders'  => $d['first_orders']  ?? 0,
                'first_revenue' => $d['first_revenue'] ?? 0.0,
                'last_orders'   => $d['last_orders']   ?? 0,
                'last_revenue'  => $d['last_revenue']  ?? 0.0,
            );
        }
        usort( $rows, function ( $a, $b ) { return $b->last_revenue <=> $a->last_revenue; } );
        return $rows;
    }

    /**
     * Landing-page revenue for the Insights "Landing Pages" panel: the entry page of
     * each order's converting session, ranked by the revenue it drove.
     *
     * Order → session join on the unique `session_token` (eq_ref) — no visits scan,
     * so it stays cheap at scale; only attributed orders that resolved a session are
     * included. entry_url is the converting session's first page (NULL/'' → '(unknown)').
     *
     * @param string $from  Y-m-d inclusive start.
     * @param string $to    Y-m-d inclusive end.
     * @param int    $limit Max rows (1–100).
     * @return array<int,object> { landing_url, orders, revenue, avg_order_value }
     */
    public static function woo_get_landing_page_revenue( string $from, string $to, int $limit = 20 ): array {
        global $wpdb;
        $limit    = max( 1, min( 100, $limit ) );
        $orders   = self::woo_orders_table();
        $sessions = self::sessions_table();
        $status   = "order_status NOT IN ('cancelled','refunded','failed','pending')";

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT COALESCE(NULLIF(s.entry_url,''),'(unknown)') AS landing_url,
                    COUNT(*)                       AS orders,
                    COUNT(DISTINCT " . self::woo_customer_identity( 'o' ) . ") AS unique_customers,
                    COALESCE(SUM(o.order_total),0) AS revenue,
                    COALESCE(AVG(o.order_total),0) AS avg_order_value
             FROM {$orders} o
             INNER JOIN {$sessions} s ON s.session_token = o.session_token
             WHERE o.ordered_at BETWEEN %s AND %s AND o.{$status}
               AND o.session_token IS NOT NULL AND o.session_token <> ''
             GROUP BY landing_url
             ORDER BY revenue DESC
             LIMIT %d",
            $from . ' 00:00:00', $to . ' 23:59:59', $limit
        ) );

        return $rows ?: array();
    }

    /**
     * Time-to-purchase distribution for the Insights "Time to Purchase" panel: how
     * long from the customer's *first add-to-cart* (their first buying-intent signal)
     * to the order, bucketed (same day / 1–7d / 8–30d / 30d+) with the overall mean.
     *
     * Uses woo_events grouped by visitor (covered by idx_type_visitor_time) joined to
     * orders — the measured abandoned-cart shape, ~0.6 s at scale, no visits scan.
     * Only attributed orders whose customer had an earlier cart are counted.
     *
     * @param string $from  Y-m-d inclusive start.
     * @param string $to    Y-m-d inclusive end.
     * @return object { avg_hours: float, distribution: array<object{bucket,orders,revenue}> }
     */
    public static function woo_get_time_to_purchase( string $from, string $to ): object {
        global $wpdb;
        $orders = self::woo_orders_table();
        $events = self::woo_events_table();
        $status = "order_status NOT IN ('cancelled','refunded','failed','pending')";

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                CASE WHEN gap_h < 24 THEN 'same_day'
                     WHEN gap_h <= 168 THEN '1-7d'
                     WHEN gap_h <= 720 THEN '8-30d'
                     ELSE '30d+' END        AS bucket,
                COUNT(*)                     AS orders,
                COALESCE(SUM(order_total),0) AS revenue,
                AVG(gap_h)                   AS avg_hours
             FROM (
                 SELECT o.order_total,
                        TIMESTAMPDIFF(HOUR, fc.first_cart, o.ordered_at) AS gap_h
                 FROM {$orders} o
                 INNER JOIN (
                     SELECT " . self::woo_customer_identity() . " AS cust_id,
                            MIN(occurred_at) AS first_cart
                     FROM {$events}
                     WHERE event_type = 'add_to_cart' AND visitor_hash <> ''
                     GROUP BY " . self::woo_customer_identity() . "
                 ) fc ON fc.cust_id = " . self::woo_customer_identity( 'o' ) . "
                 WHERE o.visitor_hash IS NOT NULL
                   AND o.ordered_at BETWEEN %s AND %s AND o.{$status}
                   AND fc.first_cart <= o.ordered_at
             ) x
             GROUP BY bucket",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        // Weighted overall mean + fixed bucket order.
        $map = array(); $tot_orders = 0; $sum_hours = 0.0;
        foreach ( $rows ?: array() as $r ) {
            $map[ $r->bucket ] = array( 'orders' => (int) $r->orders, 'revenue' => (float) $r->revenue );
            $tot_orders += (int) $r->orders;
            $sum_hours  += (float) $r->avg_hours * (int) $r->orders;
        }
        $dist = array();
        foreach ( array( 'same_day', '1-7d', '8-30d', '30d+' ) as $b ) {
            $dist[] = (object) array(
                'bucket'  => $b,
                'orders'  => $map[ $b ]['orders']  ?? 0,
                'revenue' => $map[ $b ]['revenue'] ?? 0.0,
            );
        }
        return (object) array(
            'avg_hours'    => $tot_orders > 0 ? $sum_hours / $tot_orders : 0.0,
            'distribution' => $dist,
        );
    }

    /**
     * Funnel step counts for the Funnel Report page.
     *
     * Each step counts the distinct number of visitors who reached it at
     * least once in the period.  Distinct visitor_hash is used (not event
     * count) so a visitor who added 5 items to cart counts once at the
     * "Add to Cart" step.
     *
     * Steps:
     *   visits         — all unique visitors (from greenorb_statistics_visits)
     *   add_to_cart    — visitors with at least one add_to_cart woo_event
     *   checkout_start    — visitors with at least one checkout_start woo_event
     *   payment_attempted — visitors who placed an order (hit "Place order"),
     *                       whether or not payment ultimately succeeded
     *   purchase          — distinct attributed visitors (visitor_hash) with a
     *                       confirmed order; unattributed/backfilled orders are
     *                       excluded so the funnel stays monotonic
     *
     * Returns object with: visits, add_to_cart, checkout_start, payment_attempted,
     * purchase (all int).
     *
     * @param string $from  Y-m-d inclusive start.
     * @param string $to    Y-m-d inclusive end.
     */
    /**
     * @param string $from        Y-m-d inclusive start.
     * @param string $to          Y-m-d inclusive end.
     * @param int[]  $wc_page_ids IDs of the WooCommerce shop/cart/checkout pages so
     *                            the "Shop Visitors" top-of-funnel step counts only
     *                            visitors who reached at least one shop-related page,
     *                            rather than every visitor to the whole site.
     *                            Pass an empty array to fall back to all-site visitors
     *                            (backwards-compatible default).
     */
    public static function woo_get_funnel_data( string $from, string $to, array $wc_page_ids = array() ): object {
        global $wpdb;
        $woo_events     = self::woo_events_table();
        $woo_orders_tbl = self::woo_orders_table();
        $visits         = self::visits_table();
        $posts          = $wpdb->posts;

        // Build the extra OR clause for shop/cart/checkout page IDs when provided.
        $page_id_clause = '';
        $page_id_args   = array();
        if ( ! empty( $wc_page_ids ) ) {
            $placeholders   = implode( ',', array_fill( 0, count( $wc_page_ids ), '%d' ) );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $page_id_clause = "OR v.post_id IN ({$placeholders})";
            $page_id_args   = array_values( $wc_page_ids );
        }

        // ── Shop Visitors: top of the funnel, a guaranteed SUPERSET of every step ──
        // Distinct visitors who EITHER viewed a shop-related page (any product, or the
        // shop/cart/checkout pages by ID) OR fired any funnel event OR placed an
        // attributed order. A shopper who added to cart or bought clearly engaged with
        // the shop even when their product page-view wasn't recorded (full-page caching,
        // consent gating, AJAX quick-add, or add-to-cart from a non-product page) — so
        // counting them here keeps the funnel monotonic: Add to Cart can never exceed
        // Shop Visitors. {$page_id_clause} adds the shop/cart/checkout page IDs when known.
        $total_visits = (int) $wpdb->get_var( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT COUNT(*) FROM (
                SELECT v.visitor_hash
                FROM {$visits} v
                LEFT JOIN {$posts} p ON p.ID = v.post_id
                WHERE v.visited_at BETWEEN %s AND %s
                  AND v.visitor_hash != 'migrated'
                  AND ( p.post_type = 'product' {$page_id_clause} )
                UNION
                SELECT we.visitor_hash
                FROM {$woo_events} we
                WHERE we.occurred_at BETWEEN %s AND %s
                  AND we.event_type IN ('add_to_cart','checkout_start','payment_attempted')
                  AND EXISTS ( SELECT 1 FROM {$visits} vv WHERE vv.visitor_hash = we.visitor_hash )
                UNION
                SELECT visitor_hash
                FROM {$woo_orders_tbl}
                WHERE ordered_at BETWEEN %s AND %s
                  AND visitor_hash IS NOT NULL
                  AND order_status NOT IN ('cancelled','refunded','failed','pending')
            ) AS funnel_top",
            array_merge(
                array( $from . ' 00:00:00', $to . ' 23:59:59' ),
                $page_id_args,
                array( $from . ' 00:00:00', $to . ' 23:59:59' ),
                array( $from . ' 00:00:00', $to . ' 23:59:59' )
            )
        ) );

        $step_counts = array(
            'add_to_cart'       => 0,
            'checkout_start'    => 0,
            'payment_attempted' => 0,
        );

        // Add-to-cart, checkout-start and payment-attempted come from woo_events.
        // The EXISTS clause requires each counted visitor to have a real tracked
        // page view. Carding / add-to-cart bots hammer the cart & checkout
        // endpoints directly (server-side WC hooks, no page render, no view
        // beacon), which was inflating Add to Cart far above any believable rate;
        // requiring a real page view excludes them without relying on their
        // (often spoofed) user agent — the same guard the abandoned-cart tables
        // already use. Applied uniformly to all three steps, so their relative
        // ordering is preserved.
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT e.event_type, COUNT( DISTINCT e.visitor_hash ) AS visitor_count
             FROM {$woo_events} e
             WHERE e.occurred_at BETWEEN %s AND %s
               AND e.event_type IN ('add_to_cart','checkout_start','payment_attempted')
               AND EXISTS ( SELECT 1 FROM {$visits} v WHERE v.visitor_hash = e.visitor_hash )
             GROUP BY e.event_type",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        foreach ( $rows ?: array() as $row ) {
            if ( isset( $step_counts[ $row->event_type ] ) ) {
                $step_counts[ $row->event_type ] = (int) $row->visitor_count;
            }
        }

        // Purchase count: distinct *attributed* visitors who placed at least one
        // confirmed order in the period (visitor_hash IS NOT NULL).  Unattributed
        // orders — historical backfill and admin/manual orders — have no add_to_cart
        // or checkout_start events, so including them would make the funnel
        // non-monotonic (Purchase > Checkout).  They still count toward the Overview
        // revenue/orders totals; the funnel intentionally reflects tracked journeys.
        // Only confirmed orders are counted (cancelled / failed / refunded / pending excluded).
        $purchase_count = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT( DISTINCT visitor_hash )
             FROM {$woo_orders_tbl}
             WHERE ordered_at BETWEEN %s AND %s
               AND visitor_hash IS NOT NULL
               AND order_status NOT IN ('cancelled','refunded','failed','pending')",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        return (object) array(
            'visits'            => $total_visits,
            'add_to_cart'       => $step_counts['add_to_cart'],
            'checkout_start'    => $step_counts['checkout_start'],
            'payment_attempted' => $step_counts['payment_attempted'],
            'purchase'          => $purchase_count,
        );
    }

    /**
     * Product performance table for the Product Performance report page.
     *
     * Per product: page views (from greenorb_statistics_visits on the product post_id),
     * add-to-cart count, purchase count, total revenue, view→cart rate,
     * cart→purchase rate.
     *
     * Only products that appear in woo_order_items for the period are returned
     * (no point showing rows with zero revenue). The JOIN to wp_posts gives us
     * the product name without storing a redundant copy.
     *
     * @param string $from    Y-m-d inclusive start.
     * @param string $to      Y-m-d inclusive end.
     * @param string $order_by Column to sort by: 'revenue'|'page_views'|'add_to_cart'|'purchases'. Defaults to 'revenue'.
     * @param int    $limit   Max rows (1–500).
     */
    public static function woo_get_product_performance(
        string $from,
        string $to,
        string $order_by = 'revenue',
        int    $limit    = 50
    ): array {
        global $wpdb;
        $limit = max( 1, min( 500, $limit ) );

        // Whitelist sort column to prevent injection.
        $allowed_sort = array( 'revenue', 'page_views', 'add_to_cart', 'purchases' );
        if ( ! in_array( $order_by, $allowed_sort, true ) ) {
            $order_by = 'revenue';
        }

        $items      = self::woo_order_items_table();
        $orders_tbl = self::woo_orders_table();
        $woo_events = self::woo_events_table();
        $visits     = self::visits_table();
        $posts      = $wpdb->posts;

        // Revenue + purchase counts from order line items.
        $revenue_rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                oi.product_id,
                SUM(oi.line_total)   AS revenue,
                SUM(oi.quantity)     AS units_sold,
                COUNT(DISTINCT oi.order_id) AS purchases
             FROM {$items} oi
             INNER JOIN {$orders_tbl} o
                 ON o.order_id = oi.order_id
                AND o.ordered_at BETWEEN %s AND %s
                AND o.order_status NOT IN ('cancelled','refunded','failed','pending')
             GROUP BY oi.product_id",
            $from . ' 00:00:00', $to . ' 23:59:59'
        ) ) ?: array();

        if ( empty( $revenue_rows ) ) {
            return array();
        }

        // Build a map of product_id → data so we can merge in the other metrics.
        $product_map = array();
        foreach ( $revenue_rows as $row ) {
            $product_map[ (int) $row->product_id ] = array(
                'product_id'   => (int) $row->product_id,
                'revenue'      => (float) $row->revenue,
                'units_sold'   => (int) $row->units_sold,
                'purchases'    => (int) $row->purchases,
                'add_to_cart'     => 0,
                'page_views'      => 0,
                'unique_visitors' => 0,
            );
        }
        $product_ids     = array_keys( $product_map );
        $id_placeholders = implode( ',', array_fill( 0, count( $product_ids ), '%d' ) );

        // Add-to-cart event counts.
        $cart_rows = $wpdb->get_results( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT product_id, COUNT(*) AS add_to_cart
             FROM {$woo_events}
             WHERE event_type = 'add_to_cart'
               AND occurred_at BETWEEN %s AND %s
               AND product_id IN ({$id_placeholders})
             GROUP BY product_id",
            array_merge(
                array( $from . ' 00:00:00', $to . ' 23:59:59' ),
                $product_ids
            )
        ) ) ?: array();

        foreach ( $cart_rows as $row ) {
            $pid = (int) $row->product_id;
            if ( isset( $product_map[ $pid ] ) ) {
                $product_map[ $pid ]['add_to_cart'] = (int) $row->add_to_cart;
            }
        }

        // Page view counts from greenorb_statistics_visits (post_id = product_id).
        $view_rows = $wpdb->get_results( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT post_id, COUNT(id) AS page_views, COUNT(DISTINCT visitor_hash) AS unique_visitors
             FROM {$visits}
             WHERE visited_at BETWEEN %s AND %s
               AND visitor_hash != 'migrated'
               AND post_id IN ({$id_placeholders})
             GROUP BY post_id",
            array_merge(
                array( $from . ' 00:00:00', $to . ' 23:59:59' ),
                $product_ids
            )
        ) ) ?: array();

        foreach ( $view_rows as $row ) {
            $pid = (int) $row->post_id;
            if ( isset( $product_map[ $pid ] ) ) {
                $product_map[ $pid ]['page_views']      = (int) $row->page_views;
                $product_map[ $pid ]['unique_visitors'] = (int) $row->unique_visitors;
            }
        }

        // Pull product names from wp_posts in one query.
        $name_rows = $wpdb->get_results( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "SELECT ID, post_title FROM {$posts}
             WHERE ID IN ({$id_placeholders})",
            $product_ids
        ) ) ?: array();

        $names = array();
        foreach ( $name_rows as $row ) {
            $names[ (int) $row->ID ] = $row->post_title;
        }

        // Compute derived rates and assemble final rows.
        $results = array();
        foreach ( $product_map as $pid => $data ) {
            $view_to_cart    = $data['page_views'] > 0
                ? round( ( $data['add_to_cart'] / $data['page_views'] ) * 100, 1 )
                : 0.0;
            $cart_to_purchase = $data['add_to_cart'] > 0
                ? round( ( $data['purchases'] / $data['add_to_cart'] ) * 100, 1 )
                : 0.0;

            $results[] = (object) array(
                'product_id'       => $pid,
                'product_name'     => $names[ $pid ] ?? '',
                'page_views'       => $data['page_views'],
                'unique_visitors'  => $data['unique_visitors'],
                'add_to_cart'      => $data['add_to_cart'],
                'purchases'        => $data['purchases'],
                'units_sold'       => $data['units_sold'],
                'revenue'          => $data['revenue'],
                'view_to_cart'     => $view_to_cart,
                'cart_to_purchase' => $cart_to_purchase,
            );
        }

        // Sort in PHP so we don't need a dynamic ORDER BY on a derived table.
        usort( $results, function( $a, $b ) use ( $order_by ) {
            return $b->$order_by <=> $a->$order_by;
        } );

        return array_slice( $results, 0, $limit );
    }

    /**
     * Abandoned carts: visitors who added to cart in the period, have NOT
     * completed a purchase since that add-to-cart, and have been idle for at
     * least the session cooldown (so a cart still in progress isn't shown).
     *
     * Matched on the stable `visitor_hash`, NOT `session_token`: add_to_cart is
     * captured by a server-side WooCommerce hook that cannot reliably resolve the
     * client-side session token, and any later sessions-table rebuild/prune would
     * orphan a stored token — either way a session_token join silently drops rows.
     * Computed on demand (no stored state); the cooldown gate via the cart-event
     * timestamp also removes the dependency on the close-sessions cron having run.
     *
     * Shape: two grouped aggregations + an anti-join (a visitor is abandoned when
     * their *latest* cart action has no purchase after it — equivalent to the
     * per-cart-row "no purchase at/after" test, but without a correlated subquery
     * per cart event). Backed by idx_type_visitor_time (event_type, visitor_hash,
     * occurred_at). On a 1M-event store this runs ~0.45 s vs ~2.5 s for the
     * correlated form (verified against a synthetic dataset).
     *
     * @param string $from   Y-m-d inclusive start.
     * @param string $to     Y-m-d inclusive end.
     * @param int    $limit  Max rows (1–500).
     */
    public static function woo_get_abandoned_sessions( string $from, string $to, int $limit = 50 ): array {
        global $wpdb;
        $limit      = max( 1, min( 500, $limit ) );
        $woo_events = self::woo_events_table();
        $visits     = self::visits_table();

        // The EXISTS clause requires the visitor to have a real tracked page view.
        // Carding/automation bots hammer the cart & checkout endpoints directly
        // (no page render, no view beacon), so this excludes them from the
        // abandoned-cart table without depending on their (often spoofed) UA.
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                c.visitor_hash,
                c.started_at,
                c.last_seen_at,
                c.cart_event_count
             FROM (
                 SELECT visitor_hash,
                        MIN(occurred_at) AS started_at,
                        MAX(occurred_at) AS last_seen_at,
                        COUNT(*)         AS cart_event_count
                 FROM {$woo_events}
                 WHERE event_type   = 'add_to_cart'
                   AND visitor_hash <> ''
                   AND occurred_at BETWEEN %s AND %s
                 GROUP BY visitor_hash
             ) c
             LEFT JOIN (
                 SELECT visitor_hash, MAX(occurred_at) AS last_purchase
                 FROM {$woo_events}
                 WHERE event_type = 'purchase' AND visitor_hash <> ''
                 GROUP BY visitor_hash
             ) p ON p.visitor_hash = c.visitor_hash
             WHERE ( p.last_purchase IS NULL OR c.last_seen_at > p.last_purchase )
               AND c.last_seen_at < DATE_SUB(%s, INTERVAL %d SECOND)
               AND EXISTS (
                   SELECT 1 FROM {$visits} v WHERE v.visitor_hash = c.visitor_hash
               )
             ORDER BY c.last_seen_at DESC
             LIMIT %d",
            $from . ' 00:00:00', $to . ' 23:59:59', current_time( 'mysql' ), GREENORB_STATISTICS_COOLDOWN, $limit
        ) );

        return $rows ?: array();
    }

    /**
     * Recent abandoned *checkouts* — visitors who reached the checkout page (a
     * checkout_start woo_event) but never completed a purchase, and have been
     * inactive for at least the cooldown window. The higher-intent cousin of
     * woo_get_abandoned_sessions() (which keys on add_to_cart): these shoppers got
     * all the way to checkout and still didn't buy. Same shape and bot guard
     * (EXISTS a real page view) as the cart query — only the source event differs.
     *
     * @param string $from   Y-m-d inclusive start.
     * @param string $to     Y-m-d inclusive end.
     * @param int    $limit  Max rows (1–500).
     * @return array<int,object> { visitor_hash, started_at, last_seen_at, checkout_event_count }
     */
    public static function woo_get_checkout_abandoned_sessions( string $from, string $to, int $limit = 50 ): array {
        global $wpdb;
        $limit      = max( 1, min( 500, $limit ) );
        $woo_events = self::woo_events_table();
        $visits     = self::visits_table();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                c.visitor_hash,
                c.started_at,
                c.last_seen_at,
                c.checkout_event_count
             FROM (
                 SELECT visitor_hash,
                        MIN(occurred_at) AS started_at,
                        MAX(occurred_at) AS last_seen_at,
                        COUNT(*)         AS checkout_event_count
                 FROM {$woo_events}
                 WHERE event_type   = 'checkout_start'
                   AND visitor_hash <> ''
                   AND occurred_at BETWEEN %s AND %s
                 GROUP BY visitor_hash
             ) c
             LEFT JOIN (
                 SELECT visitor_hash, MAX(occurred_at) AS last_purchase
                 FROM {$woo_events}
                 WHERE event_type = 'purchase' AND visitor_hash <> ''
                 GROUP BY visitor_hash
             ) p ON p.visitor_hash = c.visitor_hash
             WHERE ( p.last_purchase IS NULL OR c.last_seen_at > p.last_purchase )
               AND c.last_seen_at < DATE_SUB(%s, INTERVAL %d SECOND)
               AND EXISTS (
                   SELECT 1 FROM {$visits} v WHERE v.visitor_hash = c.visitor_hash
               )
             ORDER BY c.last_seen_at DESC
             LIMIT %d",
            $from . ' 00:00:00', $to . ' 23:59:59', current_time( 'mysql' ), GREENORB_STATISTICS_COOLDOWN, $limit
        ) );

        return $rows ?: array();
    }

    /**
     * Top conversion paths — the ordered sequence of marketing CHANNELS a buyer
     * passed through (across sessions) before a confirmed WooCommerce purchase,
     * aggregated GA-style, e.g. "Organic Search → Direct → Email".
     *
     * Channel per session: utm_medium (email / paid) wins, else the referrer's
     * type (organic search / social / AI / referral), else Direct. A buyer's
     * sessions within $lookback_days before the order are concatenated in time
     * order; consecutive duplicate channels are collapsed in PHP. Only orders with
     * at least one tracked session contribute (others are unattributable).
     *
     * Lookback note: paths stitch sessions sharing the buyer's visitor_hash —
     * the persistent UUID for cookie-consented visitors (true cross-session/month
     * paths) but a monthly IP+UA hash otherwise (paths bounded to the calendar
     * month). Cookieless multi-month journeys therefore collapse to their
     * within-month portion. By design (privacy-first).
     *
     * @param string $from          Y-m-d inclusive start.
     * @param string $to            Y-m-d inclusive end.
     * @param int    $lookback_days Days before each order to look back for touches.
     * @param int    $limit         Max distinct paths to return (1–100).
     * @return array{paths: list<array{path:string,conversions:int,revenue:float,avg_touches:float}>, total_conversions:int, single_touch:int, multi_touch:int}
     */
    public static function woo_get_conversion_paths( string $from, string $to, int $lookback_days = 30, int $limit = 25 ): array {
        global $wpdb;
        $lookback_days = max( 1, min( 365, $lookback_days ) );
        $limit         = max( 1, min( 100, $limit ) );
        $orders    = self::woo_orders_table();
        $sessions  = self::sessions_table();
        $referrers = self::referrers_table();

        // Map each session to a marketing channel. Static SQL (no user input).
        $channel_case =
            "CASE
                WHEN s.utm_medium IN ('email','newsletter')           THEN 'Email'
                WHEN s.utm_medium IN ('cpc','ppc','paid','paidsearch') THEN 'Paid'
                WHEN s.referrer_id IS NULL                            THEN 'Direct'
                WHEN r.referrer_type = 'search'                       THEN 'Organic Search'
                WHEN r.referrer_type = 'social'                       THEN 'Social'
                WHEN r.referrer_type = 'ai'                           THEN 'AI'
                ELSE 'Referral'
             END";

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names + the static channel CASE are interpolated; every value is bound via prepare().
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                o.id AS order_id,
                ( o.order_total - COALESCE( o.refund_total, 0 ) ) AS net_amount,
                GROUP_CONCAT( {$channel_case} ORDER BY s.started_at SEPARATOR '>' ) AS path
             FROM {$orders} o
             JOIN {$sessions} s
                  ON  s.visitor_hash = o.visitor_hash
                  AND s.started_at  <= o.ordered_at
                  AND s.started_at  >= DATE_SUB( o.ordered_at, INTERVAL %d DAY )
             LEFT JOIN {$referrers} r ON r.id = s.referrer_id
             WHERE o.ordered_at BETWEEN %s AND %s
               AND o.visitor_hash IS NOT NULL
               AND o.visitor_hash <> ''
               AND o.order_status NOT IN ('cancelled','refunded','failed','pending')
             GROUP BY o.id, o.order_total, o.refund_total",
            $lookback_days, $from . ' 00:00:00', $to . ' 23:59:59'
        ) );

        /** @var array<string,array{path:string,conversions:int,revenue:float,touches:int}> $paths */
        $paths        = array();
        $total        = 0;
        $single_touch = 0;

        foreach ( $rows ?: array() as $row ) {
            $channels = array_values( array_filter(
                explode( '>', (string) $row->path ),
                static fn( string $c ): bool => $c !== ''
            ) );
            if ( ! $channels ) {
                continue;
            }
            // Collapse consecutive duplicates (Direct>Direct>Email → Direct>Email).
            $collapsed = array();
            foreach ( $channels as $c ) {
                if ( end( $collapsed ) !== $c ) {
                    $collapsed[] = $c;
                }
            }
            $key = implode( ' → ', $collapsed );

            if ( ! isset( $paths[ $key ] ) ) {
                $paths[ $key ] = array( 'path' => $key, 'conversions' => 0, 'revenue' => 0.0, 'touches' => 0 );
            }
            ++$paths[ $key ]['conversions'];
            $paths[ $key ]['revenue'] += max( 0.0, (float) $row->net_amount );
            $paths[ $key ]['touches'] += count( $collapsed );

            ++$total;
            if ( count( $collapsed ) === 1 ) {
                ++$single_touch;
            }
        }

        // Most conversions first, then highest revenue.
        usort( $paths, static function ( array $a, array $b ): int {
            return $a['conversions'] === $b['conversions']
                ? $b['revenue'] <=> $a['revenue']
                : $b['conversions'] <=> $a['conversions'];
        } );

        $top = array();
        foreach ( array_slice( $paths, 0, $limit ) as $p ) {
            $top[] = array(
                'path'        => (string) $p['path'],
                'conversions' => (int) $p['conversions'],
                'revenue'     => (float) $p['revenue'],
                'avg_touches' => $p['conversions'] > 0 ? round( $p['touches'] / $p['conversions'], 1 ) : 0.0,
            );
        }

        return array(
            'paths'             => $top,
            'total_conversions' => $total,
            'single_touch'      => $single_touch,
            'multi_touch'       => $total - $single_touch,
        );
    }

    /**
     * Most-removed-from-cart products for the Funnel page "Cart Friction" panel.
     * Counts remove_from_cart events per product in the period. Product names are
     * resolved in PHP (get_the_title) so deleted products degrade gracefully.
     *
     * @param string $from  Y-m-d inclusive start.
     * @param string $to    Y-m-d inclusive end.
     * @param int    $limit Max rows (1–50).
     * @return array<int,object> { product_id, removals, visitors }
     */
    public static function woo_get_most_removed_products( string $from, string $to, int $limit = 10 ): array {
        global $wpdb;
        $limit  = max( 1, min( 50, $limit ) );
        $events = self::woo_events_table();

        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT product_id,
                    COUNT(*)                     AS removals,
                    COUNT(DISTINCT visitor_hash) AS visitors
             FROM {$events}
             WHERE event_type = 'remove_from_cart'
               AND occurred_at BETWEEN %s AND %s
               AND product_id IS NOT NULL
             GROUP BY product_id
             ORDER BY removals DESC
             LIMIT %d",
            $from . ' 00:00:00', $to . ' 23:59:59', $limit
        ) );

        return $rows ?: array();
    }

    /**
     * Orders export rows for GreenOrbStatistics_CSV_Export — one row per order.
     * Returns objects with all non-PII fields needed for the CSV download.
     *
     * @param string $from   Y-m-d inclusive start.
     * @param string $to     Y-m-d inclusive end.
     * @param int    $limit  Safety cap (default 10 000 rows).
     */
    public static function woo_get_orders_for_export( string $from, string $to, int $limit = 10000 ): array {
        global $wpdb;
        $limit    = max( 1, min( 50000, $limit ) );
        $orders   = self::woo_orders_table();
        $referrers = self::referrers_table();
        $coupons  = self::woo_order_coupons_table();

        // Coupons live in a child table (many per order) — fold them into one
        // pipe-separated column via a correlated subquery; fall back to NULL when the
        // table isn't present yet (schema upgrade pending).
        $coupon_select = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $coupons ) )
            ? "( SELECT GROUP_CONCAT( c.code ORDER BY c.code SEPARATOR '|' ) FROM {$coupons} c WHERE c.order_id = o.order_id )"
            : "NULL";

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT
                o.order_id,
                o.ordered_at,
                o.order_status,
                o.order_total,
                o.order_currency,
                o.product_count,
                o.device_type,
                o.country_code,
                o.utm_source,
                o.utm_medium,
                o.utm_campaign,
                o.payment_method,
                o.total_tax,
                o.is_guest,
                o.shipping_total,
                o.shipping_method,
                {$coupon_select} AS coupon_codes,
                COALESCE( r.referrer_host, '' ) AS referrer_host,
                COALESCE( r.referrer_type, 'direct' ) AS referrer_type
             FROM {$orders} o
             LEFT JOIN {$referrers} r ON o.referrer_id = r.id
             WHERE o.ordered_at BETWEEN %s AND %s
             ORDER BY o.ordered_at DESC
             LIMIT %d",
            $from . ' 00:00:00', $to . ' 23:59:59', $limit
        ) );

        return $rows ?: array();
    }

}
