<?php
/**
 * AI referral tracking (docs/05 §3.6). Off until the admin turns it on. A tiny inline script
 * runs only when the visitor came from an AI assistant (document.referrer or utm_source), and
 * sends the source and the path, nothing else: no cookies, no IP, no user id.
 *
 * @package GetReport
 */

defined( 'ABSPATH' ) || exit;

/**
 * Referral beacon, endpoint and statistics.
 */
class GetReport_Referrals {

	/**
	 * AI sources: key → [label, referrer hosts]. A visit counts when the referrer is one of the
	 * hosts (with or without www.), or when utm_source is one of the hosts or the key itself.
	 *
	 * @return array<string, array{0:string, 1:string[]}>
	 */
	public static function sources() {
		return array(
			'chatgpt'    => array( 'ChatGPT', array( 'chatgpt.com', 'chat.openai.com' ) ),
			'perplexity' => array( 'Perplexity', array( 'perplexity.ai' ) ),
			'gemini'     => array( 'Gemini', array( 'gemini.google.com', 'bard.google.com' ) ),
			'copilot'    => array( 'Copilot', array( 'copilot.microsoft.com', 'edgeservices.bing.com' ) ),
			'claude'     => array( 'Claude', array( 'claude.ai' ) ),
			'deepseek'   => array( 'DeepSeek', array( 'chat.deepseek.com' ) ),
			'meta'       => array( 'Meta AI', array( 'meta.ai' ) ),
			'mistral'    => array( 'Le Chat', array( 'chat.mistral.ai' ) ),
			'you'        => array( 'You.com', array( 'you.com' ) ),
			'grok'       => array( 'Grok', array( 'grok.com' ) ),
		);
	}

