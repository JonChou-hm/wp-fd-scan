<?php
/**
 * CRM Messaging
 *
 * @package B2BKit\CRM
 */

namespace B2BKit\CRM;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Messaging {

	public function init() {
		// Register AJAX handlers for quoting/messaging
		add_action( 'wp_ajax_b2bkit_send_message', array( $this, 'handle_message' ) );
	}

	public function handle_message() {
		if ( ! is_user_logged_in() || ! isset( $_POST['quote_id'], $_POST['message'] ) ) {
			wp_send_json_error( 'Unauthorized' );
		}

		$quote_id = intval( $_POST['quote_id'] );
		$message  = sanitize_textarea_field( wp_unslash( $_POST['message'] ) );

		global $wpdb;
		$wpdb->insert(
			"{$wpdb->prefix}b2bkit_messages",
			array(
				'quote_id' => $quote_id,
				'sender_id' => get_current_user_id(),
				'message' => $message
			)
		);

		do_action( 'b2bkit_message_sent', $wpdb->insert_id, $quote_id );

		wp_send_json_success( array( 'id' => $wpdb->insert_id ) );
	}
}
