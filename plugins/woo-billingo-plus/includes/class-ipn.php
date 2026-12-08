<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WC_Billingo_Plus_IPN', false ) ) :

	class WC_Billingo_Plus_IPN {

		public static function load() {

			//Display a button in the orders admin page to manually run sync
			add_action( 'wp_ajax_wc_billingo_plus_run_bank_sync', array( __CLASS__, 'run_sync_with_ajax' ) );

			//Add scheduled action to sync bank transactions
			add_action( 'wc_billingo_plus_bank_sync', array( __CLASS__, 'ipn_check' ) );

			//Add scheduled action to sync tracking numbers
			add_action( 'wc_billingo_plus_document_created', array(__CLASS__, 'init_scheduled_action'));

		}

		//Setup scheduled actions to update tracking number info, only if supported by the provider(and skip custom, because it is based on order status for now)
		public static function init_scheduled_action($params) {

			//Only if bank snyc is enabled
			if(WC_Billingo_Plus()->get_option('bank_sync', 'no') == 'no') {
				return;
			}

			//Get order and document type
			$order_id = $params['order_id'];
			$document_type = $params['document_type'];

			//Only for invoice and proform
			if($document_type != 'invoice' && $document_type != 'proform') {
				return;
			}

			//Get order
			$order = wc_get_order($order_id);

			//Check if already marked as completed
			if($order->get_meta('_wc_billingo_plus_completed')) {
				return;
			}

			//Otherwise, schedule the action to periodically check for invoice payment status
			$interval = WC_Billingo_Plus()->get_option('bank_sync_interval', 30);
			$interval_seconds = MINUTE_IN_SECONDS*intval($interval);
			$start_time = time()+$interval_seconds;

			//Add random delay to avoid multiple requests at the same time due to rate limiting
			$start_time += wp_rand(0, $interval_seconds);

			//Schedule the action
			WC()->queue()->schedule_recurring( time()+$interval_seconds, $interval_seconds, 'wc_billingo_plus_bank_sync', array('order_id' => $order->get_id()), 'wc_billingo_plus' );
		}

		//Helper function to cancel bank sync tracking update
		public static function cancel_ipn_check($order_id) {
			add_action( 'action_scheduler_after_process_queue', function() use(&$order_id) {
				WC()->queue()->cancel('wc_billingo_plus_bank_sync', array('order_id' => $order_id), 'wc_billingo_plus' );
			});
			return false;
		}

		public static function ipn_check($order_id) {

			//Get orders that has an invoice and not marked paid
			$target_status = WC_Billingo_Plus()->get_option('bank_sync_status', 'no');
			$order = wc_get_order($order_id);

			//If no order, return
			if(!$order) {
				return;
			}

			//Check if already marked as completed and if so, cancel the tracking updates
			if(!$order || $order->get_meta('_wc_billingo_plus_completed')) {
				return self::cancel_ipn_check($order_id);
			}

			//Get invoice data
			$invoice_id = $order->get_meta('_wc_billingo_plus_invoice_id');
			$order_id = $order->get_id();

			//If theres no invoice, check for proform
			if(!$invoice_id) {
				$invoice_id = $order->get_meta('_wc_billingo_plus_proform_id');
			}

			//If no invoice or proform, return
			if(!$invoice_id) {
				return self::cancel_ipn_check($order_id);
			}

			//Get billingo data
			$billingo = WC_Billingo_Plus()->get_billingo_api($order);
			$document = $billingo->get('documents/'.$invoice_id);

			//Check for errors
			if(is_wp_error($document)) {
				WC_Billingo_Plus()->log_error_messages($document, 'transaction-sync-'.$order_id);
				return self::cancel_ipn_check($order_id);
			}

			//If no errors, check if its paid
			if(isset($document['payment_status']) && $document['payment_status'] == 'paid') {
				$order->add_order_note( __( 'Billingo credit entry successfully recorded(through bank sync)', 'wc-billingo-plus' ) );
				$order->update_meta_data( '_wc_billingo_plus_completed', $document['paid_date'] );
				$order->set_date_paid( time() );
				$order->save();
				$results[] = $order_id;

				//Change status if needed
				if($target_status && $target_status != 'no') {
					if(apply_filters('wc_billingo_plus_ipn_should_change_order_status', ($order->get_status() != 'completed'), $order, $document, $target_status)) {
						$order->update_status($target_status, __( 'Order status changed with Billingo bank sync.', 'wc-billingo-plus' ));
					}
				}
			}
			
			//Just so the scheduled action knows its the end
			return false;
		}

		public static function display_sync_button() {
			global $pagenow, $post_type;
			if( 'shop_order' === $post_type && 'edit.php' === $pagenow ) {
				?>
				<div class="alignleft actions wc-billingo-plus-start-sync">
					<a href="#" class="button" data-nonce="<?php echo esc_attr( wp_create_nonce( "wc_billingo_plus_start_sync" ) ); ?>">
						<span class="dashicons dashicons-update"></span>
						<span><?php esc_html_e('Bank Sync', 'wc-billingo-plus'); ?></span>
					</a>
				</div>
				<?php
			}
		}

		public static function run_sync_with_ajax() {
			check_ajax_referer( 'wc_billingo_generate_invoice', 'nonce' );
			if ( !current_user_can( 'edit_shop_orders' ) ) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this action.', 'wc-billingo-plus' ) );
			}
			$order_id = ( isset( $_POST['order'] ) ? intval( $_POST['order'] ) : 0 );
			$check = self::ipn_check($order_id);
			$order = wc_get_order($order_id);
			$response = array();

			if($paid_date = $order->get_meta('_wc_billingo_plus_completed')) {
				if (strpos($paid_date, '-') == false) {
					$paid_date = gmdate('Y-m-d', $paid_date);
				}
				$response['completed'] = $paid_date;
			} else {
				$response['error'] = true;
				$response['messages'][] = esc_html__('The invoice was not marked as paid yet in Billingo', 'wc-billingo-plus');
			}
		
			wp_send_json_success($response);
		}
	}

	WC_Billingo_Plus_IPN::load();

endif;
