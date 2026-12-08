<?php
/**
 * Statistics on Cryptoway payments.
 *
 * @package CryptowayPayment
 */

namespace CryptowayPayment;

use Automattic\WooCommerce\Utilities\OrderUtil;

defined( 'ABSPATH' ) || exit;

class Stats {

    /** Period presets, in days. */
    public const RANGES = [ 7, 30, 90 ];

    /** Rows kept for the "recent payments" table. */
    private const RECENT_LIMIT = 25;

    /** How long a computed period is served from the cache. */
    private const CACHE_TTL = 5 * MINUTE_IN_SECONDS;

    /** Payment method id the statistics count. */
    private const GATEWAY_ID = 'cryptoway';

    /** Option holding the statistics cache generation stamp. */
    public const CACHE_VERSION_OPTION = 'cryptoway_stats_cache_version';

    /** Series granularity. */
    public const STEP_HOUR = 'hour';
    public const STEP_DAY  = 'day';
    public const STEP_WEEK = 'week';

    /** The site timezone; period bounds and chart buckets are computed in it. */
    public static function timezone(): \DateTimeZone {
        return function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
    }

    /** Series step for the interval length: hours suit a day, weeks suit a year. */
    public static function step_for( int $from, int $to ): string {
        $span = max( 1, $to - $from );

        if ( $span <= 3 * DAY_IN_SECONDS ) {
            return self::STEP_HOUR;
        }
        if ( $span <= 120 * DAY_IN_SECONDS ) {
            return self::STEP_DAY;
        }
        return self::STEP_WEEK;
    }

    /**
     * Clamp a period to at least an hour and at most three years back from its end.
     * The screen and the CSV export share it, so they always show the same range.
     *
     * @return int[] [from, to]
     */
    public static function clamp_period( int $from, int $to ): array {

        if ( $to <= $from ) {
            $to = $from + HOUR_IN_SECONDS;
        }

        $max_span = 3 * YEAR_IN_SECONDS;
        if ( $to - $from > $max_span ) {
            $from = $to - $max_span;
        }

        return [ $from, $to ];
    }

    /**
     * A summary for an interval plus a comparison with the previous interval of the same length.
     *
     * @param int $from Period start, unix time.
     * @param int $to   Period end, unix time.
     */
    public static function collect( int $from, int $to ): array {

        [ $from, $to ] = self::clamp_period( $from, $to );

        $source = self::source();

        // The key includes the plugin version (classification may change between versions)
        // and a fingerprint of the orders in the window, so changes show on the next load.
        $cache_key = 'cryptoway_stats_' . md5( implode( ':', [
            CRYPTOWAY_VERSION,
            self::cache_version(),
            $from,
            $to,
            $source['hpos'] ? 'hpos' : 'posts',
            self::fingerprint( $source, $from - ( $to - $from ), $to ),
        ] ) );

        $cached = get_transient( $cache_key );

        if ( is_array( $cached ) ) {
            return $cached;
        }

        $data = self::aggregate( $source, $from, $to );

        $data['from']         = $from;
        $data['to']           = $to;
        $data['step']         = self::step_for( $from, $to );
        $data['generated_at'] = time();

        set_transient( $cache_key, $data, self::CACHE_TTL );

        return $data;
    }

    /**
     * Cache generation stamp, part of every statistics transient key. A flush changes the
     * stamp; old transients become unreachable and expire on their own.
     */
    private static function cache_version(): string {

        $version = get_option( self::CACHE_VERSION_OPTION );

        if ( ! is_string( $version ) || '' === $version ) {
            $version = (string) time();
            update_option( self::CACHE_VERSION_OPTION, $version, false );
        }

        return $version;
    }

    public static function flush_cache(): void {
        update_option( self::CACHE_VERSION_OPTION, (string) microtime( true ), false );
    }

