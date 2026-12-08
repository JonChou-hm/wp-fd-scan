<?php
/**
 * Homepage snapshot and market ticker shortcodes.
 *
 * Data preparation lives here; markup lives in views/public-snapshot.php and
 * views/public-ticker.php.
 *
 * @package SpindleMarketResearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CBAH_Public_Widgets {

	/** @var CBAH_Market_Analytics */
	private $analytics;

	public function __construct( CBAH_Market_Analytics $analytics ) {
		$this->analytics = $analytics;
	}

	private function enqueue_public_styles() {
		CBAH_Public_Assets::enqueue_component_styles();
		CBAH_Settings::enqueue_frontend_fonts();
		CBAH_Settings::add_frontend_typography_variables( 'cbah-frontend-style' );
	}

	/**
	 * Removes any +, - or % so a value can be shown with the sign its list implies.
	 */
	private function unsigned_percentage( $value ) {
		$clean = CBAH_Market_Analytics::unsigned_percentage( $value );

		return '' === $clean ? '0' : $clean;
	}

	/**
	 * Top gainer / loser row for the snapshot, or a neutral placeholder.
	 */
	private function get_top_mover( array $rows ) {
		$rows = $this->analytics->rank_market_movers( $rows, 1 );
		$top  = ! empty( $rows ) ? $rows[0] : array( 'ticker' => '-', 'percentage' => '0', 'price' => '0.00' );

		return array(
			'ticker'     => isset( $top['ticker'] ) ? (string) $top['ticker'] : '-',
			'price'      => ! empty( $top['price'] ) ? ' ₦' . $top['price'] : '',
			'percentage' => $this->unsigned_percentage( isset( $top['percentage'] ) ? $top['percentage'] : '0' ),
		);
	}

	/**
	 * Everything the snapshot view needs.
	 *
	 * @param int $report_id Latest Daily Market Report ID.
	 * @return array
	 */
	private function get_snapshot_data( $report_id ) {
		$open  = (float) cbah_get_field( 'ngx_open', $report_id );
		$close = (float) cbah_get_field( 'ngx_close', $report_id );
		$diff  = $close - $open;
		$pct   = ( $open > 0 ) ? ( $diff / $open ) * 100 : 0;

		$movers = $this->analytics->get_latest_market_movers();

		$raw_volume = trim( (string) cbah_get_field( 'turnover_volume', $report_id ) );
		$raw_value  = trim( (string) cbah_get_field( 'turnover_value', $report_id ) );
		$raw_cap    = trim( (string) cbah_get_field( 'market_cap', $report_id ) );

		$metrics = array();
		if ( '' !== $raw_volume ) {
			$metrics[] = array( 'label' => __( 'Volume', 'spindle-market-research' ), 'value' => $this->analytics->format_market_number( $raw_volume ) );
		}
		if ( '' !== $raw_value ) {
			$metrics[] = array( 'label' => __( 'Value', 'spindle-market-research' ), 'value' => '₦' . $this->analytics->format_market_number( $raw_value ) );
		}
		if ( '' !== $raw_cap ) {
			if ( is_numeric( str_replace( ',', '', $raw_cap ) ) ) {
				$cap = '₦' . $this->analytics->format_market_number( $raw_cap );
			} else {
				$cap = ( false === stripos( $raw_cap, '₦' ) && false === stripos( $raw_cap, '$' ) ) ? '₦' . $raw_cap : $raw_cap;
			}
			$metrics[] = array( 'label' => __( 'Cap', 'spindle-market-research' ), 'value' => $cap );
		}

		$is_home = is_front_page() || is_home();

		return array(
			'report_date'    => get_the_date( 'M d, Y • g:i a', $report_id ),
			'close'          => $close,
			'change_pct'     => abs( $pct ),
			'asi_icon'       => ( $diff >= 0 ) ? 'dashicons-arrow-up-alt2' : 'dashicons-arrow-down-alt2',
			'asi_color'      => ( $diff >= 0 ) ? 'cbah-txt-green' : 'cbah-txt-red',
			'gainer'         => $this->get_top_mover( $movers['gainers'] ),
			'loser'          => $this->get_top_mover( $movers['losers'] ),
			'metrics'        => $metrics,
			'has_market_cap' => '' !== $raw_cap,
			'context'        => $is_home ? 'cbah-snapshot-home' : 'cbah-snapshot-page',
			'date_class'     => $is_home ? 'cbah-marketdata-date-home' : 'cbah-marketdata-date-page',
		);
	}

	/**
	 * [market_research_home_snapshot]
	 */
	public function render_homepage_snapshot() {
		$this->enqueue_public_styles();

		$report_id = $this->analytics->get_latest_market_report_id();
		if ( ! $report_id ) {
			return '<p>' . esc_html__( 'No market data available.', 'spindle-market-research' ) . '</p>';
		}

		$snapshot = $this->get_snapshot_data( $report_id );

		ob_start();
		require CBAH_PLUGIN_PATH . 'views/public-snapshot.php';
		return ob_get_clean();
	}

	/**
	 * Ticker entries: index first, then every gainer, then every loser.
	 *
	 * @param int $report_id Latest Daily Market Report ID.
	 * @return array<int,array{text:string,class:string,change:string}>
	 */
	private function get_ticker_items( $report_id ) {
		$open  = (float) cbah_get_field( 'ngx_open', $report_id );
		$close = (float) cbah_get_field( 'ngx_close', $report_id );
		$diff  = $close - $open;
		$pct   = ( $open > 0 ) ? ( $diff / $open ) * 100 : 0;

		$items = array(
			array(
				'text'   => __( 'NGX ASI:', 'spindle-market-research' ) . ' ' . number_format( $close, 2 ),
				'class'  => ( $diff >= 0 ) ? 'cbah-txt-green' : 'cbah-txt-red',
				'change' => ( ( $diff >= 0 ) ? '▲ ' : '▼ ' ) . number_format( abs( $pct ), 2 ) . '%',
			),
		);

		$movers = $this->analytics->get_latest_market_movers();
		$groups = array(
			array( $movers['gainers'], 'cbah-txt-green', '▲ +' ),
			array( $movers['losers'], 'cbah-txt-red', '▼ -' ),
		);
		foreach ( $groups as $group ) {
			foreach ( $this->analytics->rank_market_movers( $group[0] ) as $row ) {
				$items[] = array(
					'text'   => ( isset( $row['ticker'] ) ? (string) $row['ticker'] : '' ) . ( ! empty( $row['price'] ) ? ' ₦' . $row['price'] : '' ),
					'class'  => $group[1],
					'change' => $group[2] . $this->unsigned_percentage( isset( $row['percentage'] ) ? $row['percentage'] : '0' ) . '%',
				);
			}
		}

		return $items;
	}

	/**
	 * [market_research_price_ticker]
	 */
	public function render_market_ticker() {
		$this->enqueue_public_styles();

		wp_enqueue_script( 'cbah-ticker', CBAH_PLUGIN_URL . 'public/js/cbah-ticker.js', array(), cbah_asset_version( 'public/js/cbah-ticker.js' ), true );

		$report_id = $this->analytics->get_latest_market_report_id();
		if ( ! $report_id ) {
			return '';
		}

		$settings     = CBAH_Settings::get_settings();
		$ticker_speed = isset( $settings['ticker_speed'] ) ? (int) $settings['ticker_speed'] : 60;
		$report_date  = get_the_date( 'M d, Y • g:i a', $report_id );
		$ticker_items = $this->get_ticker_items( $report_id );

		ob_start();
		require CBAH_PLUGIN_PATH . 'views/public-ticker.php';
		return ob_get_clean();
	}
}
