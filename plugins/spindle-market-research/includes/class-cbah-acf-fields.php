<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class CBAH_ACF_Fields {
	
	public function __construct() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		// Legacy Fixed Income rows are no longer edited or synchronised here; the
		// explicit Data Migration screen (CBAH_Migration) handles historical rows.
	}

	public function enqueue_admin_assets() {
		if ( ! cbah_acf_pro_ready() ) { return; }
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || ! in_array( $screen->post_type, array( 'cbah_market_report', 'cbah_equity', 'cbah_sector', 'cbah_macro', 'cbah_corporate', 'cbah_dividend', 'cbah_fixed_income' ), true ) ) {
			return;
		}

		wp_enqueue_script(
			'cbah-acf-admin',
			CBAH_PLUGIN_URL . 'admin/js/cbah-acf-admin.js',
			array( 'jquery' ),
			cbah_asset_version( 'admin/js/cbah-acf-admin.js' ),
			true
		);

		// Strings used by cbah-acf-admin.js. %d is replaced by the script with a number.
		wp_localize_script(
			'cbah-acf-admin',
			'CBAH_ACF_I18N',
			array(
				'selectAll'     => __( 'Select all', 'spindle-market-research' ),
				'clearSelection' => __( 'Clear selection', 'spindle-market-research' ),
				'deleteSelected' => __( 'Delete selected', 'spindle-market-research' ),
				/* translators: %d: number of rows. */
				'selectedCount' => __( '%d selected', 'spindle-market-research' ),
				'selectRow'     => __( 'Select row for bulk deletion', 'spindle-market-research' ),
				'confirmOne'    => __( 'Delete 1 selected market-mover row? This cannot be undone.', 'spindle-market-research' ),
				/* translators: %d: number of rows. */
				'confirmMany'   => __( 'Delete %d selected market-mover rows? This cannot be undone.', 'spindle-market-research' ),
				'deleting'      => __( 'Deleting…', 'spindle-market-research' ),
				'deletedOne'    => __( '✓ Deleted 1 row.', 'spindle-market-research' ),
				/* translators: %d: number of rows. */
				'deletedMany'   => __( '✓ Deleted %d rows.', 'spindle-market-research' ),
				'notRemovedOne' => __( '1 row could not be removed automatically; use ACF’s row remove control.', 'spindle-market-research' ),
				/* translators: %d: number of rows. */
				'notRemovedMany' => __( '%d rows could not be removed automatically; use ACF’s row remove control.', 'spindle-market-research' ),
				'importGainers' => __( '📁 Import Gainers CSV', 'spindle-market-research' ),
				'importLosers'  => __( '📁 Import Losers CSV', 'spindle-market-research' ),
				'noField'       => __( 'Unable to find the target ACF field.', 'spindle-market-research' ),
				'noFile'        => __( 'Please select a CSV file.', 'spindle-market-research' ),
				'importedOne'   => __( '✓ Imported 1 item.', 'spindle-market-research' ),
				/* translators: %d: number of items. */
				'importedMany'  => __( '✓ Imported %d items.', 'spindle-market-research' ),
				'skippedOne'    => __( 'Skipped 1 invalid row.', 'spindle-market-research' ),
				/* translators: %d: number of rows. */
				'skippedMany'   => __( 'Skipped %d invalid rows.', 'spindle-market-research' ),
				'readError'     => __( 'Unable to read the CSV file.', 'spindle-market-research' ),
			)
		);

		wp_enqueue_style(
			'cbah-acf-admin',
			CBAH_PLUGIN_URL . 'admin/css/cbah-acf-admin.css',
			array(),
			cbah_asset_version( 'admin/css/cbah-acf-admin.css' )
		);
	}

	public function register_local_field_groups() {
		if ( ! cbah_is_acf_pro_active() || ! function_exists( 'acf_add_local_field_group' ) ) {
			return;
		}

	   // 1. MARKET AGGREGATES
		acf_add_local_field_group( array(
			'key' => 'group_cbah_market_metrics', 'title' => 'Daily Market Core Aggregates',
			'fields' => array(
				array( 'key' => 'field_m_open', 'label' => __( 'NGX Opening Index', 'spindle-market-research' ), 'name' => 'ngx_open', 'type' => 'number' ),
				array( 'key' => 'field_m_close', 'label' => __( 'NGX Closing Index', 'spindle-market-research' ), 'name' => 'ngx_close', 'type' => 'number' ),
				array( 'key' => 'field_m_cap', 'label' => __( 'Market Capitalization', 'spindle-market-research' ), 'name' => 'market_cap', 'type' => 'text', 'instructions' => __( 'e.g. 56 Billion or 56,000,000,000', 'spindle-market-research' ) ),
				array( 'key' => 'field_m_vol', 'label' => __( 'Turnover Volume (M)', 'spindle-market-research' ), 'name' => 'turnover_volume', 'type' => 'text' ),
				array( 'key' => 'field_m_val', 'label' => __( 'Turnover Value (B₦)', 'spindle-market-research' ), 'name' => 'turnover_value', 'type' => 'text' ),
				array( 'key' => 'field_h_1d', 'label' => __( '1D Chart (Comma separated)', 'spindle-market-research' ), 'name' => 'hist_1d', 'type' => 'text' ),
				array( 'key' => 'field_h_5d', 'label' => __( '5D Chart (Comma separated)', 'spindle-market-research' ), 'name' => 'hist_5d', 'type' => 'text' ),
				array( 'key' => 'field_h_1m', 'label' => __( '1M Chart (Comma separated)', 'spindle-market-research' ), 'name' => 'hist_1m', 'type' => 'text' ),
				array( 'key' => 'field_h_ytd', 'label' => __( 'YTD Chart (Comma separated)', 'spindle-market-research' ), 'name' => 'hist_ytd', 'type' => 'text' ),
				array(
					'key' => 'field_m_gainers', 'label' => __( 'Top Gainers', 'spindle-market-research' ), 'name' => 'market_gainers', 'type' => 'repeater', 'layout' => 'table',
					'sub_fields' => array( 
						array( 'key' => 'field_g_tick', 'label' => __( 'Symbol', 'spindle-market-research' ), 'name' => 'ticker', 'type' => 'text' ), 
						array( 'key' => 'field_g_price', 'label' => __( 'Price (₦)', 'spindle-market-research' ), 'name' => 'price', 'type' => 'text' ), 
						array( 'key' => 'field_g_pct', 'label' => __( 'Change (%)', 'spindle-market-research' ), 'name' => 'percentage', 'type' => 'text' ) 
					),
				),
				array(
					'key' => 'field_m_losers', 'label' => __( 'Top Losers', 'spindle-market-research' ), 'name' => 'market_losers', 'type' => 'repeater', 'layout' => 'table',
					'sub_fields' => array( 
						array( 'key' => 'field_l_tick', 'label' => __( 'Symbol', 'spindle-market-research' ), 'name' => 'ticker', 'type' => 'text' ), 
						array( 'key' => 'field_l_price', 'label' => __( 'Price (₦)', 'spindle-market-research' ), 'name' => 'price', 'type' => 'text' ), 
						array( 'key' => 'field_l_pct', 'label' => __( 'Change (%)', 'spindle-market-research' ), 'name' => 'percentage', 'type' => 'text' ) 
					),
				),
				// Historical Fixed Income repeater intentionally hidden from Daily Market editing.
				// Stored fixed_income rows remain untouched and accessible to the migration tool.
				array(
					'key' => 'field_m_summaries', 'label' => __( 'Daily Market Summaries (Files)', 'spindle-market-research' ), 'name' => 'market_summaries', 'type' => 'repeater', 'layout' => 'table',
					'sub_fields' => array( array( 'key' => 'field_ms_date', 'label' => __( 'Date', 'spindle-market-research' ), 'name' => 'date', 'type' => 'date_picker', 'display_format' => 'Y-m-d', 'return_format' => 'Y-m-d' ), array( 'key' => 'field_ms_url', 'label' => __( 'File URL', 'spindle-market-research' ), 'name' => 'url', 'type' => 'url' ) ),
				),
				array(
					'key' => 'field_m_pricelists', 'label' => __( 'Daily Price Lists (Files)', 'spindle-market-research' ), 'name' => 'daily_price_lists', 'type' => 'repeater', 'layout' => 'table',
					'sub_fields' => array( array( 'key' => 'field_pl_date', 'label' => __( 'Date', 'spindle-market-research' ), 'name' => 'date', 'type' => 'date_picker', 'display_format' => 'Y-m-d', 'return_format' => 'Y-m-d' ), array( 'key' => 'field_pl_url', 'label' => __( 'File URL', 'spindle-market-research' ), 'name' => 'url', 'type' => 'url' ) ),
				),
			),
			'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'cbah_market_report' ) ) ),
		));
		
		
		// 2. EQUITY APPRAISALS
		acf_add_local_field_group( array(
			'key' => 'group_cbah_equity_metrics', 'title' => 'Equity Research Details',
			'fields' => array(
				array( 'key' => 'field_e_rating', 'label' => __( 'Strategy', 'spindle-market-research' ), 'name' => 'equity_recommendation', 'type' => 'select', 'choices' => array( 'Buy' => __( 'Buy', 'spindle-market-research' ), 'Hold' => __( 'Hold', 'spindle-market-research' ), 'Sell' => __( 'Sell', 'spindle-market-research' ) ) ),
				array( 'key' => 'field_e_target', 'label' => __( 'Target Price (₦)', 'spindle-market-research' ), 'name' => 'equity_target_price', 'type' => 'text' ),
				array( 'key' => 'field_e_analysis', 'label' => __( 'Company Analysis', 'spindle-market-research' ), 'name' => 'company_analysis', 'type' => 'textarea', 'rows' => 4 ),
				array( 'key' => 'field_e_financial', 'label' => __( 'Financial Performance Notes', 'spindle-market-research' ), 'name' => 'financial_performance', 'type' => 'textarea', 'rows' => 3 ),
				array( 'key' => 'field_e_file', 'label' => __( 'Full Report File URL (PDF)', 'spindle-market-research' ), 'name' => 'report_file_url', 'type' => 'url' ),
			),
			'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'cbah_equity' ) ) ),
		));

		// 3. SECTOR PERFORMANCE

		acf_add_local_field_group( array(
			'key' => 'group_cbah_sector_metrics', 'title' => 'Sector Allocation Metrics',
			'fields' => array(
				array( 'key' => 'field_s_bank', 'label' => __( 'Banking Index (%)', 'spindle-market-research' ), 'name' => 'performance_banking', 'type' => 'number' ),
				array( 'key' => 'field_s_ins', 'label' => __( 'Insurance Index (%)', 'spindle-market-research' ), 'name' => 'performance_insurance', 'type' => 'number' ),
				array( 'key' => 'field_s_ind', 'label' => __( 'Industrial Index (%)', 'spindle-market-research' ), 'name' => 'performance_industrial', 'type' => 'number' ),
				array( 'key' => 'field_s_oil', 'label' => __( 'Oil & Gas Index (%)', 'spindle-market-research' ), 'name' => 'performance_oil_gas', 'type' => 'number' ),
				array( 'key' => 'field_s_fmcg', 'label' => __( 'Consumer Goods Index (%)', 'spindle-market-research' ), 'name' => 'performance_consumer_goods', 'type' => 'number' ),
				
				// NEW: Global Sector Report Download
				array( 'key' => 'field_s_main_url', 'label' => __( 'Main Sector Report File (PDF URL)', 'spindle-market-research' ), 'name' => 'main_sector_report_url', 'type' => 'url', 'instructions' => __( 'Optional: Paste the main report link here instead of inside the text editor for cleaner formatting.', 'spindle-market-research' ) ),

				array(
					'key' => 'field_sector_repeater', 
					'label' => __( 'Sector-by-Sector Breakdown Reports', 'spindle-market-research' ), 
					'name' => 'sector_breakdown_reports', 
					'type' => 'repeater', 
					'layout' => 'block', 
					'button_label' => __( 'Add Sector Report', 'spindle-market-research' ),
					'collapsed' => 'field_srep_name', 
					'sub_fields' => array(
						array( 'key' => 'field_srep_name', 'label' => __( 'Sector Name', 'spindle-market-research' ), 'name' => 'sector_name', 'type' => 'select', 'choices' => array( 'Banking' => __( 'Banking', 'spindle-market-research' ), 'Insurance' => __( 'Insurance', 'spindle-market-research' ), 'Industrial' => __( 'Industrial', 'spindle-market-research' ), 'Oil & Gas' => __( 'Oil & Gas', 'spindle-market-research' ), 'Consumer Goods' => __( 'Consumer Goods', 'spindle-market-research' ) ) ),
						array( 'key' => 'field_srep_rec', 'label' => __( 'Recommendation', 'spindle-market-research' ), 'name' => 'recommendation', 'type' => 'select', 'choices' => array( 'Overweight' => __( 'Overweight', 'spindle-market-research' ), 'Neutral' => __( 'Neutral', 'spindle-market-research' ), 'Underweight' => __( 'Underweight', 'spindle-market-research' ) ) ),
						array( 'key' => 'field_srep_drivers', 'label' => __( 'Growth Drivers', 'spindle-market-research' ), 'name' => 'growth_drivers', 'type' => 'textarea', 'rows' => 3 ),
						array( 'key' => 'field_srep_outlook', 'label' => __( 'Sector Outlook', 'spindle-market-research' ), 'name' => 'sector_outlook', 'type' => 'wysiwyg', 'media_upload' => 0 ),
						array( 'key' => 'field_srep_pdf', 'label' => __( 'Downloadable Report (PDF URL)', 'spindle-market-research' ), 'name' => 'sector_pdf', 'type' => 'url' ),
					)
				),
			),
			'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'cbah_sector' ) ) ),
		));

		// 4. MACRO INDICATORS
		acf_add_local_field_group( array(
			'key' => 'group_cbah_macro_metrics', 'title' => 'Macroeconomic Environment',
			'fields' => array(
				array( 'key' => 'field_mac_inf', 'label' => __( 'Headline Inflation (%)', 'spindle-market-research' ), 'name' => 'macro_inflation', 'type' => 'text' ),
				array( 'key' => 'field_mac_int', 'label' => __( 'Interest Rate (MPR) (%)', 'spindle-market-research' ), 'name' => 'macro_interest_rate', 'type' => 'text' ),
				array( 'key' => 'field_mac_crude', 'label' => __( 'Brent Crude Oil Price ($/bbl)', 'spindle-market-research' ), 'name' => 'macro_crude_oil', 'type' => 'text' ),
				
				array(
					'key' => 'field_mac_forex', 'label' => __( 'Foreign Exchange Rates', 'spindle-market-research' ), 'name' => 'macro_forex_rates', 'type' => 'repeater', 'layout' => 'table', 'button_label' => __( 'Add Currency Pair', 'spindle-market-research' ),
					'sub_fields' => array( 
						array( 'key' => 'field_mac_fx_pair', 'label' => __( 'Currency Pair', 'spindle-market-research' ), 'name' => 'pair', 'type' => 'select', 'choices' => CBAH_Currency_Pairs::get_choices(), 'allow_null' => 1, 'ui' => 1, 'allow_custom' => 1 ), 
						array( 'key' => 'field_mac_fx_rate', 'label' => __( 'Rate (₦)', 'spindle-market-research' ), 'name' => 'rate', 'type' => 'text' ) 
					),
				),
				
				array( 'key' => 'field_mac_gov', 'label' => __( 'Government Policies & Overview', 'spindle-market-research' ), 'name' => 'government_policies', 'type' => 'textarea', 'rows' => 4 ),
				array( 'key' => 'field_mac_url', 'label' => __( 'Macro Report File URL (PDF)', 'spindle-market-research' ), 'name' => 'macro_report_url', 'type' => 'url', 'instructions' => __( 'Link to the full macroeconomic PDF document.', 'spindle-market-research' ) ),
			),
			'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'cbah_macro' ) ) ),
		));

		// 5. CORPORATE RESULTS
		acf_add_local_field_group( array(
			'key' => 'group_cbah_corporate', 'title' => 'Corporate Result Details',
			'fields' => array(
				array( 'key' => 'field_cr_ticker', 'label' => __( 'Company Ticker', 'spindle-market-research' ), 'name' => 'corp_ticker', 'type' => 'text' ),
				array( 'key' => 'field_cr_period', 'label' => __( 'Financial Period (e.g. Q1 2026)', 'spindle-market-research' ), 'name' => 'corp_period', 'type' => 'text' ),
				array( 'key' => 'field_cr_url', 'label' => __( 'Result Document URL (PDF)', 'spindle-market-research' ), 'name' => 'corp_url', 'type' => 'url' ),
			),
			'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'cbah_corporate' ) ) ),
		));

		// 6. DIVIDEND TRACKER
		acf_add_local_field_group( array(
			'key' => 'group_cbah_dividend', 'title' => 'Dividend Information',
			'fields' => array(
				array( 'key' => 'field_div_ticker', 'label' => __( 'Company Ticker', 'spindle-market-research' ), 'name' => 'div_ticker', 'type' => 'text' ),
				array( 'key' => 'field_div_amount', 'label' => __( 'Dividend Amount (₦)', 'spindle-market-research' ), 'name' => 'div_amount', 'type' => 'text' ),
				array( 'key' => 'field_div_closure', 'label' => __( 'Closure Date', 'spindle-market-research' ), 'name' => 'div_closure', 'type' => 'date_picker', 'display_format' => 'Y-m-d', 'return_format' => 'Y-m-d' ),
				array( 'key' => 'field_div_payment', 'label' => __( 'Payment Date', 'spindle-market-research' ), 'name' => 'div_payment', 'type' => 'date_picker', 'display_format' => 'Y-m-d', 'return_format' => 'Y-m-d' ),
			),
			'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'cbah_dividend' ) ) ),
		));

		// 7. FIXED INCOME INSTRUMENTS (one post per Bond/Bill instrument)
		//
		// Each instrument is now its own post, instead of a repeater row
		// nested inside a single Daily Market Report post. This lets the
		// dashboard query the most recently added instruments directly,
		// regardless of how many were entered on any one report.
		acf_add_local_field_group( array(
			'key' => 'group_cbah_fixed_income', 'title' => 'Fixed Income Instrument Details',
			'fields' => array(
				array( 'key' => 'field_fio_type', 'label' => __( 'Type', 'spindle-market-research' ), 'name' => 'fi_type', 'type' => 'select', 'choices' => array( 'Bonds' => __( 'Bonds', 'spindle-market-research' ), 'Bills' => __( 'Bills', 'spindle-market-research' ) ) ),
				array( 'key' => 'field_fio_tenor', 'label' => __( 'Instrument Name', 'spindle-market-research' ), 'name' => 'tenor', 'type' => 'text' ),
				array( 'key' => 'field_fio_link', 'label' => __( 'Action URL', 'spindle-market-research' ), 'name' => 'action_link', 'type' => 'url' ),
			),
			'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'cbah_fixed_income' ) ) ),
		));
	}
}