    /**
     * Series bucket keys from start to end, so the chart has no gaps.
     *
     * @return array<string,array{volume:float,count:int,created:int,ts:int}>
     */
    private static function build_buckets( int $from, int $to, string $step ): array {

        $tz      = self::timezone();
        $buckets = [];

        $cursor = ( new \DateTimeImmutable( '@' . $from ) )->setTimezone( $tz );
        $end    = ( new \DateTimeImmutable( '@' . $to ) )->setTimezone( $tz );

        $cursor = match ( $step ) {
            self::STEP_HOUR => $cursor->setTime( (int) $cursor->format( 'G' ), 0 ),
            self::STEP_WEEK => $cursor->modify( 'monday this week' )->setTime( 0, 0 ),
            default         => $cursor->setTime( 0, 0 ),
        };

        $interval = match ( $step ) {
            self::STEP_HOUR => new \DateInterval( 'PT1H' ),
            self::STEP_WEEK => new \DateInterval( 'P7D' ),
            default         => new \DateInterval( 'P1D' ),
        };

        $guard = 0;
        while ( $cursor <= $end && $guard < 2000 ) {
            $buckets[ self::bucket_key( $cursor, $step ) ] = [
                'volume'  => 0.0,
                'count'   => 0,
                'created' => 0,
                'ts'      => $cursor->getTimestamp(),
            ];
            $cursor = $cursor->add( $interval );
            $guard++;
        }

        return $buckets;
    }

    private static function bucket_key( \DateTimeImmutable $moment, string $step ): string {
        return match ( $step ) {
            self::STEP_HOUR => $moment->format( 'Y-m-d H' ),
            self::STEP_WEEK => $moment->modify( 'monday this week' )->format( 'Y-m-d' ),
            default         => $moment->format( 'Y-m-d' ),
        };
    }

    /**
     * The period's numbers, counted by the database.
     *
     * One grouped query returns a count and a sum per (period half, bucket, order status,
     * invoice status, coin, currency, hold flag), so its size does not grow with the number
     * of orders. A second, limited query feeds the recent payments table. Classification
     * goes through outcome(), shared with the order screen.
     *
     * @param array<string,mixed> $source Order storage, see source().
     */
    private static function aggregate( array $source, int $from, int $to ): array {
        global $wpdb;

        $span      = $to - $from;
        $prev_from = $from - $span;
        $step      = self::step_for( $from, $to );

        $empty = [ 'created' => 0, 'executed' => 0, 'volume' => 0.0, 'by_status' => [], 'by_symbol' => [] ];

        $now_bucket  = $empty;
        $prev_bucket = $empty;

        $series     = self::build_buckets( $from, $to, $step );
        $recent     = [];
        $currencies = [];

        $where_all    = self::where_sql( $source, $prev_from, $to );
        $where_recent = self::where_sql( $source, $from, $to );

        if ( null !== $where_all && null !== $where_recent ) {

            $id              = $source['id'];
            $date            = $source['date'];
            $meta_invoice_id = self::meta_sql( $source, OrderManager::META_INVOICE_ID );
            $meta_status     = self::meta_sql( $source, OrderManager::META_INVOICE_STATUS );
            $meta_symbol     = self::meta_sql( $source, OrderManager::META_SYMBOL );
            $meta_unverified = self::meta_sql( $source, OrderManager::META_UNVERIFIED );

            // Rounded to the price decimals, as WC_Order::get_total() returns it.
            $total = sprintf(
                'ROUND(CAST(COALESCE(%s, 0) AS DECIMAL(65,10)), %d)',
                $source['total'],
                max( 0, (int) wc_get_price_decimals() )
            );

            $local  = self::local_time_sql( $date, $from, $to );
            $bucket = match ( $step ) {
                self::STEP_HOUR => "CONCAT(DATE({$local}), ' ', LPAD(HOUR({$local}), 2, '0'))",
                self::STEP_WEEK => "DATE_SUB(DATE({$local}), INTERVAL WEEKDAY({$local}) DAY)",
                default         => "DATE({$local})",
            };

            $from_sql = gmdate( 'Y-m-d H:i:s', $from );

            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- column names come from source(), fragments are prepared by the helpers below; values go through prepare().
            $groups = $wpdb->get_results( $wpdb->prepare(
                "SELECT {$date} >= %s AS cw_current,
                        CASE WHEN {$date} >= %s THEN {$bucket} ELSE '' END AS cw_bucket,
                        BINARY {$source['status']} AS cw_status,
                        COALESCE({$source['currency']}, '') AS cw_currency,
                        COALESCE({$meta_status}, '') AS cw_invoice_status,
                        COALESCE({$meta_symbol}, '') AS cw_symbol,
                        COALESCE({$meta_unverified}, '') = 'yes' AS cw_unverified,
                        COUNT(*) AS cw_orders,
                        SUM({$total}) AS cw_volume,
                        MAX({$date}) AS cw_last,
                        MAX({$id}) AS cw_last_id
                   FROM {$source['orders']} o
                  WHERE {$where_all}
               GROUP BY cw_current, cw_bucket, cw_status, cw_currency, cw_invoice_status, cw_symbol, cw_unverified
               ORDER BY cw_last DESC, cw_last_id DESC",
                $from_sql,
                $from_sql
            ), ARRAY_A );

            $recent_rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT {$id} AS cw_id,
                        {$date} AS cw_date,
                        BINARY {$source['status']} AS cw_status,
                        COALESCE({$source['currency']}, '') AS cw_currency,
                        {$total} AS cw_total,
                        {$meta_invoice_id} AS cw_invoice_id,
                        COALESCE({$meta_status}, '') AS cw_invoice_status,
                        COALESCE({$meta_symbol}, '') AS cw_symbol,
                        COALESCE({$meta_unverified}, '') = 'yes' AS cw_unverified
                   FROM {$source['orders']} o
                  WHERE {$where_recent}
               ORDER BY {$date} DESC, {$id} DESC
                  LIMIT %d",
                self::RECENT_LIMIT
            ), ARRAY_A );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

