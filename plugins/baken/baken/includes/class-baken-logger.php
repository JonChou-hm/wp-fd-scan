<?php
/**
 * Logs visits of AI crawlers.
 *
 * @package Baken
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Daily per-path hit counters for AI bots.
 */
class BAKEN_Logger {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'log' ), -10 );
		add_action( 'baken_daily_cleanup', array( __CLASS__, 'cleanup' ) );
		add_action( 'baken_daily_cleanup', array( 'BAKEN_Schema', 'detect_external' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'baken_hits';
	}

	/**
	 * Create or update the table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				bot varchar(32) NOT NULL,
				day date NOT NULL,
				path varchar(255) NOT NULL,
				path_hash char(32) NOT NULL,
				hits int(10) unsigned NOT NULL DEFAULT 0,
				last_seen datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY bot_day_path (bot,day,path_hash),
				KEY day (day)
			) {$charset};"
		);

		BAKEN_Referrals::install();
		BAKEN_Watchdog::restart();

		update_option( 'baken_db_version', BAKEN_DB_VERSION, false );
	}

	/**
	 * Install table after an update without reactivation.
	 */
	public static function maybe_upgrade() {
		$version = get_option( 'baken_db_version' );
		if ( BAKEN_DB_VERSION !== $version ) {
			self::install();
			if ( $version && (int) $version < 5 ) {
				self::purge_probes();
			}
		}
	}

	/**
	 * Record the current request if it comes from a known AI bot.
	 */
	public static function log() {
		if ( ! BAKEN_Settings::get( 'log_enabled' ) ) {
			return;
		}
		$slug = BAKEN_Bots::current();
		if ( ! $slug ) {
			return;
		}

		// Only real content. Scanners pretend to be AI bots and probe for
		// config files and keys; those requests end in "not found".
		if ( is_404() ) {
			return;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$path = '' === $path ? '/' : substr( $path, 0, 255 );
		if ( self::is_probe( $path ) ) {
			return;
		}

		self::record( $slug, $path );
	}

	/**
	 * Whether a path is a file or system address rather than content:
	 * /env.js, /keys.json, /wp-content/..., /.git/config.
	 *
	 * @param string $path Request path.
	 * @return bool
	 */
	public static function is_probe( $path ) {
		$path = strtolower( rawurldecode( $path ) );
		if ( preg_match( '#^/(wp-content|wp-includes|wp-admin|cgi-bin|vendor|node_modules)/|/\\.#', $path ) ) {
			return true;
		}
		// Only known file types: a dot inside an article address ("/review-v2.0/") is fine.
		return (bool) preg_match( '#\\.(js|mjs|map|json|py|php\\d?|phtml|asp|aspx|jsp|cgi|pl|rb|sh|env|ini|cfg|conf|config|yml|yaml|toml|lock|sql|db|sqlite|bak|old|orig|swp|log|zip|gz|tgz|tar|rar|7z|pem|key|crt|p12|ico|png|jpe?g|gif|webp|avif|svg|css|woff2?|ttf|eot|mp4|mp3)$#', $path );
	}

	/**
	 * Remove probe requests recorded by older versions.
	 */
	private static function purge_probes() {
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$paths = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT path FROM %i', $table ) );
		foreach ( (array) $paths as $path ) {
			if ( self::is_probe( $path ) ) {
				$wpdb->delete( $table, array( 'path_hash' => md5( $path ) ) );
			}
		}
		// phpcs:enable
	}

	/**
	 * Increment a counter.
	 *
	 * @param string $slug Bot slug.
	 * @param string $path Request path.
	 */
	public static function record( $slug, $path ) {
		global $wpdb;
		$table = self::table();
		$now   = current_time( 'mysql', true );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (bot, day, path, path_hash, hits, last_seen) VALUES (%s, %s, %s, %s, 1, %s)
				ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen)',
				$table,
				$slug,
				substr( $now, 0, 10 ),
				$path,
				md5( $path ),
				$now
			)
		);
		// phpcs:enable
	}

	/**
	 * Delete rows older than the retention period.
	 */
	public static function cleanup() {
		global $wpdb;
		$table  = self::table();
		$days   = (int) BAKEN_Settings::get( 'log_retention' );
		$cutoff = gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', $table, $cutoff ) );
	}

	/**
	 * Totals per bot for the last N days.
	 *
	 * @param int $days Days.
	 * @return array slug => array( hits, last_seen ).
	 */
	public static function totals_by_bot( $days = 30 ) {
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT bot, SUM(hits) AS hits, MAX(last_seen) AS last_seen FROM %i WHERE day >= %s GROUP BY bot',
				$table,
				self::since( $days )
			),
			ARRAY_A
		);
		// phpcs:enable
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row['bot'] ] = array(
				'hits'      => (int) $row['hits'],
				'last_seen' => $row['last_seen'],
			);
		}
		return $out;
	}

	/**
	 * Most requested paths.
	 *
	 * @param int           $days  Days.
	 * @param int           $limit Rows.
	 * @param string[]|null $bots  Only these bots.
	 * @return array
	 */
	public static function top_paths( $days = 30, $limit = 20, $bots = null ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT path, path_hash, bot, SUM(hits) AS hits FROM %i WHERE day >= %s GROUP BY path_hash, path, bot',
				self::table(),
				self::since( $days )
			),
			ARRAY_A
		);
		// phpcs:enable
		$out = array();
		foreach ( (array) $rows as $row ) {
			if ( null !== $bots && ! in_array( $row['bot'], (array) $bots, true ) ) {
				continue;
			}
			$key = $row['path_hash'];
			if ( ! isset( $out[ $key ] ) ) {
				$out[ $key ] = array(
					'path' => $row['path'],
					'hits' => 0,
					'bots' => array(),
				);
			}
			$out[ $key ]['hits']  += (int) $row['hits'];
			$out[ $key ]['bots'][] = $row['bot'];
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $b['hits'] <=> $a['hits'];
			}
		);
		$out = array_slice( $out, 0, $limit );
		foreach ( $out as &$row ) {
			$row['bots'] = implode( ',', array_unique( $row['bots'] ) );
		}
		unset( $row );
		return $out;
	}

	/**
	 * Total hits per day.
	 *
	 * @param int           $days Days.
	 * @param string[]|null $bots Only these bots.
	 * @return array Y-m-d => hits, zero-filled, oldest first.
	 */
	public static function daily( $days = 30, $bots = null ) {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT day, bot, SUM(hits) AS hits FROM %i WHERE day >= %s GROUP BY day, bot', self::table(), self::since( $days ) ),
			ARRAY_A
		);
		// phpcs:enable
		$out = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$out[ gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) ] = 0;
		}
		foreach ( (array) $rows as $row ) {
			if ( null !== $bots && ! in_array( $row['bot'], (array) $bots, true ) ) {
				continue;
			}
			$day = substr( $row['day'], 0, 10 );
			if ( isset( $out[ $day ] ) ) {
				$out[ $day ] += (int) $row['hits'];
			}
		}
		return $out;
	}

	/**
	 * First day of the window.
	 *
	 * @param int $days Days.
	 * @return string
	 */
	private static function since( $days ) {
		return gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
	}
}
