<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class CBAH_Public_View {

	/**
	 * Provides paginated rows for the list tabs.
	 *
	 * @var CBAH_List_Tabs
	 */
	private $list_tabs;
	private $analytics;
	private $live_metrics;
	private $widgets;

	/**
	 * @param CBAH_List_Tabs|null $list_tabs List-tab service (created when omitted).
	 */
	public function __construct( $list_tabs = null ) {
		$this->list_tabs = $list_tabs ? $list_tabs : new CBAH_List_Tabs();
		$this->analytics = new CBAH_Market_Analytics();
		$this->live_metrics = new CBAH_Live_Metrics( $this->analytics );
		$this->widgets = new CBAH_Public_Widgets( $this->analytics );

		// Enqueue the component stylesheet in wp_head whenever a supported shortcode
		// exists on the current page. This prevents the unstyled-content flash that
		// can occur when assets are first enqueued from shortcode rendering.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_public_styles_early' ), 20 );
	}

	/**
	 * Enqueue only the scoped component stylesheet early enough to avoid FOUC.
	 * Google Fonts and scripts remain conditional on actual shortcode rendering.
	 *
	 * @return void
	 */
	public function enqueue_public_styles_early() {
		if ( ! $this->page_contains_public_shortcode() ) {
			return;
		}

		CBAH_Public_Assets::enqueue_component_styles();

		// Load the selected Google Fonts and CSS variables at the same early stage
		// so typography is also applied before the page content first paints.
		CBAH_Settings::enqueue_frontend_fonts();
		CBAH_Settings::add_frontend_typography_variables( 'cbah-frontend-style' );

		$post = get_queried_object();
		$content = ( $post instanceof WP_Post ) ? (string) $post->post_content : '';

		// Load the ticker controller early when the ticker shortcode is present.
		// The controller itself is scoped to .cbah-price-ticker, so unrelated
		// site JavaScript is not affected.
		$ticker_present = false !== strpos( $content, '[market_research_price_ticker' );
		if ( $post instanceof WP_Post ) {
			$elementor_data = (string) get_post_meta( $post->ID, '_elementor_data', true );
			$ticker_present = $ticker_present || false !== strpos( $elementor_data, '[market_research_price_ticker' );
		}
		if ( $ticker_present ) {
			wp_enqueue_script(
				'cbah-ticker',
				CBAH_PLUGIN_URL . 'public/js/cbah-ticker.js',
				array(),
				cbah_asset_version( 'public/js/cbah-ticker.js' ),
				true
			);
		}
	}

	private function page_contains_public_shortcode() {
		if ( is_admin() ) {
			return false;
		}

		$shortcodes = array(
			'[market_research_dashboard',
			'[market_research_home_snapshot',
			'[market_research_price_ticker',
		);

		$post = get_queried_object();
		$content = ( $post instanceof WP_Post ) ? (string) $post->post_content : '';
		foreach ( $shortcodes as $shortcode ) {
			if ( false !== strpos( $content, $shortcode ) ) {
				return true;
			}
		}

		// Elementor stores shortcode widgets in serialized JSON. Only inspect the
		// current post's builder data; no global frontend assets are loaded.
		if ( $post instanceof WP_Post ) {
			$elementor_data = (string) get_post_meta( $post->ID, '_elementor_data', true );
			foreach ( $shortcodes as $shortcode ) {
				if ( false !== strpos( $elementor_data, $shortcode ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Enqueue the public styles used by the market snapshot and ticker.
	 * These shortcodes can be used independently of the full dashboard.
	 *
	 * @return void
	 */
	private function enqueue_public_styles() {
		CBAH_Public_Assets::enqueue_component_styles();

		CBAH_Settings::enqueue_frontend_fonts();
		CBAH_Settings::add_frontend_typography_variables( 'cbah-frontend-style' );
	}

	/**
	 * Enqueue the complete dashboard assets.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		// Chart.js is bundled locally so the plugin does not depend on a third-party CDN.
		wp_enqueue_script(
			'cbah-chartjs',
			CBAH_PLUGIN_URL . 'vendor/chartjs/chart.umd.min.js',
			array(),
			'4.5.1',
			true
		);

		// TradingView's tv.js is deliberately not enqueued here. When the public
		// chart is enabled, cbah-public.js loads it only after a visitor opens the
		// Market Data Search tab (see 'tradingViewUrl' below), so no visitor contacts
		// TradingView merely by viewing the dashboard.
		wp_enqueue_script(
			'cbah-public',
			CBAH_PLUGIN_URL . 'public/js/cbah-public.js',
			array( 'cbah-chartjs' ),
			cbah_asset_version( 'public/js/cbah-public.js' ),
			true
		);

		wp_enqueue_script(
			'cbah-ticker',
			CBAH_PLUGIN_URL . 'public/js/cbah-ticker.js',
			array(),
			cbah_asset_version( 'public/js/cbah-ticker.js' ),
			true
		);

		$this->enqueue_public_styles();

		wp_enqueue_style(
			'cbah-dashboard-style',
			CBAH_PLUGIN_URL . 'public/css/cbah-dashboard.css',
			array( 'cbah-frontend-style' ),
			cbah_asset_version( 'public/css/cbah-dashboard.css' )
		);
	}

	public function render_dashboard() {
		// Enqueue dashboard assets only when this shortcode is actually rendered.
		// This is required for the separated frontend controller to run and keeps
		// the plugin from loading dashboard assets site-wide.
		$this->enqueue_assets();

		ob_start();
		$data = $this->analytics->get_latest_analytics_matrix();
		// Prepare tab queries and paging outside the presentation template.
		$cbah_analytics    = $this->analytics;
		$cbah_settings     = CBAH_Settings::get_settings();
		$cbah_tv_enabled   = ! empty( $cbah_settings['public_tradingview'] );
		$cbah_list_pages   = array();
		$cbah_list_pagers  = array();
		foreach ( array( 'reports', 'sector', 'macro', 'pricelists', 'summaries', 'fixed', 'corporate', 'dividend' ) as $cbah_tab ) {
			$cbah_list_pages[ $cbah_tab ]  = $this->list_tabs->get_list_page( $cbah_tab, 1, 'all' );
			$cbah_list_pagers[ $cbah_tab ] = $this->list_tabs->render_pager( $cbah_tab, $cbah_list_pages[ $cbah_tab ] );
		}


		// Pass dynamic data to the separated frontend controller without embedding PHP in JavaScript.
		wp_add_inline_script(
			'cbah-public',
			'window.CBAH_PUBLIC_DATA = ' . wp_json_encode(
				array(
					'restUrl'         => esc_url_raw( rest_url( 'spindle-market-research/v1/live-metrics' ) ),
					'listUrl'         => esc_url_raw( rest_url( 'spindle-market-research/v1/list' ) ),
					'detailUrl'       => esc_url_raw( rest_url( 'spindle-market-research/v1/detail' ) ),
					// Static JSON offload: read directly by the webserver when
					// present, bypassing PHP/WordPress entirely. The frontend
					// falls back to restUrl above whenever this isn't available
					// or hasn't been generated yet (e.g. a brand new install).
					'staticMetricsUrl' => esc_url_raw( $this->live_metrics->get_live_metrics_static_file_url() ),
					// Empty when the administrator has turned the public TradingView chart off.
					'tradingViewUrl'   => $cbah_tv_enabled ? esc_url_raw( 'https://s3.tradingview.com/tv.js' ) : '',
					// Strings used by cbah-public.js, translated here so the script stays static.
					'i18n'             => array(
						'chartUnavailable' => __( 'The price chart could not be loaded. Please check your connection or content blocker and try again.', 'spindle-market-research' ),
						'activeSymbol'     => __( 'Active Symbol', 'spindle-market-research' ),
						'noData'           => __( 'No Data', 'spindle-market-research' ),
						'sectorBanking'       => __( 'Banking', 'spindle-market-research' ),
						'sectorInsurance'     => __( 'Insurance', 'spindle-market-research' ),
						'sectorIndustrial'    => __( 'Industrial', 'spindle-market-research' ),
						'sectorOilGas'        => __( 'Oil & Gas', 'spindle-market-research' ),
						'sectorConsumerGoods' => __( 'Consumer Goods', 'spindle-market-research' ),
						'noSectors'        => __( 'No sector breakdowns provided for this report.', 'spindle-market-research' ),
						'newer'            => __( '‹ Newer', 'spindle-market-research' ),
						'older'            => __( 'Older ›', 'spindle-market-research' ),
						/* translators: 1: current page number, 2: total number of pages, 3: total number of items. */
						'pageInfo'         => __( 'Page %1$d of %2$d · %3$d items', 'spindle-market-research' ),
					),
					'chartData' => array(
						'hist' => array(
							'1d'  => $data['hist_1d'],
							'5d'  => $data['hist_5d'],
							'1m'  => $data['hist_1m'],
							'ytd' => $data['hist_ytd'],
						),
						'sectors' => array(
							'banking'        => (float) $data['s_banking'],
							'insurance'      => (float) $data['s_insurance'],
							'industrial'     => (float) $data['s_industrial'],
							'oil'            => (float) $data['s_oil'],
							'consumer_goods' => (float) $data['s_fmcg'],
						),
						'turnover' => array(
							'volume' => (float) $data['vol'],
							'value'  => (float) $data['val'],
						),
					),
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);
		require CBAH_PLUGIN_PATH . 'views/public-dashboard.php';
		return ob_get_clean();
	}




	/** Maintain the historical formatter interface for existing views. */
	public function format_market_number( $value ) { return $this->analytics->format_market_number( $value ); }
	/** Backwards-compatible public REST registration delegation. */
	public function register_rest_routes() { return $this->live_metrics->register_rest_routes(); }
	public function get_live_metrics_schema() { return $this->live_metrics->get_live_metrics_schema(); }
	public function invalidate_live_metrics_cache( $post_id ) { return $this->live_metrics->invalidate_live_metrics_cache( $post_id ); }
	public function invalidate_live_metrics_cache_before_delete( $post_id ) { return $this->live_metrics->invalidate_live_metrics_cache_before_delete( $post_id ); }
	public function handle_rest_live_metrics() { return $this->live_metrics->handle_rest_live_metrics(); }
	public function handle_ajax_data_request() { return $this->live_metrics->handle_ajax_data_request(); }
	/** Existing shortcode callbacks remain stable; widgets own data and HTML. */
	public function render_homepage_snapshot() { return $this->widgets->render_homepage_snapshot(); }
	public function render_market_ticker() { return $this->widgets->render_market_ticker(); }
}
