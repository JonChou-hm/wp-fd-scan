<?php
/** Market research read-only analytics and formatting. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class CBAH_Market_Analytics {

	/**
	 * Number of gainers/losers shown on the dashboard and served live.
	 */
	const MOVERS_LIMIT = 7;
	/**
	 * Parse a comma-separated history string into numeric values.
	 *
	 * @param mixed $string Comma-separated history values.
	 * @return array
	 */
	public function parse_history( $string ) {
		if ( empty( $string ) ) {
			return array();
		}

		return array_map( 'floatval', array_map( 'trim', explode( ',', (string) $string ) ) );
	}

	/**
	 * Format a market number using compact units.
	 *
	 * @param mixed $val Raw numeric value.
	 * @return string
	 */
	public function format_market_number( $val ) {
		$clean = preg_replace( '/[^0-9.]/', '', (string) $val );

		if ( ! is_numeric( $clean ) ) {
			return (string) $val;
		}

		$num = (float) $clean;

		if ( $num >= 1000000000000 ) {
			return number_format( $num / 1000000000000, 2 ) . ' T';
		}

		if ( $num >= 1000000000 ) {
			return number_format( $num / 1000000000, 2 ) . ' B';
		}

		if ( $num >= 1000000 ) {
			return number_format( $num / 1000000, 2 ) . ' M';
		}

		if ( $num >= 1000 ) {
			return number_format( $num / 1000, 2 ) . ' K';
		}

		return number_format( $num, 2 );
	}

	/**
	 * Return the unsigned magnitude for a displayed market mover. The field
	 * (Gainers or Losers), never the entered sign, controls the direction.
	 * Unicode minus and dash characters pasted from spreadsheets are accepted.
	 *
	 * @param mixed $value Stored percentage string or number.
	 * @return string Magnitude without a leading sign or percentage symbol.
	 */
	/**
	 * Converts every dash/minus look-alike (hyphen, non-breaking hyphen, figure,
	 * en and em dashes, minus sign and its small/full-width forms) to an ASCII
	 * hyphen and non-breaking spaces to normal spaces, so values typed or pasted
	 * from Word/Excel behave exactly like plain ones everywhere.
	 *
	 * @param mixed $value Raw percentage text.
	 * @return string
	 */
	public static function normalise_signs( $value ) {
		$value      = (string) $value;
		$normalised = preg_replace( '/[\x{2010}-\x{2015}\x{2212}\x{FE63}\x{FF0D}]/u', '-', $value );
		if ( null === $normalised ) { // Invalid UTF-8: leave the text as typed.
			return $value;
		}
		$normalised = preg_replace( '/\x{00A0}/u', ' ', $normalised );

		return null === $normalised ? $value : $normalised;
	}

	/**
	 * Strips the sign and percent symbol so templates can prepend their own.
	 *
	 * @param mixed $value Raw percentage text.
	 * @return string
	 */
	public static function unsigned_percentage( $value ) {
		return trim( str_replace( array( '+', '-', '%' ), '', self::normalise_signs( $value ) ) );
	}

	/**
	 * Ranks Gainers/Losers repeater rows by the magnitude of their percentage
	 * change, largest first, instead of leaving them in whatever order they
	 * happen to have been typed or CSV-imported into the ACF repeater.
	 *
	 * Percentage values are stored as a bare number (no leading +/-/% sign —
	 * see the CSV importer in admin/js/cbah-acf-admin.js, which strips those
	 * before saving) for both the Gainers and Losers fields, so the largest
	 * numeric value is always the day's biggest mover for that field: the
	 * highest percentage gain for Gainers, the steepest percentage decline
	 * for Losers. Sorting both fields the same way (descending by magnitude)
	 * is therefore correct for each field individually.
	 *
	 * A stable, non-numeric, or missing percentage sorts to the back rather
	 * than being treated as a 0% mover ranked ahead of genuinely small but
	 * real moves.
	 *
	 * @param array $rows Raw ACF repeater rows, each with a 'percentage' key.
	 * @return array Rows sorted by percentage magnitude, descending.
	 */
	/**
	 * The single entry point for gainers/losers: ranks rows by the size of their
	 * percentage move, normalises each row to string ticker/price/percentage keys
	 * (so a half-filled row can never raise an undefined-index notice) and
	 * optionally keeps only the top N. Ranking happens BEFORE truncating.
	 *
	 * @param mixed $rows  Raw repeater rows.
	 * @param int   $limit Maximum rows to return (0 = all).
	 * @return array[] Rows with 'ticker', 'price' and 'percentage' string keys.
	 */
	public function rank_market_movers( $rows, $limit = 0 ) {
		$ranked = array();
		foreach ( $this->sort_market_movers_by_percentage( $rows ) as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$ranked[] = array(
				'ticker'     => isset( $row['ticker'] ) ? (string) $row['ticker'] : '',
				'price'      => isset( $row['price'] ) ? (string) $row['price'] : '',
				'percentage' => isset( $row['percentage'] ) ? (string) $row['percentage'] : '',
			);
		}

		return $limit > 0 ? array_slice( $ranked, 0, (int) $limit ) : $ranked;
	}

	public function sort_market_movers_by_percentage( $rows ) {
		if ( ! is_array( $rows ) ) {
			return array();
		}

		usort(
			$rows,
			function( $a, $b ) {
				$val_a = $this->parse_percentage_magnitude( $a );
				$val_b = $this->parse_percentage_magnitude( $b );

				if ( null === $val_a && null === $val_b ) {
					return 0;
				}

				if ( null === $val_a ) {
					return 1;
				}

				if ( null === $val_b ) {
					return -1;
				}

				return $val_b <=> $val_a;
			}
		);

		return $rows;
	}

	/**
	 * Extracts the numeric magnitude from a single market-mover row's stored
	 * percentage value for sorting purposes.
	 *
	 * Normalizes Unicode dash/minus variants (en dash, em dash, minus sign,
	 * figure dash) to a plain ASCII hyphen first. These are easy to end up
	 * with unintentionally — Word/Excel/Google Docs autocorrect a typed "-"
	 * into one of these when a percentage is typed or pasted directly into
	 * the ACF field (this field takes free text; the CSV importer already
	 * strips the sign entirely, but a manually-typed row has no such
	 * cleanup). Left unnormalized, is_numeric() would reject the value,
	 * silently sorting that row to the back regardless of its real
	 * magnitude — which looks exactly like "scattered" ordering.
	 *
	 * @param mixed $row A single Gainers/Losers repeater row.
	 * @return float|null Numeric magnitude, or null when not a valid number.
	 */
	public function parse_percentage_magnitude( $row ) {
		if ( ! is_array( $row ) || ! isset( $row['percentage'] ) ) {
			return null;
		}

		$clean = self::unsigned_percentage( $row['percentage'] );

		if ( '' === $clean || ! is_numeric( $clean ) ) {
			return null;
		}

		return (float) $clean;
	}

	/**
	 * Fetch the most recently added Fixed Income (Bonds/Bills) instruments.
	 *
	 * Each instrument is its own `cbah_fixed_income` post, so this pulls the
	 * true most-recent instruments across every Daily Market Report they
	 * were entered on — it does not matter whether one report added two
	 * instruments, another added one, and another added three; ordering by
	 * post date always returns the actual N most recently added instruments.
	 *
	 * @param int $limit Maximum number of instruments to return.
	 * @return array Each item has 'fi_type', 'tenor', and 'action_link' keys.
	 */
	public function get_recent_fixed_income( $limit = 5 ) {
		// Cached against the shared list-cache version, which every research save,
		// trash and delete bumps, so the meta queries below only run on a cache miss.
		$cache_key = 'cbah_fi_recent_' . md5( (string) get_option( 'cbah_list_cache_ver', '0' ) . '|' . absint( $limit ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		/*
		 * Fetch the requested number of recent instruments PER TYPE rather than
		 * taking one global pool and filtering it in JavaScript. A global pool
		 * can contain five recent Bonds and zero Bills, making the Bills filter
		 * appear empty even though published Bills exist.
		 */
		$posts = array();
		$seen  = array();

		foreach ( array( 'Bonds', 'Bills' ) as $type ) {
			$type_posts = get_posts( array(
				'post_type'              => 'cbah_fixed_income',
				'posts_per_page'         => absint( $limit ),
				'post_status'            => 'publish',
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded (<= $limit rows) and cached above; filters by instrument type.
					'relation' => 'AND',
					array(
						'key'     => '_cbah_duplicate_of',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => 'fi_type',
						'value'   => $type,
						'compare' => '=',
					),
				),
				'orderby'                => array( 'date' => 'DESC', 'ID' => 'DESC' ),
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			) );

			foreach ( $type_posts as $instrument_post ) {
				$fi_type = cbah_get_field( 'fi_type', $instrument_post->ID ) ?: 'Bonds';
				if ( $fi_type !== $type || isset( $seen[ $instrument_post->ID ] ) ) {
					continue;
				}

				$seen[ $instrument_post->ID ] = true;
				$posts[] = $instrument_post;
			}
		}

		/* Restore one combined newest-first order for the dashboard's default view. */
		usort( $posts, static function ( $a, $b ) {
			$a_time = get_post_time( 'U', true, $a );
			$b_time = get_post_time( 'U', true, $b );
			if ( $a_time === $b_time ) {
				return (int) $b->ID <=> (int) $a->ID;
			}
			return $b_time <=> $a_time;
		} );

		$instruments = array();
		foreach ( $posts as $instrument_post ) {
			$instruments[] = array(
				'fi_type'     => cbah_get_field( 'fi_type', $instrument_post->ID ) ?: 'Bonds',
				'tenor'       => cbah_get_field( 'tenor', $instrument_post->ID ) ?: $instrument_post->post_title,
				'action_link' => cbah_get_field( 'action_link', $instrument_post->ID ) ?: '#',
			);
		}

		set_transient( $cache_key, $instruments, 10 * MINUTE_IN_SECONDS );

		return $instruments;
	}

	/**
	 * Return movers from the single latest PUBLISHED Daily Market Report.
	 * Deliberately never fall back to earlier reports: market snapshots must
	 * represent one reporting date and must not mix dates between tables.
	 * This method only reads existing metadata and never modifies records.
	 *
	 * @return array
	 */
	/** Consistent source for current Daily Market values across shortcodes and endpoints. */
	public function get_latest_market_report_id() {
		$posts = get_posts( array(
			'post_type' => 'cbah_market_report',
			'post_status' => 'publish',
			'posts_per_page' => 1,
			'orderby' => 'date',
			'order' => 'DESC',
			'fields' => 'ids',
			'no_found_rows' => true,
			'update_post_term_cache' => false,
		) );
		return ! empty( $posts ) ? ( is_object( $posts[0] ) ? (int) $posts[0]->ID : (int) $posts[0] ) : 0;
	}

	/**
	 * Fetch the last available Macro FX rates, independently of market-report data.
	 * A stale FX quote is always labelled with its source date in the dashboard.
	 * Never backfill gainers, losers, turnover, NGX index, or macro indicators.
	 */
	public function get_last_available_macro_fx( $latest_macro_id = 0 ) {
		$posts = get_posts( array(
			'post_type' => 'cbah_macro', 'post_status' => 'publish',
			'posts_per_page' => 30, 'orderby' => 'date', 'order' => 'DESC',
			'fields' => 'ids', 'no_found_rows' => true,
			'update_post_term_cache' => false,
		) );
		foreach ( $posts as $post ) {
			$id = is_object( $post ) ? (int) $post->ID : (int) $post;
			$raw = cbah_get_field( 'macro_forex_rates', $id );
			$valid = array();
			if ( is_array( $raw ) ) {
				foreach ( $raw as $row ) {
					if ( is_array( $row ) && ! empty( $row['pair'] ) && isset( $row['rate'] ) && '' !== trim( (string) $row['rate'] ) ) {
						$valid[] = $row;
					}
				}
			}
			if ( $valid ) {
				return array( 'rows' => $valid, 'source_id' => $id, 'is_previous' => $latest_macro_id > 0 && $id !== (int) $latest_macro_id );
			}
		}
		return array( 'rows' => array(), 'source_id' => 0, 'is_previous' => false );
	}

	/**
	 * The most recently published dividends, ready for display.
	 *
	 * @param int $limit Number of rows.
	 * @return array[] Each row has 'ticker' and 'amount' ('-' when empty).
	 */
	public function get_recent_dividends( $limit = 4 ) {
		$posts = get_posts( array(
			'post_type'              => 'cbah_dividend',
			'posts_per_page'         => absint( $limit ),
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		) );

		$rows = array();
		foreach ( $posts as $dividend ) {
			$rows[] = array(
				'ticker' => (string) ( cbah_get_field( 'div_ticker', $dividend->ID ) ?: '-' ),
				'amount' => (string) ( cbah_get_field( 'div_amount', $dividend->ID ) ?: '-' ),
			);
		}

		return $rows;
	}

	public function get_latest_market_movers() {
		$id = $this->get_latest_market_report_id();
		if ( ! $id ) {
			return array( 'gainers' => array(), 'losers' => array() );
		}
		$gainers = cbah_get_field( 'market_gainers', $id );
		$losers  = cbah_get_field( 'market_losers', $id );
		return array(
			'gainers' => is_array( $gainers ) ? $gainers : array(),
			'losers' => is_array( $losers ) ? $losers : array(),
		);
	}

	/** Backward-compatible method name, now using latest-report-only semantics. */
	public function get_recent_market_movers( $max_reports = 30 ) {
		return $this->get_latest_market_movers();
	}

	public function get_latest_analytics_matrix() {
		$shared_args = array(
			'posts_per_page'         => 1,
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
		);

		$latest_market_id = $this->get_latest_market_report_id();
		$sector = get_posts( array_merge( array( 'post_type' => 'cbah_sector' ), $shared_args ) );
		$macro  = get_posts( array_merge( array( 'post_type' => 'cbah_macro' ), $shared_args ) );
		
		$m_id = $latest_market_id;
		$s_id = ! empty( $sector ) ? $sector[0]->ID : 0;
		$mac_id = ! empty( $macro ) ? $macro[0]->ID : 0;

		$open  = (float) cbah_get_field( 'ngx_open', $m_id ) ?: 0;
		$close = (float) cbah_get_field( 'ngx_close', $m_id ) ?: 0;
		
		// Market Capitalization
		$m_cap = cbah_get_field( 'market_cap', $m_id );
		if ( '' === $m_cap || null === $m_cap ) {
			$m_cap = '';
		}

		$vol   = cbah_get_field( 'turnover_volume', $m_id ) ?: '0';
		$val   = cbah_get_field( 'turnover_value', $m_id ) ?: '0';
		
		$h_1d = $this->parse_history( cbah_get_field( 'hist_1d', $m_id ) );
		if ( empty( $h_1d ) ) {
			$h_1d = array( $open, $close );
		}

		// Use the same latest report ID as the index and other market figures.
		$gainers = $m_id ? cbah_get_field( 'market_gainers', $m_id ) : array();
		$losers  = $m_id ? cbah_get_field( 'market_losers', $m_id ) : array();
		$gainers = is_array( $gainers ) ? $gainers : array();
		$losers  = is_array( $losers ) ? $losers : array();
		// Rank by percentage magnitude BEFORE truncating to the top 7 — sorting
		// after slicing would risk cutting off genuine top movers that simply
		// weren't entered/imported first.
		$gainers   = $this->rank_market_movers( $gainers, self::MOVERS_LIMIT );
		$losers    = $this->rank_market_movers( $losers, self::MOVERS_LIMIT );

		$forex     = cbah_get_field( 'forex_rates', $m_id ) ?: array();
		// Sourced from the dedicated cbah_fixed_income posts (see
		// get_recent_fixed_income()) rather than the legacy repeater field
		// on a single Daily Market Report post, so the dashboard always
		// shows the true most-recent instruments across every report.
		$fixed     = $this->get_recent_fixed_income( 5 );

		// Expanded Macros (with FX Repeater)
		$inf      = cbah_get_field( 'macro_inflation', $mac_id ) ?: '0';
		$int_r    = cbah_get_field( 'macro_interest_rate', $mac_id ) ?: '0';
		$crude    = cbah_get_field( 'macro_crude_oil', $mac_id ) ?: '0';
		$fx_info = $this->get_last_available_macro_fx( $mac_id );
		$macro_fx = $fx_info['rows']; 

		// 5 NGX Sectors
		$s_bank = (float) cbah_get_field( 'performance_banking', $s_id ) ?: 0;
		$s_ins  = (float) cbah_get_field( 'performance_insurance', $s_id ) ?: 0;
		$s_ind  = (float) cbah_get_field( 'performance_industrial', $s_id ) ?: 0;
		$s_oil  = (float) cbah_get_field( 'performance_oil_gas', $s_id ) ?: 0;
		$s_fmcg = (float) cbah_get_field( 'performance_consumer_goods', $s_id ) ?: 0;

		// Implementation #1: Sector Details Array (Repeater)
		$sector_reports = cbah_get_field( 'sector_breakdown_reports', $s_id ) ?: array();
		
		// Fetch the global WP Content brief for the Sector post
		$sector_brief = ! empty( $s_id ) ? get_post_field( 'post_content', $s_id ) : __( 'Select a sector to view the detailed analysis and outlook.', 'spindle-market-research' );

		return array(
			'open' => $open, 'close' => $close, 'm_cap' => $m_cap, 'vol' => $vol, 'val' => $val,
			'hist_1d' => $h_1d, 
			'hist_5d'  => $this->parse_history( cbah_get_field( 'hist_5d', $m_id ) ),
			'hist_1m'  => $this->parse_history( cbah_get_field( 'hist_1m', $m_id ) ),
			'hist_ytd' => $this->parse_history( cbah_get_field( 'hist_ytd', $m_id ) ),
			'gainers' => $gainers, 'losers' => $losers, 'forex' => $forex, 'fixed' => $fixed, 'dividends' => $this->get_recent_dividends( 4 ),
			
			// 5 Sectors
			's_banking' => $s_banking = $s_bank, 's_insurance' => $s_ins, 's_industrial' => $s_ind, 
			's_oil' => $s_oil, 's_fmcg' => $s_fmcg,
			'sector_reports' => $sector_reports,
			'sector_brief' => $sector_brief,
			
			// Expanded Macros
			'inf' => $inf, 'int_r' => $int_r, 'macro_fx' => $macro_fx, 'crude' => $crude,
			'macro_fx_source_date' => $fx_info['source_id'] ? get_the_date( 'M d, Y', $fx_info['source_id'] ) : '',
			'macro_fx_is_previous' => $fx_info['is_previous'],
			
			'report_id' => (int) $m_id,
			'report_date' => $m_id ? get_the_date( 'M d, Y • g:i a', $m_id ) : '',
		);
	}
	
}
