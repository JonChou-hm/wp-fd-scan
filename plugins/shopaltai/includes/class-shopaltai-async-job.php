<?php
/**
 * Job-status polling proxy.
 *
 * @package ShopAltAI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin polling proxy for the async job status ShopAltAI now tracks
 * directly (see app/api/integrations/wordpress/jobs/status/route.ts).
 *
 * This class previously also dispatched jobs via a non-blocking loopback
 * to this site's own admin-ajax.php, to run the actual (slow) generation
 * call in a second PHP process rather than the one the browser was
 * waiting on. That was fundamentally unreliable on any site fronted by
 * Cloudflare or similar reverse-proxy/WAF setups: admin_url() resolves to
 * the site's public hostname, so a "loopback" like that is a real network
 * round-trip through the edge and back, not a true localhost call, and it
 * can be intercepted by the site's own bot protection regardless of how
 * generously the request is timed out — confirmed on a real affected
 * site, where even a corrected, realistic timeout still didn't get
 * through reliably.
 *
 * The job itself now lives on ShopAltAI's own servers instead: each
 * screen's ajax_generate() makes one direct, fast call to shopaltai.com
 * that starts a job and gets a job id back immediately (the actual
 * generation runs on ShopAltAI's side after that response is already
 * sent), and this class just relays polls for that job's status. Every
 * call here is a normal outbound request to a different host — exactly
 * the same kind of call every other part of this plugin already makes
 * reliably — never a request back into this site itself.
 */
class ShopAltAI_Async_Job {

	/**
	 * Registers this class's hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_shopaltai_check_job', array( __CLASS__, 'ajax_check_job' ) );
	}

	/**
	 * AJAX handler: polls a running job's status.
	 *
	 * @return void
	 */
	public static function ajax_check_job() {
		check_ajax_referer( 'shopaltai_admin', 'nonce' );
		// This one poll action is shared by both generator screens, which
		// gate on two different capabilities (manage_woocommerce for
		// Product Generator, upload_files for Alt Text Generator) — a
		// valid request_id could only exist because the request that
		// started it already passed one of those two checks, so either is
		// sufficient here too.
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'shopaltai' ) ) );
		}

		$request_id = isset( $_POST['request_id'] ) ? sanitize_text_field( wp_unslash( $_POST['request_id'] ) ) : '';
		if ( ! $request_id ) {
			wp_send_json_error( array( 'message' => __( 'Missing job id.', 'shopaltai' ) ) );
		}

		$result = ShopAltAI_Api_Client::check_job_status( $request_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		if ( isset( $result['status'] ) && 'pending' === $result['status'] ) {
			wp_send_json_success( array( 'status' => 'processing' ) );
		}

		if ( empty( $result['success'] ) ) {
			wp_send_json_error( array( 'message' => isset( $result['message'] ) ? $result['message'] : __( 'Generation failed.', 'shopaltai' ) ) );
		}

		wp_send_json_success( array_merge( array( 'status' => 'done' ), $result ) );
	}
}