            // Groups arrive newest first, which keeps the on-screen order of equal counts stable.
            foreach ( (array) $groups as $group ) {

                $status     = self::order_status( (string) $group['cw_status'] );
                $orders     = (int) $group['cw_orders'];
                $volume     = (float) $group['cw_volume'];
                $symbol     = (string) $group['cw_symbol'];
                $paid       = self::is_paid( $status );
                $status_key = self::outcome(
                    (string) $group['cw_invoice_status'],
                    $status,
                    self::is_held( $status, '1' === (string) $group['cw_unverified'] )
                );

                $is_current = '1' === (string) $group['cw_current'];
                $bucket_ref = $is_current ? $now_bucket : $prev_bucket;

                $bucket_ref['created'] += $orders;
                $bucket_ref['by_status'][ $status_key ] = ( $bucket_ref['by_status'][ $status_key ] ?? 0 ) + $orders;

                if ( $paid ) {
                    $bucket_ref['executed'] += $orders;
                    $bucket_ref['volume']   += $volume;

                    if ( '' !== $symbol ) {
                        if ( ! isset( $bucket_ref['by_symbol'][ $symbol ] ) ) {
                            $bucket_ref['by_symbol'][ $symbol ] = [ 'count' => 0, 'volume' => 0.0 ];
                        }
                        $bucket_ref['by_symbol'][ $symbol ]['count']  += $orders;
                        $bucket_ref['by_symbol'][ $symbol ]['volume'] += $volume;
                    }
                }

                if ( $is_current ) {
                    $now_bucket = $bucket_ref;

                    $currencies[ strtoupper( (string) $group['cw_currency'] ) ] = true;

                    // Created and paid counts per bucket feed the tile sparklines.
                    $key = (string) $group['cw_bucket'];

                    if ( isset( $series[ $key ] ) ) {
                        $series[ $key ]['created'] += $orders;

                        if ( $paid ) {
                            $series[ $key ]['volume'] += $volume;
                            $series[ $key ]['count']  += $orders;
                        }
                    }
                } else {
                    $prev_bucket = $bucket_ref;
                }
            }

            // Order numbers and edit links come from the order objects (sequential-number
            // plugins filter them); only these few orders are loaded.
            $recent_ids = array_map( 'intval', wp_list_pluck( (array) $recent_rows, 'cw_id' ) );
            $objects    = [];

            if ( $recent_ids ) {
                foreach ( (array) wc_get_orders( [
                    'post__in' => $recent_ids,
                    'type'     => self::order_types(),
                    'limit'    => count( $recent_ids ),
                    'orderby'  => 'none',
                ] ) as $object ) {
                    if ( $object instanceof \WC_Order ) {
                        $objects[ $object->get_id() ] = $object;
                    }
                }
            }

