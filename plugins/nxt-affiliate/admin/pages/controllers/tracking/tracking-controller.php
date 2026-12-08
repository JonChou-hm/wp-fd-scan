<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Tracking admin controller.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Tracking_Controller
 */
class NXTAF_Tracking_Controller {

	/**
	 * Tracking service.
	 *
	 * @var NXTAF_Tracking_Service
	 */
	protected $tracking_service;

	/**
	 * Assets manager.
	 *
	 * @var NXTAF_Assets
	 */
	protected $assets;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Tracking_Service $tracking_service Tracking service.
	 * @param NXTAF_Assets           $assets Assets manager.
	 */
	public function __construct( $tracking_service, $assets ) {
		$this->tracking_service = $tracking_service;
		$this->assets           = $assets;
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
	 * Enqueue tracking assets only on the Tracking screen.
	 *
	 * @param string $hook_suffix Hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix = '' ) {
		unset( $hook_suffix );

		if ( ! $this->is_tracking_screen() ) {
			return;
		}

		$this->assets->enqueue_admin_tracking_assets();
	}

	/**
	 * Render the Tracking module page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( NXTAF_Config::get_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage affiliate tracking.', 'nxt-affiliate' ) );
		}

		$action      = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( (string) $_GET['action'] ) ) : '';
		$tracking_id = isset( $_GET['tracking_id'] ) ? absint( wp_unslash( $_GET['tracking_id'] ) ) : 0;

		if ( 'view' === $action && $tracking_id > 0 ) {
			$this->render_view_page( $tracking_id );
			return;
		}

		$this->render_list_page();
	}

	/**
	 * Render the Tracking list page.
	 *
	 * @return void
	 */
	protected function render_list_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list filters do not change state.
		$query_args      = $this->tracking_service->prepare_list_query_args( $_GET );
		$list_data       = $this->tracking_service->get_trackings( $query_args );
		$visible_columns = $this->tracking_service->get_column_preferences( get_current_user_id() );
		$active_tab      = isset( $query_args['tab'] ) ? $query_args['tab'] : 'coupon_attributions';

		NXTAF_Tracking_Page::render(
			array(
				'page_slug'         => NXTAF_Config::get_tracking_page_slug(),
				'page_title'        => __( 'Tracking', 'nxt-affiliate' ),
				'active_tab'        => $active_tab,
				'tabs'              => NXTAF_Config::get_tracking_tabs(),
				'status_counts'     => $this->tracking_service->count_trackings_by_status(),
				'filters'           => $query_args,
				'columns'           => NXTAF_Config::get_tracking_columns(),
				'visible_columns'   => $visible_columns,
				'statuses'          => NXTAF_Config::get_tracking_statuses(),
				'source_types'      => NXTAF_Config::get_tracking_source_types(),
				'reason_codes'      => NXTAF_Config::get_tracking_reason_codes(),
				'affiliate_options' => $this->tracking_service->get_filter_affiliate_options(),
				'dependency_notice' => $this->tracking_service->get_woocommerce_notice(),
				'list'              => $list_data,
			)
		);
	}

	/**
	 * Render the tracking detail page.
	 *
	 * @param int $tracking_id Tracking ID.
	 * @return void
	 */
	protected function render_view_page( $tracking_id ) {
		$context = $this->tracking_service->get_tracking_context( $tracking_id );

		if ( empty( $context ) ) {
			wp_die( esc_html__( 'Tracking record not found.', 'nxt-affiliate' ) );
		}

		NXTAF_Tracking_View_Page::render(
			array(
				'page_slug'         => NXTAF_Config::get_tracking_page_slug(),
				'page_title'        => __( 'View Tracking Record', 'nxt-affiliate' ),
				'context'           => $context,
				'dependency_notice' => $this->tracking_service->get_woocommerce_notice(),
			)
		);
	}

	/**
	 * Determine whether the current admin screen is the Tracking module.
	 *
	 * @return bool
	 */
	protected function is_tracking_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection from the admin page query string.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';

		return NXTAF_Config::get_tracking_page_slug() === $page;
	}
}
