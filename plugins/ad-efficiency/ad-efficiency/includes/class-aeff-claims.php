<?php
/**
 * Purchase claims: one row per order in the options table, so that each
 * order's purchase event is pushed by one page only.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * The order received page prints the purchase event, but its script pushes
 * it only after claiming the order here (POST ?wc-ajax=aeff_purchase). The
 * first claim wins, atomically: an INSERT IGNORE on the options table's
 * unique option_name. The row holds the claim time and a SHA-256 hash of the
 * claiming page's random token, so that page (and only that page) can retry
 * when it did not get the answer.
 *
 * Rows are written and read with $wpdb directly, never through the options
 * API: get_option() and add_option() go through the object cache and would
 * let two requests both believe they claimed first. A daily cron event
 * deletes rows older than 30 days; the order meta _aeff_purchase_tracked
 * stays the long-term mark, and the cleanup sets it on any order of those
 * rows that lacks it before the rows go.
 */
class AEFF_Claims {

	/**
	 * Option name prefix; the order ID follows.
	 */
	const PREFIX = 'aeff_purchase_claim_';

	/**
	 * Seconds during which the claiming page may retry and still be told to push.
	 */
	const RETRY_WINDOW = 600;

	/**
	 * Seconds a claim row is kept (30 days).
	 */
	const LIFETIME = 2592000;

	/**
	 * Daily cron event that deletes old claim rows.
	 */
	const CRON_HOOK = 'aeff_purchase_claims_cleanup';

	/**
	 * Rows the cleanup reads, marks and deletes per batch.
	 */
	const BATCH = 500;

	/**
	 * Most batches per cleanup run.
	 */
	const MAX_BATCHES = 100;

	/**
	 * Most sites a network-wide (de)activation walks in one request.
	 */
	const MAX_SITES = 1000;

	/**
	 * Claim results.
	 */
	const WON   = 'won';
	const RETRY = 'retry';
	const LOST  = 'lost';
	const ERROR = 'error';

	/**
	 * Hook in: the cleanup event, and a cheap check in the admin that it is
	 * scheduled (it is missing when the plugin was not activated on this site
	 * through the activation hook, for example on other sites of a network).
	 */
	public static function hook() {
		add_action( self::CRON_HOOK, AEFF_Guard::wrap( array( __CLASS__, 'cleanup' ), 'cleanup' ) );
		add_action( 'admin_init', AEFF_Guard::wrap( array( __CLASS__, 'schedule' ), 'schedule' ) );
	}

	/**
	 * Schedule the daily cleanup unless it is scheduled already. Reads only
	 * WordPress's cron list, which is loaded anyway.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Remove the cleanup event.
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Deactivation: remove the cleanup event, on every site of the network
	 * when the plugin is deactivated network-wide.
	 *
	 * @param bool $network_wide Whether the plugin is deactivated for the whole network.
	 */
	public static function deactivate( $network_wide = false ) {
		self::on_each_site( array( __CLASS__, 'unschedule' ), $network_wide );
	}

