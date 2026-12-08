<?php
/**
 * Tracker — REST beacon endpoint + wpcf7_submit handler.
 *
 * @package LeadInsightsCF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Li_CF7_Tracker
 *
 * Registers the public REST beacon endpoint for view tracking and hooks
 * into wpcf7_submit for submission tracking. Instantiated once by Li_CF7::__construct().
 */
class Li_CF7_Tracker {

	/**
	 * Constructor. Registers all hooks.
	 */
	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_beacon_endpoint' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_beacon' ) );
		add_action( 'wpcf7_submit', array( $this, 'handle_submission' ), 10, 2 );
	}

	/**
	 * Register the public POST beacon endpoint.
	 * No nonce — endpoint must work on cached pages (locked decision D-07).
	 *
	 * @return void
	 */
	public function register_beacon_endpoint() {
		register_rest_route(
			'li-cf7/v1',
			'/beacon',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_beacon' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'form_id'  => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'page_url' => array(
						'required'          => false,
						'type'              => 'string',
						'sanitize_callback' => 'esc_url_raw',
					),
				),
			)
		);
	}

	/**
	 * Handle beacon POST request — insert a view event.
	 *
	 * @param  WP_REST_Request $request Incoming REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_beacon( WP_REST_Request $request ) {
		$form_id  = absint( $request->get_param( 'form_id' ) );
		$page_url = $request->get_param( 'page_url' ) ?? '';

		if ( $form_id < 1 ) {
			return new WP_Error(
				'li_cf7_invalid_form_id',
				__( 'Invalid form_id.', 'sp-lead-insights-for-contact-form-7' ),
				array( 'status' => 400 )
			);
		}

		global $wpdb;
		$inserted = $wpdb->insert(
			$wpdb->prefix . 'li_cf7_events',
			array(
				'form_id'    => $form_id,
				'event_type' => 'view',
				'status'     => null,
				'ip_hash'    => li_cf7_hash_ip( $this->get_client_ip() ),
				'page_url'   => $page_url,
				'form_name'  => null,
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error(
				'li_cf7_db_error',
				__( 'Event could not be saved.', 'sp-lead-insights-for-contact-form-7' ),
				array( 'status' => 500 )
			);
		}

		return new WP_REST_Response( array( 'success' => true ), 200 );
	}

	/**
	 * Handle wpcf7_submit action — insert a submission event.
	 * Only persists mail_sent, mail_failed, and spam statuses.
	 * Silently ignores validation_failed, aborted, acceptance_missing.
	 *
	 * @param  WPCF7_ContactForm $contact_form CF7 form object.
	 * @param  array             $result       Submission result array.
	 *   $result['status'] — one of: mail_sent, mail_failed, spam,
	 *                               aborted, validation_failed, acceptance_missing.
	 * @return void
	 */
	public function handle_submission( $contact_form, $result ) {
		$tracked_statuses = array( 'mail_sent', 'mail_failed', 'spam' );
		if ( ! in_array( $result['status'], $tracked_statuses, true ) ) {
			return;
		}

		global $wpdb;
		$inserted = $wpdb->insert(
			$wpdb->prefix . 'li_cf7_events',
			array(
				'form_id'    => absint( $contact_form->id() ),
				'event_type' => 'submission',
				'status'     => $result['status'],
				'ip_hash'    => li_cf7_hash_ip( $this->get_client_ip() ),
				'page_url'   => null,
				'form_name'  => sanitize_text_field( $contact_form->title() ),
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			error_log( 'sp-lead-insights-for-contact-form-7: failed to record submission for form ' . absint( $contact_form->id() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	/**
	 * Enqueue the view-tracking beacon JS on frontend pages.
	 * D-06 says "only enqueued when a .wpcf7 wrapper exists on the page."
	 * We deviate intentionally: server-side shortcode detection at wp_enqueue_scripts
	 * time is unreliable on cached pages. The JS self-checks for .wpcf7[data-id]
	 * elements at runtime and fires no beacons when none are found, so no phantom
	 * requests occur. CF7 active = sufficient server-side guard. (RESEARCH.md Pattern 3)
	 *
	 * @return void
	 */
	public function enqueue_beacon() {
		if ( ! class_exists( 'WPCF7' ) ) {
			return;
		}
		wp_enqueue_script(
			'li-cf7-beacon',
			LI_CF7_PLUGIN_URL . 'assets/js/li-cf7-beacon.js',
			array(),
			LI_CF7_VERSION,
			true
		);
		wp_localize_script(
			'li-cf7-beacon',
			'liCf7Beacon',
			array(
				'restUrl' => rest_url( 'li-cf7/v1/beacon' ),
				'nonce'   => '',
			)
		);
	}

	/**
	 * Resolve the real client IP.
	 * Uses REMOTE_ADDR only — no X-Forwarded-For to prevent spoofing.
	 * REMOTE_ADDR is the IP of the immediate connection (proxy or client).
	 *
	 * @return string
	 */
	private function get_client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}
}
