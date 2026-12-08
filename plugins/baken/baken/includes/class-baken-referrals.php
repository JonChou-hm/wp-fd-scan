<?php
/**
 * Visitors and orders that come from AI assistants.
 *
 * @package Baken
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tracks AI referral traffic.
 */
class BAKEN_Referrals {

	const ACTION         = 'baken_ref';
	const MAX_PER_HOUR   = 120;
	const ORDER_SCAN_MAX = 2000;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_ajax_nopriv_' . self::ACTION, array( __CLASS__, 'receive' ) );
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'receive' ) );
		add_action( 'baken_daily_cleanup', array( __CLASS__, 'cleanup' ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'baken_referrals';
	}

	/**
	 * Create the table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source varchar(32) NOT NULL,
				day date NOT NULL,
				path varchar(255) NOT NULL,
				path_hash char(32) NOT NULL,
				visits int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY source_day_path (source,day,path_hash),
				KEY day (day)
			) {$charset};"
		);
	}

	/**
	 * Add the tracking script for visitors (not for site editors).
	 *
	 * The script (under 1 KB) is printed inline in the footer, so it costs no extra request.
	 * Sites with a strict Content Security Policy can load it as a file instead:
	 * add_filter( 'baken_inline_tracker', '__return_false' );
	 */
	public static function enqueue() {
		if ( ! BAKEN_Settings::get( 'ref_enabled' ) || current_user_can( 'edit_posts' ) || is_admin() ) {
			return;
		}

		$config = 'var bakenRef = ' . wp_json_encode(
			array_merge(
				array( 'url' => admin_url( 'admin-ajax.php' ) ),
				BAKEN_Sources::for_script()
			),
			JSON_UNESCAPED_SLASHES
		) . ';';

		/**
		 * Print the tracker inline (default) or load it as a file.
		 *
		 * @param bool $inline Inline the script.
		 */
		if ( apply_filters( 'baken_inline_tracker', true ) ) {
			$code = self::script_code();
			if ( '' !== $code ) {
				wp_register_script( 'baken-ref', false, array(), BAKEN_VERSION, array( 'in_footer' => true ) );
				wp_enqueue_script( 'baken-ref' );
				wp_add_inline_script( 'baken-ref', $config . "\n" . $code );
				return;
			}
		}

		wp_enqueue_script(
			'baken-ref',
			BAKEN_URL . 'assets/js/baken-ref.min.js',
			array(),
			BAKEN_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script( 'baken-ref', $config, 'before' );
	}

	/**
	 * Minified tracker source.
	 *
	 * @return string
	 */
	private static function script_code() {
		$file = BAKEN_DIR . 'assets/js/baken-ref.min.js';
		if ( ! is_readable( $file ) ) {
			return '';
		}
		return trim( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.
	}

	/**
	 * Receive a visit from the script.
	 *
	 * Public endpoint without a nonce on purpose: pages are often served from a cache,
	 * where a nonce would be stale. Input is limited to a known source and a path,
	 * and each IP may send only a limited number of visits per hour.
	 */
	public static function receive() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$source = isset( $_POST['s'] ) ? sanitize_key( wp_unslash( $_POST['s'] ) ) : '';
		// Keep only characters valid in a URL path; percent-encoding (non-Latin slugs) must survive.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by the whitelist regex.
		$path = isset( $_POST['p'] ) ? preg_replace( '/[^A-Za-z0-9\-._~%\/!$&\'()*+,;=:@]/', '', (string) wp_unslash( $_POST['p'] ) ) : '/';
		// phpcs:enable

		if ( ! BAKEN_Settings::get( 'ref_enabled' ) || ! array_key_exists( $source, BAKEN_Sources::all() ) || BAKEN_Bots::current() ) {
			wp_send_json_error( null, 400 );
		}
		if ( self::throttled() ) {
			wp_send_json_error( null, 429 );
		}

		$path = '/' . ltrim( substr( (string) wp_parse_url( $path, PHP_URL_PATH ), 0, 254 ), '/' );
		self::record( $source, $path );
		wp_send_json_success();
	}

	/**
	 * Simple per-IP rate limit. The IP is hashed and kept for one hour only.
	 *
	 * @return bool
	 */
	private static function throttled() {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'baken_rl_' . substr( hash_hmac( 'sha256', $ip . gmdate( 'YmdH' ), wp_salt( 'nonce' ) ), 0, 20 );
		$n   = (int) get_transient( $key );
		if ( $n >= self::MAX_PER_HOUR ) {
			return true;
		}
		set_transient( $key, $n + 1, HOUR_IN_SECONDS );
		return false;
	}

	/**
	 * Increment a counter.
	 *
	 * @param string $source Source slug.
	 * @param string $path   Landing path.
	 */
	public static function record( $source, $path ) {
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (source, day, path, path_hash, visits) VALUES (%s, %s, %s, %s, 1)
				ON DUPLICATE KEY UPDATE visits = visits + 1',
				$table,
				$source,
				gmdate( 'Y-m-d' ),
				$path,
				md5( $path )
			)
		);
		// phpcs:enable
	}

	/**
	 * Delete old rows.
	 */
	public static function cleanup() {
		global $wpdb;
		$table  = self::table();
		$cutoff = gmdate( 'Y-m-d', time() - (int) BAKEN_Settings::get( 'log_retention' ) * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', $table, $cutoff ) );
	}

	/**
	 * First day of a window.
	 *
	 * @param int $days Days.
	 * @return string
	 */
	private static function since( $days ) {
		return gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
	}

	/**
	 * Visits per source.
	 *
	 * @param int $days Days.
	 * @return array slug => visits, highest first.
	 */
	public static function by_source( $days = 30 ) {
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT source, SUM(visits) AS visits FROM %i WHERE day >= %s GROUP BY source ORDER BY visits DESC', $table, self::since( $days ) ),
			ARRAY_A
		);
		// phpcs:enable
		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row['source'] ] = (int) $row['visits'];
		}
		return $out;
	}

	/**
	 * Top landing pages.
	 *
	 * @param int $days  Days.
	 * @param int $limit Rows.
	 * @return array
	 */
	public static function top_pages( $days = 30, $limit = 20 ) {
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT path, SUM(visits) AS visits, GROUP_CONCAT(DISTINCT source) AS sources FROM %i WHERE day >= %s GROUP BY path_hash, path ORDER BY visits DESC LIMIT %d',
				$table,
				self::since( $days ),
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable
		return (array) $rows;
	}

	/**
	 * Visits per day, zero-filled, oldest first.
	 *
	 * @param int $days Days.
	 * @return array
	 */
	public static function daily( $days = 30 ) {
		global $wpdb;
		$table = self::table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT day, SUM(visits) AS visits FROM %i WHERE day >= %s GROUP BY day', $table, self::since( $days ) ),
			ARRAY_A
		);
		// phpcs:enable
		$out = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$out[ gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) ] = 0;
		}
		foreach ( (array) $rows as $row ) {
			$day = substr( $row['day'], 0, 10 );
			if ( isset( $out[ $day ] ) ) {
				$out[ $day ] = (int) $row['visits'];
			}
		}
		return $out;
	}

	/**
	 * What each AI company takes and gives back: pages its crawlers read
	 * against visitors its assistant sent, over the same period.
	 *
	 * @param int $days Days.
	 * @return array Rows sorted by pages read: company, pages, visits, training_only.
	 */
	public static function give_back( $days = 30 ) {
		$rows   = array();
		$totals = BAKEN_Logger::totals_by_bot( $days );
		$bots   = BAKEN_Bots::all();

		foreach ( $bots as $slug => $bot ) {
			$company = $bot['operator'];
			if ( ! isset( $rows[ $company ] ) ) {
				$rows[ $company ] = array(
					'company'       => $company,
					'pages'         => 0,
					'visits'        => 0,
					'crawls'        => false,
					'training_only' => true,
					'blocked'       => true,
				);
			}
			if ( ! BAKEN_Bots::is_blocked( $slug ) ) {
				$rows[ $company ]['blocked'] = false;
			}
			if ( ! $bot['robots_only'] ) {
				$rows[ $company ]['crawls'] = true;
			}
			if ( BAKEN_Bots::PURPOSE_TRAINING !== $bot['purpose'] ) {
				$rows[ $company ]['training_only'] = false;
			}
			$rows[ $company ]['pages'] += isset( $totals[ $slug ] ) ? $totals[ $slug ]['hits'] : 0;
		}

		$sources = BAKEN_Sources::all();
		foreach ( self::by_source( $days ) as $slug => $visits ) {
			$company = isset( $sources[ $slug ]['company'] ) ? $sources[ $slug ]['company'] : $slug;
			if ( ! isset( $rows[ $company ] ) ) {
				$rows[ $company ] = array(
					'company'       => $company,
					'pages'         => 0,
					'visits'        => 0,
					'crawls'        => false,
					'training_only' => false,
					'blocked'       => false,
				);
			}
			$rows[ $company ]['visits'] += $visits;
		}

		$rows = array_filter(
			$rows,
			function ( $r ) {
				return $r['pages'] || $r['visits'];
			}
		);
		usort(
			$rows,
			function ( $a, $b ) {
				return array( $b['pages'], $b['visits'] ) <=> array( $a['pages'], $a['visits'] );
			}
		);
		return $rows;
	}

	/**
	 * Is WooCommerce order attribution available?
	 *
	 * @return bool
	 */
	public static function woo_available() {
		return function_exists( 'wc_get_orders' ) && defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '8.5', '>=' );
	}

	/**
	 * Orders attributed to AI sources, using WooCommerce order attribution data.
	 *
	 * @param int $days Days.
	 * @return array{orders: int, revenue: float, all_orders: int, all_revenue: float, by_source: array, currency: string, truncated: bool}
	 */
	public static function woo_orders( $days = 30 ) {
		$cache_key = 'baken_woo_' . $days;
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$result = array(
			'orders'      => 0,
			'revenue'     => 0.0,
			'all_orders'  => 0,
			'all_revenue' => 0.0,
			'by_source'   => array(),
			'currency'    => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			'truncated'   => false,
		);

		if ( ! self::woo_available() ) {
			return $result;
		}

		$orders = wc_get_orders(
			array(
				'limit'        => self::ORDER_SCAN_MAX + 1,
				'status'       => array( 'wc-processing', 'wc-completed', 'wc-on-hold' ),
				'date_created' => '>=' . ( time() - $days * DAY_IN_SECONDS ),
				'type'         => 'shop_order',
			)
		);

		if ( count( $orders ) > self::ORDER_SCAN_MAX ) {
			$result['truncated'] = true;
			$orders              = array_slice( $orders, 0, self::ORDER_SCAN_MAX );
		}

		foreach ( $orders as $order ) {
			$total = (float) $order->get_total();
			++$result['all_orders'];
			$result['all_revenue'] += $total;

			$source = BAKEN_Sources::detect(
				(string) $order->get_meta( '_wc_order_attribution_referrer' ),
				(string) $order->get_meta( '_wc_order_attribution_utm_source' )
			);
			if ( ! $source ) {
				continue;
			}
			++$result['orders'];
			$result['revenue'] += $total;
			if ( ! isset( $result['by_source'][ $source ] ) ) {
				$result['by_source'][ $source ] = array(
					'orders'  => 0,
					'revenue' => 0.0,
				);
			}
			++$result['by_source'][ $source ]['orders'];
			$result['by_source'][ $source ]['revenue'] += $total;
		}

		set_transient( $cache_key, $result, HOUR_IN_SECONDS );
		return $result;
	}
}