	/**
	 * Run $callback on this site or, for a network-wide (de)activation, on
	 * every site of the network, as uninstall.php does.
	 *
	 * Not on a large network (wp_is_large_network(), or more than MAX_SITES
	 * sites): switching to every site in one request could time out. There
	 * only this site is done. That is enough: every other site schedules its
	 * own cleanup from the admin_init check or on its next won claim, and an
	 * event left behind after a deactivation has no callback and does nothing
	 * (uninstall removes it).
	 *
	 * @param callable $callback     Callback.
	 * @param bool     $network_wide Whether to run on every site.
	 */
	public static function on_each_site( $callback, $network_wide ) {
		if ( ! $network_wide || ! is_multisite() || wp_is_large_network() ) {
			call_user_func( $callback );
			return;
		}
		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => self::MAX_SITES + 1,
			)
		);
		if ( count( $site_ids ) > self::MAX_SITES ) {
			call_user_func( $callback );
			return;
		}
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			call_user_func( $callback );
			restore_current_blog();
		}
	}

	/**
	 * Whether the order has a claim row.
	 *
	 * @param int $order_id Order ID.
	 * @return bool
	 */
	public static function exists( $order_id ) {
		return null !== self::stored( $order_id );
	}

	/**
	 * Claim an order for the page holding $token.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $token    The page's random token.
	 * @return string WON when this request created the row; RETRY when the
	 *                row is this token's and under RETRY_WINDOW old; LOST
	 *                otherwise; ERROR when the database refused the write.
	 */
	public static function claim( $order_id, $token ) {
		global $wpdb;
		$hash = hash( 'sha256', (string) $token );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An atomic claim: the unique option_name lets exactly one INSERT IGNORE insert the row. The options API reads its cache first and would race.
		$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::PREFIX . (int) $order_id, time() . '|' . $hash ) );
		if ( 1 === $inserted ) {
			return self::WON;
		}
		if ( false === $inserted ) {
			return self::ERROR;
		}
		return self::check( $order_id, $token );
	}

	/**
	 * Move the order's claim row time up to $time, if it is older, so the
	 * cleanup keeps the row until $time + LIFETIME. The token hash stays.
	 *
	 * This also opens the RETRY_WINDOW again for the token that won the
	 * claim: for ten minutes from $time, check() answers that token yes once
	 * more. That is acceptable: only the order received page that made the
	 * token holds it (the row keeps only its hash), and that page's script
	 * asks at most twice, within about two seconds of loading.
	 *
	 * @param int $order_id Order ID.
	 * @param int $time     Unix time.
	 */
	public static function extend( $order_id, $time ) {
		global $wpdb;
		$stored = self::stored( $order_id );
		$time   = (int) $time;
		if ( null === $stored || 10 !== strlen( (string) $time ) || (int) substr( $stored, 0, 10 ) >= $time ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Claim rows are never cached (see the class comment); the old value in the WHERE keeps a concurrent change.
		$wpdb->update(
			$wpdb->options,
			array( 'option_value' => $time . substr( $stored, 10 ) ),
			array(
				'option_name'  => self::PREFIX . (int) $order_id,
				'option_value' => $stored,
			)
		);
	}

	/**
	 * Whether the order's claim row belongs to $token and is recent enough
	 * for a retry. Makes no claim.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $token    The page's random token.
	 * @return string RETRY or LOST.
	 */
	public static function check( $order_id, $token ) {
		$stored = self::stored( $order_id );
		if ( null === $stored ) {
			return self::LOST;
		}
		$parts = explode( '|', $stored, 2 );
		if ( 2 !== count( $parts ) || ! hash_equals( $parts[1], hash( 'sha256', (string) $token ) ) ) {
			return self::LOST;
		}
		return ( time() - (int) $parts[0] ) < self::RETRY_WINDOW ? self::RETRY : self::LOST;
	}

	/**
	 * The order's claim row, read straight from the table.
	 *
	 * @param int $order_id Order ID.
	 * @return string|null "time|hash", or null without a row.
	 */
	private static function stored( $order_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Claim rows are never cached (see the class comment).
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::PREFIX . (int) $order_id ) );
		return null === $value ? null : (string) $value;
	}

	/**
	 * Daily cleanup: delete claim rows older than LIFETIME, in batches,
	 * comparing the 10-digit time at the start of the value.
	 *
	 * A row proves that its order's purchase was sent. Its order normally
	 * carries the marker too, but not when marking failed after the claim
	 * (rare); a payment recorded after the row was gone would then open a new
	 * purchase window with nothing left to refuse a second send. So before a
	 * batch is deleted, the orders among its rows that still exist and carry
	 * no marker are marked (AEFF_WooCommerce::mark_unmarked(): one query per
	 * batch, plus a write for each such order and one query that reads those
	 * markers back). An order whose loading or marking fails, with an error
	 * or without one, keeps its row until a later run; the batches walk the
	 * rows by option_id, so a kept row is passed over and every SELECT has
	 * the same size. Without WooCommerce no order can be marked, so the rows
	 * wait until it is active again.
	 *
	 * The DELETE checks the time again: a row moved up meanwhile (a payment
	 * recorded during the run, AEFF_Claims::extend()) is kept.
	 */
	public static function cleanup() {
		global $wpdb;
		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		require_once AEFF_DIR . 'includes/class-aeff-woocommerce.php';
		$cutoff  = (string) ( time() - self::LIFETIME );
		$like    = $wpdb->esc_like( self::PREFIX ) . '%';
		$after   = 0;
		$batches = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batched cleanup of rows the options API never caches (see the class comment).
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_id, option_name FROM {$wpdb->options} WHERE option_id > %d AND option_name LIKE %s AND SUBSTR(option_value, 1, 10) < %s ORDER BY option_id LIMIT %d", $after, $like, $cutoff, self::BATCH ) );
			if ( ! $rows ) {
				break;
			}
			$full      = count( $rows ) >= self::BATCH;
			$order_ids = array();
			foreach ( $rows as $row ) {
				$order_ids[ (int) $row->option_id ] = (int) substr( $row->option_name, strlen( self::PREFIX ) );
				$after                              = max( $after, (int) $row->option_id );
			}
			$failed = AEFF_WooCommerce::mark_unmarked( array_values( $order_ids ) );
			$delete = array_keys( array_diff( $order_ids, $failed ) );
			if ( $delete ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- As above; the IN list holds only placeholders, and the time is checked again in case a row was moved up meanwhile.
				$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_id IN (" . implode( ', ', array_fill( 0, count( $delete ), '%d' ) ) . ') AND SUBSTR(option_value, 1, 10) < %s', array_merge( $delete, array( $cutoff ) ) ) );
				if ( false === $deleted ) {
					break;
				}
			}
			++$batches;
		} while ( $full && $batches < self::MAX_BATCHES );
	}
}
