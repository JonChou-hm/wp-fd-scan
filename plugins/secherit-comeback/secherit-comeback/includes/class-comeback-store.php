<?php
/**
 * Customer index: one row per customer (by billing email) with order count,
 * total spent, first and last order, and each customer's own buying rhythm.
 *
 * Everything is calculated from WooCommerce orders on this site. Nothing is
 * sent to Secherit or any other service.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Comeback_Store {
    const DB_VERSION = '1';
    const REBUILD_HOOK = 'comeback_rebuild_batch';
    const DAILY_HOOK = 'comeback_daily';
    const BATCH = 200;

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'comeback_customers';
    }

    public static function init() {
        add_action( self::REBUILD_HOOK, array( __CLASS__, 'rebuild_batch' ) );
        add_action( self::DAILY_HOOK, array( __CLASS__, 'daily' ) );
        add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_order_status' ), 20, 4 );
        add_action( 'woocommerce_order_refunded', array( __CLASS__, 'on_refund' ), 20, 2 );
        if ( get_option( 'comeback_db_version' ) !== self::DB_VERSION ) { self::install(); }
        if ( ! wp_next_scheduled( self::DAILY_HOOK ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::DAILY_HOOK ); }
    }

    public static function activate() {
        self::install();
        if ( ! wp_next_scheduled( self::DAILY_HOOK ) ) { wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::DAILY_HOOK ); }
        if ( ! get_option( 'comeback_index_state' ) ) { self::start_rebuild(); }
    }

    public static function deactivate() {
        wp_clear_scheduled_hook( self::DAILY_HOOK );
        wp_unschedule_hook( self::REBUILD_HOOK );
    }

    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $table = self::table();
        dbDelta( "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            email varchar(190) NOT NULL,
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            name varchar(190) NOT NULL DEFAULT '',
            orders_count int(10) unsigned NOT NULL DEFAULT 0,
            total_spent decimal(19,4) NOT NULL DEFAULT 0,
            first_order datetime NULL DEFAULT NULL,
            last_order datetime NULL DEFAULT NULL,
            last_order_id bigint(20) unsigned NOT NULL DEFAULT 0,
            emailed_at datetime NULL DEFAULT NULL,
            email_count int(10) unsigned NOT NULL DEFAULT 0,
            coupon_code varchar(60) NOT NULL DEFAULT '',
            won_back_at datetime NULL DEFAULT NULL,
            won_back_value decimal(19,4) NOT NULL DEFAULT 0,
            unsubscribed tinyint(1) NOT NULL DEFAULT 0,
            updated_at datetime NULL DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY email (email),
            KEY last_order (last_order),
            KEY total_spent (total_spent)
        ) {$charset};" );
        update_option( 'comeback_db_version', self::DB_VERSION, false );
    }

    /* ---------------------------------------------------------------- Settings */

    public static function defaults() {
        return array(
            'risk_factor'    => 1.5,  // At risk when the gap is 1.5x the customer's usual gap.
            'min_days'       => 21,   // Never flag a customer earlier than this.
            'lost_factor'    => 4,    // Lost when the gap is 4x the usual gap...
            'lost_days'      => 365,  // ...or longer than a year.
            'vip_share'      => 10,   // Top 10% of repeat customers by spend.
            'subject'        => __( 'We miss you at {store_name}', 'secherit-comeback' ),
            'heading'        => __( 'It has been a while, {first_name}', 'secherit-comeback' ),
            'body'           => __( "Hi {first_name},\n\nIt has been a while since your last order with us, and we wanted to say thank you for being a customer.\n\n{coupon_block}\n\nWe would love to see you again.\n\nBest wishes,\n{store_name}", 'secherit-comeback' ),
            'coupon_enabled' => 1,
            'coupon_type'    => 'percent',
            'coupon_amount'  => 10,
            'coupon_days'    => 14,
        );
    }

    public static function settings() {
        return wp_parse_args( (array) get_option( 'comeback_settings', array() ), self::defaults() );
    }

    /* ----------------------------------------------------------------- Rebuild */

    public static function paid_statuses() {
        $statuses = function_exists( 'wc_get_is_paid_statuses' ) ? wc_get_is_paid_statuses() : array( 'processing', 'completed' );
        return apply_filters( 'comeback_paid_statuses', $statuses );
    }

    /** Starts a full rebuild in the background. Email history and unsubscribes are kept. */
    public static function start_rebuild() {
        global $wpdb;
        $table = self::table();
        $wpdb->query( $wpdb->prepare( 'UPDATE %i SET orders_count = 0, total_spent = 0, first_order = NULL, last_order = NULL, last_order_id = 0', $table ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
        update_option( 'comeback_index_state', array( 'status' => 'running', 'page' => 1, 'done' => 0, 'started' => time() ), false );
        wp_unschedule_hook( self::REBUILD_HOOK );
        wp_schedule_single_event( time(), self::REBUILD_HOOK );
    }

    /** Processes orders page by page. Runs for at most ~15 seconds per call. */
    public static function rebuild_batch( $seconds = 15 ) {
        $state = (array) get_option( 'comeback_index_state', array() );
        if ( 'running' !== ( $state['status'] ?? '' ) ) { return; }
        $deadline = microtime( true ) + max( 1, (int) $seconds );
        do {
            $orders = wc_get_orders( array(
                'status'  => self::paid_statuses(),
                'type'    => 'shop_order',
                'limit'   => self::BATCH,
                'paged'   => (int) $state['page'],
                'orderby' => 'ID',
                'order'   => 'ASC',
            ) );
            foreach ( $orders as $order ) { self::add_order( $order ); }
            $state['done'] = (int) $state['done'] + count( $orders );
            $state['page'] = (int) $state['page'] + 1;
            $finished = count( $orders ) < self::BATCH;
        } while ( ! $finished && microtime( true ) < $deadline );

        if ( $finished ) {
            global $wpdb;
            $table = self::table();
            // Customers without any paid order left (for example fully refunded) are removed unless they have email history.
            $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE orders_count = 0 AND emailed_at IS NULL AND unsubscribed = 0', $table ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
            $state = array( 'status' => 'done', 'done' => $state['done'], 'finished' => time() );
            update_option( 'comeback_index_state', $state, false );
            return;
        }
        update_option( 'comeback_index_state', $state, false );
        if ( ! wp_next_scheduled( self::REBUILD_HOOK ) ) { wp_schedule_single_event( time() + 5, self::REBUILD_HOOK ); }
    }

    /** Runs a few rebuild batches right away, for the button in the dashboard. */
    public static function rebuild_now() {
        self::start_rebuild();
        $deadline = microtime( true ) + 20;
        while ( microtime( true ) < $deadline ) {
            self::rebuild_batch();
            $state = (array) get_option( 'comeback_index_state', array() );
            if ( 'running' !== ( $state['status'] ?? '' ) ) { break; }
        }
    }

    private static function order_value( $order ) {
        return max( 0, (float) $order->get_total() - (float) $order->get_total_refunded() );
    }

    private static function order_email( $order ) {
        return strtolower( trim( (string) $order->get_billing_email() ) );
    }

    private static function add_order( $order ) {
        global $wpdb;
        $email = self::order_email( $order );
        if ( ! is_email( $email ) ) { return; }
        $value = self::order_value( $order );
        if ( $value <= 0 ) { return; }
        $date = $order->get_date_paid() ?: $order->get_date_created();
        if ( ! $date ) { return; }
        $when = gmdate( 'Y-m-d H:i:s', $date->getTimestamp() );
        $name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
        $table = self::table();
        // $table is the plugin's own table name from $wpdb->prefix.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query( $wpdb->prepare(
            "INSERT INTO %i (email, user_id, name, orders_count, total_spent, first_order, last_order, last_order_id, updated_at) VALUES (%s, %d, %s, 1, %f, %s, %s, %d, %s)
             ON DUPLICATE KEY UPDATE orders_count = orders_count + 1, total_spent = total_spent + VALUES(total_spent),
             first_order = IF(first_order IS NULL OR VALUES(first_order) < first_order, VALUES(first_order), first_order),
             last_order_id = IF(last_order IS NULL OR VALUES(last_order) >= last_order, VALUES(last_order_id), last_order_id),
             name = IF(last_order IS NULL OR VALUES(last_order) >= last_order, VALUES(name), name),
             user_id = IF(VALUES(user_id) > 0, VALUES(user_id), user_id),
             last_order = IF(last_order IS NULL OR VALUES(last_order) > last_order, VALUES(last_order), last_order),
             updated_at = VALUES(updated_at)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $table, $email, (int) $order->get_customer_id(), $name, $value, $when, $when, (int) $order->get_id(), current_time( 'mysql', true )
        ) );
        // phpcs:enable
    }

    /** Recalculates one customer from their orders. Used when an order changes. */
    public static function recompute_customer( $email ) {
        global $wpdb;
        $email = strtolower( trim( (string) $email ) );
        if ( ! is_email( $email ) ) { return; }
        $orders = wc_get_orders( array( 'billing_email' => $email, 'status' => self::paid_statuses(), 'type' => 'shop_order', 'limit' => 500 ) );
        $count = 0; $total = 0.0; $first = null; $last = null; $last_id = 0; $name = ''; $user = 0;
        foreach ( $orders as $order ) {
            $value = self::order_value( $order );
            $date = $order->get_date_paid() ?: $order->get_date_created();
            if ( $value <= 0 || ! $date ) { continue; }
            $ts = $date->getTimestamp();
            $count++; $total += $value;
            if ( null === $first || $ts < $first ) { $first = $ts; }
            if ( null === $last || $ts >= $last ) { $last = $ts; $last_id = (int) $order->get_id(); $name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ); }
            if ( $order->get_customer_id() ) { $user = (int) $order->get_customer_id(); }
        }
        $table = self::table();
        $row = self::get_customer( $email );
        if ( ! $count ) {
            if ( $row && ! $row->emailed_at && ! $row->unsubscribed ) { $wpdb->delete( $table, array( 'email' => $email ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            elseif ( $row ) { $wpdb->update( $table, array( 'orders_count' => 0, 'total_spent' => 0 ), array( 'email' => $email ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return;
        }
        $data = array(
            'email' => $email, 'user_id' => $user, 'name' => $name, 'orders_count' => $count, 'total_spent' => $total,
            'first_order' => gmdate( 'Y-m-d H:i:s', $first ), 'last_order' => gmdate( 'Y-m-d H:i:s', $last ), 'last_order_id' => $last_id,
            'updated_at' => current_time( 'mysql', true ),
        );
        // Won back: a paid order within 30 days after a win-back email.
        if ( $row && $row->emailed_at ) {
            $sent = strtotime( $row->emailed_at . ' UTC' );
            $value = 0.0; $won = null;
            foreach ( $orders as $order ) {
                $date = $order->get_date_paid() ?: $order->get_date_created();
                if ( ! $date ) { continue; }
                $ts = $date->getTimestamp();
                if ( $ts >= $sent && $ts <= $sent + 30 * DAY_IN_SECONDS ) {
                    $value += self::order_value( $order );
                    if ( null === $won || $ts < $won ) { $won = $ts; }
                }
            }
            if ( $won && $value > 0 ) { $data['won_back_at'] = gmdate( 'Y-m-d H:i:s', $won ); $data['won_back_value'] = $value; }
            else { $data['won_back_at'] = null; $data['won_back_value'] = 0; }
        }
        if ( $row ) { $wpdb->update( $table, $data, array( 'email' => $email ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        else { $wpdb->insert( $table, $data ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        self::flush_summary();
    }

    public static function on_order_status( $order_id, $from, $to, $order ) {
        if ( $order instanceof WC_Order ) { self::recompute_customer( $order->get_billing_email() ); }
    }

    public static function on_refund( $order_id ) {
        $order = wc_get_order( $order_id );
        if ( $order ) { self::recompute_customer( $order->get_billing_email() ); }
    }

    /** Daily: resume an interrupted rebuild and keep the summary fresh. */
    public static function daily() {
        $state = (array) get_option( 'comeback_index_state', array() );
        if ( 'running' === ( $state['status'] ?? '' ) && ! wp_next_scheduled( self::REBUILD_HOOK ) ) { wp_schedule_single_event( time(), self::REBUILD_HOOK ); }
        delete_transient( 'comeback_summary' );
    }

    /* ------------------------------------------------------------------ Queries */

    public static function get_customer( $email ) {
        global $wpdb;
        $table = self::table();
        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', $table, strtolower( trim( (string) $email ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
    }

    public static function get_customer_by_id( $id ) {
        global $wpdb;
        $table = self::table();
        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
    }

    /** The customer's usual number of days between orders, or null with only one order. */
    public static function usual_gap( $row ) {
        if ( (int) $row->orders_count < 2 || ! $row->first_order || ! $row->last_order ) { return null; }
        $span = ( strtotime( $row->last_order . ' UTC' ) - strtotime( $row->first_order . ' UTC' ) ) / DAY_IN_SECONDS;
        return max( 1, $span / ( (int) $row->orders_count - 1 ) );
    }

    public static function days_since( $row ) {
        return $row->last_order ? max( 0, (int) floor( ( time() - strtotime( $row->last_order . ' UTC' ) ) / DAY_IN_SECONDS ) ) : 0;
    }

    /**
     * Segment for a customer: at_risk, lost, active (repeat customer on rhythm),
     * one_time (one order, still recent) or one_time_lapsed.
     */
    public static function segment( $row, $s = null ) {
        $s = $s ?: self::settings();
        $days = self::days_since( $row );
        $gap = self::usual_gap( $row );
        if ( null === $gap ) {
            return $days > max( 90, (int) $s['min_days'] * 3 ) ? 'one_time_lapsed' : 'one_time';
        }
        $risk_at = max( (float) $s['min_days'], $gap * (float) $s['risk_factor'] );
        $lost_at = min( (float) $s['lost_days'], max( $risk_at + 30, $gap * (float) $s['lost_factor'] ) );
        if ( $days >= $lost_at ) { return 'lost'; }
        if ( $days >= $risk_at ) { return 'at_risk'; }
        return 'active';
    }

    /** Date the customer would normally have ordered again. */
    public static function expected_date( $row ) {
        $gap = self::usual_gap( $row );
        if ( null === $gap || ! $row->last_order ) { return null; }
        return strtotime( $row->last_order . ' UTC' ) + (int) round( $gap * DAY_IN_SECONDS );
    }

    /** All customers that have at least one paid order, newest activity first. */
    public static function all( $limit = 5000 ) {
        global $wpdb;
        $table = self::table();
        return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE orders_count > 0 ORDER BY last_order DESC LIMIT %d', $table, (int) $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
    }

    /** Customers in a segment, sorted by what they are worth. */
    public static function in_segment( $segment, $limit = 200 ) {
        $s = self::settings();
        $out = array();
        foreach ( self::all() as $row ) {
            if ( self::segment( $row, $s ) === $segment ) { $out[] = $row; }
        }
        usort( $out, function ( $a, $b ) { return (float) $b->total_spent <=> (float) $a->total_spent; } );
        return array_slice( $out, 0, $limit );
    }

    /** Best repeat customers: top share of repeat customers by total spent (at least 1 customer). */
    public static function vips( $limit = 50 ) {
        global $wpdb;
        $s = self::settings();
        $table = self::table();
        $repeat = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE orders_count >= 2', $table ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
        $n = min( $limit, max( 1, (int) ceil( $repeat * (int) $s['vip_share'] / 100 ) ) );
        if ( ! $repeat ) { return array(); }
        return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE orders_count >= 2 ORDER BY total_spent DESC LIMIT %d', $table, $n ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
    }

    /** Headline numbers, cached for an hour. */
    public static function summary( $fresh = false ) {
        $cached = $fresh ? false : get_transient( 'comeback_summary' );
        if ( is_array( $cached ) ) { return $cached; }
        $s = self::settings();
        $sum = array(
            'customers' => 0, 'repeat' => 0, 'revenue' => 0.0, 'orders' => 0,
            'at_risk' => 0, 'at_risk_value' => 0.0, 'at_risk_spent' => 0.0, 'lapsed_spent' => 0.0, 'lost' => 0, 'active' => 0, 'one_time' => 0, 'one_time_lapsed' => 0,
            'won_back' => 0, 'won_back_value' => 0.0, 'won_back_month' => 0, 'won_back_month_value' => 0.0, 'emailed' => 0,
        );
        $month_start = strtotime( gmdate( 'Y-m-01 00:00:00' ) . ' UTC' );
        foreach ( self::all( 100000 ) as $row ) {
            $sum['customers']++;
            $sum['orders'] += (int) $row->orders_count;
            $sum['revenue'] += (float) $row->total_spent;
            if ( (int) $row->orders_count >= 2 ) { $sum['repeat']++; }
            $seg = self::segment( $row, $s );
            $sum[ $seg ]++;
            if ( 'at_risk' === $seg ) {
                // What they would normally spend on their next order.
                $sum['at_risk_value'] += (float) $row->total_spent / max( 1, (int) $row->orders_count );
                $sum['at_risk_spent'] += (float) $row->total_spent;
            }
            if ( 'one_time_lapsed' === $seg ) { $sum['lapsed_spent'] += (float) $row->total_spent; }
            if ( $row->emailed_at ) { $sum['emailed']++; }
            if ( $row->won_back_at ) {
                $sum['won_back']++;
                $sum['won_back_value'] += (float) $row->won_back_value;
                if ( strtotime( $row->won_back_at . ' UTC' ) >= $month_start ) { $sum['won_back_month']++; $sum['won_back_month_value'] += (float) $row->won_back_value; }
            }
        }
        $sum['repeat_rate'] = $sum['customers'] ? round( 100 * $sum['repeat'] / $sum['customers'] ) : 0;
        $sum['avg_customer_value'] = $sum['customers'] ? $sum['revenue'] / $sum['customers'] : 0;
        $sum['avg_order_value'] = $sum['orders'] ? $sum['revenue'] / $sum['orders'] : 0;
        set_transient( 'comeback_summary', $sum, HOUR_IN_SECONDS );
        return $sum;
    }

    public static function flush_summary() {
        delete_transient( 'comeback_summary' );
    }
}
