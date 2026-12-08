<?php
/**
 * LazyLink – click logging, daily aggregation, retention pruning, stats queries.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This file queries LazyLink's own custom tables directly via $wpdb — there is
// no WordPress object-cache equivalent for arbitrary custom tables the way
// there is for posts/options, and the table names themselves are always the
// fixed, internally-built `{$wpdb->prefix}lazylink_*` (never external input).
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

define( 'LAZYLINK_CLEANUP_HOOK', 'lazylink_daily_cleanup' );

add_action( 'init', 'lazylink_maybe_schedule_cleanup' );
function lazylink_maybe_schedule_cleanup() {
	if ( ! wp_next_scheduled( LAZYLINK_CLEANUP_HOOK ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', LAZYLINK_CLEANUP_HOOK );
	}
}

add_action( LAZYLINK_CLEANUP_HOOK, 'lazylink_run_cleanup' );

/**
 * Deletes raw lazylink_clicks rows older than the configured retention
 * window. Returns the number of rows deleted. Safe to call repeatedly
 * (cron and the manual "Run cleanup now" button both call this).
 */
function lazylink_run_cleanup() {
	global $wpdb;
	$clicks_table = $wpdb->prefix . 'lazylink_clicks';

	$months = lazylink_get_retention_months();
	$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( "-{$months} months", strtotime( lazylink_now_mysql() ) ) );

	$deleted = $wpdb->query(
		$wpdb->prepare( "DELETE FROM {$clicks_table} WHERE clicked_at < %s", $cutoff )
	);

	if ( get_option( 'lazylink_prune_daily_too', '0' ) === '1' ) {
		$daily_table   = $wpdb->prefix . 'lazylink_clicks_daily';
		$daily_deleted = $wpdb->query(
			$wpdb->prepare( "DELETE FROM {$daily_table} WHERE date < %s", gmdate( 'Y-m-d', strtotime( $cutoff ) ) )
		);
		$deleted      += (int) $daily_deleted;
	}

	update_option( 'lazylink_last_cleanup', current_time( 'mysql' ) );

	return (int) $deleted;
}

/**
 * Logs a click: daily aggregate (permanent) plus the link's lifetime
 * total counter. Skips logging entirely (but the caller still redirects)
 * for excluded admins and bot traffic.
 *
 * Does NOT write a raw lazylink_clicks row per click — every stat surfaced
 * in the UI (7d/30d/90d, totals, sparklines) is sourced from
 * lazylink_clicks_daily or links.total_clicks, so a raw row per click was
 * pure write amplification (an extra INSERT plus, on the redirect hot
 * path, a url_to_postid() lookup to populate a column nothing reads).
 * The lazylink_clicks table, its retention settings and cron are left in
 * place for any pre-existing historical rows.
 */
function lazylink_log_click( $link_id ) {
	if ( ! lazylink_current_request_should_track() ) {
		return;
	}

	global $wpdb;
	$daily_table = $wpdb->prefix . 'lazylink_clicks_daily';
	$links_table = $wpdb->prefix . 'lazylink_links';
	$now         = lazylink_now_mysql();

	$today = gmdate( 'Y-m-d', strtotime( $now ) );
	$wpdb->query(
		$wpdb->prepare(
			"INSERT INTO {$daily_table} (link_id, date, count) VALUES (%d, %s, 1)
			 ON DUPLICATE KEY UPDATE count = count + 1",
			$link_id,
			$today
		)
	);

	$wpdb->query(
		$wpdb->prepare( "UPDATE {$links_table} SET total_clicks = total_clicks + 1 WHERE id = %d", $link_id )
	);
}

/**
 * 7d / 30d counts sourced from lazylink_clicks_daily (permanent, cheap),
 * all-time from the link's total_clicks counter — never computed from the
 * raw table, which is pruned.
 */
function lazylink_get_click_counts( $link_id, $total_clicks = null ) {
	global $wpdb;
	$daily_table = $wpdb->prefix . 'lazylink_clicks_daily';

	$last7 = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COALESCE(SUM(count),0) FROM {$daily_table} WHERE link_id = %d AND date >= %s",
			$link_id,
			lazylink_days_ago_date( 6 )
		)
	);
	$last30 = (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COALESCE(SUM(count),0) FROM {$daily_table} WHERE link_id = %d AND date >= %s",
			$link_id,
			lazylink_days_ago_date( 29 )
		)
	);

	if ( null === $total_clicks ) {
		$links_table  = $wpdb->prefix . 'lazylink_links';
		$total_clicks = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT total_clicks FROM {$links_table} WHERE id = %d", $link_id )
		);
	}

	return array(
		'last7'  => $last7,
		'last30' => $last30,
		'total'  => (int) $total_clicks,
	);
}