	/** Hooks the beacon and its endpoint when tracking is on. */
	public static function register() {
		if ( ! GetReport_Plugin::setting( 'beacon' ) ) {
			return;
		}
		add_action( 'wp_footer', array( __CLASS__, 'print_beacon' ), 99 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/** The beacon script (≤ 1 KB, inline, no library). */
	public static function beacon_js() {
		$hosts = array();
		foreach ( self::sources() as $key => $src ) {
			$hosts[ $key ] = $key;
			foreach ( $src[1] as $h ) {
				$hosts[ $h ] = $key;
			}
		}
		$endpoint = esc_url_raw( rest_url( 'getreport/v1/ref' ) );
		// The whole script: find the source (referrer host, else utm_source), then send {s, p}. It does nothing else.
		return '(function(){var H=' . wp_json_encode( $hosts ) . ',s,r,u;'
			. 'try{r=new URL(document.referrer).hostname.replace(/^www./,"");if(r!==location.hostname)s=H[r]}catch(e){}'
			. 'if(!s){u=new URLSearchParams(location.search).get("utm_source");if(u)s=H[u.toLowerCase().replace(/^www./,"")]}'
			. 'if(s&&navigator.sendBeacon)navigator.sendBeacon(' . wp_json_encode( $endpoint ) . ',new Blob([JSON.stringify({s:s,p:location.pathname})],{type:"application/json"}))})();';
	}

	/** Prints the beacon (wp_footer). */
	public static function print_beacon() {
		if ( is_admin() || is_user_logged_in() ) {
			return;
		}
		wp_print_inline_script_tag( self::beacon_js(), array( 'id' => 'getreport-ref' ) );
	}

	/** REST route POST getreport/v1/ref: public, rate limited, validated. */
	public static function routes() {
		register_rest_route(
			'getreport/v1',
			'/ref',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'record' ),
				// Public on purpose: visitors are anonymous. Inputs are whitelisted and the rate is limited per IP network.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Records one referral.
	 *
	 * @param WP_REST_Request $request Request.
	 */
	public static function record( $request ) {
		$data   = json_decode( (string) $request->get_body(), true );
		$source = is_array( $data ) && isset( $data['s'] ) ? (string) $data['s'] : '';
		$path   = is_array( $data ) && isset( $data['p'] ) ? (string) $data['p'] : '';
		if ( ! self::valid( $source, $path ) ) {
			return new WP_REST_Response( null, 400 );
		}
		if ( ! self::allow_rate( GetReport_Registry::ip_prefix( GetReport_Bots::client_ip( $_SERVER ) ) ) ) {
			return new WP_REST_Response( null, 429 );
		}
		self::add( current_time( 'Y-m-d' ), $source, GetReport_Bots::clean_path( $path ) );
		return new WP_REST_Response( null, 204 );
	}

	/**
	 * Whether a beacon's input is acceptable: a known source and a same-site path.
	 *
	 * @param string $source Source key.
	 * @param string $path Path.
	 */
	public static function valid( $source, $path ) {
		return isset( self::sources()[ $source ] )
			&& '' !== $path && '/' === $path[0] && '/' !== ( $path[1] ?? '' )
			&& strlen( $path ) <= 191 && ! preg_match( '/[\s\x00-\x1f]/', $path );
	}

	/**
	 * At most 30 referrals a minute from one /24 network (the prefix, never the full IP, is the key).
	 *
	 * @param string $prefix IP prefix.
	 */
	public static function allow_rate( $prefix ) {
		$key = 'getreport_rl_' . md5( $prefix . gmdate( 'YmdHi' ) );
		$n   = (int) get_transient( $key );
		if ( $n >= 30 ) {
			return false;
		}
		set_transient( $key, $n + 1, 2 * MINUTE_IN_SECONDS );
		return true;
	}

	/**
	 * Adds one visit to the day's count.
	 *
	 * @param string $day Y-m-d.
	 * @param string $source Source key.
	 * @param string $path Path.
	 */
	public static function add( $day, $source, $path ) {
		global $wpdb;
		$t = GetReport_Db::table( 'ref_daily' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (day, source, path, count) VALUES (%s, %s, %s, 1) ON DUPLICATE KEY UPDATE count = count + 1', $t, $day, $source, $path ) );
	}

	/**
	 * Visits per source over the last N days, most first.
	 *
	 * @param int $days Days.
	 * @return array<string, int>
	 */
	public static function by_source( $days ) {
		global $wpdb;
		$t    = GetReport_Db::table( 'ref_daily' );
		$from = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -' . ( $days - 1 ) . ' days' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT source, SUM(count) AS n FROM %i WHERE day >= %s GROUP BY source ORDER BY n DESC', $t, $from ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ $r['source'] ] = (int) $r['n'];
		}
		return $out;
	}

	/**
	 * Top landing pages over the last N days.
	 *
	 * @param int $days Days.
	 * @param int $limit Rows.
	 * @return array<int, array{path:string, n:int, sources:string}>
	 */
	public static function top_pages( $days, $limit = 20 ) {
		global $wpdb;
		$t    = GetReport_Db::table( 'ref_daily' );
		$from = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -' . ( $days - 1 ) . ' days' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT path, SUM(count) AS n, GROUP_CONCAT(DISTINCT source) AS sources FROM %i WHERE day >= %s GROUP BY path ORDER BY n DESC LIMIT %d', $t, $from, $limit ), ARRAY_A );
	}

	/** Deletes referral rows older than 24 months (daily maintenance). */
	public static function maintain() {
		global $wpdb;
		$t = GetReport_Db::table( 'ref_daily' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', $t, gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -24 months' ) ) ) );
	}

	/** The regular expression for a GA4 "AI assistants" channel group (source matches regex). */
	public static function ga4_regex() {
		$hosts = array();
		foreach ( self::sources() as $s ) {
			foreach ( $s[1] as $h ) {
				$hosts[] = preg_quote( preg_replace( '/^www\./', '', $h ), '/' );
			}
		}
		return '^(.*\.)?(' . implode( '|', array_unique( $hosts ) ) . ')$';
	}
}
