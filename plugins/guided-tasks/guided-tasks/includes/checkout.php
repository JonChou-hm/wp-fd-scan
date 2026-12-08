<?php
/**
 * Optional Freemius pricing and checkout for site administrators.
 *
 * @package GuidedTasks
 */

namespace VexMedia\GuidedTasks;

defined( 'ABSPATH' ) || exit;

/** Start a checkout session after the administrator chooses to contact Freemius. */
function open_pro_plans() {
	check_admin_referer( 'guided_tasks_pro_plans' );
	if ( ! current_user_can( 'manage_options' ) || defined( 'VGTP_FILE' ) ) {
		wp_die( esc_html__( 'Pro pricing is available to administrators using Lite.', 'guided-tasks' ), '', array( 'response' => 403 ) );
	}
	set_transient( 'guided_tasks_checkout_' . get_current_user_id(), true, DAY_IN_SECONDS );
	wp_safe_redirect( admin_url( 'admin.php?page=guided-tasks-pricing' ) );
	exit;
}
add_action( 'admin_post_guided_tasks_pro_plans', __NAMESPACE__ . '\open_pro_plans' );

/** Load the SDK on the requested commercial screens and their authenticated callbacks. */
function load_checkout() {
	if ( ! is_admin() || defined( 'VGTP_FILE' ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	// This read only identifies the current screen. The initiating action checks its nonce.
	$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( wp_doing_ajax() ) {
		// The SDK verifies the nonce on each of its own actions.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! str_starts_with( $action, 'fs_' ) || ! str_ends_with( $action, '_46163' ) || 'fs_install_premium_version_46163' === $action ) {
			return;
		}
	} elseif ( ! in_array( $page, array( 'guided-tasks-pricing', 'guided-tasks-account' ), true ) && ! ( 'guided-tasks' === $page && isset( $_GET['fs_action'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The SDK validates its activation callback.
		return;
	}
	if ( ! read_upgrade_transient( 'checkout_' . get_current_user_id() ) ) {
		return;
	}
	require_once dirname( __DIR__ ) . '/vendor/freemius/start.php';
	$sdk = fs_dynamic_init(
		array(
			'id'                  => '46163',
			'slug'                => 'guided-tasks-pro',
			'premium_slug'        => 'clientleaf-guided-tasks-pro',
			'public_key'          => 'pk_c903c8ae4b0e30fbd858c4da36296',
			'type'                => 'plugin',
			'is_premium'          => false,
			'is_premium_only'     => false,
			'has_paid_plans'      => true,
			'has_premium_version' => true,
			'has_addons'          => false,
			'is_org_compliant'    => true,
			'anonymous_mode'      => true,
			'parallel_activation' => array(
				'enabled'                  => true,
				'premium_version_basename' => 'clientleaf-guided-tasks-pro/guided-tasks-pro.php',
			),
			'menu'                => array(
				'slug'    => 'guided-tasks',
				'account' => false,
				'contact' => false,
				'support' => false,
				'pricing' => true,
			),
		)
	);
	$sdk->add_filter( 'default_currency', static fn() => 'gbp' );
	$sdk->add_filter( 'pricing/show_annual_in_monthly', '__return_false' );
	if ( 'guided-tasks-pricing' !== $page ) {
		return;
	}
	if ( fs_request_get_bool( 'checkout' ) ) {
		// The directory edition offers manual ZIP installation through WordPress.
		add_filter( 'map_meta_cap', static fn( $caps, $cap ) => 'install_plugins' === $cap ? array( 'do_not_allow' ) : $caps, 10, 2 );
		return;
	}
	if ( fs_request_get_bool( 'process_redirect' ) || fs_request_has( 'fs_action' ) ) {
		return;
	}
	add_action(
		'admin_init',
		static function () use ( $sdk ) {
			$params = array( 'is_enriched' => true );
			if ( $sdk->is_payments_sandbox() ) {
				$params['s_ctx_ts'] = time();
				$params['sandbox']  = \FS_Security::instance()->get_secure_token( $sdk->get_plugin(), $params['s_ctx_ts'], 'checkout' );
			}
			$data = $sdk->get_api_plugin_scope()->get( $sdk->add_show_pending( 'pricing.json?' . http_build_query( $params ) ), true );
			foreach ( $data->plans ?? array() as $plan ) {
				if ( 'free' !== ( $plan->name ?? 'free' ) && empty( $plan->is_hidden ) && ! empty( $plan->pricing ) ) {
					return;
				}
			}
			$status = isset( $data->plans ) ? 'paused' : 'unavailable';
			wp_safe_redirect(
				add_query_arg(
					array(
						'page'               => 'guided-tasks',
						'view'               => 'editions',
						'guided_tasks_plans' => $status,
					),
					admin_url( 'admin.php' )
				)
			);
			exit;
		},
		0
	);
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\load_checkout' );
