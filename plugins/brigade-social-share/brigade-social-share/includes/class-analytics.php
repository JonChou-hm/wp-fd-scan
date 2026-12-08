<?php
/**
 * Click analytics: one row per post, network and day. No IPs, user IDs or cookies in this table.
 *
 * @package BrigadeThemes\SocialShare
 */

namespace BrigadeThemes\SocialShare;

defined( 'ABSPATH' ) || exit;

class Analytics {

	const DB_VERSION = 1;
	const CRON_HOOK  = 'brigade_share_prune';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'brigade_share_clicks';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				post_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				network VARCHAR(40) NOT NULL DEFAULT '',
				day DATE NOT NULL,
				clicks INT UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY post_network_day (post_id,network,day),
				KEY day (day)
			) {$charset};"
		);
		update_option( 'brigade_share_db_version', self::DB_VERSION, false );
	}

	public function register() {
		add_action( self::CRON_HOOK, array( $this, 'prune' ) );
		if ( (int) get_option( 'brigade_share_db_version', 0 ) < self::DB_VERSION ) {
			add_action( 'admin_init', array( __CLASS__, 'install' ) );
		}
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	public static function retention_days() {
		/** Days of click history kept; 0 keeps it forever. */
		$days = (int) apply_filters( 'brigade_share_analytics_retention_days', 0 );
		return $days > 0 ? max( 7, $days ) : 0;
	}

	public function prune() {
		global $wpdb;
		if ( 0 === self::retention_days() ) {
			return;
		}
		$cutoff = gmdate( 'Y-m-d', time() - self::retention_days() * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', self::table(), $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Upsert-increment today's counter.
	 */
	public function record( $post_id, $network ) {
		global $wpdb;
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'INSERT INTO %i (post_id, network, day, clicks) VALUES (%d, %s, %s, 1) ON DUPLICATE KEY UPDATE clicks = clicks + 1',
				self::table(),
				$post_id,
				$network,
				current_time( 'Y-m-d' )
			)
		);
		wp_cache_delete( 'total_' . $post_id, 'brigade_share' );
	}

	public function post_total( $post_id ) {
		$cached = wp_cache_get( 'total_' . $post_id, 'brigade_share' );
		if ( false !== $cached ) {
			return (int) $cached;
		}
		global $wpdb;
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(clicks) FROM %i WHERE post_id = %d', self::table(), $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		/** Pro adds network share counts here. */
		$total = (int) apply_filters( 'brigade_share_post_total', $total, $post_id );
		wp_cache_set( 'total_' . $post_id, $total, 'brigade_share', HOUR_IN_SECONDS );
		return $total;
	}

	/**
	 * Aggregated stats for the Overview tab.
	 *
	 * @param int $range Days.
	 * @return array
	 */
	public function stats( $range ) {
		global $wpdb;
		$table = self::table();
		$keep  = self::retention_days();
		$range = max( 1, min( $keep > 0 ? $keep : 366, (int) $range ) );
		$today = current_time( 'Y-m-d' );
		$start = gmdate( 'Y-m-d', strtotime( $today ) - ( $range - 1 ) * DAY_IN_SECONDS );
		$prev  = gmdate( 'Y-m-d', strtotime( $start ) - $range * DAY_IN_SECONDS );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$by_day = $wpdb->get_results( $wpdb->prepare( 'SELECT day, SUM(clicks) AS clicks FROM %i WHERE day >= %s GROUP BY day ORDER BY day', $table, $start ), ARRAY_A );
		$by_net = $wpdb->get_results( $wpdb->prepare( 'SELECT network, SUM(clicks) AS clicks FROM %i WHERE day >= %s GROUP BY network ORDER BY clicks DESC', $table, $start ), ARRAY_A );
		$posts  = $wpdb->get_results( $wpdb->prepare( 'SELECT post_id, SUM(clicks) AS clicks FROM %i WHERE day >= %s AND post_id > 0 GROUP BY post_id ORDER BY clicks DESC LIMIT 5', $table, $start ), ARRAY_A );
		$before = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(clicks) FROM %i WHERE day >= %s AND day < %s', $table, $prev, $start ) );
		// phpcs:enable

		$days = array();
		$map  = wp_list_pluck( $by_day, 'clicks', 'day' );
		for ( $i = 0; $i < $range; $i++ ) {
			$d      = gmdate( 'Y-m-d', strtotime( $start ) + $i * DAY_IN_SECONDS );
			$days[] = array( 'day' => $d, 'clicks' => isset( $map[ $d ] ) ? (int) $map[ $d ] : 0 );
		}
		$total = array_sum( wp_list_pluck( $days, 'clicks' ) );

		$top = array();
		foreach ( $posts as $row ) {
			$net   = $wpdb->get_var( $wpdb->prepare( 'SELECT network FROM %i WHERE post_id = %d AND day >= %s GROUP BY network ORDER BY SUM(clicks) DESC LIMIT 1', $table, $row['post_id'], $start ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$top[] = array(
				'post_id' => (int) $row['post_id'],
				'title'   => html_entity_decode( get_the_title( (int) $row['post_id'] ), ENT_QUOTES, 'UTF-8' ),
				'link'    => get_edit_post_link( (int) $row['post_id'], 'raw' ),
				'clicks'  => (int) $row['clicks'],
				'network' => $net,
			);
		}

		return array(
			'range'     => $range,
			'retention' => self::retention_days(),
			'total'     => $total,
			'previous'  => $before,
			'days'      => $days,
			'networks'  => array_map(
				static function ( $r ) {
					return array( 'network' => $r['network'], 'clicks' => (int) $r['clicks'] );
				},
				$by_net
			),
			'posts'     => $top,
		);
	}
}
