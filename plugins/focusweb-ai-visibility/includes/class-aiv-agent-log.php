<?php
/**
 * AI agent / crawler detection and event logging (the analytics teaser).
 *
 * Events: 'page' (regular fetch), 'llms' (llms.txt read), 'ask' (agent endpoint query).
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_Agent_Log {

	/**
	 * Known AI crawler / agent user-agent tokens (2026).
	 *
	 * @var array<string,string> token => display name
	 */
	private static $bots = array(
		'GPTBot'            => 'OpenAI GPTBot (training)',
		'OAI-SearchBot'     => 'OpenAI SearchBot',
		'ChatGPT-User'      => 'ChatGPT (user request)',
		'ClaudeBot'         => 'Anthropic ClaudeBot',
		'Claude-User'       => 'Claude (user request)',
		'Claude-SearchBot'  => 'Claude SearchBot',
		'PerplexityBot'     => 'PerplexityBot',
		'Perplexity-User'   => 'Perplexity (user request)',
		'Google-Extended'   => 'Google Extended (Gemini)',
		'GoogleOther'       => 'GoogleOther',
		'Applebot-Extended' => 'Applebot Extended',
		'Amazonbot'         => 'Amazonbot',
		'meta-externalagent'=> 'Meta AI',
		'Bytespider'        => 'ByteDance Bytespider',
		'CCBot'             => 'Common Crawl',
		'cohere-ai'         => 'Cohere',
	);

	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_log_page' ), 1 );
	}

	/**
	 * File extensions that indicate a static asset or infrastructure file —
	 * stylesheets, scripts, images, fonts, sitemaps, robots.txt — rather
	 * than actual page/post content. On some hosting setups (e.g. a staging
	 * subdirectory that routes every request through WordPress instead of
	 * serving static files directly) these fire the 'init' hook just like a
	 * real page view, which would otherwise flood "Most-fetched URLs" and
	 * inflate the AI-visit KPIs with noise that has nothing to do with a
	 * bot reading page content or schema.
	 *
	 * @var string[]
	 */
	private static $non_content_extensions = array(
		'css', 'js', 'mjs', 'map', 'xml', 'txt', 'json',
		'jpg', 'jpeg', 'png', 'gif', 'svg', 'webp', 'ico', 'bmp',
		'woff', 'woff2', 'ttf', 'eot', 'otf',
		'pdf', 'zip', 'mp4', 'mp3', 'webm', 'avi',
		// Config/secret files that bots (and scanners) probe for by name.
		'yml', 'yaml', 'toml', 'env', 'ini', 'conf', 'cfg', 'properties', 'htaccess', 'htpasswd', 'log', 'sql', 'bak', 'old', 'orig', 'pem', 'key', 'crt', 'php',
	);

	/**
	 * Whether a request URI points at a static asset or infrastructure file
	 * (by extension) rather than page/post content.
	 *
	 * @param string $uri Request URI.
	 * @return bool
	 */
	private static function is_non_content_uri( $uri ) {
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );

		// REST API calls (including MCP gateways such as /wp-json/wp-mcp/v1/mcp)
		// are machine-to-machine requests, not an AI bot reading a page: counting
		// them made an AI agent's own API traffic look like thousands of "page
		// visits". The plugin's agent endpoint logs its own 'ask' events.
		if ( false !== strpos( $path . '/', '/wp-json/' ) || false !== strpos( (string) $uri, 'rest_route=' ) ) {
			return true;
		}

		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		return '' !== $ext && in_array( $ext, self::$non_content_extensions, true );
	}

	public static function bots() {
		return apply_filters( 'focuaivi_known_bots', self::$bots );
	}

	/**
	 * Match the current request's user agent against known AI bots.
	 *
	 * @return string Matched token, or '' if none.
	 */
	public static function current_bot() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( '' === $ua ) {
			return '';
		}
		foreach ( self::bots() as $token => $label ) {
			if ( false !== stripos( $ua, $token ) ) {
				return $token;
			}
		}
		return '';
	}

	/**
	 * Write an event row.
	 *
	 * @param string $event 'page' | 'llms' | 'ask'.
	 * @param string $bot   Bot token, or 'other' for unidentified agents.
	 * @param string $uri   Request URI.
	 * @param string $query Question text for 'ask' events.
	 */
	public static function log( $event, $bot, $uri = '', $query = '' ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- write to the plugin's own analytics table; no WP API exists for custom tables.
		$wpdb->insert(
			$wpdb->prefix . 'focuaivi_agent_log',
			array(
				'event'       => substr( $event, 0, 16 ),
				'bot'         => substr( $bot, 0, 64 ),
				'request_uri' => substr( $uri, 0, 2048 ),
				'query'       => substr( $query, 0, 512 ),
				'visited_at'  => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Log regular page fetches by known AI bots.
	 */
	public static function maybe_log_page() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		$bot = self::current_bot();
		if ( '' === $bot ) {
			return;
		}

		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		// llms.txt reads are logged separately by FOCUAIVI_Llms_Txt with event 'llms'.
		if ( false !== strpos( $uri, 'llms.txt' ) ) {
			return;
		}

		// Static assets, robots.txt, sitemaps, etc. aren't page content.
		if ( self::is_non_content_uri( $uri ) ) {
			return;
		}

		self::log( 'page', $bot, $uri );
	}

	/**
	 * Visits per bot for the last N days (page events).
	 *
	 * @param int $days Days back.
	 * @return array[] rows: bot, visits
	 */
	public static function summary( $days = 7 ) {
		global $wpdb;
		$table  = esc_sql( $wpdb->prefix . 'focuaivi_agent_log' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT bot, COUNT(*) AS visits FROM {$table} WHERE event = 'page' AND visited_at >= %s GROUP BY bot ORDER BY visits DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff
			),
			ARRAY_A
		);
	}

	/**
	 * Event count per source/bot for the last N days, for a given event type
	 * (e.g. 'referral' for the ai_referral breakdown by chatgpt/gemini/...).
	 *
	 * @param string $event Event type.
	 * @param int    $days  Days back.
	 * @return array[] rows: bot, visits
	 */
	public static function summary_for_event( $event, $days = 7 ) {
		global $wpdb;
		$table  = esc_sql( $wpdb->prefix . 'focuaivi_agent_log' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT bot, COUNT(*) AS visits FROM {$table} WHERE event = %s AND visited_at >= %s GROUP BY bot ORDER BY visits DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$event,
				$cutoff
			),
			ARRAY_A
		);
	}

	/**
	 * Permanently delete all logged rows of a given event type (e.g. resetting
	 * the referral counter). Caller must already have checked capability/nonce.
	 *
	 * @param string $event Event type.
	 * @return int Rows deleted.
	 */
	public static function clear_event( $event ) {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'focuaivi_agent_log' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- admin-triggered reset of the plugin's own analytics table.
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE event = %s", $event ) );
	}

	/**
	 * Most-visited URLs by AI agents for the last N days (page events).
	 *
	 * @param int $days  Days back.
	 * @param int $limit Max rows.
	 * @return array[] rows: request_uri, visits
	 */
	public static function top_urls( $days = 7, $limit = 5 ) {
		global $wpdb;
		$table  = esc_sql( $wpdb->prefix . 'focuaivi_agent_log' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT request_uri, COUNT(*) AS visits FROM {$table} WHERE event = 'page' AND visited_at >= %s GROUP BY request_uri ORDER BY visits DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff,
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Permanently delete logged AI bot fetches for one specific page (the
	 * per-row "Delete history" control on the Schema Browser). Uses the same
	 * path + optional-query-string match as visits_for_path(), and is scoped
	 * to that one page only — it never touches other pages' 'page' events.
	 *
	 * @param string $path Page path, e.g. '/privacy-policy/'.
	 * @return int Rows deleted.
	 */
	public static function delete_visits_for_path( $path ) {
		global $wpdb;
		$table = esc_sql( $wpdb->prefix . 'focuaivi_agent_log' );
		$like  = $wpdb->esc_like( $path ) . '?%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin-triggered deletion of the plugin's own analytics table, scoped to one page's logged fetches.
		return (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE event = 'page' AND (request_uri = %s OR request_uri LIKE %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$path,
				$like
			)
		);
	}

	/**
	 * Count events of a type in the last N days ('llms' for llms.txt reads).
	 *
	 * @param string $event Event type.
	 * @param int    $days  Days back.
	 * @return int
	 */
	public static function count_event( $event, $days = 7 ) {
		global $wpdb;
		$table  = esc_sql( $wpdb->prefix . 'focuaivi_agent_log' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE event = %s AND visited_at >= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$event,
				$cutoff
			)
		);
	}

	/**
	 * Daily visits per bot for the last N days, for charts.
	 *
	 * @param int      $days   Days back.
	 * @param string[] $events Event types to include ('page', 'llms', 'ask').
	 * @return array[] rows: day (Y-m-d), bot, visits
	 */
	public static function daily( $days = 7, $events = array( 'page', 'llms' ) ) {
		global $wpdb;
		$table  = esc_sql( $wpdb->prefix . 'focuaivi_agent_log' );
		$cutoff = gmdate( 'Y-m-d 00:00:00', time() - ( $days - 1 ) * DAY_IN_SECONDS );

		// Whitelist event types, then bind them as prepared placeholders.
		$events = array_values( array_intersect( (array) $events, array( 'page', 'llms', 'ask', 'referral', 'selftest' ) ) );
		if ( empty( $events ) ) {
			return array();
		}
		$placeholders = implode( ',', array_fill( 0, count( $events ), '%s' ) );

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT DATE(visited_at) AS day, bot, COUNT(*) AS visits FROM {$table} WHERE event IN ({$placeholders}) AND visited_at >= %s GROUP BY DATE(visited_at), bot ORDER BY day ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_merge( $events, array( $cutoff ) )
			),
			ARRAY_A
		);
	}

	/**
	 * Recent events of a given type (e.g. 'referral').
	 *
	 * @param string $event Event type.
	 * @param int    $days  Days back.
	 * @param int    $limit Max rows.
	 * @return array[] rows: bot, request_uri, query, visited_at
	 */
	public static function recent_events( $event, $days = 7, $limit = 10 ) {
		global $wpdb;
		$table  = esc_sql( $wpdb->prefix . 'focuaivi_agent_log' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT bot, request_uri, query, visited_at FROM {$table} WHERE event = %s AND visited_at >= %s ORDER BY visited_at DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$event,
				$cutoff,
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * AI bot fetches of a specific page for the last N days, broken down by
	 * bot. Matches the stored request_uri against the page's path, allowing
	 * an optional query string (e.g. "?utm_source=chatgpt.com") since
	 * REQUEST_URI is logged verbatim. A fetch proves the bot received the
	 * page's HTML (and therefore its embedded JSON-LD) — not that it parsed
	 * or used the schema specifically.
	 *
	 * @param string $path Page path, e.g. '/privacy-policy/'.
	 * @param int    $days Days back.
	 * @return array[] rows: bot, visits
	 */
	public static function visits_for_path_by_bot( $path, $days = 7 ) {
		global $wpdb;
		$table  = esc_sql( $wpdb->prefix . 'focuaivi_agent_log' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$like   = $wpdb->esc_like( $path ) . '?%';

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT bot, COUNT(*) AS visits FROM {$table} WHERE event = 'page' AND visited_at >= %s AND (request_uri = %s OR request_uri LIKE %s) GROUP BY bot ORDER BY visits DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff,
				$path,
				$like
			),
			ARRAY_A
		);
	}

	/**
	 * Total AI bot fetches of a specific page for the last N days.
	 *
	 * @param string $path Page path, e.g. '/privacy-policy/'.
	 * @param int    $days Days back.
	 * @return int
	 */
	public static function visits_for_path( $path, $days = 7 ) {
		$rows  = self::visits_for_path_by_bot( $path, $days );
		$total = 0;
		foreach ( $rows as $row ) {
			$total += (int) $row['visits'];
		}
		return $total;
	}

	/**
	 * Individual AI bot fetch log lines for a specific page, most recent
	 * first — the line-level detail behind visits_for_path()'s total.
	 *
	 * @param string $path  Page path, e.g. '/privacy-policy/'.
	 * @param int    $days  Days back.
	 * @param int    $limit Max rows.
	 * @return array[] rows: bot, visited_at (UTC mysql datetime)
	 */
	public static function recent_visits_for_path( $path, $days = 7, $limit = 50 ) {
		global $wpdb;
		$table  = esc_sql( $wpdb->prefix . 'focuaivi_agent_log' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$like   = $wpdb->esc_like( $path ) . '?%';

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT bot, visited_at FROM {$table} WHERE event = 'page' AND visited_at >= %s AND (request_uri = %s OR request_uri LIKE %s) ORDER BY visited_at DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff,
				$path,
				$like,
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Recent questions asked through the agent endpoint.
	 *
	 * @param int $days  Days back.
	 * @param int $limit Max rows.
	 * @return array[] rows: bot, query, visited_at
	 */
	public static function recent_questions( $days = 7, $limit = 10 ) {
		global $wpdb;
		$table  = esc_sql( $wpdb->prefix . 'focuaivi_agent_log' );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		return $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT bot, query, visited_at FROM {$table} WHERE event = 'ask' AND visited_at >= %s ORDER BY visited_at DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff,
				$limit
			),
			ARRAY_A
		);
	}
}
