<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Reports admin controller.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Reports_Controller
 */
class NXTAF_Reports_Controller {

	/**
	 * Report service.
	 *
	 * @var NXTAF_Report_Service
	 */
	protected $report_service;

	/**
	 * Assets manager.
	 *
	 * @var NXTAF_Assets
	 */
	protected $assets;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Report_Service $report_service Report service.
	 * @param NXTAF_Assets         $assets Assets manager.
	 */
	public function __construct( $report_service, $assets ) {
		$this->report_service = $report_service;
		$this->assets         = $assets;
	}

	/**
	 * Register controller hooks.
	 *
	 * @param NXTAF_Loader $loader Loader instance.
	 * @return void
	 */
	public function register( $loader ) {
		$loader->add_action( 'admin_enqueue_scripts', $this, 'enqueue_assets', 20 );
	}

	/**
	 * Enqueue report assets only on the Reports screen.
	 *
	 * @param string $hook_suffix Hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix = '' ) {
		if ( ! $this->is_reports_screen() ) {
			return;
		}

		$this->assets->enqueue_admin_reports_assets();
	}

	/**
	 * Render the Reports module page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( NXTAF_Config::get_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to view affiliate reports.', 'nxt-affiliate' ) );
		}

		if ( isset( $_GET['nxtaf_reports_filter'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is verified explicitly below.
			$nonce = isset( $_GET['nxtaf_reports_nonce'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['nxtaf_reports_nonce'] ) ) : '';

			if ( ! wp_verify_nonce( $nonce, 'nxtaf_filter_reports' ) ) {
				wp_die( esc_html__( 'Invalid reports filter request.', 'nxt-affiliate' ) );
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter values are sanitized in the report service.
		$filters = $this->report_service->prepare_filters( $_GET );
		$report  = $this->report_service->get_active_tab_report( isset( $filters['tab'] ) ? (string) $filters['tab'] : 'overview', $filters );

		NXTAF_Reports_Page::render(
			array(
				'page_slug'      => NXTAF_Config::get_reports_page_slug(),
				'page_title'     => __( 'Reports', 'nxt-affiliate' ),
				'active_tab'     => isset( $filters['tab'] ) ? (string) $filters['tab'] : 'overview',
				'tabs'           => NXTAF_Config::get_report_tabs(),
				'filters'        => $filters,
				'filter_options' => $this->report_service->get_filter_options( isset( $filters['tab'] ) ? (string) $filters['tab'] : 'overview' ),
				'report'         => $report,
			)
		);
	}

	/**
	 * Determine whether the current admin screen is the Reports module.
	 *
	 * @return bool
	 */
	protected function is_reports_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection from the admin page query string.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';

		return NXTAF_Config::get_reports_page_slug() === $page;
	}
}
