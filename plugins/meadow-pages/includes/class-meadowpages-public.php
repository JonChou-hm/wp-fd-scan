<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end behavior: serving a meadow_page as a standalone document (no
 * theme header/footer) and, when enabled, replacing every other front-end
 * request with the configured Coming Soon / Maintenance page.
 */
class MeadowPages_Public {

	protected static $instance = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	protected function __construct() {
		add_action( 'template_redirect', array( $this, 'maybe_render_standalone_page' ), 5 );
		add_action( 'template_redirect', array( $this, 'maybe_serve_maintenance_mode' ), 1 );
		add_action( 'wp_ajax_meadowpages_capture_email', array( $this, 'ajax_capture_email' ) );
		add_action( 'wp_ajax_nopriv_meadowpages_capture_email', array( $this, 'ajax_capture_email' ) );
	}

	/**
	 * A visitor viewing a single meadow_page gets our own full document,
	 * never the active theme's template — that's what keeps pages fast and
	 * free of theme CSS/JS conflicts.
	 */
	public function maybe_render_standalone_page() {
		if ( ! is_singular( MeadowPages_Post_Type::POST_TYPE ) ) {
			return;
		}

		MeadowPages_Render::render_page( get_the_ID() );
		exit;
	}

	/**
	 * When Maintenance Mode is on, every front-end request (other than an
	 * already-logged-in user who can edit, so the site owner can still
	 * preview normally) gets the configured page instead, with a 503 status
	 * so search engines don't index the site as if the maintenance page were
	 * the real homepage.
	 */
	public function maybe_serve_maintenance_mode() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || defined( 'REST_REQUEST' ) ) {
			return;
		}

		if ( ! get_option( 'meadowpages_maintenance_enabled' ) ) {
			return;
		}

		if ( current_user_can( 'edit_others_posts' ) ) {
			return;
		}

		$page_id = (int) get_option( 'meadowpages_maintenance_page_id' );
		if ( ! $page_id || get_post_status( $page_id ) !== 'publish' ) {
			return;
		}

		// Don't intercept the maintenance page's own URL — it still needs to load normally.
		if ( is_singular( MeadowPages_Post_Type::POST_TYPE ) && get_the_ID() === $page_id ) {
			return;
		}

		status_header( 503 );
		header( 'Retry-After: 3600' );
		MeadowPages_Render::render_page( $page_id );
		exit;
	}

	/**
	 * Captures an email from a page's opt-in form. Public-facing (nopriv),
	 * so it relies on a nonce plus a honeypot field rather than a
	 * capability check. Silently accepts (without inserting) when the
	 * honeypot is filled, so a bot gets a normal-looking success response
	 * instead of a signal that it was caught.
	 */
	public function ajax_capture_email() {
		if ( ! isset( $_POST['meadow_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['meadow_nonce'] ) ), 'meadowpages_capture_email' ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session expired — please reload the page and try again.', 'meadow-pages' ) ), 400 );
		}

		$page_id = isset( $_POST['page_id'] ) ? (int) $_POST['page_id'] : 0;
		$email   = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$honeypot = isset( $_POST['meadow_website'] ) ? trim( wp_unslash( $_POST['meadow_website'] ) ) : '';

		if ( '' !== $honeypot ) {
			wp_send_json_success( array( 'message' => __( 'Thanks — check your inbox!', 'meadow-pages' ) ) );
		}

		if ( ! $page_id || ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid email address.', 'meadow-pages' ) ), 400 );
		}

		if ( MeadowPages_DB::subscriber_exists( $page_id, $email ) ) {
			wp_send_json_success( array( 'message' => __( "You're already on the list!", 'meadow-pages' ) ) );
		}

		MeadowPages_DB::insert_subscriber( $page_id, $email );

		wp_send_json_success( array( 'message' => __( 'Thanks — check your inbox!', 'meadow-pages' ) ) );
	}
}
