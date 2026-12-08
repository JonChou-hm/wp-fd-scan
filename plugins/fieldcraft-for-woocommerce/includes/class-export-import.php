<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpccf_Export_Import' ) ) {
	class Wpccf_Export_Import {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		function __construct() {
			add_action( 'wp_ajax_wpccf_export_fields', [ $this, 'ajax_export' ] );
			add_action( 'wp_ajax_wpccf_import_fields', [ $this, 'ajax_import' ] );
		}

		/**
		 * Export all field configurations as JSON.
		 */
		public function ajax_export() {
			check_ajax_referer( 'wpccf_admin', 'nonce' );

			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Permission denied.', 'fieldcraft-for-woocommerce' ) ] );
			}

			$data = [
				'plugin'          => 'wpccf',
				'version'         => WPCCF_VERSION,
				'exported_at'     => current_time( 'mysql' ),
				'billing_fields'  => Wpccf_Helper::get_fields( 'billing' ),
				'shipping_fields' => Wpccf_Helper::get_fields( 'shipping' ),
				'order_fields'    => Wpccf_Helper::get_fields( 'order' ),
				'custom_sections' => Wpccf_Helper::get_custom_sections(),
				'settings'        => Wpccf_Helper::get_settings(),
			];

			// Include custom section fields
			$custom_sections = Wpccf_Helper::get_custom_sections();
			foreach ( $custom_sections as $section ) {
				$section_key                               = $section['key'] ?? '';
				$data[ 'section_fields_' . $section_key ] = Wpccf_Helper::get_fields( $section_key );
			}

			wp_send_json_success( $data );
		}

		/**
		 * Import field configurations from JSON.
		 */
		public function ajax_import() {
			check_ajax_referer( 'wpccf_admin', 'nonce' );

			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				wp_send_json_error( [ 'message' => __( 'Permission denied.', 'fieldcraft-for-woocommerce' ) ] );
			}

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON data decoded and validated below
			$json_data = isset( $_POST['import_data'] ) ? sanitize_text_field( wp_unslash( $_POST['import_data'] ?? '' ) ) : '';
			$data      = json_decode( $json_data, true );

			if ( ! $data || ! isset( $data['plugin'] ) || $data['plugin'] !== 'wpccf' ) {
				wp_send_json_error( [ 'message' => __( 'Invalid import file. Please use a file exported from FieldCraft for WooCommerce.', 'fieldcraft-for-woocommerce' ) ] );
			}

			$mode = isset( $_POST['import_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['import_mode'] ?? '' ) ) : 'overwrite';

			// Import billing fields
			if ( ! empty( $data['billing_fields'] ) ) {
				$this->import_section( 'billing', $data['billing_fields'], $mode );
			}

			// Import shipping fields
			if ( ! empty( $data['shipping_fields'] ) ) {
				$this->import_section( 'shipping', $data['shipping_fields'], $mode );
			}

			// Import order fields
			if ( ! empty( $data['order_fields'] ) ) {
				$this->import_section( 'order', $data['order_fields'], $mode );
			}

			// Import custom sections
			if ( ! empty( $data['custom_sections'] ) ) {
				if ( $mode === 'overwrite' ) {
					Wpccf_Helper::save_custom_sections( $data['custom_sections'] );
				} else {
					$existing = Wpccf_Helper::get_custom_sections();
					$merged   = array_merge( $existing, $data['custom_sections'] );
					Wpccf_Helper::save_custom_sections( $merged );
				}

				// Import custom section fields
				foreach ( $data['custom_sections'] as $section ) {
					$key = $section['key'] ?? '';
					if ( $key && ! empty( $data[ 'section_fields_' . $key ] ) ) {
						$this->import_section( $key, $data[ 'section_fields_' . $key ], $mode );
					}
				}
			}

			// Import settings
			if ( ! empty( $data['settings'] ) && $mode === 'overwrite' ) {
				update_option( 'wpccf_settings', $data['settings'] );
			}

			wp_send_json_success( [ 'message' => __( 'Import completed successfully!', 'fieldcraft-for-woocommerce' ) ] );
		}

		/**
		 * Import fields into a section with merge/overwrite mode.
		 */
		protected function import_section( $section, $fields, $mode ) {
			if ( $mode === 'overwrite' ) {
				Wpccf_Helper::save_fields( $section, $fields );
			} else {
				// Merge mode - add new fields, skip existing
				$existing = Wpccf_Helper::get_fields( $section );

				foreach ( $fields as $key => $field ) {
					if ( ! isset( $existing[ $key ] ) ) {
						$existing[ $key ] = $field;
					}
				}

				Wpccf_Helper::save_fields( $section, $existing );
			}
		}

		/**
		 * Get field templates for quick setup.
		 */
		public static function get_templates() {
			return [
				'b2b'              => [
					'name'        => __( 'B2B Checkout', 'fieldcraft-for-woocommerce' ),
					'description' => __( 'Company Name, VAT Number, PO Number, Department', 'fieldcraft-for-woocommerce' ),
					'icon'        => '🏢',
					'fields'      => [
						'billing_company_name' => [
							'type' => 'text', 'label' => 'Company Name', 'required' => true,
							'priority' => 115, 'width' => 'full', 'enabled' => true,
						],
						'billing_vat_number'   => [
							'type' => 'text', 'label' => 'VAT Number', 'required' => false,
							'priority' => 116, 'width' => 'half-left', 'enabled' => true,
						],
						'billing_po_number'    => [
							'type' => 'text', 'label' => 'PO Number', 'required' => false,
							'priority' => 117, 'width' => 'half-right', 'enabled' => true,
						],
						'billing_department'   => [
							'type' => 'text', 'label' => 'Department', 'required' => false,
							'priority' => 118, 'width' => 'full', 'enabled' => true,
						],
					],
				],
				'delivery'         => [
					'name'        => __( 'Delivery Scheduling', 'fieldcraft-for-woocommerce' ),
					'description' => __( 'Delivery Date, Time Slot, Instructions', 'fieldcraft-for-woocommerce' ),
					'icon'        => '🚚',
					'fields'      => [
						'order_delivery_date'    => [
							'type' => 'datepicker', 'label' => 'Preferred Delivery Date', 'required' => false,
							'priority' => 20, 'width' => 'half-left', 'enabled' => true,
						],
						'order_delivery_time'    => [
							'type' => 'select', 'label' => 'Delivery Time Slot', 'required' => false,
							'priority' => 21, 'width' => 'half-right', 'enabled' => true,
							'options' => "Morning (8AM - 12PM)\nAfternoon (12PM - 5PM)\nEvening (5PM - 9PM)",
						],
						'order_delivery_note'    => [
							'type' => 'textarea', 'label' => 'Delivery Instructions', 'required' => false,
							'priority' => 22, 'width' => 'full', 'enabled' => true,
							'placeholder' => 'E.g., Leave at front door, ring doorbell...',
						],
					],
				],
				'gift'             => [
					'name'        => __( 'Gift Order', 'fieldcraft-for-woocommerce' ),
					'description' => __( 'Gift Wrapping, Gift Message, Recipient Name', 'fieldcraft-for-woocommerce' ),
					'icon'        => '🎁',
					'fields'      => [
						'order_gift_wrap'      => [
							'type' => 'checkbox', 'label' => 'Add Gift Wrapping (+$5.00)', 'required' => false,
							'priority' => 20, 'width' => 'full', 'enabled' => true,
							'pricing' => [ 'type' => 'fixed', 'amount' => 5, 'label' => 'Gift Wrapping' ],
						],
						'order_gift_recipient' => [
							'type' => 'text', 'label' => 'Recipient Name', 'required' => false,
							'priority' => 21, 'width' => 'full', 'enabled' => true,
						],
						'order_gift_message'   => [
							'type' => 'textarea', 'label' => 'Gift Message', 'required' => false,
							'priority' => 22, 'width' => 'full', 'enabled' => true,
							'placeholder' => 'Write your message here...',
						],
					],
				],
				'food_delivery'    => [
					'name'        => __( 'Food Delivery', 'fieldcraft-for-woocommerce' ),
					'description' => __( 'Delivery Time, Allergies, Utensils', 'fieldcraft-for-woocommerce' ),
					'icon'        => '🍕',
					'fields'      => [
						'order_food_time'     => [
							'type' => 'select', 'label' => 'Delivery Time', 'required' => true,
							'priority' => 20, 'width' => 'half-left', 'enabled' => true,
							'options' => "ASAP\n30 minutes\n1 hour\n1.5 hours\n2 hours",
						],
						'order_food_allergy'  => [
							'type' => 'textarea', 'label' => 'Allergies & Dietary Notes', 'required' => false,
							'priority' => 21, 'width' => 'full', 'enabled' => true,
						],
						'order_food_utensils' => [
							'type' => 'checkbox', 'label' => 'Include utensils', 'required' => false,
							'priority' => 22, 'width' => 'full', 'enabled' => true,
						],
					],
				],
			];
		}
	}
}
