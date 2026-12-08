<?php
/**
 * Paginated list tabs (data, caching, row markup and REST delivery).
 *
 * Separation of concerns:
 * - CBAH_Public_View renders the dashboard shell and asks this class for rows.
 * - This class owns querying, ordering, caching and row markup for every list tab.
 * - cbah-public.js owns the pager behaviour and reads rows from the REST route below.
 *
 * Ordering rule: every post-based list is ordered by the WordPress post date
 * (newest first, then ID). The "Published" value shown is also the post date, so
 * an administrator can publish today but set yesterday's date and the lists,
 * ordering and displayed date all follow that chosen date.
 *
 * @package SpindleMarketResearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CBAH_List_Tabs {
	private $renderer;
	private $rest_controller;

	/**
	 * REST namespace shared with the live-metrics route.
	 */
	const REST_NAMESPACE = 'spindle-market-research/v1';

	/**
	 * Option holding the list cache version. Bumped whenever research content changes.
	 */
	const CACHE_VERSION_OPTION = 'cbah_list_cache_ver';

	public function __construct() {
		$this->renderer = new CBAH_List_Renderer( function() { return $this->admit_uncached_rest_build(); } );
		$this->rest_controller = new CBAH_List_REST_Controller( $this );
		foreach ( array( 'save_post', 'deleted_post', 'trashed_post', 'untrashed_post' ) as $hook ) {
			add_action( $hook, array( $this, 'bump_cache_version' ), 30 );
		}
	}

	/**
	 * Tab configuration.
	 *
	 * @return array
	 */
	private function get_config() {
		return array(
			'reports'    => array( 'source' => 'post', 'post_type' => 'cbah_equity',       'per_page' => 15, 'cols' => 2, 'empty' => __( 'No reports available.', 'spindle-market-research' ) ),
			'sector'     => array( 'source' => 'post', 'post_type' => 'cbah_sector',       'per_page' => 15, 'cols' => 2, 'empty' => __( 'No sector reports available.', 'spindle-market-research' ) ),
			'macro'      => array( 'source' => 'post', 'post_type' => 'cbah_macro',        'per_page' => 15, 'cols' => 2, 'empty' => __( 'No macro reports available.', 'spindle-market-research' ) ),
			'fixed'      => array( 'source' => 'post', 'post_type' => 'cbah_fixed_income', 'per_page' => 20, 'cols' => 4, 'empty' => __( 'No fixed income instruments published yet.', 'spindle-market-research' ) ),
			'corporate'  => array( 'source' => 'post', 'post_type' => 'cbah_corporate',    'per_page' => 20, 'cols' => 4, 'empty' => __( 'No corporate results published yet.', 'spindle-market-research' ) ),
			'dividend'   => array( 'source' => 'post', 'post_type' => 'cbah_dividend',     'per_page' => 20, 'cols' => 4, 'empty' => __( 'No dividends tracked yet.', 'spindle-market-research' ) ),
			'pricelists' => array( 'source' => 'files', 'field' => 'daily_price_lists',    'per_page' => 30, 'cols' => 2, 'empty' => __( 'No Price Lists found.', 'spindle-market-research' ) ),
			'summaries'  => array( 'source' => 'files', 'field' => 'market_summaries',     'per_page' => 30, 'cols' => 2, 'empty' => __( 'No Market Summaries found.', 'spindle-market-research' ) ),
		);
	}

	/**
	 * Returns one page of rows (HTML) and pagination totals for a tab.
	 *
	 * @param string $tab  Tab slug.
	 * @param int    $page 1-based page number.
	 * @param string $type Fixed Income filter: all, Bonds or Bills.
	 * @return array{html:string,page:int,total_pages:int,total:int}
	 */
	public function get_list_page( $tab, $page = 1, $type = 'all' ) {
		$config = $this->get_config();
		if ( ! isset( $config[ $tab ] ) ) {
			return array( 'html' => '', 'page' => 1, 'total_pages' => 1, 'total' => 0 );
		}

		$cfg      = $config[ $tab ];
		$page     = max( 1, absint( $page ) );
		$type     = in_array( $type, array( 'Bonds', 'Bills' ), true ) ? $type : 'all';
		$settings = CBAH_Settings::get_settings();
		$configured = isset( $settings['list_page_sizes'][ $tab ] ) ? absint( $settings['list_page_sizes'][ $tab ] ) : (int) $cfg['per_page'];
		$per_page = min( 100, max( 5, (int) apply_filters( 'cbah_list_per_page', $configured, $tab ) ) );

		$cache_key = 'cbah_list_' . md5( implode( '|', array( $tab, $page, $type, $per_page, get_option( self::CACHE_VERSION_OPTION, '0' ), CBAH_VERSION, 'files' === $cfg['source'] ? 'file-date-display-v2' : '' ) ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['html'] ) ) {
			return $cached;
		}

		// MySQL's unique option name makes slot acquisition atomic across web workers.
		// Limit concurrent uncached REST builds; cached pages bypass this guard.
		$slot = false;
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			if ( ! $this->admit_uncached_rest_build() ) {
				return array( 'html' => '<tr><td colspan="' . (int) $cfg['cols'] . '">' . esc_html__( 'Request limit reached. Please retry shortly.', 'spindle-market-research' ) . '</td></tr>', 'page' => $page, 'total_pages' => 1, 'total' => 0 );
			}
			$slot = $this->acquire_build_slot();
			if ( false === $slot ) {
				return array( 'html' => '<tr><td colspan="' . (int) $cfg['cols'] . '">' . esc_html__( 'Temporarily busy. Please retry.', 'spindle-market-research' ) . '</td></tr>', 'page' => $page, 'total_pages' => 1, 'total' => 0 );
			}
		}
		try {
			$result = ( 'files' === $cfg['source'] )
				? $this->query_file_rows( $cfg, $page, $per_page )
				: $this->query_posts( $tab, $cfg, $page, $per_page, $type );
		} finally {
			if ( false !== $slot ) { delete_option( $slot ); }
		}

		if ( '' === $result['html'] ) {
			$result['html'] = '<tr><td colspan="' . (int) $cfg['cols'] . '" class="cbah-empty">' . esc_html( $cfg['empty'] ) . '</td></tr>';
		}

		set_transient( $cache_key, $result, 12 * HOUR_IN_SECONDS );
		return $result;
	}

	/**
	 * Shared database-backed minute quota for expensive *uncached* REST builds.
	 * The fixed option key avoids creating an unbounded number of options;
	 * MySQL resolves concurrent increments atomically across PHP workers/hosts.
	 * No IP addresses, cookies or personal identifiers are stored.
	 *
	 * @return bool Whether this build is inside the shared budget.
	 */
	private function admit_uncached_rest_build() {
		global $wpdb;
		$window = (string) floor( time() / MINUTE_IN_SECONDS );
		$initial = $window . ':1';
		$prefix = $window . ':';
		$key = 'cbah_rest_build_minute_v185';
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An atomic cross-worker count cannot be implemented using read-modify-write transients.
		$updated = $wpdb->query( $wpdb->prepare(
			"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')
			ON DUPLICATE KEY UPDATE option_value = IF(LEFT(option_value, %d) = %s, CONCAT(%s, CAST(SUBSTRING_INDEX(option_value, ':', -1) AS UNSIGNED) + 1), %s)",
			$key, $initial, strlen( $prefix ), $prefix, $prefix, $initial
		) );
		if ( false === $updated ) { return false; }
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( ! is_string( $value ) || 0 !== strpos( $value, $prefix ) ) { return false; }
		return (int) substr( $value, strlen( $prefix ) ) <= 180;
	}

	/**
	 * Atomic cross-worker guard using unique wp_options keys.  Every lock has an
	 * expiration to recover from a crashed PHP process. No IP tracking or PII.
	 * The slot count limits simultaneous expensive uncached builds (not total traffic).
	 */
	private function acquire_build_slot() {
		for ( $i = 0; $i < 6; $i++ ) {
			$key = 'cbah_build_slot_v185_' . $i;
			if ( add_option( $key, time() + 90, '', 'no' ) ) { return $key; }
			if ( (int) get_option( $key ) < time() ) {
				delete_option( $key );
				if ( add_option( $key, time() + 90, '', 'no' ) ) { return $key; }
			}
		}
		return false;
	}

	/**
	 * Post-backed tabs. Ordered by post date, then ID.
	 */
	private function query_posts( $tab, $cfg, $page, $per_page, $type ) {
		$args = array(
			'post_type'              => $cfg['post_type'],
			'post_status'            => 'publish',
			'posts_per_page'         => $per_page,
			'paged'                  => $page,
			'orderby'                => array( 'date' => 'DESC', 'ID' => 'DESC' ),
			'update_post_term_cache' => false,
		);

		if ( in_array( $tab, array( 'dividend', 'corporate' ), true ) ) {
			return $this->query_business_date_posts( $tab, $cfg, $page, $per_page );
		}

		if ( 'fixed' === $tab ) {
			$args['meta_query'] = $this->get_fixed_income_meta_query( $type ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bonds/Bills filter; each result page is cached against the list-cache version.
		}

		$query = new WP_Query( $args );
		$pages = max( 1, (int) $query->max_num_pages );
		if ( $page > $pages ) {
			$page          = $pages;
			$args['paged'] = $pages;
			$query         = new WP_Query( $args );
		}

		$html = '';
		foreach ( $query->posts as $post ) {
			$html .= $this->renderer->render_row( $tab, $post );
		}
		wp_reset_postdata();

		return array(
			'html'        => $html,
			'page'        => $page,
			'total_pages' => $pages,
			'total'       => (int) $query->found_posts,
		);
	}

	/**
	 * Stable period ordering. Never rewrites legacy metadata. Unknown values
	 * fall back to published date rather than disappearing from the list.
	 */
	public static function business_sort_timestamp( $tab, $value, $fallback = 0 ) {
		$value = trim( (string) $value );
		if ( 'dividend' === $tab ) {
			foreach ( array( '!Ymd', '!Y-m-d', '!d/m/Y', '!d-m-Y', '!M j, Y', '!F j, Y' ) as $format ) {
				$date = DateTimeImmutable::createFromFormat( $format, $value, new DateTimeZone( 'UTC' ) );
				$errors = DateTimeImmutable::getLastErrors();
				if ( $date && ( false === $errors || ( ! $errors['warning_count'] && ! $errors['error_count'] ) ) && $date->format( substr( $format, 1 ) ) === $value ) { return $date->getTimestamp(); }
			}
		} else {
			if ( preg_match( '/\b(20\d{2}|19\d{2})\b/', $value, $year ) ) {
				$quarter = 4;
				if ( preg_match( '/\bQ([1-4])\b/i', $value, $match ) ) { $quarter = (int) $match[1]; }
				elseif ( preg_match( '/\b(?:H|HY)([12])\b/i', $value, $match ) ) { $quarter = (int) $match[1] * 2; }
				elseif ( preg_match( '/\b(?:FY|annual|year)\b/i', $value ) ) { $quarter = 4; }
				elseif ( preg_match( '/\b(?:9M|9 months)\b/i', $value ) ) { $quarter = 3; }
				return gmmktime( 12, 0, 0, $quarter * 3 + 1, 0, (int) $year[1] );
			}
		}
		return (int) $fallback;
	}

	/** Build an ID-only date-index in bounded database batches and cache results. */
	private function query_business_date_posts( $tab, $cfg, $page, $per_page ) {
		$cache_key = 'cbah_dates_' . md5( $tab . '|' . get_option( self::CACHE_VERSION_OPTION, '0' ) . '|' . CBAH_VERSION );
		$ids = get_transient( $cache_key );
		if ( ! is_array( $ids ) ) {
			$entries = array();
			$batch = 1;
			do {
				$posts = get_posts( array( 'post_type' => $cfg['post_type'], 'post_status' => 'publish', 'posts_per_page' => 200, 'paged' => $batch++, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true, 'update_post_term_cache' => false ) ); // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Paged ID batches (200 per request) that build a cached date index.
				if ( $posts ) { update_meta_cache( 'post', $posts ); }
				foreach ( $posts as $id ) {
					$post = get_post( $id );
					$fallback = $post ? (int) strtotime( $post->post_date . ' UTC' ) : 0;
					$field = 'dividend' === $tab ? 'div_closure' : 'corp_period';
					$raw = get_post_meta( $id, $field, true );
					$parsed = self::business_sort_timestamp( $tab, $raw, 0 );
					$entries[] = array( 'id' => (int) $id, 'date' => $parsed ?: $fallback, 'fallback' => $fallback );
				}
			} while ( count( $posts ) === 200 );
			usort( $entries, static function ( $a, $b ) {
				if ( $a['date'] !== $b['date'] ) { return $b['date'] <=> $a['date']; }
				if ( $a['fallback'] !== $b['fallback'] ) { return $b['fallback'] <=> $a['fallback']; }
				return $b['id'] <=> $a['id'];
			} );
			$ids = array_column( $entries, 'id' );
			set_transient( $cache_key, $ids, HOUR_IN_SECONDS );
		}
		$total = count( $ids );
		$pages = max( 1, (int) ceil( $total / $per_page ) );
		$page = min( $page, $pages );
		$selected = array_slice( $ids, ( $page - 1 ) * $per_page, $per_page );
		if ( $selected ) { update_meta_cache( 'post', $selected ); }
		$html = '';
		foreach ( $selected as $id ) {
			$post = get_post( $id );
			if ( $post && 'publish' === $post->post_status ) { $html .= $this->renderer->render_row( $tab, $post ); }
		}
		return array( 'html' => $html, 'page' => $page, 'total_pages' => $pages, 'total' => $total );
	}

	/**
	 * Fixed Income meta query: hides duplicates and applies the Bonds/Bills filter.
	 * Instruments with no stored type are displayed (and therefore filtered) as Bonds.
	 */
	private function get_fixed_income_meta_query( $type ) {
		$meta_query = array(
			'relation' => 'AND',
			array( 'key' => '_cbah_duplicate_of', 'compare' => 'NOT EXISTS' ),
		);

		if ( 'Bills' === $type ) {
			$meta_query[] = array( 'key' => 'fi_type', 'value' => 'Bills' );
		} elseif ( 'Bonds' === $type ) {
			$meta_query[] = array(
				'relation' => 'OR',
				array( 'key' => 'fi_type', 'value' => 'Bonds' ),
				array( 'key' => 'fi_type', 'compare' => 'NOT EXISTS' ),
				array( 'key' => 'fi_type', 'value' => '' ),
			);
		}

		return $meta_query;
	}

	/**
	 * File-repeater tabs (Price Lists, Market Summaries).
	 */
	private function query_file_rows( $cfg, $page, $per_page ) {
		$all   = $this->get_flat_file_rows( $cfg['field'] );
		$total = count( $all );
		$pages = max( 1, (int) ceil( $total / $per_page ) );
		$page  = min( $page, $pages );

		$html = '';
		foreach ( array_slice( $all, ( $page - 1 ) * $per_page, $per_page ) as $row ) {
			$html .= '<tr><td><strong>' . esc_html( $this->format_file_date_label( $row['date'] ) ) . '</strong></td><td class="cbah-inline-a527bac1">';
			$html .= $this->renderer->file_link_markup( $row['url'], __( 'Download', 'spindle-market-research' ), 'cbah-btn-large cbah-btn-download cbah-inline-04370ea0' );
			$html .= '</td></tr>';
		}

		return array(
			'html'        => $html,
			'page'        => $page,
			'total_pages' => $pages,
			'total'       => $total,
		);
	}

	/**
	 * Flattens an ACF file repeater across ALL published Daily Market Reports.
	 *
	 * Each row keeps the entry date the administrator typed. Rows are sorted by
	 * that entry date (newest first); where dates tie, the parent report's post
	 * date and then repeater order are used so ordering is deterministic.
	 *
	 * @param string $field ACF repeater field name.
	 * @return array
	 */
	private function get_flat_file_rows( $field ) {
		$flat_cache_key = 'cbah_flat_' . md5( $field . '|' . get_option( self::CACHE_VERSION_OPTION, '0' ) . '|' . CBAH_VERSION );
		$flat_cached = get_transient( $flat_cache_key );
		if ( is_array( $flat_cached ) ) {
			return $flat_cached;
		}
		$rows = array();
		$seen = array();
		$n    = 0;
		$batch_page = 1;
		do {
			$ids = get_posts( array(
				'post_type'              => 'cbah_market_report',
				'post_status'            => 'publish',
				'posts_per_page'         => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Paged ID batches (200 per request) that build a cached date index.
				'paged'                  => $batch_page++,
				'fields'                 => 'ids',
				'orderby'                => array( 'date' => 'DESC', 'ID' => 'DESC' ),
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			) );
			if ( $ids ) { update_meta_cache( 'post', $ids ); }
			foreach ( $ids as $id ) {
			$items = cbah_get_field( $field, $id );
			if ( ! is_array( $items ) ) {
				continue;
			}
			foreach ( $items as $item ) {
				$date = isset( $item['date'] ) ? trim( (string) $item['date'] ) : '';
				$url  = '';
				if ( isset( $item['url'] ) ) {
					$url = is_array( $item['url'] ) ? ( isset( $item['url']['url'] ) ? (string) $item['url']['url'] : '' ) : (string) $item['url'];
				}
				if ( '' === $date && '' === $url ) {
					continue;
				}
				$identity = $date . '|' . $url;
				if ( isset( $seen[ $identity ] ) ) {
					continue;
				}
				$seen[ $identity ] = true;
				$timestamp         = $this->parse_file_date( $date );
				$rows[]            = array(
					'date' => $date,
					'url'  => $url,
					'ts'   => $timestamp ? (int) $timestamp : 0,
					'n'    => $n++,
				);
			}
			}
		} while ( count( $ids ) === 200 );

		usort(
			$rows,
			static function ( $a, $b ) {
				if ( $a['ts'] === $b['ts'] ) {
					return $a['n'] - $b['n'];
				}
				return $b['ts'] - $a['ts'];
			}
		);

		set_transient( $flat_cache_key, $rows, HOUR_IN_SECONDS );
		return $rows;
	}

	/**
	 * Parse known ACF date-picker storage and legacy human-readable formats.
	 * Invalid dates retain their original display value and sort after valid dates.
	 */
	private function parse_file_date( $value ) {
		$value = trim( (string) $value );
		foreach ( array( '!Ymd', '!Y-m-d', '!d/m/Y', '!m/d/Y', '!d-m-Y', '!M j, Y', '!F j, Y' ) as $format ) {
			$date = DateTimeImmutable::createFromFormat( $format, $value, new DateTimeZone( 'UTC' ) );
			$errors = DateTimeImmutable::getLastErrors();
			if ( $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( substr( $format, 1 ) ) === $value ) {
				return $date->getTimestamp();
			}
		}
		return 0;
	}

	/**
	 * Human-readable file date; never changes the stored ACF-compatible value.
	 * Unknown legacy formats remain visible verbatim.
	 *
	 * @param string $value Stored repeater date.
	 * @return string Display-only date label.
	 */
	private function format_file_date_label( $value ) {
		$timestamp = $this->parse_file_date( $value );
		return $timestamp ? gmdate( 'M j, Y', $timestamp ) : (string) $value;
	}

	/** Preserve the public list pager API while delegating markup. */
	public function render_pager( $tab, $list ) { return $this->renderer->render_pager( $tab, $list ); }
	/** Preserve historical direct detail-handler calls. */
	public function report_detail( $request ) { return $this->renderer->report_detail( $request ); }

	/**
	 * Invalidates cached list pages when research content changes.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function bump_cache_version( $post_id ) {
		$type = get_post_type( $post_id );
		if ( $type && 0 === strpos( $type, 'cbah_' ) ) {
			update_option( self::CACHE_VERSION_OPTION, (string) microtime( true ), false );
		}
	}

	/** Historic REST callbacks are retained as thin compatibility facades. */
	public function register_rest_routes() { return $this->rest_controller->register_rest_routes(); }
	public function handle_rest_list( $request ) { return $this->rest_controller->handle_rest_list( $request ); }
	public function get_supported_tabs() { return array_keys( $this->get_config() ); }
}
