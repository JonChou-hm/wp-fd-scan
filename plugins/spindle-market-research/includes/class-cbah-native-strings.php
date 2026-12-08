<?php
/**
 * Translatable display strings for the built-in (native) editor.
 *
 * The field definitions in cbah-native-schema.php are static English text that is
 * also used as stable lookup keys, so they are translated here at render time.
 * Every string is a plain literal inside __() so translation tools can find it.
 * The map is built on first use, which only ever happens while an admin screen is
 * being rendered (after `init`), never while the plugin is loading.
 *
 * @package SpindleMarketResearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CBAH_Native_Strings {

	/**
	 * Cached English => translated map.
	 *
	 * @var array<string,string>|null
	 */
	private static $map = null;

	/**
	 * Returns the translation of a schema string, or the string itself when it is
	 * not one of the known schema strings (for example a developer-added field).
	 *
	 * @param string $text English text from the field schema.
	 * @return string
	 */
	public static function translate( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}
		if ( null === self::$map ) {
			self::$map = self::build_map();
		}

		return isset( self::$map[ $text ] ) ? self::$map[ $text ] : $text;
	}

	/**
	 * @return array<string,string>
	 */
	private static function build_map() {
		return array(
			'NGX Opening Index' => __( 'NGX Opening Index', 'spindle-market-research' ),
			'NGX Closing Index' => __( 'NGX Closing Index', 'spindle-market-research' ),
			'Market Capitalization' => __( 'Market Capitalization', 'spindle-market-research' ),
			'Turnover Volume (M)' => __( 'Turnover Volume (M)', 'spindle-market-research' ),
			'Turnover Value (B₦)' => __( 'Turnover Value (B₦)', 'spindle-market-research' ),
			'1D Chart (Comma separated)' => __( '1D Chart (Comma separated)', 'spindle-market-research' ),
			'5D Chart (Comma separated)' => __( '5D Chart (Comma separated)', 'spindle-market-research' ),
			'1M Chart (Comma separated)' => __( '1M Chart (Comma separated)', 'spindle-market-research' ),
			'YTD Chart (Comma separated)' => __( 'YTD Chart (Comma separated)', 'spindle-market-research' ),
			'Top Gainers' => __( 'Top Gainers', 'spindle-market-research' ),
			'Symbol' => __( 'Symbol', 'spindle-market-research' ),
			'Price (₦)' => __( 'Price (₦)', 'spindle-market-research' ),
			'Change (%)' => __( 'Change (%)', 'spindle-market-research' ),
			'Top Losers' => __( 'Top Losers', 'spindle-market-research' ),
			'Fixed Income' => __( 'Fixed Income', 'spindle-market-research' ),
			'Type' => __( 'Type', 'spindle-market-research' ),
			'Instrument Name' => __( 'Instrument Name', 'spindle-market-research' ),
			'Action URL' => __( 'Action URL', 'spindle-market-research' ),
			'Legacy Sync ID' => __( 'Legacy Sync ID', 'spindle-market-research' ),
			'Daily Market Summaries (Files)' => __( 'Daily Market Summaries (Files)', 'spindle-market-research' ),
			'Date' => __( 'Date', 'spindle-market-research' ),
			'File URL' => __( 'File URL', 'spindle-market-research' ),
			'Daily Price Lists (Files)' => __( 'Daily Price Lists (Files)', 'spindle-market-research' ),
			'Strategy' => __( 'Strategy', 'spindle-market-research' ),
			'Target Price (₦)' => __( 'Target Price (₦)', 'spindle-market-research' ),
			'Company Analysis' => __( 'Company Analysis', 'spindle-market-research' ),
			'Financial Performance Notes' => __( 'Financial Performance Notes', 'spindle-market-research' ),
			'Full Report File URL (PDF)' => __( 'Full Report File URL (PDF)', 'spindle-market-research' ),
			'Banking Index (%)' => __( 'Banking Index (%)', 'spindle-market-research' ),
			'Insurance Index (%)' => __( 'Insurance Index (%)', 'spindle-market-research' ),
			'Industrial Index (%)' => __( 'Industrial Index (%)', 'spindle-market-research' ),
			'Oil & Gas Index (%)' => __( 'Oil & Gas Index (%)', 'spindle-market-research' ),
			'Consumer Goods Index (%)' => __( 'Consumer Goods Index (%)', 'spindle-market-research' ),
			'Main Sector Report File (PDF URL)' => __( 'Main Sector Report File (PDF URL)', 'spindle-market-research' ),
			'Sector-by-Sector Breakdown Reports' => __( 'Sector-by-Sector Breakdown Reports', 'spindle-market-research' ),
			'Sector Name' => __( 'Sector Name', 'spindle-market-research' ),
			'Recommendation' => __( 'Recommendation', 'spindle-market-research' ),
			'Growth Drivers' => __( 'Growth Drivers', 'spindle-market-research' ),
			'Sector Outlook' => __( 'Sector Outlook', 'spindle-market-research' ),
			'Downloadable Report (PDF URL)' => __( 'Downloadable Report (PDF URL)', 'spindle-market-research' ),
			'Headline Inflation (%)' => __( 'Headline Inflation (%)', 'spindle-market-research' ),
			'Interest Rate (MPR) (%)' => __( 'Interest Rate (MPR) (%)', 'spindle-market-research' ),
			'Brent Crude Oil Price ($/bbl)' => __( 'Brent Crude Oil Price ($/bbl)', 'spindle-market-research' ),
			'Foreign Exchange Rates' => __( 'Foreign Exchange Rates', 'spindle-market-research' ),
			'Currency Pair' => __( 'Currency Pair', 'spindle-market-research' ),
			'Rate (₦)' => __( 'Rate (₦)', 'spindle-market-research' ),
			'Government Policies & Overview' => __( 'Government Policies & Overview', 'spindle-market-research' ),
			'Macro Report File URL (PDF)' => __( 'Macro Report File URL (PDF)', 'spindle-market-research' ),
			'Company Ticker' => __( 'Company Ticker', 'spindle-market-research' ),
			'Financial Period (e.g. Q1 2026)' => __( 'Financial Period (e.g. Q1 2026)', 'spindle-market-research' ),
			'Result Document URL (PDF)' => __( 'Result Document URL (PDF)', 'spindle-market-research' ),
			'Dividend Amount (₦)' => __( 'Dividend Amount (₦)', 'spindle-market-research' ),
			'Closure Date' => __( 'Closure Date', 'spindle-market-research' ),
			'Payment Date' => __( 'Payment Date', 'spindle-market-research' ),
			'e.g. 56 Billion or 56,000,000,000' => __( 'e.g. 56 Billion or 56,000,000,000', 'spindle-market-research' ),
			'Optional: Paste the main report link here instead of inside the text editor for cleaner formatting.' => __( 'Optional: Paste the main report link here instead of inside the text editor for cleaner formatting.', 'spindle-market-research' ),
			'Link to the full macroeconomic PDF document.' => __( 'Link to the full macroeconomic PDF document.', 'spindle-market-research' ),
			'Select a currency pair' => __( 'Select a currency pair', 'spindle-market-research' ),
			'Bonds' => __( 'Bonds', 'spindle-market-research' ),
			'Bills' => __( 'Bills', 'spindle-market-research' ),
			'Buy' => __( 'Buy', 'spindle-market-research' ),
			'Hold' => __( 'Hold', 'spindle-market-research' ),
			'Sell' => __( 'Sell', 'spindle-market-research' ),
			'Banking' => __( 'Banking', 'spindle-market-research' ),
			'Insurance' => __( 'Insurance', 'spindle-market-research' ),
			'Industrial' => __( 'Industrial', 'spindle-market-research' ),
			'Oil & Gas' => __( 'Oil & Gas', 'spindle-market-research' ),
			'Consumer Goods' => __( 'Consumer Goods', 'spindle-market-research' ),
			'Overweight' => __( 'Overweight', 'spindle-market-research' ),
			'Neutral' => __( 'Neutral', 'spindle-market-research' ),
			'Underweight' => __( 'Underweight', 'spindle-market-research' ),
		);
	}
}
