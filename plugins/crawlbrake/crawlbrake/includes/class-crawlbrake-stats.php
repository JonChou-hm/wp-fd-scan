<?php
/**
 * Lightweight aggregated statistics + a short request log.
 *
 * Aggregates are one upsert per bot request, so even large crawl floods
 * cost far less than the page renders they replace.
 *
 * @package CrawlBrake
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stats storage.
 */
class CrawlBrake_Stats {

	/**
	 * Hard cap on detailed log rows.
	 */
	const MAX_LOG_ROWS = 50000;

	/**
	 * Table names.
	 *
	 * @return array
	 */
	public static function tables() {
		global $wpdb;
		return array(
			'stats' => $wpdb->prefix . 'crawlbrake_stats',
			'log'   => $wpdb->prefix . 'crawlbrake_log',
		);
	}

	/**
	 * Create / upgrade tables.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$t       = self::tables();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$t['stats']} (
				day date NOT NULL,
				bot_key varchar(64) NOT NULL,
				bot_name varchar(100) NOT NULL DEFAULT '',
				category varchar(20) NOT NULL,
				action varchar(12) NOT NULL,
				hits bigint(20) unsigned NOT NULL DEFAULT 0,
				ms bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (day,bot_key,action),
				KEY category (category)
			) $charset;"
		);

		dbDelta(
			"CREATE TABLE {$t['log']} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				ts datetime NOT NULL,
				ip varchar(45) NOT NULL DEFAULT '',
				bot_key varchar(64) NOT NULL,
				bot_name varchar(100) NOT NULL DEFAULT '',
				category varchar(20) NOT NULL,
				action varchar(12) NOT NULL,
				reason varchar(20) NOT NULL DEFAULT '',
				url varchar(255) NOT NULL DEFAULT '',
				ua varchar(255) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				KEY ts (ts)
			) $charset;"
		);

		update_option( 'crawlbrake_db_version', CRAWLBRAKE_DB_VERSION, false );
	}

	/**
	 * Record an aggregated hit.
	 *
	 * @param array  $bot    Bot classification.
	 * @param string $action allowed | blocked | monitored | limited.
	 * @param int    $ms     PHP time in ms.
	 */
	public static function record( array $bot, $action, $ms = 0 ) {
		global $wpdb;
		$t = self::tables();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Write to the plugin's own counter table.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i (day, bot_key, bot_name, category, action, hits, ms) VALUES (%s, %s, %s, %s, %s, 1, %d)
				 ON DUPLICATE KEY UPDATE hits = hits + 1, ms = ms + VALUES(ms)",
				$t['stats'],
				gmdate( 'Y-m-d' ),
				substr( $bot['key'], 0, 64 ),
				substr( $bot['name'], 0, 100 ),
				$bot['category'],
				$action,
				max( 0, (int) $ms )
			)
		);
	}

	/**
	 * Write a detailed log row.
	 *
	 * @param array  $bot    Bot.
	 * @param string $action Action.
	 * @param string $reason Reason code.
	 */
	public static function log( array $bot, $action, $reason ) {
		global $wpdb;
		$t = self::tables();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			$t['log'],
			array(
				'ts'       => current_time( 'mysql', true ),
				'ip'       => CrawlBrake_Request::ip(),
				'bot_key'  => substr( $bot['key'], 0, 64 ),
				'bot_name' => substr( $bot['name'], 0, 100 ),
				'category' => $bot['category'],
				'action'   => $action,
				'reason'   => substr( (string) $reason, 0, 20 ),
				'url'      => substr( CrawlBrake_Request::uri(), 0, 255 ),
				'ua'       => substr( CrawlBrake_Request::user_agent(), 0, 255 ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Delete old data.
	 */
	public static function prune() {
		global $wpdb;
		$t    = self::tables();
		$days = (int) CrawlBrake_Settings::get( 'retention_days' );
		$days = max( 1, $days );

		// Keep aggregates a bit longer than raw logs so charts stay useful.
		$agg_days = max( 30, $days );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Housekeeping on the plugin's own tables.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE ts < %s', $t['log'], gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', $t['stats'], gmdate( 'Y-m-d', time() - $agg_days * DAY_IN_SECONDS ) ) );

		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $t['log'] ) );
		if ( $count > self::MAX_LOG_ROWS ) {
			$cutoff = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i ORDER BY id DESC LIMIT 1 OFFSET %d', $t['log'], self::MAX_LOG_ROWS ) );
			if ( $cutoff ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id <= %d', $t['log'], $cutoff ) );
			}
		}
		// phpcs:enable
	}

	/**
	 * Earliest day included for a period.
	 *
	 * @param int $days Days.
	 * @return string
	 */
	private static function since( $days ) {
		return gmdate( 'Y-m-d', time() - ( max( 1, (int) $days ) - 1 ) * DAY_IN_SECONDS );
	}

	/**
	 * Totals per action for a period.
	 *
	 * @param int $days Days.
	 * @return array
	 */
	public static function totals( $days ) {
		global $wpdb;
		$t    = self::tables();
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT action, SUM(hits) hits, SUM(ms) ms FROM %i WHERE day >= %s GROUP BY action', $t['stats'], self::since( $days ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out  = array(
			'allowed'   => array( 'hits' => 0, 'ms' => 0 ),
			'blocked'   => array( 'hits' => 0, 'ms' => 0 ),
			'monitored' => array( 'hits' => 0, 'ms' => 0 ),
			'limited'   => array( 'hits' => 0, 'ms' => 0 ),
		);
		foreach ( (array) $rows as $r ) {
			$out[ $r['action'] ] = array( 'hits' => (int) $r['hits'], 'ms' => (int) $r['ms'] );
		}
		return $out;
	}

	/**
	 * Average PHP time of an allowed bot request (ms), used to estimate savings.
	 *
	 * @param int $days Days.
	 * @return int
	 */
	public static function avg_allowed_ms( $days = 30 ) {
		$tot = self::totals( $days );
		if ( $tot['allowed']['hits'] < 20 ) {
			return (int) apply_filters( 'crawlbrake_default_request_ms', 350 );
		}
		return (int) round( $tot['allowed']['ms'] / $tot['allowed']['hits'] );
	}

	/**
	 * Daily series.
	 *
	 * @param int $days Days.
	 * @return array day => [ allowed, blocked ]
	 */
	public static function by_day( $days ) {
		global $wpdb;
		$t      = self::tables();
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT day, action, SUM(hits) hits FROM %i WHERE day >= %s GROUP BY day, action', $t['stats'], self::since( $days ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$series = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$series[ gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) ] = array( 'allowed' => 0, 'blocked' => 0 );
		}
		foreach ( (array) $rows as $r ) {
			if ( ! isset( $series[ $r['day'] ] ) ) {
				continue;
			}
			$bucket                           = 'allowed' === $r['action'] ? 'allowed' : 'blocked';
			$series[ $r['day'] ][ $bucket ] += (int) $r['hits'];
		}
		return $series;
	}

	/**
	 * Top bots.
	 *
	 * @param int $days  Days.
	 * @param int $limit Limit.
	 * @return array
	 */
	public static function top_bots( $days, $limit = 15 ) {
		global $wpdb;
		$t = self::tables();
		return (array) $wpdb->get_results( // phpcs:ignore WordPress.DB
			$wpdb->prepare(
				"SELECT bot_key, MAX(bot_name) bot_name, MAX(category) category,
					SUM(hits) hits,
					SUM(CASE WHEN action = 'allowed' THEN hits ELSE 0 END) allowed,
					SUM(CASE WHEN action <> 'allowed' THEN hits ELSE 0 END) blocked,
					SUM(CASE WHEN action = 'allowed' THEN ms ELSE 0 END) allowed_ms
				 FROM %i WHERE day >= %s GROUP BY bot_key ORDER BY hits DESC LIMIT %d",
				$t['stats'],
				self::since( $days ),
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Hits by category.
	 *
	 * @param int $days Days.
	 * @return array category => hits
	 */
	public static function by_category( $days ) {
		global $wpdb;
		$t    = self::tables();
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT category, SUM(hits) hits FROM %i WHERE day >= %s GROUP BY category', $t['stats'], self::since( $days ) ), ARRAY_A ); // phpcs:ignore WordPress.DB
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r['category'] ] = (int) $r['hits'];
		}
		return $out;
	}

	/**
	 * Recent log rows.
	 *
	 * @param int $limit Limit.
	 * @return array
	 */
	public static function recent( $limit = 50 ) {
		global $wpdb;
		$t = self::tables();
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', $t['log'], $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB
	}

	/**
	 * Drop tables (uninstall).
	 */
	public static function drop() {
		global $wpdb;
		foreach ( self::tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removes the plugin's own tables on uninstall.
			$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
		}
	}

	/**
	 * Remove every trace of CrawlBrake (tables, options, transients, cron).
	 */
	public static function uninstall() {
		global $wpdb;

		self::drop();

		foreach ( array( 'crawlbrake_settings', 'crawlbrake_db_version', 'crawlbrake_woo_paths', 'crawlbrake_installed_at' ) as $option ) {
			delete_option( $option );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transients have no bulk-delete API.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
				$wpdb->options,
				$wpdb->esc_like( '_transient_' ) . '%' . $wpdb->esc_like( 'crawlbrake_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_' ) . '%' . $wpdb->esc_like( 'crawlbrake_' ) . '%'
			)
		);

		wp_clear_scheduled_hook( 'crawlbrake_daily' );
		wp_clear_scheduled_hook( 'crawlbrake_weekly_report' );
	}
}
