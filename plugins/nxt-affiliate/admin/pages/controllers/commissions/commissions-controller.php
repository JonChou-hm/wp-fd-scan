<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Commissions admin controller.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Commissions_Controller
 */
class NXTAF_Commissions_Controller {

	/**
	 * Commission service.
	 *
	 * @var NXTAF_Commission_Service
	 */
	protected $commission_service;

	/**
	 * Assets manager.
	 *
	 * @var NXTAF_Assets
	 */
	protected $assets;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Commission_Service $commission_service Commission service.
	 * @param NXTAF_Assets             $assets Assets manager.
	 */
	public function __construct( $commission_service, $assets ) {
		$this->commission_service = $commission_service;
		$this->assets             = $assets;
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
	 * Enqueue commission assets only on the Commissions screen.
	 *
	 * @param string $hook_suffix Hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix = '' ) {
		unset( $hook_suffix );

		if ( ! $this->is_commissions_screen() ) {
			return;
		}

		$this->assets->enqueue_admin_commissions_assets();
	}

	/**
	 * Render the Commissions module page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( NXTAF_Config::get_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage affiliate commissions.', 'nxt-affiliate' ) );
		}

		$action        = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( (string) $_GET['action'] ) ) : '';
		$commission_id = isset( $_GET['commission_id'] ) ? absint( wp_unslash( $_GET['commission_id'] ) ) : 0;

		if ( 'view' === $action && $commission_id > 0 ) {
			$this->render_view_page( $commission_id );
			return;
		}

		$this->render_list_page();
	}

	/**
	 * Render the Commissions list page.
	 *
	 * @return void
	 */
	protected function render_list_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list filters do not change state.
		$query_args      = $this->commission_service->prepare_list_query_args( $_GET );
		$list_data       = $this->commission_service->get_commissions( $query_args );
		$visible_columns = $this->commission_service->get_column_preferences( get_current_user_id() );
		$active_tab      = isset( $query_args['tab'] ) ? $query_args['tab'] : 'all';

		NXTAF_Commissions_Page::render(
			array(
				'page_slug'         => NXTAF_Config::get_commissions_page_slug(),
				'page_title'        => __( 'Commissions', 'nxt-affiliate' ),
				'active_tab'        => $active_tab,
				'tabs'              => NXTAF_Config::get_commission_tabs(),
				'status_counts'     => $this->commission_service->count_commissions_by_status(),
				'filters'           => $query_args,
				'columns'           => NXTAF_Config::get_commission_columns(),
				'visible_columns'   => $visible_columns,
				'statuses'          => NXTAF_Config::get_commission_statuses(),
				'source_types'      => NXTAF_Config::get_tracking_source_types(),
				'reason_codes'      => NXTAF_Config::get_commission_reason_codes(),
				'affiliate_options' => $this->commission_service->get_filter_affiliate_options(),
				'dependency_notice' => $this->commission_service->get_woocommerce_notice(),
				'list'              => $list_data,
			)
		);
	}

	/**
	 * Render the commission detail page.
	 *
	 * @param int $commission_id Commission ID.
	 * @return void
	 */
	protected function render_view_page( $commission_id ) {
		$context = $this->commission_service->get_commission_context( $commission_id );

		if ( empty( $context ) ) {
			wp_die( esc_html__( 'Commission not found.', 'nxt-affiliate' ) );
		}

		NXTAF_Commission_View_Page::render(
			array(
				'page_slug'         => NXTAF_Config::get_commissions_page_slug(),
				'page_title'        => __( 'View Commission', 'nxt-affiliate' ),
				'context'           => $context,
				'dependency_notice' => $this->commission_service->get_woocommerce_notice(),
			)
		);
	}

	/**
	 * Determine whether the current admin screen is the Commissions module.
	 *
	 * @return bool
	 */
	protected function is_commissions_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection from the admin page query string.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';

		return NXTAF_Config::get_commissions_page_slug() === $page;
	}
}
