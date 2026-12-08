<?php
/**
 * Click statistics as daily totals per comparison, product, page and placement.
 * No cookies, IPs or device data; the public route only accepts signed links.
 *
 * @package Showroom
 */

defined( 'ABSPATH' ) || exit;

class Devenzi_Showroom_Clicks {

	const DB_VERSION = '1';
	const KEEP_DAYS  = 400;
	const ROW_CAP    = 5000;
	const CRON       = 'devenzi_showroom_clicks_cleanup';

	/** Values of the source column. */
	const SOURCES = array(
		'l' => 1, // list: table, cards, carousel, podium, box
		'f' => 2, // a card in the finder's result
		's' => 3, // the finder's result was shown
		't' => 4, // a single product or a link in the text (layout 0)
	);

	/** Periods of the stats tab: days => bucket. */
	const PERIODS = array(
		7   => 'day',
		30  => 'day',
		90  => 'week',
		365 => 'month',
	);

	/** @var array|null [ layout_id, post_id ] while a counted comparison renders. */
	private static $ctx = null;

	public static function init() {
		add_action( 'plugins_loaded', array( __CLASS__, 'maybe_install' ) );
		add_action( 'wp_initialize_site', array( __CLASS__, 'install_for_site' ), 20 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
		add_action( self::CRON, array( __CLASS__, 'cleanup' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		// Declare WP Consent API support.
		add_filter( 'wp_consent_api_registered_' . plugin_basename( DEVENZI_SHOWROOM_FILE ), '__return_true' );
		// WP Rocket's delayed JS only loads after user interaction, which misses early clicks.
		add_filter(
			'rocket_delay_js_exclusions',
			static function ( $list ) {
				$list[] = 'showroom/assets/js/clicks.js';
				return $list;
			}
		);
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'devenzi_showroom_clicks';
	}

	/** Runs on every load since the activation hook does not fire on updates. */
	public static function maybe_install() {
		if ( get_option( 'devenzi_showroom_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/** Creates the table on new network sites when network-activated. */
	public static function install_for_site( $site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( plugin_basename( DEVENZI_SHOWROOM_FILE ) ) ) {
			return;
		}
		switch_to_blog( $site->blog_id );
		self::install();
		restore_current_blog();
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE $table (
day date NOT NULL,
layout_id bigint(20) unsigned NOT NULL,
product_id bigint(20) unsigned NOT NULL,
post_id bigint(20) unsigned NOT NULL,
source tinyint(3) unsigned NOT NULL,
clicks int(10) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (day,layout_id,product_id,post_id,source)
) $charset;"
		);
		update_option( 'devenzi_showroom_db_version', self::DB_VERSION );
		self::key(); // Must exist before the first page signs links.
		if ( Devenzi_Showroom_Settings::get( 'countClicks' ) && ! get_option( 'devenzi_showroom_clicks_since' ) ) {
			update_option( 'devenzi_showroom_clicks_since', current_time( 'Y-m-d' ), false );
		}
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
	}

	/** Drops days older than KEEP_DAYS, one month per run (SQLite has no DELETE ... LIMIT). */
	public static function cleanup() {
		global $wpdb;
		$table  = self::table();
		$cutoff = wp_date( 'Y-m-d', time() - self::KEEP_DAYS * DAY_IN_SECONDS );
		$oldest = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(day) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		if ( ! $oldest || $oldest >= $cutoff ) {
			return;
		}
		$until = min( $cutoff, gmdate( 'Y-m-d', strtotime( $oldest . ' +31 days' ) ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', $table, $until ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
	}

	/** Fallback for sites without WP-Cron, at most once a day. */
	private static function maybe_cleanup() {
		$today = current_time( 'Y-m-d' );
		if ( get_option( 'devenzi_showroom_clicks_cleaned' ) !== $today ) {
			update_option( 'devenzi_showroom_clicks_cleaned', $today, false );
			self::cleanup();
		}
	}

	/** Whether this request counts clicks: never for editors, previews, feeds, REST or AMP. */
	public static function active() {
		$on = Devenzi_Showroom_Settings::get( 'countClicks' )
			&& ! current_user_can( 'edit_posts' )
			&& ! is_preview()
			&& ! is_customize_preview()
			&& ! is_feed()
			&& ! wp_is_json_request()
			&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			&& ! ( function_exists( 'amp_is_request' ) && amp_is_request() );
		/**
		 * Filters whether clicks are counted on this request.
		 *
		 * @param bool $on Counting on.
		 */
		return (bool) apply_filters( 'devenzi_showroom_count_clicks', $on );
	}

	/** Only public, viewable posts without a password get clicks credited. */
	public static function countable_post( $post ) {
		$post = get_post( $post );
		return $post && 'publish' === $post->post_status && '' === $post->post_password && is_post_type_viewable( $post->post_type );
	}

	/** The post showing the comparison, or 0 when unknown or not public. */
	public static function post_id() {
		$id = in_the_loop() ? get_the_ID() : ( is_singular() ? get_queried_object_id() : 0 );
		return $id && self::countable_post( $id ) ? (int) $id : 0;
	}

	/** Starts counting for one comparison; returns the root attributes. */
	public static function begin( $layout_id ) {
		self::$ctx = array( (int) $layout_id, self::post_id() );
		return ' data-afs-u="' . esc_url( rest_url( 'devenzi-showroom/v1/clicks' ) ) . '"' . ( Devenzi_Showroom_Settings::get( 'clicksConsent' ) ? ' data-afs-consent="1"' : '' );
	}

	public static function end() {
		self::$ctx = null;
	}

	/** data-afs-c for a link (or the finder section with product 0); '' when not counting. */
	public static function attr( $product_id, $source ) {
		if ( ! self::$ctx || ! isset( self::SOURCES[ $source ] ) ) {
			return '';
		}
		// Live-list items have negative ids and count for the comparison as a whole.
		$base = self::$ctx[0] . '.' . self::$ctx[1] . '.' . max( 0, (int) $product_id ) . '.' . $source;
		return ' data-afs-c="' . esc_attr( $base . '.' . self::sig( $base ) ) . '"';
	}

	/**
	 * Own key instead of wp_salt(), which changes on migrations and would break cached pages.
	 * First writer wins, so concurrent requests never sign with different keys.
	 */
	private static function key() {
		global $wpdb;
		$key = get_option( 'devenzi_showroom_click_key' );
		if ( $key ) {
			return $key;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- INSERT IGNORE: add_option() would overwrite a key another request just wrote.
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $wpdb->options (option_name, option_value, autoload) VALUES ('devenzi_showroom_click_key', %s, 'on')", bin2hex( random_bytes( 32 ) ) ) );
		wp_cache_delete( 'devenzi_showroom_click_key', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return (string) $wpdb->get_var( "SELECT option_value FROM $wpdb->options WHERE option_name = 'devenzi_showroom_click_key'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read back the winner.
	}

	private static function sig( $base ) {
		return substr( hash_hmac( 'sha256', str_replace( '.', '|', $base ), self::key() ), 0, 16 );
	}

	/**
	 * Counts one click; the response never reveals what was counted.
	 * $consented is required while "only with consent" is enabled.
	 */
	public static function record( $c, $consented = false ) {
		global $wpdb;
		if ( 'test' === $c || ! Devenzi_Showroom_Settings::get( 'countClicks' ) ) {
			return;
		}
		if ( Devenzi_Showroom_Settings::get( 'clicksConsent' ) && ! $consented ) {
			return;
		}
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : ''; // Bot check only, never stored.
		if ( '' === $ua || preg_match( '/bot|crawl|spider|slurp|headless|preview|lighthouse|monitor/i', $ua ) ) {
			return;
		}
		if ( ! preg_match( '/^(\d{1,19})\.(\d{1,19})\.(\d{1,19})\.([lfst])\.([a-f0-9]{16})$/', $c, $m ) ) {
			return;
		}
		$base = $m[1] . '.' . $m[2] . '.' . $m[3] . '.' . $m[4];
		if ( ! hash_equals( self::sig( $base ), $m[5] ) ) {
			return;
		}
		// Global cap of 600 per minute, without any IP, when a persistent object cache exists.
		if ( wp_using_ext_object_cache() ) {
			$k = 'devenzi_showroom_clicks_' . gmdate( 'YmdHi' );
			wp_cache_add( $k, 0, 'devenzi_showroom', 120 );
			if ( wp_cache_incr( $k, 1, 'devenzi_showroom' ) > 600 ) {
				return;
			}
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- own table; one atomic upsert, capped per row and day.
		$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (day, layout_id, product_id, post_id, source, clicks) VALUES (%s, %d, %d, %d, %d, 1) ON DUPLICATE KEY UPDATE clicks = clicks + (clicks < %d)', $table, current_time( 'Y-m-d' ), (int) $m[1], (int) $m[3], (int) $m[2], self::SOURCES[ $m[4] ], self::ROW_CAP ) );
	}

	public static function register_rest() {
		register_rest_route(
			Devenzi_Showroom_Rest::NS,
			'/clicks',
			array(
				'methods'             => 'POST',
				'callback'            => static function ( WP_REST_Request $req ) {
					if ( strlen( (string) $req->get_body() ) > 200 ) {
						return new WP_REST_Response( null, 400 );
					}
					self::record( (string) $req['c'], '1' === (string) $req['k'] );
					return new WP_REST_Response( null, 204 );
				},
				// Public by design; unsigned links are ignored.
				'permission_callback' => '__return_true',
				'args'                => array(
					'c' => array(
						'type'              => 'string',
						'required'          => true,
						'validate_callback' => static function ( $v ) {
							return is_string( $v ) && strlen( $v ) <= 120 && preg_match( '/^[a-z0-9.]+$/', $v );
						},
					),
					'k' => array(
						'type'     => 'string',
						'required' => false,
					),
				),
			)
		);
		register_rest_route(
			Devenzi_Showroom_Rest::NS,
			'/stats',
			array(
				'methods'             => 'GET',
				'callback'            => static function ( WP_REST_Request $req ) {
					// Post 0 ("other places") is a valid filter value.
					$filter = array();
					foreach ( array( 'layout', 'product', 'post' ) as $k ) {
						if ( $req->has_param( $k ) && '' !== (string) $req[ $k ] ) {
							$filter[ $k ] = (int) $req[ $k ];
						}
					}
					return self::stats( (int) $req['days'], $filter );
				},
				'permission_callback' => array( 'Devenzi_Showroom_Rest', 'can_manage_library' ),
			)
		);
	}

	/**
	 * Stats tab data for one period. Periods end yesterday so they compare fairly with
	 * the previous one; today is reported separately, 12 months are calendar months.
	 */
	public static function stats( $days, $filter = array() ) {
		self::maybe_cleanup();
		$days   = isset( self::PERIODS[ $days ] ) ? (int) $days : 30;
		$filter = array_map( 'intval', array_intersect_key( (array) $filter, array_flip( array( 'layout', 'product', 'post' ) ) ) );
		$key    = 'devenzi_showroom_stats_' . md5( wp_json_encode( array( $days, $filter, current_time( 'Y-m-d' ), self::DB_VERSION, apply_filters( 'devenzi_showroom_stats_version', '' ) ) ) );
		$core   = get_transient( $key );
		if ( ! is_array( $core ) ) {
			$core = self::core( $days, $filter );
			set_transient( $key, $core, 10 * MINUTE_IN_SECONDS );
		}
		// User-dependent names and links are never cached.
		return self::decorate( $core, $filter );
	}

	/** The user-independent numbers, which is the cached part. */
	private static function core( $days, $filter ) {
		$today = current_time( 'Y-m-d' );
		if ( 365 === $days ) {
			$from = gmdate( 'Y-m-01', strtotime( substr( $today, 0, 7 ) . '-01 -11 months' ) );
			$to   = $today;
			$cmp  = false;
		} else {
			$to   = gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) );
			$from = gmdate( 'Y-m-d', strtotime( $to . ' -' . ( $days - 1 ) . ' days' ) );
			$cmp  = true;
		}
		$pto   = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
		$pfrom = gmdate( 'Y-m-d', strtotime( $pto . ' -' . ( $days - 1 ) . ' days' ) );

		$cur  = self::grouped( $from, $to, $filter );
		$prev = $cmp ? self::grouped( $pfrom, $pto, $filter ) : null;
		$rows = array();
		foreach ( array( 'product', 'layout', 'post' ) as $dim ) {
			$rows[ $dim ] = array();
			foreach ( $cur[ $dim ] as $id => $row ) {
				$row['id']      = $id;
				$row['prev']    = $prev && isset( $prev[ $dim ][ $id ] ) ? $prev[ $dim ][ $id ]['clicks'] : 0;
				$rows[ $dim ][] = $row;
			}
			usort(
				$rows[ $dim ],
				static function ( $a, $b ) {
					return $b['clicks'] - $a['clicks'];
				}
			);
		}

		$with  = self::pages_with_comparison();
		$since = (string) get_option( 'devenzi_showroom_clicks_since', '' );
		// "No clicks" only means something if counting covered the whole period.
		$fair = Devenzi_Showroom_Settings::get( 'countClicks' ) && '' !== $since && $since <= $from;
		$today_n = 365 === $days ? null : self::grouped( $today, $today, $filter )['total']['clicks'];

		return array(
			'days'      => $days,
			'from'      => $from,
			'to'        => $to,
			'compare'   => $cmp,
			'total'     => $cur['total']['clicks'],
			'prev'      => $prev ? $prev['total']['clicks'] : null,
			'today'     => $today_n,
			'finder'    => $cur['total']['finder'],
			'shown'     => $cur['total']['shown'],
			'hasFinder' => self::any_finder(),
			'series'    => self::series( $from, $to, self::PERIODS[ $days ], $filter, $cmp ),
			'rows'      => $rows,
			'pagesWith' => count( $with ),
			'pagesHit'  => count( array_intersect( $with, array_keys( $cur['post'] ) ) ),
			'hints'     => $filter || ! $fair ? array() : self::hints( $cur, $with ),
			'since'     => $since,
			/**
			 * Earnings of a period, per page and product (Pro). Null without.
			 *
			 * @param array|null $earn   Null.
			 * @param string     $from   First day.
			 * @param string     $to     Last day.
			 * @param array      $filter layout/product/post.
			 */
			'earn'      => apply_filters( 'devenzi_showroom_stats_earn', null, $from, $to, $filter ),
			'earnPrev'  => $cmp ? apply_filters( 'devenzi_showroom_stats_earn', null, $pfrom, $pto, $filter ) : null,
		);
	}

	/** Adds titles and links, limited to what the current user may read or edit. */
	private static function decorate( $core, $filter ) {
		$out = $core;
		unset( $out['rows'] );
		$out['filtered'] = (bool) $filter;
		$out['products'] = array();
		foreach ( $core['rows']['product'] as $r ) {
			$p                 = Devenzi_Showroom_Store::get_product( $r['id'] );
			$out['products'][] = array( 'title' => $p ? $p['title'] : __( '(deleted product)', 'devenzi-product-boxes' ) ) + $r;
		}
		$out['layouts'] = array();
		foreach ( $core['rows']['layout'] as $r ) {
			$l                = Devenzi_Showroom_Store::get_layout( $r['id'] );
			$out['layouts'][] = array( 'title' => $l ? $l['name'] : ( $r['id'] ? __( '(deleted comparison)', 'devenzi-product-boxes' ) : __( 'Single products and text links', 'devenzi-product-boxes' ) ) ) + $r;
		}
		$out['pages'] = array();
		foreach ( $core['rows']['post'] as $r ) {
			$out['pages'][] = self::page( $r['id'] ) + $r;
		}
		$out['earn'] = current_user_can( 'manage_options' ) ? self::decorate_earn( $core ) : null;
		unset( $out['earnPrev'] );
		foreach ( $out['hints'] as $i => $h ) {
			if ( 'page' === $h['type'] ) {
				$out['hints'][ $i ] = self::page( $h['id'] ) + $h;
			} else {
				$p                           = Devenzi_Showroom_Store::get_product( $h['id'] );
				$out['hints'][ $i ]['title'] = $p ? $p['title'] : '';
			}
		}
		return $out;
	}

	/** Earnings by id; pages and products that earned without a click get their own row. */
	private static function decorate_earn( $core ) {
		$e = $core['earn'];
		if ( ! $e ) {
			return null;
		}
		$clicked = array(
			'post'    => array_column( $core['rows']['post'], 'id' ),
			'product' => array_column( $core['rows']['product'], 'id' ),
		);
		$extra = array(
			'pages'    => array(),
			'products' => array(),
		);
		foreach ( $e['pages'] as $id => $a ) {
			if ( ! in_array( (int) $id, $clicked['post'], true ) ) {
				$extra['pages'][] = self::page( $id ) + array( 'id' => (int) $id );
			}
		}
		foreach ( $e['products'] as $id => $a ) {
			if ( ! in_array( (int) $id, $clicked['product'], true ) ) {
				$p                   = $id ? Devenzi_Showroom_Store::get_product( $id ) : null;
				$extra['products'][] = array(
					'id'    => (int) $id,
					'title' => $id ? ( $p ? $p['title'] : __( '(deleted product)', 'devenzi-product-boxes' ) ) : __( 'Other purchases at Amazon', 'devenzi-product-boxes' ),
				);
			}
		}
		return array(
			'currency' => $e['currency'],
			'total'    => $e['total'],
			'prev'     => $core['earnPrev'] ? $core['earnPrev']['total'] : null,
			'exact'    => $e['exact'],
			'open'     => $e['open'],
			'away'     => $e['away'],
			'pending'  => $e['pending'],
			'others'   => $e['others'],
			'pages'    => (object) $e['pages'],
			'products' => (object) $e['products'],
			'extra'    => $extra,
		);
	}

	/** Title, permalink and edit link, as far as the current user may see them. */
	private static function page( $id ) {
		if ( ! $id ) {
			return array(
				'title' => __( 'Other places (widgets, archives)', 'devenzi-product-boxes' ),
				'url'   => '',
				'edit'  => '',
			);
		}
		$post = get_post( $id );
		if ( ! $post || ( ! self::countable_post( $post ) && ! current_user_can( 'read_post', $id ) ) ) {
			return array(
				'title' => __( 'Page no longer public', 'devenzi-product-boxes' ),
				'url'   => '',
				'edit'  => '',
			);
		}
		return array(
			'title' => get_the_title( $post ),
			'url'   => self::countable_post( $post ) ? get_permalink( $post ) : '',
			'edit'  => current_user_can( 'edit_post', $id ) ? (string) get_edit_post_link( $id, 'raw' ) : '',
		);
	}

	/** Prepared WHERE clause for a period and filter. */
	private static function where( $from, $to, $filter, $extra = '' ) {
		global $wpdb;
		$where = $wpdb->prepare( 'day BETWEEN %s AND %s', $from, $to ) . $extra;
		foreach ( array( 'layout' => 'layout_id', 'product' => 'product_id', 'post' => 'post_id' ) as $k => $col ) {
			if ( isset( $filter[ $k ] ) ) {
				$where .= $wpdb->prepare( " AND $col = %d", $filter[ $k ] ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed column names.
			}
		}
		return $where;
	}

	/** Totals plus one query per dimension. */
	private static function grouped( $from, $to, $filter ) {
		global $wpdb;
		$table = self::table();
		$where = self::where( $from, $to, $filter );
		// The row cap check ignores "result shown" (source 3).
		$sum = 'SUM(CASE WHEN source IN (1,2,4) THEN clicks ELSE 0 END) AS clicks, SUM(CASE WHEN source = 2 THEN clicks ELSE 0 END) AS finder, SUM(CASE WHEN source = 3 THEN clicks ELSE 0 END) AS shown, MAX(CASE WHEN source IN (1,2,4) THEN clicks ELSE 0 END) AS top';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table; $sum is fixed, $where is prepared.
		$t   = $wpdb->get_row( "SELECT $sum FROM $table WHERE $where", ARRAY_A );
		$out = array(
			'total' => array(
				'clicks' => (int) ( $t ? $t['clicks'] : 0 ),
				'finder' => (int) ( $t ? $t['finder'] : 0 ),
				'shown'  => (int) ( $t ? $t['shown'] : 0 ),
			),
		);
		// Spread by clicks: products over comparisons, comparisons over pages, pages over comparisons.
		$spread = array(
			'product' => array( 'product_id', 'COUNT(DISTINCT CASE WHEN source IN (1,2,4) AND layout_id > 0 THEN layout_id END)' ),
			'layout'  => array( 'layout_id', 'COUNT(DISTINCT CASE WHEN source IN (1,2,4) AND post_id > 0 THEN post_id END)' ),
			'post'    => array( 'post_id', 'COUNT(DISTINCT CASE WHEN source IN (1,2,4) AND layout_id > 0 THEN layout_id END)' ),
		);
		foreach ( $spread as $k => $def ) {
			$out[ $k ] = array();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table; fixed columns, $where prepared.
			$rows = $wpdb->get_results( "SELECT {$def[0]} AS id, $sum, {$def[1]} AS spread FROM $table WHERE $where GROUP BY {$def[0]}", ARRAY_A );
			foreach ( $rows as $r ) {
				// "Finder results shown" have no product.
				if ( 'product' === $k && 0 === (int) $r['id'] ) {
					continue;
				}
				if ( (int) $r['clicks'] || ( 'layout' === $k && (int) $r['shown'] ) ) {
					$out[ $k ][ (int) $r['id'] ] = array(
						'clicks' => (int) $r['clicks'],
						'finder' => (int) $r['finder'],
						'shown'  => (int) $r['shown'],
						'spread' => (int) $r['spread'],
						'capped' => (int) $r['top'] >= self::ROW_CAP,
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Chart bars by day, week or calendar month, with the previous period alongside.
	 * Weeks count back from the end, so only the oldest one can be short.
	 */
	private static function series( $from, $to, $unit, $filter, $cmp ) {
		global $wpdb;
		$table = self::table();
		$n     = (int) round( ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS ) + 1;
		$daily = static function ( $a, $b ) use ( $wpdb, $table, $filter ) {
			$where = self::where( $a, $b, $filter, ' AND source IN (1,2,4)' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table; $where prepared.
			$rows = $wpdb->get_results( "SELECT day, SUM(clicks) AS n FROM $table WHERE $where GROUP BY day", ARRAY_A );
			return wp_list_pluck( $rows, 'n', 'day' );
		};
		$cur  = $daily( $from, $to );
		$prev = $cmp ? $daily( gmdate( 'Y-m-d', strtotime( $from . " -$n days" ) ), gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) ) ) : array();
		$weeks = (int) ceil( $n / 7 );

		$out = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$day  = gmdate( 'Y-m-d', strtotime( $from . " +$i days" ) );
			$pday = gmdate( 'Y-m-d', strtotime( $day . " -$n days" ) );
			if ( 'day' === $unit ) {
				$key = $day;
			} elseif ( 'week' === $unit ) {
				$key = 'w' . ( $weeks - 1 - intdiv( $n - 1 - $i, 7 ) );
			} else {
				$key = substr( $day, 0, 7 );
			}
			if ( ! isset( $out[ $key ] ) ) {
				$out[ $key ] = array(
					'key'    => $key,
					'start'  => $day,
					'clicks' => 0,
					'prev'   => 0,
				);
			}
			$out[ $key ]['end']     = $day;
			$out[ $key ]['clicks'] += isset( $cur[ $day ] ) ? (int) $cur[ $day ] : 0;
			$out[ $key ]['prev']   += isset( $prev[ $pday ] ) ? (int) $prev[ $pday ] : 0;
		}
		return array_values( $out );
	}

	/** Public posts that contain a comparison and can therefore get clicks credited. */
	public static function pages_with_comparison() {
		global $wpdb;
		$hit = get_transient( 'devenzi_showroom_pages_with' );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one cached lookup for the stats tab.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_status = 'publish' AND post_password = '' AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s )", '%' . $wpdb->esc_like( '<!-- wp:showroom/layout' ) . '%', '%' . $wpdb->esc_like( '[devenzi_showroom' ) . '%', '%' . $wpdb->esc_like( '[devenzi_product_boxes' ) . '%' ) );
		// Synced patterns, templates and the like never get clicks of their own.
		$ids = array_values( array_map( 'intval', array_filter( $ids, array( __CLASS__, 'countable_post' ) ) ) );
		set_transient( 'devenzi_showroom_pages_with', $ids, 10 * MINUTE_IN_SECONDS );
		return $ids;
	}

	private static function any_finder() {
		foreach ( Devenzi_Showroom_Store::list_layouts() as $l ) {
			if ( ! empty( $l['finder']['on'] ) ) {
				return true;
			}
		}
		return false;
	}

	/** Up to three hints, ids only so they can be cached. */
	private static function hints( $cur, $with ) {
		$hints = array();
		if ( $cur['total']['clicks'] >= 50 ) {
			foreach ( Devenzi_Showroom_Store::product_usage() as $pid => $where ) {
				if ( ! isset( $cur['product'][ $pid ] ) && count( $hints ) < 2 && Devenzi_Showroom_Store::get_product( $pid ) ) {
					$hints[] = array(
						'type' => 'product',
						'id'   => (int) $pid,
						'n'    => count( $where ),
					);
				}
			}
		}
		foreach ( $with as $id ) {
			if ( ! isset( $cur['post'][ $id ] ) && count( $hints ) < 3 ) {
				$hints[] = array(
					'type' => 'page',
					'id'   => (int) $id,
				);
			}
		}
		return $hints;
	}

	/** Clicks of the last 30 days per product or comparison, used for badges. */
	public static function recent( $by, $layout = 0 ) {
		global $wpdb;
		$table = self::table();
		$col   = 'layout' === $by ? 'layout_id' : 'product_id';
		$from  = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -29 days' ) );
		$where = self::where( $from, current_time( 'Y-m-d' ), $layout ? array( 'layout' => (int) $layout ) : array(), ' AND source IN (1,2,4)' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table; $col is one of two fixed names, $where prepared.
		$rows = $wpdb->get_results( "SELECT $col AS id, SUM(clicks) AS n FROM $table WHERE $where GROUP BY $col", ARRAY_A );
		$out  = array();
		foreach ( $rows as $r ) {
			$out[ (int) $r['id'] ] = (int) $r['n'];
		}
		return $out;
	}
}
