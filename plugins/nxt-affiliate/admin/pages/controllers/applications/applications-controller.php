<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Applications admin controller.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Applications_Controller
 */
class NXTAF_Applications_Controller {

	/**
	 * Applications service.
	 *
	 * @var NXTAF_Application_Service
	 */
	protected $application_service;

	/**
	 * Assets manager.
	 *
	 * @var NXTAF_Assets
	 */
	protected $assets;

	/**
	 * Constructor.
	 *
	 * @param NXTAF_Application_Service $application_service Applications service.
	 * @param NXTAF_Assets              $assets Assets manager.
	 */
	public function __construct( $application_service, $assets ) {
		$this->application_service = $application_service;
		$this->assets              = $assets;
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
	 * Enqueue applications assets on the correct screen only.
	 *
	 * @param string $hook_suffix Current hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix = '' ) {
		unset( $hook_suffix );

		if ( ! $this->is_applications_screen() ) {
			return;
		}

		$this->assets->enqueue_admin_applications_assets();
	}

	/**
	 * Render the Applications page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( NXTAF_Config::get_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to manage affiliate applications.', 'nxt-affiliate' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list filters do not change state.
		$query_args      = $this->application_service->prepare_list_query_args( $_GET );
		$list_data       = $this->application_service->get_applications( $query_args );
		$visible_columns = $this->application_service->get_column_preferences( get_current_user_id() );

		NXTAF_Applications_Page::render(
			array(
				'page_slug'       => NXTAF_Config::get_applications_page_slug(),
				'page_title'      => __( 'Applications', 'nxt-affiliate' ),
				'statuses'        => NXTAF_Config::get_application_statuses(),
				'status_counts'   => $this->application_service->count_applications_by_status(),
				'active_status'   => isset( $query_args['status'] ) ? $query_args['status'] : 'pending',
				'filters'         => $query_args,
				'columns'         => NXTAF_Config::get_available_columns(),
				'visible_columns' => $visible_columns,
				'bulk_actions'    => NXTAF_Config::get_bulk_actions(),
				'list'            => $list_data,
			)
		);
	}

	/**
	 * Determine whether the current screen is the applications screen.
	 *
	 * @return bool
	 */
	protected function is_applications_screen() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection from the admin page query string.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';

		return NXTAF_Config::get_applications_page_slug() === $page;
	}
}
