<?php
/**
 * Raw bot access-log capture: a broader crawler/bot detector than
 * FOCUAIVI_Agent_Log (search engines, SEO tools, social link-preview bots,
 * plus every AI bot already tracked there) writing full Combined Log
 * Format-compatible rows to a dedicated table, exportable as a plain-text
 * .log file for external log-analysis tools. Deliberately bot/crawler-only
 * — never logs ordinary human visitors.
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_Raw_Log {

	/**
	 * Crawlers beyond the AI-specific list in FOCUAIVI_Agent_Log: search
	 * engines, SEO tools, and social link-preview bots. Order matters where
	 * one token is a substring of another more specific one elsewhere in
	 * the combined list (see crawlers()).
	 *
	 * @var array<string,string>
	 */
	private static $crawlers = array(
		'Googlebot'           => 'Googlebot',
		'Bingbot'             => 'Bingbot',
		'DuckDuckBot'         => 'DuckDuckBot',
		'YandexBot'           => 'YandexBot',
		'Baiduspider'         => 'Baiduspider',
		'Sogou'               => 'Sogou Spider',
		'Applebot'            => 'Applebot',
		'AhrefsBot'           => 'AhrefsBot',
		'SemrushBot'          => 'SemrushBot',
		'MJ12bot'             => 'Majestic MJ12bot',
		'DotBot'              => 'Moz DotBot',
		'facebookexternalhit' => 'Facebook',
		'Twitterbot'          => 'Twitterbot',
		'Slackbot'            => 'Slackbot',
		'LinkedInBot'         => 'LinkedInBot',
		'WhatsApp'            => 'WhatsApp',
		'TelegramBot'         => 'TelegramBot',
		'Discordbot'          => 'Discordbot',
	);

	/**
	 * Crawler token matched for the current request, set in
	 * maybe_start_capture() and read back in finish_capture().
	 *
	 * @var string
	 */
	private static $matched_bot = '';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_start_capture' ), 1 );
	}

	/**
	 * Combined AI-bot + general-crawler token map. AI tokens are checked
	 * first so a more specific one (e.g. 'Applebot-Extended') wins over a
	 * shorter one that's a substring of it ('Applebot') listed here.
	 *
	 * @return array<string,string>
	 */
	public static function crawlers() {
		return apply_filters( 'focuaivi_raw_log_crawlers', array_merge( FOCUAIVI_Agent_Log::bots(), self::$crawlers ) );
	}

	/**
	 * Match the current request's user agent against the combined crawler list.
	 *
	 * @return string Matched token, or '' if none.
	 */
	public static function current_crawler() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( '' === $ua ) {
			return '';
		}
		foreach ( self::crawlers() as $token => $label ) {
			if ( false !== stripos( $ua, $token ) ) {
				return $token;
			}
		}
		return '';
	}

	/**
	 * Whether raw bot-log capture is enabled (default on — bot-only, not
	 * human PII at scale, so the privacy bar is much lower than a full
	 * traffic capture would be).
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$settings = get_option( FOCUAIVI_Schema::OPTION, array() );
		return ! isset( $settings['raw_log_enabled'] ) || ! empty( $settings['raw_log_enabled'] );
	}

	/**
	 * Configured retention window in days (default 30 — longer than the
	 * AI-analytics table's 7-day free-tier window, since raw logs are
	 * typically batch-analyzed on a slower cadence).
	 *
	 * @return int
	 */
	public static function retention_days() {
		$settings = get_option( FOCUAIVI_Schema::OPTION, array() );
		return isset( $settings['raw_log_retention_days'] ) ? max( 1, (int) $settings['raw_log_retention_days'] ) : 30;
	}

	/**
	 * For requests matched to a crawler, start a small output buffer (to
	 * measure response size) and defer the actual log write to 'shutdown',
	 * where the final HTTP status is known. No-op — and no buffering
	 * overhead — for the other ~99% of traffic (real visitors).
	 */
	public static function maybe_start_capture() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}
		if ( ! self::is_enabled() ) {
			return;
		}

		$bot = self::current_crawler();
		if ( '' === $bot ) {
			return;
		}

		self::$matched_bot = $bot;
		ob_start();
		add_action( 'shutdown', array( __CLASS__, 'finish_capture' ), 0 );
	}

	/**
	 * Read the final status code + buffered response size, flush the
	 * buffer through untouched, then write the log row.
	 */
	public static function finish_capture() {
		$bytes = ob_get_length();
		if ( false === $bytes ) {
			$bytes = 0;
		}
		$status = function_exists( 'http_response_code' ) ? (int) http_response_code() : 0;
		ob_end_flush();

		self::log( self::$matched_bot, $status, $bytes );
	}

	/**
	 * Client IP, honoring X-Forwarded-For only when explicitly trusted
	 * (site is behind a known reverse proxy/CDN) — the header is trivially
	 * spoofable otherwise, so it stays opt-in.
	 *
	 * @return string
	 */
	private static function get_ip() {
		$settings = get_option( FOCUAIVI_Schema::OPTION, array() );
		if ( ! empty( $settings['raw_log_trust_xff'] ) && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$forwarded = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
			$parts     = explode( ',', $forwarded );
			return trim( $parts[0] );
		}
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/**
	 * Write one captured request row.
	 *
	 * @param string $bot    Matched crawler token.
	 * @param int    $status HTTP status code.
	 * @param int    $bytes  Response size in bytes.
	 */
	public static function log( $bot, $status, $bytes ) {
		global $wpdb;

		$method   = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
		$uri      = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$protocol = isset( $_SERVER['SERVER_PROTOCOL'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_PROTOCOL'] ) ) : 'HTTP/1.1';
		$referrer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$ua       = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- write to the plugin's own analytics table; no WP API exists for custom tables.
		$wpdb->insert(
			$wpdb->prefix . 'focuaivi_raw_bot_log',
			array(
				'ip'          => substr( self::get_ip(), 0, 45 ),
				'bot'         => substr( $bot, 0, 64 ),
				'method'      => substr( $method, 0, 8 ),
				'request_uri' => substr( $uri, 0, 2048 ),
				'protocol'    => substr( $protocol, 0, 16 ),
				'status'      => (int) $status,
				'bytes'       => (int) $bytes,
				'referrer'    => substr( $referrer, 0, 2048 ),
				'user_agent'  => substr( $ua, 0, 512 ),
				'logged_at'   => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Total rows, optionally within the last N days.
	 *
	 * @param int|null $days Days back, or null for all time.
	 * @return int
	 */
	public static function count_rows( $days = null ) {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'focuaivi_raw_bot_log' );

		if ( null === $days ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only (already esc_sql()'d), no bindable value to prepare.
		}
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE logged_at >= %s", $cutoff ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/**
	 * Most-active crawlers in the last N days, with total bytes transferred
	 * per bot (the per-row `bytes` field, summed — informational only, no
	 * page currently surfaces it besides the Bot Log table).
	 *
	 * @param int $days  Days back.
	 * @param int $limit Max rows.
	 * @return array[] rows: bot, hits, bytes
	 */
	public static function summary_by_bot( $days = 30, $limit = 15 ) {
		global $wpdb;
		$table  = esc_sql( $wpdb->prefix . 'focuaivi_raw_bot_log' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				"SELECT bot, COUNT(*) AS hits, SUM(bytes) AS bytes FROM {$table} WHERE logged_at >= %s GROUP BY bot ORDER BY hits DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff,
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * On-disk size of the raw bot-log table (data + index), for the Bot Log
	 * page's storage-footprint display — purely informational, no behavior
	 * depends on it.
	 *
	 * @return int Bytes, or 0 if the size couldn't be determined.
	 */
	public static function table_size_bytes() {
		global $wpdb;
		$table = $wpdb->prefix . 'focuaivi_raw_bot_log';

		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->prepare(
				'SELECT data_length, index_length FROM information_schema.TABLES WHERE table_schema = %s AND table_name = %s',
				DB_NAME,
				$table
			),
			ARRAY_A
		);

		if ( ! $row ) {
			return 0;
		}
		return (int) $row['data_length'] + (int) $row['index_length'];
	}

	/**
	 * Human-readable byte size (e.g. "1.4 MB"), for display only.
	 *
	 * @param int $bytes Bytes.
	 * @return string
	 */
	public static function format_bytes( $bytes ) {
		$bytes = (int) $bytes;
		if ( $bytes < 1024 ) {
			return $bytes . ' B';
		}
		$units = array( 'KB', 'MB', 'GB', 'TB' );
		$value = $bytes / 1024;
		foreach ( $units as $unit ) {
			if ( $value < 1024 || $unit === end( $units ) ) {
				return round( $value, 1 ) . ' ' . $unit;
			}
			$value /= 1024;
		}
		return $bytes . ' B';
	}

	/**
	 * Permanently delete every row (manual "Clear log now").
	 *
	 * @return int Rows deleted.
	 */
	public static function delete_all() {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'focuaivi_raw_bot_log' );
		return (int) $wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name only (already esc_sql()'d), admin-triggered purge of the plugin's own table, no bindable value to prepare.
	}

	/**
	 * Scheduled rotation: delete rows older than the configured retention window.
	 */
	public static function cleanup() {
		global $wpdb;
		$table  = esc_sql( $wpdb->prefix . 'focuaivi_raw_bot_log' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - self::retention_days() * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE logged_at < %s", $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- scheduled purge of the plugin's own table; table name interpolated safely (esc_sql()'d above), value bound via $wpdb->prepare().
	}

	/**
	 * Stream every row (optionally within the last N days) to output as
	 * Combined Log Format lines, in batches, so a large export never holds
	 * the whole result set in PHP memory at once. Caller is responsible
	 * for sending the download headers before calling this.
	 *
	 * @param int|null $days Days back, or null for all retained history.
	 */
	public static function export_clf( $days = null ) {
		global $wpdb;
		$table      = esc_sql( $wpdb->prefix . 'focuaivi_raw_bot_log' );
		$gmt_offset = (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS );
		$batch      = 2000;
		$offset     = 0;
		$cutoff     = null !== $days ? gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) : null;

		do {
			if ( null !== $cutoff ) {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ip, method, request_uri, protocol, status, bytes, referrer, user_agent, logged_at FROM {$table} WHERE logged_at >= %s ORDER BY id ASC LIMIT %d OFFSET %d", $cutoff, $batch, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name interpolated safely (esc_sql()'d above); every bindable value is passed through $wpdb->prepare().
			} else {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ip, method, request_uri, protocol, status, bytes, referrer, user_agent, logged_at FROM {$table} ORDER BY id ASC LIMIT %d OFFSET %d", $batch, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name interpolated safely (esc_sql()'d above); every bindable value is passed through $wpdb->prepare().
			}

			foreach ( $rows as $row ) {
				echo self::format_clf_line( $row, $gmt_offset ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text log download, not HTML; escaping would corrupt the data.
			}
			if ( ob_get_level() > 0 ) {
				flush();
			}
			$offset += $batch;
		} while ( count( $rows ) === $batch );
	}

	/**
	 * Format one row as a Combined Log Format line.
	 *
	 * @param array<string,mixed> $row        DB row (ip, method, request_uri, protocol, status, bytes, referrer, user_agent, logged_at).
	 * @param int                 $gmt_offset Site GMT offset in seconds.
	 * @return string
	 */
	private static function format_clf_line( $row, $gmt_offset ) {
		$ts         = strtotime( $row['logged_at'] . ' UTC' ) + $gmt_offset;
		$offset_str = sprintf( '%+03d%02d', (int) floor( $gmt_offset / 3600 ), abs( ( $gmt_offset / 60 ) % 60 ) );
		$date       = gmdate( 'd/M/Y:H:i:s', $ts ) . ' ' . $offset_str;
		$ip         = '' !== $row['ip'] ? $row['ip'] : '-';
		$referrer   = '' !== $row['referrer'] ? $row['referrer'] : '-';

		return sprintf(
			'%s - - [%s] "%s %s %s" %d %d "%s" "%s"',
			$ip,
			$date,
			$row['method'],
			$row['request_uri'],
			$row['protocol'],
			(int) $row['status'],
			(int) $row['bytes'],
			$referrer,
			$row['user_agent']
		);
	}
}
