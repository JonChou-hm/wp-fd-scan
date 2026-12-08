<?php
/**
 * Onboarding — activation redirect, hidden wizard page, REST API, asset enqueue.
 *
 * @package LeadInsightsCF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Li_CF7_Onboarding
 *
 * Manages first-time onboarding wizard and guided tour state.
 * Instantiated at plugins_loaded (independent of CF7 availability).
 */
class Li_CF7_Onboarding {

	/**
	 * Constructor. Registers all hooks.
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'maybe_redirect' ) );
		add_action( 'admin_init', array( $this, 'suppress_notices_on_onboarding' ) );
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_li_cf7_dismiss_checklist', array( $this, 'ajax_dismiss_checklist' ) );
	}

	// ----------------------------------------------------------------
	// Notice suppression
	// ----------------------------------------------------------------

	/**
	 * Remove all admin notice actions on the onboarding page.
	 * Prevents third-party plugin notices from cluttering the wizard UX.
	 *
	 * @return void
	 */
	public function suppress_notices_on_onboarding() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page guard; no state change.
		if ( ! isset( $_GET['page'] ) || 'li-cf7-onboarding' !== $_GET['page'] ) {
			return;
		}
		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'network_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
	}

	// ----------------------------------------------------------------
	// Activation redirect
	// ----------------------------------------------------------------

	/**
	 * Called from register_activation_hook.
	 * Sets a short-lived transient to trigger a one-time redirect.
	 * Skipped during bulk plugin activation ($_GET['action'] === 'activate-selected').
	 *
	 * @return void
	 */
	public static function on_activate() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only guard for bulk activation; no state change.
		if ( isset( $_GET['action'] ) && 'activate-selected' === $_GET['action'] ) {
			return;
		}
		$user_id = get_current_user_id();
		delete_user_meta( $user_id, 'li_cf7_onboarding_complete' );
		delete_user_meta( $user_id, 'li_cf7_tour_complete' );
		delete_user_meta( $user_id, 'li_cf7_onboarding_skipped' );
		delete_user_meta( $user_id, 'li_cf7_checklist_dismissed' );
		set_transient( 'li_cf7_activation_redirect', true, 30 );

		// Record first-ever activation timestamp for review nudge + survey timing.
		if ( ! get_option( 'sp_lead_insights_activated_at' ) ) {
			update_option( 'sp_lead_insights_activated_at', time() );
		}
	}

	/**
	 * On admin_init: check transient and redirect first-time users to onboarding page.
	 * Skipped if user already completed onboarding.
	 *
	 * @return void
	 */
	public function maybe_redirect() {
		if ( ! get_transient( 'li_cf7_activation_redirect' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Already completed — do not redirect again.
		if ( get_user_meta( get_current_user_id(), 'li_cf7_onboarding_complete', true ) ) {
			delete_transient( 'li_cf7_activation_redirect' );
			return;
		}
		delete_transient( 'li_cf7_activation_redirect' );
		wp_safe_redirect( admin_url( 'admin.php?page=li-cf7-onboarding' ) );
		exit;
	}

	// ----------------------------------------------------------------
	// Admin page (hidden from menu)
	// ----------------------------------------------------------------

	/**
	 * Register a hidden admin page that hosts the React onboarding wizard.
	 * No parent slug = not visible in the admin sidebar.
	 *
	 * @return void
	 */
	public function register_page() {
		add_submenu_page(
			null,
			__( 'SP Lead Insights — Setup', 'sp-lead-insights-for-contact-form-7' ),
			__( 'Setup', 'sp-lead-insights-for-contact-form-7' ),
			'manage_options',
			'li-cf7-onboarding',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render the onboarding page shell. React mounts here.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap li-cf7-onboarding-wrap">
			<div id="li-cf7-onboarding-root"></div>
		</div>
		<?php
	}

	// ----------------------------------------------------------------
	// REST API
	// ----------------------------------------------------------------

	/**
	 * Register REST routes for onboarding state read/write.
	 *
	 * @return void
	 */
	public function register_rest_routes() {
		register_rest_route(
			'li-cf7/v1',
			'/email-optin',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_save_email_optin' ),
				'permission_callback' => array( $this, 'rest_permission' ),
				'args'                => array(
					'email' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_email',
					),
				),
			)
		);

		register_rest_route(
			'li-cf7/v1',
			'/onboarding',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'rest_get_state' ),
					'permission_callback' => array( $this, 'rest_permission' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rest_save_state' ),
					'permission_callback' => array( $this, 'rest_permission' ),
					'args'                => array(
						'complete'      => array(
							'type'     => 'boolean',
							'required' => false,
						),
						'tour_complete' => array(
							'type'     => 'boolean',
							'required' => false,
						),
						'skipped'       => array(
							'type'     => 'boolean',
							'required' => false,
						),
					),
				),
			)
		);
	}

	/**
	 * REST permission callback — manage_options only.
	 *
	 * @return bool|WP_Error
	 */
	public function rest_permission() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error(
				'li_cf7_forbidden',
				__( 'You do not have permission to access this endpoint.', 'sp-lead-insights-for-contact-form-7' ),
				array( 'status' => 403 )
			);
		}
		return true;
	}

	/**
	 * GET /wp-json/li-cf7/v1/onboarding
	 * Returns current user's onboarding + tour state.
	 *
	 * @return WP_REST_Response
	 */
	public function rest_get_state() {
		$user_id = get_current_user_id();
		return rest_ensure_response(
			array(
				'complete'      => (bool) get_user_meta( $user_id, 'li_cf7_onboarding_complete', true ),
				'tour_complete' => (bool) get_user_meta( $user_id, 'li_cf7_tour_complete', true ),
				'skipped'       => (bool) get_user_meta( $user_id, 'li_cf7_onboarding_skipped', true ),
			)
		);
	}

	/**
	 * POST /wp-json/li-cf7/v1/onboarding
	 * Saves onboarding/tour state fields present in the request body.
	 *
	 * @param  WP_REST_Request $request REST request object.
	 * @return WP_REST_Response
	 */
	public function rest_save_state( WP_REST_Request $request ) {
		$user_id = get_current_user_id();

		if ( $request->has_param( 'complete' ) ) {
			update_user_meta( $user_id, 'li_cf7_onboarding_complete', (bool) $request->get_param( 'complete' ) ? 1 : 0 );
		}
		if ( $request->has_param( 'tour_complete' ) ) {
			update_user_meta( $user_id, 'li_cf7_tour_complete', (bool) $request->get_param( 'tour_complete' ) ? 1 : 0 );
		}
		if ( $request->has_param( 'skipped' ) ) {
			update_user_meta( $user_id, 'li_cf7_onboarding_skipped', (bool) $request->get_param( 'skipped' ) ? 1 : 0 );
		}

		return rest_ensure_response( array( 'saved' => true ) );
	}

	/**
	 * POST /wp-json/li-cf7/v1/email-optin
	 * Saves submitted email locally and optionally POSTs to Mailchimp.
	 * Always marks optin as shown so the wizard step is skipped on future runs.
	 *
	 * @param  WP_REST_Request $request REST request object.
	 * @return WP_REST_Response
	 */
	public function rest_save_email_optin( WP_REST_Request $request ) {
		$email = $request->get_param( 'email' );

		if ( $email && is_email( $email ) ) {
			$optins = get_option( 'sp_lead_insights_email_optins', array() );
			if ( ! is_array( $optins ) ) {
				$optins = array();
			}
			if ( ! in_array( $email, $optins, true ) ) {
				$optins[] = $email;
				update_option( 'sp_lead_insights_email_optins', $optins );
			}

			if ( defined( 'SP_LEAD_INSIGHTS_MAILCHIMP_URL' ) && '' !== SP_LEAD_INSIGHTS_MAILCHIMP_URL ) {
				wp_remote_post(
					SP_LEAD_INSIGHTS_MAILCHIMP_URL,
					array(
						'body'     => array( 'EMAIL' => $email ),
						'timeout'  => 5,
						'blocking' => false,
					)
				);
			}
		}

		update_option( 'sp_lead_insights_optin_shown', true );
		return rest_ensure_response( array( 'saved' => true ) );
	}

	// ----------------------------------------------------------------
	// Asset enqueue
	// ----------------------------------------------------------------

	/**
	 * Enqueue React wizard on the onboarding page.
	 * Enqueue Shepherd.js tour on the lead-insights page.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		$this->maybe_enqueue_wizard( $hook );
		$this->maybe_enqueue_tour( $hook );
	}

	/**
	 * Enqueue the React onboarding wizard on the dedicated onboarding page.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	private function maybe_enqueue_wizard( $hook ) {
		// Hook suffix for add_submenu_page(null, ..., 'li-cf7-onboarding', ...) is 'admin_page_li-cf7-onboarding'.
		if ( 'admin_page_li-cf7-onboarding' !== $hook ) {
			return;
		}

		$asset_file = LI_CF7_PLUGIN_DIR . 'assets/js/onboarding.asset.php';
		$deps        = array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n' );
		$ver         = LI_CF7_VERSION;

		if ( file_exists( $asset_file ) ) {
			$asset = include $asset_file;
			$deps  = $asset['dependencies'];
			$ver   = $asset['version'];
		}

		wp_enqueue_script(
			'li-cf7-onboarding',
			LI_CF7_PLUGIN_URL . 'assets/js/onboarding.js',
			$deps,
			$ver,
			true
		);

		// wp-scripts names extracted CSS after the source file: style-onboarding.css.
		if ( file_exists( LI_CF7_PLUGIN_DIR . 'assets/js/style-onboarding.css' ) ) {
			wp_enqueue_style(
				'li-cf7-onboarding',
				LI_CF7_PLUGIN_URL . 'assets/js/style-onboarding.css',
				array( 'wp-components' ),
				$ver
			);
		}

		$user_id = get_current_user_id();
		wp_localize_script(
			'li-cf7-onboarding',
			'liCf7Onboarding',
			array(
				'restUrl'        => rest_url( 'li-cf7/v1/' ),
				'nonce'          => wp_create_nonce( 'wp_rest' ),
				'dashboardUrl'   => admin_url( 'admin.php?page=lead-insights' ),
				'tourUrl'        => admin_url( 'admin.php?page=lead-insights&li_cf7_tour_step=0' ),
				'isComplete'     => (bool) get_user_meta( $user_id, 'li_cf7_onboarding_complete', true ),
				'isTourComplete' => (bool) get_user_meta( $user_id, 'li_cf7_tour_complete', true ),
				'isSkipped'      => (bool) get_user_meta( $user_id, 'li_cf7_onboarding_skipped', true ),
				'isOptinShown'   => (bool) get_option( 'sp_lead_insights_optin_shown' ),
			)
		);

		wp_set_script_translations( 'li-cf7-onboarding', 'sp-lead-insights-for-contact-form-7' );
	}

	/**
	 * Enqueue the Shepherd.js tour on the main lead-insights admin page.
	 * Always loaded on that page so auto-start works for first-time visitors.
	 *
	 * @param string $hook Current admin page hook suffix.
	 * @return void
	 */
	private function maybe_enqueue_tour( $hook ) {
		if ( 'toplevel_page_lead-insights' !== $hook ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only param; no state change.
		$tour_step   = isset( $_GET['li_cf7_tour_step'] ) ? absint( $_GET['li_cf7_tour_step'] ) : -1;
		$user_id     = get_current_user_id();
		$tour_done   = (bool) get_user_meta( $user_id, 'li_cf7_tour_complete', true );
		$wizard_done = (bool) get_user_meta( $user_id, 'li_cf7_onboarding_complete', true );

		$asset_file = LI_CF7_PLUGIN_DIR . 'assets/js/tour.asset.php';
		$deps        = array( 'wp-api-fetch' );
		$ver         = LI_CF7_VERSION;

		if ( file_exists( $asset_file ) ) {
			$asset = include $asset_file;
			$deps  = $asset['dependencies'];
			$ver   = $asset['version'];
		}

		wp_enqueue_script(
			'li-cf7-tour',
			LI_CF7_PLUGIN_URL . 'assets/js/tour.js',
			$deps,
			$ver,
			true
		);

		if ( file_exists( LI_CF7_PLUGIN_DIR . 'assets/js/tour.css' ) ) {
			wp_enqueue_style(
				'li-cf7-tour',
				LI_CF7_PLUGIN_URL . 'assets/js/tour.css',
				array(),
				$ver
			);
		}

		wp_localize_script(
			'li-cf7-tour',
			'liCf7Tour',
			array(
				'restUrl'     => rest_url( 'li-cf7/v1/' ),
				'nonce'       => wp_create_nonce( 'wp_rest' ),
				'currentStep' => $tour_step,
				'adminUrl'    => admin_url( 'admin.php' ),
				'isTourDone'  => $tour_done,
				'autoStart'   => ! $tour_done && $tour_step >= 0,
			)
		);
	}

	// ----------------------------------------------------------------
	// AJAX: dismiss checklist
	// ----------------------------------------------------------------

	/**
	 * AJAX handler: mark the onboarding checklist as dismissed for the current user.
	 *
	 * @return void
	 */
	public function ajax_dismiss_checklist() {
		if ( ! isset( $_POST['li_cf7_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['li_cf7_nonce'] ) ), 'li_cf7_dismiss_checklist' )
		) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'sp-lead-insights-for-contact-form-7' ) ), 403 );
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'sp-lead-insights-for-contact-form-7' ) ), 403 );
			return;
		}

		update_user_meta( get_current_user_id(), 'li_cf7_checklist_dismissed', 1 );
		wp_send_json_success();
	}
}
