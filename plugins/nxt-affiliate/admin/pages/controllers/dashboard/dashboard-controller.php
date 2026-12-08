<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Dashboard admin controller.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Dashboard_Controller
 */
class NXTAF_Dashboard_Controller {

	/**
	 * Register dashboard hooks.
	 *
	 * @param NXTAF_Loader $loader Loader instance.
	 * @return void
	 */
	public function register( $loader ) {
		unset( $loader );
	}

	/**
	 * Render the Dashboard page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( NXTAF_Config::get_capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to access the affiliate dashboard.', 'nxt-affiliate' ) );
		}

		$quick_links = array(
			array(
				'label'       => __( 'Review Applications', 'nxt-affiliate' ),
				'description' => __( 'Approve, request info, reject, or block affiliate registrations.', 'nxt-affiliate' ),
				'url'         => add_query_arg( array( 'page' => NXTAF_Config::get_applications_page_slug() ), admin_url( 'admin.php' ) ),
			),
			array(
				'label'       => __( 'Manage Affiliates', 'nxt-affiliate' ),
				'description' => __( 'View affiliate profiles, portal access, referral codes, and linked users.', 'nxt-affiliate' ),
				'url'         => add_query_arg( array( 'page' => NXTAF_Config::get_affiliates_page_slug() ), admin_url( 'admin.php' ) ),
			),
			array(
				'label'       => __( 'Check Tracking', 'nxt-affiliate' ),
				'description' => __( 'Inspect referral visits, order attribution, and commission-ready activity.', 'nxt-affiliate' ),
				'url'         => add_query_arg( array( 'page' => NXTAF_Config::get_tracking_page_slug() ), admin_url( 'admin.php' ) ),
			),
			array(
				'label'       => __( 'Open Settings', 'nxt-affiliate' ),
				'description' => __( 'Configure registration, portal, commissions, payouts, and uninstall behavior.', 'nxt-affiliate' ),
				'url'         => add_query_arg( array( 'page' => NXTAF_Config::get_settings_page_slug() ), admin_url( 'admin.php' ) ),
			),
		);

		NXTAF_Dashboard_Page::render(
			array(
				'page_title'   => __( 'Dashboard', 'nxt-affiliate' ),
				'version'      => defined( 'NXTAF_VERSION' ) ? NXTAF_VERSION : '',
				'quick_links'  => $quick_links,
				'coming_soon'  => array(
					__( 'A richer dashboard overview with performance summaries and recent activity.', 'nxt-affiliate' ),
					__( 'Faster snapshot visibility for applications, affiliates, commissions, and payments.', 'nxt-affiliate' ),
					__( 'A more advanced management workspace built on the stable core released today.', 'nxt-affiliate' ),
				),
				'release_note' => __( 'This release focuses on a clean and stable affiliate management foundation. The advanced dashboard experience is coming in an upcoming update.', 'nxt-affiliate' ),
			)
		);
	}
}