/**
 * Day-by-day counts for one link across the last $days days (oldest
 * first), zero-filled for days with no clicks.
 */
function lazylink_get_link_daily_breakdown( $link_id, $days = 90 ) {
	global $wpdb;
	$daily_table = $wpdb->prefix . 'lazylink_clicks_daily';

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT date, count FROM {$daily_table} WHERE link_id = %d AND date >= %s ORDER BY date ASC",
			$link_id,
			lazylink_days_ago_date( $days - 1 )
		),
		OBJECT_K
	);

	$out = array();
	for ( $i = $days - 1; $i >= 0; $i-- ) {
		$date        = lazylink_days_ago_date( $i );
		$out[ $date ] = isset( $rows[ $date ] ) ? (int) $rows[ $date ]->count : 0;
	}

	return $out;
}

/**
 * Site-wide daily totals for the current $days-day window and the $days-day
 * window immediately before it, in one query bounded to 2x$days days of the
 * daily aggregate table — used to draw the "this period vs previous period"
 * comparison chart on the Stats tab.
 */
function lazylink_get_period_comparison( $days ) {
	global $wpdb;
	$daily_table = $wpdb->prefix . 'lazylink_clicks_daily';

	$rows = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT date, SUM(count) AS count FROM {$daily_table} WHERE date >= %s GROUP BY date",
			lazylink_days_ago_date( ( 2 * $days ) - 1 )
		),
		OBJECT_K
	);

	$current  = array();
	$previous = array();

	for ( $i = $days - 1; $i >= 0; $i-- ) {
		$date       = lazylink_days_ago_date( $i );
		$current[]  = isset( $rows[ $date ] ) ? (int) $rows[ $date ]->count : 0;
	}
	for ( $i = ( 2 * $days ) - 1; $i >= $days; $i-- ) {
		$date       = lazylink_days_ago_date( $i );
		$previous[] = isset( $rows[ $date ] ) ? (int) $rows[ $date ]->count : 0;
	}

	return array(
		'current'        => $current,
		'previous'       => $previous,
		'current_total'  => array_sum( $current ),
		'previous_total' => array_sum( $previous ),
	);
}

function lazylink_get_total_clicks_last_30_days() {
	global $wpdb;
	$daily_table = $wpdb->prefix . 'lazylink_clicks_daily';

	return (int) $wpdb->get_var(
		$wpdb->prepare(
			"SELECT COALESCE(SUM(count),0) FROM {$daily_table} WHERE date >= %s",
			lazylink_days_ago_date( 29 )
		)
	);
}

/**
 * Front-end click reporter for direct (uncloaked) links. Enqueued lazily, only
 * on pages that actually render a direct link.
 */
function lazylink_enqueue_click_tracker() {
	if ( wp_script_is( 'lazylink-track', 'enqueued' ) ) {
		return;
	}
	wp_enqueue_script( 'lazylink-track', LAZYLINK_URL . 'assets/track.js', array(), LAZYLINK_VERSION, true );
	wp_localize_script( 'lazylink-track', 'lazylinkTrack', array( 'url' => admin_url( 'admin-ajax.php' ) ) );
}

// admin-ajax rather than REST: cookie-authenticated REST requests without a
// nonce are treated as logged out, which would make the "exclude admins"
// setting silently fail. sendBeacon can't send a nonce header.
add_action( 'wp_ajax_lazylink_click', 'lazylink_ajax_click' );
add_action( 'wp_ajax_nopriv_lazylink_click', 'lazylink_ajax_click' );
function lazylink_ajax_click() {
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- public, anonymous beacon; nothing to protect with a nonce.
	$link_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
	if ( ! $link_id ) {
		wp_die( '', '', array( 'response' => 400 ) );
	}

	global $wpdb;
	$links_table = $wpdb->prefix . 'lazylink_links';
	$is_direct   = $wpdb->get_var(
		$wpdb->prepare( "SELECT COUNT(*) FROM {$links_table} WHERE id = %d AND link_type = 'direct'", $link_id )
	);
	if ( ! $is_direct ) {
		wp_die( '', '', array( 'response' => 404 ) );
	}

	// Cheap flood guard: one counted click per visitor per link per 10s.
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key = 'lazylink_rl_' . md5( $ip . '|' . $link_id );
	if ( false === get_transient( $key ) ) {
		set_transient( $key, 1, 10 );
		lazylink_log_click( $link_id );
	}

	wp_die( '', '', array( 'response' => 204 ) );
}
