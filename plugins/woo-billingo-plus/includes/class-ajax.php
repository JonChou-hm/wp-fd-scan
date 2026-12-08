<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WC_Billingo_Plus_Ajax', false ) ) :

	class WC_Billingo_Plus_Ajax {

		public static function init() {
			add_action( 'wp_ajax_wc_billingo_plus_generate_invoice', array( __CLASS__, 'generate_invoice_with_ajax' ) );
			add_action( 'wp_ajax_wc_billingo_plus_quick_generate_invoice', array( __CLASS__, 'quick_generate_invoice_with_ajax' ) );
			add_action( 'wp_ajax_wc_billingo_plus_mark_completed', array( __CLASS__, 'mark_completed_with_ajax' ) );
			add_action( 'wp_ajax_wc_billingo_plus_resend_email', array( __CLASS__, 'resend_email_with_ajax' ) );
			add_action( 'wp_ajax_wc_billingo_plus_void_invoice', array( __CLASS__, 'void_invoice_with_ajax' ) );
			add_action( 'wp_ajax_wc_billingo_plus_toggle_invoice', array( __CLASS__, 'toggle_invoice' ) );
			add_action( 'wp_ajax_wc_billingo_plus_refresh_pending_downloads', array( __CLASS__, 'refresh_pending_downloads' ) );

			//Ajax functions on settings page
			add_action( 'wp_ajax_wc_billingo_plus_reload_block_uid', array( __CLASS__, 'reload_blocks' ) );
			add_action( 'wp_ajax_wc_billingo_plus_reload_receipt_block', array( __CLASS__, 'reload_blocks' ) );
			add_action( 'wp_ajax_wc_billingo_plus_reload_offer_block', array( __CLASS__, 'reload_blocks' ) );
			add_action( 'wp_ajax_wc_billingo_plus_reload_waybill_block', array( __CLASS__, 'reload_blocks' ) );
			add_action( 'wp_ajax_wc_billingo_plus_reload_bank_account', array( __CLASS__, 'reload_bank_accounts' ) );

		}

		//Generate Invoice with Ajax during bulk actions
		public static function quick_generate_invoice_with_ajax() {
			check_ajax_referer( 'wc-billingo-plus-generate', 'nonce' );
			if ( !current_user_can( 'edit_shop_orders' ) ) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this action.', 'wc-billingo-plus' ) );
			}
			$order_id = ( isset( $_POST['order'] ) ? intval( $_POST['order'] ) : 0 );

			//Generate invoice(either final, proform or deposit, based on $_POST['type'])
			$type = ( isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : '' );

			//Set custom options if we have any
			$options = array();
			if(isset($_POST['completed'])) {
				$options['completed'] = ( isset( $_POST['completed'] ) ? sanitize_text_field( wp_unslash( $_POST['completed'] ) ) : '' );
				$options['deadline'] = ( isset( $_POST['deadline'] ) ? sanitize_text_field( wp_unslash( $_POST['deadline'] ) ) : '' );
				$options['note'] = ( isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '' );

				if(isset($_POST['account'])) {
					$options['account'] = ( isset( $_POST['account'] ) ? sanitize_text_field( wp_unslash( $_POST['account'] ) ) : '' );
				}
			}

			//Generate invoice
			$response = WC_Billingo_Plus()->generate_invoice($order_id, $type, $options);

			//If we need to change order status
			if($type == 'invoice' && WC_Billingo_Plus()->get_option('order_status_callback', 'no') != 'no') {
				$target_status = WC_Billingo_Plus()->get_option('order_status_callback', 'no');
				$order = wc_get_order($order_id);
				$order->update_status($target_status, __( 'Order status changed after invoice generated.', 'wc-billingo-plus' ));
				$order->save();
				$response['order_status'] = array(
					'name' => wc_get_order_status_name($target_status),
					'status' => $target_status
				);
			}

			//Return response
			wp_send_json_success($response);
		}


		//Generate Invoice with Ajax
		public static function generate_invoice_with_ajax() {
			check_ajax_referer( 'wc_billingo_generate_invoice', 'nonce' );
			if ( !current_user_can( 'edit_shop_orders' ) ) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this action.', 'wc-billingo-plus' ) );
			}
			$order_id = ( isset( $_POST['order'] ) ? intval( $_POST['order'] ) : 0 );

			//Generate invoice(either final, proform or deposit, based on $_POST['type'])
			$type = ( isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : '' );
			$options = array('defer_download' => 'no');
			$response = WC_Billingo_Plus()->generate_invoice($order_id, $type, $options);
			wp_send_json_success($response);
		}

		//Mark completed with Ajax
		public static function mark_completed_with_ajax() {
			check_ajax_referer( 'wc_billingo_generate_invoice', 'nonce' );
			if ( !current_user_can( 'edit_shop_orders' ) ) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this action.', 'wc-billingo-plus' ) );
			}
			$order_id = ( isset( $_POST['order'] ) ? intval( $_POST['order'] ) : 0 );
			$date = false;
			if(isset($_POST['date'])) $date = ( isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '' );

			$response = WC_Billingo_Plus()->generate_invoice_complete($order_id, $date);
			wp_send_json_success($response);
		}

		//Resend email notification with Ajax
		public static function resend_email_with_ajax() {
			check_ajax_referer( 'wc_billingo_generate_invoice', 'nonce' );
			if ( !current_user_can( 'edit_shop_orders' ) ) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this action.', 'wc-billingo-plus' ) );
			}
			$order_id = ( isset( $_POST['order'] ) ? intval( $_POST['order'] ) : 0 );
			$response = WC_Billingo_Plus()->resend_email($order_id);
			wp_send_json_success($response);
		}

		//Cancel Invoice with Ajax
		public static function void_invoice_with_ajax() {
			check_ajax_referer( 'wc_billingo_generate_invoice', 'nonce' );
			if ( !current_user_can( 'edit_shop_orders' ) ) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this action.', 'wc-billingo-plus' ) );
			}
			$order_id = ( isset( $_POST['order'] ) ? intval( $_POST['order'] ) : 0 );
			$response = WC_Billingo_Plus()->generate_void_invoice($order_id);
			wp_send_json_success($response);
		}

		//If the invoice is already generated without the plugin
		public static function toggle_invoice() {
			check_ajax_referer( 'wc_billingo_generate_invoice', 'nonce' );
			if ( !current_user_can( 'edit_shop_orders' ) ) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this action.', 'wc-billingo-plus' ) );
			}
			$orderid = ( isset( $_POST['order'] ) ? intval( $_POST['order'] ) : 0 );
			$order = wc_get_order($orderid);
			$note = ( isset( $_POST['note'] ) ? sanitize_text_field( wp_unslash( $_POST['note'] ) ) : '' );
			$invoice_own = $order->get_meta('_wc_billingo_plus_own');
			$response = array();

			if($invoice_own) {
				$response['state'] = 'on';
				$order->delete_meta_data('_wc_billingo_plus_own');
				$response['messages'][] = esc_html__('Invoice generation turned on.','wc-billingo-plus');
			} else {
				$response['state'] = 'off';
				$order->update_meta_data( '_wc_billingo_plus_own', $note );
				$response['messages'][] = esc_html__('Invoice generation turned off.','wc-billingo-plus');
			}

			//Save the order
			$order->save();

			wp_send_json_success($response);
		}

		//Refresh blocks with ajax
		public static function reload_blocks() {
			check_ajax_referer( 'wc-billingo-plus-settings', 'nonce' );
			if ( !current_user_can( 'manage_woocommerce' ) ) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'wc-billingo-plus' ) );
			}

			global $wc_billingo_plus;
			$blocks = $wc_billingo_plus->get_billingo_invoice_blocks(true);

			$blocks_array = array();
			foreach ($blocks as $block_id => $block_name) {
				$blocks_array[] = array('id' => $block_id, 'name' => $block_name);
			}

			wp_send_json_success($blocks_array);
		}

		//Refresh blocks with ajax
		public static function reload_bank_accounts() {
			check_ajax_referer( 'wc-billingo-plus-settings', 'nonce' );
			if ( !current_user_can( 'manage_woocommerce' ) ) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'wc-billingo-plus' ) );
			}

			global $wc_billingo_plus;
			$bank_accounts = $wc_billingo_plus->get_billingo_bank_accounts(true);

			$bank_accounts_array = array();
			foreach ($bank_accounts as $bank_account_id => $bank_account_name) {
				$bank_accounts_array[] = array('id' => $bank_account_id, 'name' => $bank_account_name);
			}

			wp_send_json_success($bank_accounts_array);
		}

		public static function refresh_pending_downloads() {
			check_ajax_referer( 'wc_billingo_generate_invoice', 'nonce' );
			if ( !current_user_can( 'edit_shop_orders' ) ) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this action.', 'wc-billingo-plus' ) );
			}
			$order_id = ( isset( $_POST['order'] ) ? intval( $_POST['order'] ) : 0 );
			$order = wc_get_order($order_id);
			$document_type = ( isset( $_POST['document_type'] ) ? sanitize_text_field( wp_unslash( $_POST['document_type'] ) ) : '' );
			do_action('wc_billingo_plus_download_invoice', $order_id, $document_type);
			$pdf_link = $order->get_meta('_wc_billingo_plus_'.$document_type.'_pdf');
			$download_link = WC_Billingo_Plus()->generate_download_link($order, $document_type);

			//Return response
			$response = array();
			if($pdf_link && $pdf_link != 'pending') {
				$response['messages'][] = esc_html__('PDF downloaded successfully.','wc-billingo-plus');
				$response['link'] = $download_link;
				wp_send_json_success($response);
			} else {
				$response['messages'][] = esc_html__('Unable to download the PDF file.','wc-billingo-plus');
				wp_send_json_error($response);
			}
		}

	}

	WC_Billingo_Plus_Ajax::init();

endif;
