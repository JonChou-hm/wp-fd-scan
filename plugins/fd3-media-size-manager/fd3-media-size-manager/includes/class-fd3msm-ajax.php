<?php
/**
 * AJAX Request Handlers
 *
 * @package FD3MediaSizeManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the admin screen's AJAX requests.
 */
class FD3MSM_Ajax {

	/**
	 * Attachments checked per scan request. Small enough to finish well inside a normal PHP timeout.
	 */
	const SCAN_BATCH = 20;

	/**
	 * Constructor. Register AJAX actions.
	 */
	public function __construct() {
		add_action( 'wp_ajax_fd3msm_get_subsizes', array( $this, 'ajax_get_subsizes' ) );
		add_action( 'wp_ajax_fd3msm_get_usage', array( $this, 'ajax_get_usage' ) );
		add_action( 'wp_ajax_fd3msm_scan_usage', array( $this, 'ajax_scan_usage' ) );
	}

	/**
	 * Shared checks: valid nonce and a user allowed to see the media library.
	 */
	private function verify_request() {
		check_ajax_referer( 'fd3msm_ajax_nonce', 'nonce' );

		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Permission denied.', 'fd3-media-size-manager' ) ),
				403
			);
		}
	}

	/**
	 * Read and check the requested attachment ID.
	 *
	 * @return int
	 */
	private function get_attachment_id() {
		// Nonce is verified in verify_request().
		$attachment_id = isset( $_POST['attachment_id'] ) ? absint( wp_unslash( $_POST['attachment_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( ! $attachment_id || 'attachment' !== get_post_type( $attachment_id ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Invalid attachment ID.', 'fd3-media-size-manager' ) ),
				400
			);
		}

		if ( ! current_user_can( 'read_post', $attachment_id ) ) {
			wp_send_json_error(
				array( 'message' => __( 'Permission denied.', 'fd3-media-size-manager' ) ),
				403
			);
		}

		return $attachment_id;
	}

	/**
	 * AJAX endpoint to get sub-sizes breakdown for a single attachment.
	 */
	public function ajax_get_subsizes() {
		$this->verify_request();
		$attachment_id = $this->get_attachment_id();

		$breakdown = FD3MSM_Media_Data::get_subsizes_breakdown( $attachment_id );
		if ( ! $breakdown ) {
			wp_send_json_error(
				array( 'message' => __( 'Could not retrieve sub-sizes for this attachment.', 'fd3-media-size-manager' ) ),
				404
			);
		}

		wp_send_json_success( $breakdown );
	}

	/**
	 * AJAX endpoint: where is this attachment used? Always a fresh lookup, and refreshes the cached count.
	 */
	public function ajax_get_usage() {
		$this->verify_request();
		$attachment_id = $this->get_attachment_id();

		$uses = FD3MSM_Usage::find( $attachment_id );
		FD3MSM_Usage::store( $attachment_id, count( $uses ) );

		$parent_id = (int) wp_get_post_parent_id( $attachment_id );
		$parent    = null;
		if ( $parent_id && get_post( $parent_id ) && current_user_can( 'read_post', $parent_id ) ) {
			$parent = array(
				'title'    => get_the_title( $parent_id ),
				'edit_url' => current_user_can( 'edit_post', $parent_id ) ? (string) get_edit_post_link( $parent_id, 'raw' ) : '',
			);
		}

		wp_send_json_success(
			array(
				'attachment_id' => $attachment_id,
				'title'         => get_the_title( $attachment_id ),
				'filename'      => wp_basename( (string) get_attached_file( $attachment_id ) ),
				'uses'          => $uses,
				'count'         => count( $uses ),
				'uploaded_to'   => $parent,
			)
		);
	}

	/**
	 * AJAX endpoint: scan the next batch of the library for usage.
	 */
	public function ajax_scan_usage() {
		$this->verify_request();

		// Nonce is verified in verify_request().
		$offset = isset( $_POST['offset'] ) ? absint( wp_unslash( $_POST['offset'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		$query = new WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'posts_per_page'         => self::SCAN_BATCH,
				'offset'                 => $offset,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'update_post_term_cache' => false,
			)
		);

		$counts = FD3MSM_Usage::scan_and_store( array_map( 'intval', $query->posts ) );
		$total  = (int) $query->found_posts;
		$next   = $offset + count( $query->posts );

		wp_send_json_success(
			array(
				'counts' => $counts,
				'next'   => $next,
				'total'  => $total,
				'done'   => empty( $query->posts ) || $next >= $total,
			)
		);
	}
}
