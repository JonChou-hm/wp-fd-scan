<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Billingo_Plus_Migrator', false ) ) :

	class WC_Billingo_Plus_Migrator {

		public static function init() {

			//Show the migration notice
			add_action('wc_billingo_plus_before_settings_page', array(__CLASS__, 'migration_notice'));

			//Function to run for scheduled async jobs
			add_action('wc_billingo_plus_migrate_orders', array(__CLASS__, 'migrate_orders'), 10, 3);

			//Ajax functions to start, stop or skip the migration
			add_action('wp_ajax_wc_billingo_plus_migration_start', array(__CLASS__, 'ajax_start'));
			add_action('wp_ajax_wc_billingo_plus_migration_skip', array(__CLASS__, 'ajax_skip'));
		}

		//Show the migration notice
		public static function migration_notice() {
			if(current_user_can( 'manage_woocommerce' ) && (get_option('wc_billingo_public_key') || get_option('wc_billingo_api_key'))) {
				include( dirname( __FILE__ ) . '/views/html-notice-migrate.php' );
			}
		}

		//Migrate official Billingo plugin settings & orders
		public static function ajax_start() {
			check_ajax_referer( 'wc-billingo-plus-settings', 'nonce' );
			if ( !current_user_can( 'manage_woocommerce' ) ) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'wc-billingo-plus' ) );
			}

			//Check if already migrated
			if(get_option('_wc_billingo_plus_migrated')) {
				return false;
			}

			//Gather data
			$option_pairs = array(
				'invoice_block' => 'block_uid',
				'note' => 'note',
				'invoice_lang' => 'language',
				'email' => 'auto_email',
				'api_key' => 'api_key'
			);

			//Update settings
			foreach ($option_pairs as $old_option_id => $new_option_id) {
				$old_option_value = get_option('wc_billingo_'.$old_option_id);
				update_option('wc_billingo_plus_'.$new_option_id, $old_option_value);
			}

			//Update invoice type
			if(get_option('wc_billingo_electronic') == 'yes') {
				update_option('wc_billingo_plus_invoice_type', 'electronic');
			}

			//Save payment options
			$accounts = array();
			$payment_methods = WC_Billingo_Plus_Helpers::get_payment_methods();
			foreach ($payment_methods as $payment_method_id => $payment_method) {
				$billingo_id = (int)get_option('wc_billingo_payment_method_' . $payment_method_id);
				$deadline = (int)get_option('wc_billingo_paymentdue_' . $payment_method_id);
				$complete = (int)get_option('wc_billingo_mark_as_paid_' . $payment_method_id);
				$proform =	(int)get_option('wc_billingo_proforma_' . $payment_method_id);

				if($billingo_id) {
					$accounts[$payment_method_id] = array(
						'billingo_id' => $billingo_id,
						'deadline' => $deadline,
						'complete' => ($complete) ? true : false,
						'proform' => ($proform) ? true : false
					);
				}
			}
			update_option( 'wc_billingo_plus_payment_method_options', $accounts );

			//Migrate orders too. This might take a while
			WC()->queue()->add( 'wc_billingo_plus_migrate_orders', array(), 'wc-billingo-plus' );
			update_option('_wc_billingo_plus_migrating', true);

			//Disable original plugin
			deactivate_plugins('/billingo/index.php');

			wp_send_json_success(array(
				'api_key' => get_option('wc_billingo_plus_api_key')
			));
		}
	
		public static function ajax_skip() {
			check_ajax_referer( 'wc-billingo-plus-settings', 'nonce' );
			if ( !current_user_can( 'manage_woocommerce' ) ) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'wc-billingo-plus' ) );
			}

			update_option('_wc_billingo_plus_migrated', true);
			update_option('_wc_billingo_plus_migrating', false);
			update_option('_wc_billingo_plus_migrating_finished', false);

			wp_send_json_success();
		}

		public static function migrate_orders($limit = 20) {
			global $wc_billingo_plus;
			global $wpdb;
			$query = array(
				'limit' => $limit,
				'meta_key'		 => '_wc_billingo_plus_migrated',
				'meta_compare' => 'NOT EXISTS'
			);

			$orders = wc_get_orders( $query );
			$count = 0;

			if($orders) {
				foreach ( $orders as $order ) {
					$order_id = $order->get_id();

					//First, check for custom table data, used by billingo 3.2+
					$result = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE order_id = %d', $wpdb->prefix . 'billingo_documents', $order_id ), 'ARRAY_A' );

					foreach ($result as $db_record) {
						$billingo_meta_keys = array('invoice', 'proforma', 'cancellation');
						$woo_billingo_meta_key = array('invoice', 'proform', 'void');
						$billingo_meta_key = array_search($db_record['type'], $billingo_meta_keys);
						$meta_key = $woo_billingo_meta_key[$billingo_meta_key];
						$order->update_meta_data('_wc_billingo_plus_'.$meta_key.'_name', $db_record['billingo_number']);
						$order->update_meta_data('_wc_billingo_plus_'.$meta_key.'_id', $db_record['billingo_id']);
						$order->update_meta_data('_wc_billingo_plus_'.$meta_key.'_pdf', $db_record['link']);
					}

					//And check for post meta too
					$old_meta_keys = array('', '_id', '_pdf', '_dijbekero', '_dijbekero_id', '_dijbekero_pdf', '_own');
					$new_meta_keys = array('invoice_name', 'invoice_id', 'invoice_pdf', 'proform_name', 'proform_id', 'proform_pdf', 'own');

					foreach ($old_meta_keys as $index => $old_meta_key) {
						$old_meta_value = $order->get_meta('_wc_billingo'.$old_meta_key);
						if($old_meta_value) {
							$order->update_meta_data('_wc_billingo_plus_'.$new_meta_keys[$index], $old_meta_value);
						}
					}

					if(is_a( $order, 'WC_Order' ) && $wc_billingo_plus->check_payment_method_options($order->get_payment_method(), 'complete')) {
						$order->update_meta_data('_wc_billingo_plus_completed', true);
					}

					$order->update_meta_data('_wc_billingo_plus_migrated', true);
					$order->save();
					
					$count++;
				}
			}

			if($count == 0) {
				//Migration finished, no more orders found
				update_option('_wc_billingo_plus_migrating', false);
				update_option('_wc_billingo_plus_migrated', true);
				update_option('_wc_billingo_plus_migrating_finished', true);
			} else {

				//Schedule it again
				$already_migrated = get_option('_wc_billingo_plus_migrated_count', 0);
				update_option('_wc_billingo_plus_migrated_count', $already_migrated + $count);
				WC()->queue()->add( 'wc_billingo_plus_migrate_orders', array(), 'wc-billingo-plus' );

			}
		}

	}

	WC_Billingo_Plus_Migrator::init();

endif;
