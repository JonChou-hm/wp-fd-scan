<?php
/**
 * Optional, explicitly triggered demonstration content for all Research Hub content types.
 * Data is created as drafts, identified with dedicated post meta, and never overwrites user posts.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class CBAH_Demo_Content {
	const MARKER = '_cbah_demo_fixture';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 35 );
		add_action( 'admin_post_cbah_demo_install', array( $this, 'install' ) );
		add_action( 'admin_post_cbah_demo_trash', array( $this, 'trash' ) );
	}

	public function register_menu() {
		add_submenu_page( 'cbah-research-hub', __( 'Demo Content', 'spindle-market-research' ), __( 'Demo Content', 'spindle-market-research' ), 'manage_options', 'cbah-demo-content', array( $this, 'screen' ) );
	}

	/**
	 * Deterministic NGX-themed fixtures. Issuer names/tickers are genuine market
	 * identifiers; all prices, changes, indicators, dates and narratives are
	 * explicitly illustrative and MUST NOT be treated as historic market data.
	 *
	 * The IDs are deliberately stable, including the ten original fixture IDs.
	 */
	private function fixtures() {
		// Ticker, registered name, NGX sector, illustrative reference price level (NGN).
		// Names and tickers are genuine; the price levels only keep sample quotes in a
		// believable range for each stock and are not market data.
		$issuers = array(
			array( 'MTNN', 'MTN Nigeria Communications Plc', 'Telecommunications', 450 ),
			array( 'DANGCEM', 'Dangote Cement Plc', 'Industrial Goods', 480 ),
			array( 'ZENITHBANK', 'Zenith Bank Plc', 'Banking', 62 ),
			array( 'GTCO', 'Guaranty Trust Holding Company Plc', 'Banking', 75 ),
			array( 'UBA', 'United Bank for Africa Plc', 'Banking', 45 ),
			array( 'ACCESSCORP', 'Access Holdings Plc', 'Banking', 24 ),
			array( 'AIRTELAFRI', 'Airtel Africa Plc', 'Telecommunications', 2200 ),
			array( 'SEPLAT', 'Seplat Energy Plc', 'Oil & Gas', 5500 ),
			array( 'BUACEMENT', 'BUA Cement Plc', 'Industrial Goods', 145 ),
			array( 'BUAFOODS', 'BUA Foods Plc', 'Consumer Goods', 480 ),
			array( 'NESTLE', 'Nestlé Nigeria Plc', 'Consumer Goods', 1100 ),
			array( 'STANBIC', 'Stanbic IBTC Holdings Plc', 'Banking', 95 ),
			array( 'TRANSCORP', 'Transnational Corporation Plc', 'Conglomerates', 60 ),
			array( 'OANDO', 'Oando Plc', 'Oil & Gas', 12 ),
			array( 'WAPCO', 'Lafarge Africa Plc', 'Industrial Goods', 100 ),
			array( 'DANGSUGAR', 'Dangote Sugar Refinery Plc', 'Consumer Goods', 70 ),
			array( 'PRESCO', 'Presco Plc', 'Agriculture', 1500 ),
			array( 'NB', 'Nigerian Breweries Plc', 'Consumer Goods', 55 ),
			array( 'FIDELITYBK', 'Fidelity Bank Plc', 'Banking', 22 ),
			array( 'AIICO', 'AIICO Insurance Plc', 'Insurance', 2.5 ),
		);
		$dates    = array( '20261102', '20261103', '20261104', '20261105', '20261106', '20261109', '20261110' );
		$sectors  = array( 'Banking', 'Insurance', 'Industrial Goods', 'Oil & Gas', 'Consumer Goods', 'Telecommunications', 'Agriculture' );
		$fixtures = array();

		foreach ( $dates as $i => $date ) {
			$gainers = array();
			$losers  = array();
			for ( $j = 0; $j < 10; $j++ ) {
				$g = $issuers[ ( $j + $i ) % 20 ];
				$l = $issuers[ ( $j + $i + 10 ) % 20 ];
				// Day-to-day drift around each stock's reference level, within +/-2.5%.
				$g_price = $g[3] * ( 1 + ( ( ( $i * 7 + $j * 3 ) % 11 ) - 5 ) / 200 );
				$l_price = $l[3] * ( 1 + ( ( ( $i * 5 + $j * 4 ) % 11 ) - 5 ) / 200 );
				// Percentages are stored unsigned: the Gainers / Losers list itself sets the direction.
				$gainers[] = array( 'ticker' => $g[0], 'price' => number_format( $g_price, 2, '.', '' ), 'percentage' => number_format( 1.25 + ( 9 - $j ) * 0.76, 2, '.', '' ) );
				$losers[]  = array( 'ticker' => $l[0], 'price' => number_format( $l_price, 2, '.', '' ), 'percentage' => number_format( 1.15 + ( 9 - $j ) * 0.69, 2, '.', '' ) );
			}
			$open  = 198250 + $i * 123;
			$close = $open + ( $i % 2 ? -156 : 284 );
			$meta = array(
				'ngx_open' => (string) $open, 'ngx_close' => (string) $close,
				'market_cap' => number_format( 112.5 + $i * 0.42, 2, '.', '' ) . ' trillion (sample)',
				'turnover_volume' => number_format( 415.3 + $i * 13.2, 2, '.', '' ),
				'turnover_value' => number_format( 8.4 + $i * 0.37, 2, '.', '' ),
				'hist_1d' => implode( ',', array( $open - 200, $open - 60, $open + 110, $close ) ),
				'hist_5d' => implode( ',', array( $open - 520, $open - 310, $open - 180, $open + 120, $close ) ),
				'hist_1m' => implode( ',', array( $open - 2800, $open - 2100, $open - 1450, $open - 400, $close ) ),
				'hist_ytd' => implode( ',', array( $open - 18000, $open - 13000, $open - 7000, $open - 2400, $close ) ),
				'market_gainers' => $gainers, 'market_losers' => $losers,
				'market_summaries' => array( array( 'date' => $date, 'url' => '' ) ),
				'daily_price_lists' => array( array( 'date' => $date, 'url' => '' ) ),
			);
			$fixtures[] = array( 'market-' . ( $i + 1 ), 'cbah_market_report', 'NGX Daily Market — ' . gmdate( 'd M Y', strtotime( $date ) ) . ' (Sample)', $meta );
		}
		foreach ( array_slice( $issuers, 0, 7 ) as $i => $issuer ) {
			$fixtures[] = array( 'equity-' . ( $i + 1 ), 'cbah_equity', $issuer[1] . ' (' . $issuer[0] . ') — Equity Research (Sample)', array(
				'equity_recommendation' => array( 'Buy', 'Hold', 'Sell' )[ $i % 3 ],
				'equity_target_price' => number_format( $issuer[3] * ( 1.08 + $i * 0.035 ), 2, '.', '' ),
				'company_analysis' => $issuer[1] . ' operates within the Nigerian ' . $issuer[2] . ' market. This is a sample company analysis to test research publishing and report layouts; no valuation figures are sourced.',
				'financial_performance' => 'Illustrative earnings and margins scenario for ' . $issuer[0] . '. No actual published results are represented.', 'report_file_url' => '',
			) );
		}
		foreach ( $sectors as $i => $sector ) {
			$rows = array();
			foreach ( array( $sector, $sectors[ ( $i + 1 ) % 7 ], $sectors[ ( $i + 2 ) % 7 ] ) as $n => $name ) {
				$rows[] = array( 'sector_name' => $name, 'recommendation' => 'Neutral', 'growth_drivers' => 'Illustrative demand, capital investment and earnings drivers for ' . $name . '.', 'sector_outlook' => 'Sample scenario for ' . $name . '; not an actual analyst forecast.', 'sector_pdf' => '' );
			}
			$fixtures[] = array( 'sector-' . ( $i + 1 ), 'cbah_sector', 'Nigerian ' . $sector . ' — Sector Research (Sample)', array(
				'performance_banking' => number_format( 1.1 + $i * 0.35, 2, '.', '' ), 'performance_insurance' => number_format( 0.7 + $i * 0.21, 2, '.', '' ),
				'performance_industrial' => number_format( 1.9 - $i * 0.17, 2, '.', '' ), 'performance_oil_gas' => number_format( -0.8 + $i * 0.3, 2, '.', '' ),
				'performance_consumer_goods' => number_format( 0.6 + $i * 0.15, 2, '.', '' ),
				'main_sector_report_url' => '', 'sector_breakdown_reports' => $rows,
			) );
		}
		foreach ( $dates as $i => $date ) {
			$fixtures[] = array( 'macro-' . ( $i + 1 ), 'cbah_macro', 'Nigeria Macroeconomic Monitor — ' . gmdate( 'd M Y', strtotime( $date ) ) . ' (Sample)', array(
				'macro_inflation' => number_format( 17.4 - $i * 0.3, 2, '.', '' ), 'macro_interest_rate' => number_format( 26.0 - $i * 0.25, 2, '.', '' ),
				'macro_crude_oil' => number_format( 74.5 + $i * 0.8, 2, '.', '' ),
				'macro_forex_rates' => array( array( 'pair' => 'USD/NGN', 'rate' => (string) ( 1425 - $i * 3 ) ), array( 'pair' => 'GBP/NGN', 'rate' => (string) ( 1815 - $i * 4 ) ), array( 'pair' => 'EUR/NGN', 'rate' => (string) ( 1610 - $i * 3 ) ) ),
				'government_policies' => 'Illustrative monetary-policy, fiscal-policy and foreign-exchange commentary for testing the Macro report viewer. Figures are not verified economic releases.', 'macro_report_url' => '',
			) );
		}
		$periods = array( 'Q1 2025', 'Q2 2025', 'Q3 2025', 'Q4 2025', 'FY 2025', 'Q1 2026', 'Q2 2026' );
		foreach ( array_slice( $issuers, 0, 7 ) as $i => $issuer ) {
			$fixtures[] = array( 'corp-' . ( $i + 1 ), 'cbah_corporate', $issuer[1] . ' — ' . $periods[ $i ] . ' Results (Sample)', array( 'corp_ticker' => $issuer[0], 'corp_period' => $periods[ $i ], 'corp_url' => '' ) );
			$fixtures[] = array( 'div-' . ( $i + 1 ), 'cbah_dividend', $issuer[1] . ' — Dividend Schedule (Sample)', array(
				'div_ticker' => $issuer[0], 'div_amount' => number_format( max( 0.05, $issuer[3] * ( 0.02 + $i * 0.004 ) ), 2, '.', '' ),
				'div_closure' => $dates[ $i ], 'div_payment' => gmdate( 'Ymd', strtotime( $dates[ $i ] . ' +21 days' ) ),
			) );
		}
		for ( $i = 0; $i < 8; $i++ ) {
			$is_bill = 1 === $i % 2;
			$name = $is_bill ? 'Nigeria Treasury Bill — ' . array( 91, 182, 273, 364 )[ (int) floor( $i / 2 ) ] . '-day tenor (Sample)' : 'FGN Bond — ' . ( 2028 + $i ) . ' maturity (Sample)';
			$key = 0 === $i ? 'fi-bond' : ( 1 === $i ? 'fi-bill' : 'fi-' . ( $i + 1 ) );
			$fixtures[] = array( $key, 'cbah_fixed_income', $name, array( 'fi_type' => $is_bill ? 'Bills' : 'Bonds', 'tenor' => $name, 'action_link' => '' ) );
		}
		return $fixtures;
	}

	private function demo_posts() {
		return get_posts( array(
			'post_type' => array( 'cbah_market_report', 'cbah_equity', 'cbah_sector', 'cbah_macro', 'cbah_corporate', 'cbah_dividend', 'cbah_fixed_income' ),
			'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
			'meta_key' => self::MARKER, 'meta_compare' => 'EXISTS', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin-only screen; finds the plugin's own sample records by their marker key.
			'posts_per_page' => 200, 'fields' => 'ids', 'no_found_rows' => true, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Hard cap of 200 on an admin-only sample-content lookup.
		) );
	}

	public function screen() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Insufficient permissions.', 'spindle-market-research' ) ); }
		$existing_count = count( array_filter( $this->demo_posts(), static function( $id ) { return 'trash' !== get_post_status( $id ); } ) );
		$notice         = isset( $_GET['cbah_demo_status'] ) ? sanitize_key( wp_unslash( $_GET['cbah_demo_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice.
		$coverage       = array(
			__( 'Daily Market Reports', 'spindle-market-research' ) => 7,
			__( 'Equity Research', 'spindle-market-research' )      => 7,
			__( 'Sector Reports', 'spindle-market-research' )       => 7,
			__( 'Economic & Macro', 'spindle-market-research' )     => 7,
			__( 'Corporate Results', 'spindle-market-research' )    => 7,
			__( 'Dividend Tracker', 'spindle-market-research' )     => 7,
			__( 'Fixed Income — Bonds', 'spindle-market-research' ) => 4,
			__( 'Fixed Income — Bills', 'spindle-market-research' ) => 4,
		);
		require CBAH_PLUGIN_PATH . 'views/admin-demo-content.php';
	}

	private function write_metadata( $post_id, $post_type, $values ) {
		$schema = require CBAH_PLUGIN_PATH . 'includes/cbah-native-schema.php';
		if ( empty( $schema[ $post_type ] ) ) { return; }
		foreach ( $schema[ $post_type ] as $field ) {
			$name = $field['name'];
			if ( ! array_key_exists( $name, $values ) ) { continue; }
			if ( 'repeater' !== $field['type'] ) {
				update_post_meta( $post_id, $name, $values[ $name ] );
				update_post_meta( $post_id, '_' . $name, $field['key'] );
				continue;
			}
			$rows = array_slice( $values[ $name ], 0, 50 );
			foreach ( $rows as $index => $row ) {
				foreach ( $field['sub_fields'] as $sub ) {
					$key = $name . '_' . $index . '_' . $sub['name'];
					update_post_meta( $post_id, $key, isset( $row[ $sub['name'] ] ) ? $row[ $sub['name'] ] : '' );
					update_post_meta( $post_id, '_' . $key, $sub['key'] );
				}
			}
			update_post_meta( $post_id, $name, count( $rows ) );
			update_post_meta( $post_id, '_' . $name, $field['key'] );
		}
	}

	/**
	 * Refresh public mover caches after all demo record writes have completed.
	 * Keep the live-metrics endpoint and static JSON sourced from the same report.
	 */
	private function refresh_market_demo_cache() {
		// Sample metadata is written after wp_insert_post() fires its hooks, so the
		// shared live-metrics service is asked to rebuild once everything is saved.
		do_action( 'cbah_demo_content_changed' );
	}

	public function install() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Insufficient permissions.', 'spindle-market-research' ) ); }
		check_admin_referer( 'cbah_demo_install' );
		$refresh = isset( $_POST['cbah_demo_refresh'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['cbah_demo_refresh'] ) );
		$publish = isset( $_POST['cbah_demo_publish'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['cbah_demo_publish'] ) );
		$ids = $this->demo_posts();
		$existing_keys = array();
		foreach ( $ids as $id ) { $existing_keys[ (string) get_post_meta( $id, self::MARKER, true ) ] = $id; }
		foreach ( $this->fixtures() as $fixture ) {
			list( $key, $type, $title, $values ) = $fixture;
			$sample_date = ( 'cbah_market_report' === $type && ! empty( $values['market_summaries'][0]['date'] ) ) ? $values['market_summaries'][0]['date'] : '';
			if ( isset( $existing_keys[ $key ] ) ) {
				if ( $refresh ) {
					wp_update_post( array( 'ID' => $existing_keys[ $key ], 'post_title' => $title, 'post_date' => $sample_date ? gmdate( 'Y-m-d', strtotime( $sample_date ) ) . ' 16:00:00' : get_post_field( 'post_date', $existing_keys[ $key ] ), 'post_content' => __( 'SAMPLE DATA ONLY. Company names and NGX tickers are real, but all values, report dates, calculations and market movements are illustrative, not verified exchange data or investment advice.', 'spindle-market-research' ) ) );
					$this->write_metadata( $existing_keys[ $key ], $type, $values );
				}
				if ( 'trash' === get_post_status( $existing_keys[ $key ] ) ) {
					wp_untrash_post( $existing_keys[ $key ] );
					wp_update_post( array( 'ID' => $existing_keys[ $key ], 'post_status' => $publish ? 'publish' : 'draft' ) );
				}
				if ( $publish && 'draft' === get_post_status( $existing_keys[ $key ] ) ) {
					wp_update_post( array( 'ID' => $existing_keys[ $key ], 'post_status' => 'publish' ) );
				}
				continue;
			}
			$id = wp_insert_post( array( 'post_type' => $type, 'post_status' => $publish ? 'publish' : 'draft', 'post_date' => $sample_date ? gmdate( 'Y-m-d', strtotime( $sample_date ) ) . ' 16:00:00' : current_time( 'mysql' ), 'post_title' => $title, 'post_content' => __( 'SAMPLE DATA ONLY. Company names and NGX tickers are real, but all values, report dates, calculations and market movements are illustrative, not verified exchange data or investment advice.', 'spindle-market-research' ) ), true );
			if ( is_wp_error( $id ) || ! $id ) { continue; }
			update_post_meta( $id, self::MARKER, $key );
			$this->write_metadata( $id, $type, $values );
		}
		update_option( 'cbah_list_cache_ver', (string) microtime( true ), false );
		// Hooks on wp_insert_post run before sample repeater metadata is saved.
		// Rebuild only after the full fixture set has been written or trashed.
		$this->refresh_market_demo_cache();
		wp_safe_redirect( admin_url( 'admin.php?page=cbah-demo-content&cbah_demo_status=installed' ) );
		exit;
	}

	public function trash() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Insufficient permissions.', 'spindle-market-research' ) ); }
		check_admin_referer( 'cbah_demo_trash' );
		foreach ( $this->demo_posts() as $id ) {
			if ( 'trash' !== get_post_status( $id ) && current_user_can( 'delete_post', $id ) ) { wp_trash_post( $id ); }
		}
		update_option( 'cbah_list_cache_ver', (string) microtime( true ), false );
		// Hooks on wp_insert_post run before sample repeater metadata is saved.
		// Rebuild only after the full fixture set has been written or trashed.
		$this->refresh_market_demo_cache();
		wp_safe_redirect( admin_url( 'admin.php?page=cbah-demo-content&cbah_demo_status=trashed' ) );
		exit;
	}
}