            foreach ( (array) $recent_rows as $row ) {

                $order_id = (int) $row['cw_id'];
                $order    = $objects[ $order_id ] ?? wc_get_order( $order_id );

                if ( ! $order instanceof \WC_Order ) {
                    continue;
                }

                $status = self::order_status( (string) $row['cw_status'] );

                $recent[] = [
                    'number'     => $order->get_order_number(),
                    'edit_url'   => $order->get_edit_order_url(),
                    'date'       => wp_date( 'd.m.Y H:i', (int) strtotime( $row['cw_date'] . ' UTC' ) ),
                    'total'      => (float) $row['cw_total'],
                    'currency'   => strtoupper( (string) $row['cw_currency'] ),
                    'status'     => self::outcome(
                        (string) $row['cw_invoice_status'],
                        $status,
                        self::is_held( $status, '1' === (string) $row['cw_unverified'] )
                    ),
                    'symbol'     => (string) $row['cw_symbol'],
                    'invoice_id' => (string) $row['cw_invoice_id'],
                ];
            }
        }

        $conversion      = $now_bucket['created']  > 0 ? $now_bucket['executed']  / $now_bucket['created']  : 0.0;
        $prev_conversion = $prev_bucket['created'] > 0 ? $prev_bucket['executed'] / $prev_bucket['created'] : 0.0;

        $avg      = $now_bucket['executed']  > 0 ? $now_bucket['volume']  / $now_bucket['executed']  : 0.0;
        $prev_avg = $prev_bucket['executed'] > 0 ? $prev_bucket['volume'] / $prev_bucket['executed'] : 0.0;

        arsort( $now_bucket['by_status'] );
        uasort(
            $now_bucket['by_symbol'],
            static fn( array $a, array $b ): int => $b['volume'] <=> $a['volume']
        );

        return [
            'currency'        => get_woocommerce_currency(),
            'mixed_currency'  => count( $currencies ) > 1,
            'volume'          => $now_bucket['volume'],
            'volume_prev'     => $prev_bucket['volume'],
            'executed'        => $now_bucket['executed'],
            'executed_prev'   => $prev_bucket['executed'],
            'created'         => $now_bucket['created'],
            'created_prev'    => $prev_bucket['created'],
            'conversion'      => $conversion,
            'conversion_prev' => $prev_conversion,
            'avg'             => $avg,
            'avg_prev'        => $prev_avg,
            'by_status'       => $now_bucket['by_status'],
            'by_symbol'       => $now_bucket['by_symbol'],
            'series'          => $series,
            'recent'          => $recent,
        ];
    }

    /**
     * Paid follows the order status (the shop's decision), not the invoice status: an
     * underpaid order is executed at Cryptoway but held here.
     */
    private static function is_paid( string $order_status ): bool {
        return in_array( $order_status, [ 'processing', 'completed' ], true );
    }

    private static function is_held( string $order_status, bool $unverified ): bool {
        return 'on-hold' === $order_status || $unverified;
    }

    /** The stored status as WC_Order::get_status() reports it: without the "wc-" prefix. */
    private static function order_status( string $stored ): string {
        return str_starts_with( $stored, 'wc-' ) ? substr( $stored, 3 ) : $stored;
    }

    /**
     * SQL names for the authoritative order storage: the HPOS tables when enabled, the
     * posts tables otherwise (with sync on, the other storage is only a copy).
     *
     * @return array{hpos:bool,orders:string,meta:string,meta_id:string,meta_owner:string,id:string,date:string,modified:string,status:string,type:string,currency:string,total:string,payment:string}
     */
    private static function source(): array {
        global $wpdb;

        if ( class_exists( OrderUtil::class ) && OrderUtil::custom_orders_table_usage_is_enabled() ) {
            $source = [
                'hpos'       => true,
                'orders'     => OrderUtil::get_table_for_orders(),
                'meta'       => OrderUtil::get_table_for_order_meta(),
                'meta_id'    => 'id',
                'meta_owner' => 'order_id',
                'id'         => 'o.id',
                'date'       => 'o.date_created_gmt',
                'modified'   => 'o.date_updated_gmt',
                'status'     => 'o.status',
                'type'       => 'o.type',
            ];

            $source['currency'] = 'BINARY o.currency';
            $source['total']    = 'o.total_amount';
            $source['payment']  = $wpdb->prepare( 'o.payment_method = %s', self::GATEWAY_ID );

            return $source;
        }

        $source = [
            'hpos'       => false,
            'orders'     => $wpdb->posts,
            'meta'       => $wpdb->postmeta,
            'meta_id'    => 'meta_id',
            'meta_owner' => 'post_id',
            'id'         => 'o.ID',
            'date'       => 'o.post_date_gmt',
            'modified'   => 'o.post_modified_gmt',
            'status'     => 'o.post_status',
            'type'       => 'o.post_type',
        ];

        $source['currency'] = self::meta_sql( $source, '_order_currency' );
        $source['total']    = self::meta_sql( $source, '_order_total' );
        $source['payment']  = $wpdb->prepare(
            "EXISTS (SELECT 1 FROM {$wpdb->postmeta} pm WHERE pm.post_id = o.ID AND pm.meta_key = '_payment_method' AND pm.meta_value = %s)",
            self::GATEWAY_ID
        );

        return $source;
    }

    /**
     * Order types listed by default that are orders proper (refunds are left out).
     *
     * @return string[]
     */
    private static function order_types(): array {

        $types = [];

        foreach ( (array) wc_get_order_types( 'view-orders' ) as $type ) {
            $class = wc_get_order_type( $type )['class_name'] ?? '';

            if ( is_string( $class ) && '' !== $class && is_a( $class, \WC_Order::class, true ) ) {
                $types[] = (string) $type;
            }
        }

        return $types;
    }

    /**
     * WHERE clause for the counted orders created in [from, to]: ours, of an order type,
     * in the statuses wc_get_orders( 'any' ) returns, with an invoice and not from the
     * retired test mode. Null when nothing can match.
     *
     * @param array<string,mixed> $source Order storage, see source().
     */
    private static function where_sql( array $source, int $from, int $to ): ?string {
        global $wpdb;

        $types = self::order_types();

        if ( ! $types ) {
            return null;
        }

        // 'any' leaves out statuses hidden from search (trash, auto-draft, checkout-draft).
        $hidden = array_values( array_map( 'strval', get_post_stati( [ 'exclude_from_search' => true ] ) ) );

        if ( $source['hpos'] ) {
            $statuses = array_values( array_diff( array_keys( wc_get_order_statuses() ), $hidden ) );

            if ( ! $statuses ) {
                return null;
            }

            $status_sql = "{$source['status']} IN (" . self::list_sql( $statuses ) . ')';
        } else {
            $status_sql = $hidden ? "{$source['status']} NOT IN (" . self::list_sql( $hidden ) . ')' : '1 = 1';
        }

        $meta_invoice_id = self::meta_sql( $source, OrderManager::META_INVOICE_ID );
        $meta_test       = self::meta_sql( $source, OrderManager::META_LEGACY_TEST );
        $type_list       = self::list_sql( $types );

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fragments are prepared.
        return $wpdb->prepare(
            "{$source['type']} IN ({$type_list})
                AND {$status_sql}
                AND {$source['payment']}
                AND {$source['date']} >= %s AND {$source['date']} <= %s
                AND {$meta_invoice_id} <> ''
                AND COALESCE({$meta_test}, '') <> 'yes'",
            gmdate( 'Y-m-d H:i:s', $from ),
            gmdate( 'Y-m-d H:i:s', $to )
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    /**
     * Count and last change of Cryptoway orders in the window, for the cache key. Changes not
     * stamped on the order row are covered by the status-change flush and the cache TTL.
     *
     * @param array<string,mixed> $source Order storage, see source().
     */
    private static function fingerprint( array $source, int $from, int $to ): string {
        global $wpdb;

        $types = self::order_types();

        if ( ! $types ) {
            return '';
        }

        $type_list = self::list_sql( $types );

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- column names come from source(), fragments are prepared; the result keys the cache.
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT COUNT(*) AS orders, MAX({$source['modified']}) AS changed
               FROM {$source['orders']} o
              WHERE {$source['type']} IN ({$type_list})
                AND {$source['payment']}
                AND {$source['date']} >= %s AND {$source['date']} <= %s",
            gmdate( 'Y-m-d H:i:s', $from ),
            gmdate( 'Y-m-d H:i:s', $to )
        ), ARRAY_A );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return is_array( $row ) ? $row['orders'] . '@' . (string) $row['changed'] : '';
    }

    /**
     * @param string[] $values
     */
    private static function list_sql( array $values ): string {
        global $wpdb;

        return $wpdb->prepare( implode( ',', array_fill( 0, count( $values ), '%s' ) ), ...$values );
    }

    /**
     * An order meta value as a correlated subquery: the first non-null row, as
     * WC_Order::get_meta( $key, true ) returns. BINARY keeps comparisons case-sensitive.
     *
     * @param array<string,mixed> $source Order storage, see source().
     */
    private static function meta_sql( array $source, string $key ): string {
        global $wpdb;

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table and column names come from source().
        return $wpdb->prepare(
            "(SELECT BINARY m.meta_value FROM {$source['meta']} m
               WHERE m.{$source['meta_owner']} = {$source['id']} AND m.meta_key = %s AND m.meta_value IS NOT NULL
               ORDER BY m.{$source['meta_id']} ASC LIMIT 1)",
            $key
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    /**
     * The order's creation time in the site timezone, as SQL. The DST offsets inside the
     * period come from PHP, so buckets match build_buckets() without MySQL timezone tables.
     */
    private static function local_time_sql( string $column, int $from, int $to ): string {
        global $wpdb;

        $tz          = self::timezone();
        $transitions = $tz->getTransitions( $from, $to );

        if ( ! is_array( $transitions ) || count( $transitions ) < 2 ) {
            $offset = $tz->getOffset( new \DateTimeImmutable( '@' . $from ) );

            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- column name from source().
            return $wpdb->prepare( "DATE_ADD({$column}, INTERVAL %d SECOND)", $offset );
        }

        // The first entry is the state at $from; each next one starts a new offset.
        $case  = 'CASE';
        $count = count( $transitions );

        for ( $i = 1; $i < $count; $i++ ) {
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- column name from source().
            $case .= $wpdb->prepare(
                " WHEN {$column} < %s THEN %d",
                gmdate( 'Y-m-d H:i:s', (int) $transitions[ $i ]['ts'] ),
                (int) $transitions[ $i - 1 ]['offset']
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }

        $case .= $wpdb->prepare( ' ELSE %d END', (int) $transitions[ $count - 1 ]['offset'] );

        return "DATE_ADD({$column}, INTERVAL ({$case}) SECOND)";
    }

    /**
     * The outcome of an order, for the statistics ring and the order screen.
     *
     * Paid and refunded follow the order status: the shop's decision about money it
     * received. AML holds and held orders have their own buckets. Closed unpaid orders
     * (failed, cancelled and so on) follow the invoice status.
     *
     * @param string $invoice_status Cryptoway invoice status, '' if unknown.
     * @param string $order_status   Order status as the platform reports it.
     * @param bool   $unverified     The amount could not be verified: the order is held.
     */
    public static function outcome( string $invoice_status, string $order_status, bool $unverified ): string {

        if ( in_array( $order_status, [ 'processing', 'completed' ], true ) ) {
            return 'executed';
        }

        if ( 'refunded' === $order_status ) {
            return 'refunded';
        }

        if ( 'dirty_lock' === $invoice_status ) {
            return 'dirty_lock';
        }

        if ( 'on-hold' === $order_status || $unverified ) {
            return 'held';
        }

        if ( 'executed' === $invoice_status ) {
            return in_array( $order_status, [ 'cancelled', 'failed' ], true ) ? 'cancelled' : 'held';
        }

        return '' !== $invoice_status ? $invoice_status : 'unknown';
    }

    /**
     * Label, colour role and icon for an outcome. Orange is not used: the brand book keeps
     * it for primary buttons.
     */
    public static function status_meta( string $status ): array {
        return match ( $status ) {
            'executed'   => [ 'label' => __( 'Paid', 'cryptoway-payments' ),        'role' => 'good',     'icon' => '✓' ],
            'held'       => [ 'label' => __( 'On hold', 'cryptoway-payments' ),     'role' => 'serious',  'icon' => '!' ],
            'active'     => [ 'label' => __( 'Waiting for payment', 'cryptoway-payments' ), 'role' => 'warning',  'icon' => '◷' ],
            'pending'    => [ 'label' => __( 'Confirming', 'cryptoway-payments' ), 'role' => 'warning',  'icon' => '◷' ],
            'dirty_lock' => [ 'label' => __( 'Security check', 'cryptoway-payments' ), 'role' => 'serious',  'icon' => '!' ],
            'expired'    => [ 'label' => __( 'Expired', 'cryptoway-payments' ),          'role' => 'critical', 'icon' => '⤫' ],
            'cancelled'  => [ 'label' => __( 'Cancelled', 'cryptoway-payments' ),        'role' => 'neutral',  'icon' => '–' ],
            'refunded'   => [ 'label' => __( 'Refunded', 'cryptoway-payments' ),            'role' => 'neutral',  'icon' => '↩' ],
            default      => [ 'label' => __( 'Unknown', 'cryptoway-payments' ),     'role' => 'neutral',  'icon' => '?' ],
        };
    }
}
