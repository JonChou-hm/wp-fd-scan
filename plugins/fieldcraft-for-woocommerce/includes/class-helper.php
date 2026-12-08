<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpccf_Helper' ) ) {
	class Wpccf_Helper {
		protected static $instance = null;
		protected static $settings = [];

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		function __construct() {
			self::$settings = (array) get_option( 'wpccf_settings', [] );
		}

		public static function get_settings() {
			return apply_filters( 'wpccf_get_settings', self::$settings );
		}

		public static function get_setting( $name, $default = false ) {
			if ( ! empty( self::$settings ) && isset( self::$settings[ $name ] ) ) {
				$setting = self::$settings[ $name ];
			} else {
				$setting = get_option( 'wpccf_' . $name, $default );
			}

			return apply_filters( 'wpccf_get_setting', $setting, $name, $default );
		}

		public static function sanitize_array( $arr ) {
			foreach ( (array) $arr as $k => $v ) {
				if ( is_array( $v ) ) {
					$arr[ $k ] = self::sanitize_array( $v );
				} else {
					$arr[ $k ] = sanitize_post_field( 'post_content', $v, 0, 'db' );
				}
			}

			return $arr;
		}

		/**
		 * Get all field types with labels and categories.
		 */
		public static function get_field_types() {
			$types = [
				// Text Input
				'text'           => [
					'label'            => __( 'Text', 'fieldcraft-for-woocommerce' ),
					'category'         => 'text',
					'premium'          => false,
					'block_compatible' => true,
				],
				'textarea'       => [
					'label'            => __( 'Textarea', 'fieldcraft-for-woocommerce' ),
					'category'         => 'text',
					'premium'          => false,
					'block_compatible' => false,
				],
				'number'         => [
					'label'            => __( 'Number', 'fieldcraft-for-woocommerce' ),
					'category'         => 'text',
					'premium'          => false,
					'block_compatible' => true,
				],
				'email'          => [
					'label'            => __( 'Email', 'fieldcraft-for-woocommerce' ),
					'category'         => 'text',
					'premium'          => false,
					'block_compatible' => true,
				],
				'tel'            => [
					'label'            => __( 'Phone', 'fieldcraft-for-woocommerce' ),
					'category'         => 'text',
					'premium'          => false,
					'block_compatible' => true,
				],
				'url'            => [
					'label'            => __( 'URL', 'fieldcraft-for-woocommerce' ),
					'category'         => 'text',
					'premium'          => false,
					'block_compatible' => true,
				],
				'password'       => [
					'label'            => __( 'Password', 'fieldcraft-for-woocommerce' ),
					'category'         => 'text',
					'premium'          => false,
					'block_compatible' => true,
				],
				'hidden'         => [
					'label'            => __( 'Hidden', 'fieldcraft-for-woocommerce' ),
					'category'         => 'text',
					'premium'          => true,
					'block_compatible' => false,
				],
				// Selection
				'select'         => [
					'label'            => __( 'Select', 'fieldcraft-for-woocommerce' ),
					'category'         => 'selection',
					'premium'          => false,
					'block_compatible' => true,
				],
				'radio'          => [
					'label'            => __( 'Radio', 'fieldcraft-for-woocommerce' ),
					'category'         => 'selection',
					'premium'          => false,
					'block_compatible' => true,
				],
				'checkbox'       => [
					'label'            => __( 'Checkbox', 'fieldcraft-for-woocommerce' ),
					'category'         => 'selection',
					'premium'          => false,
					'block_compatible' => true,
				],
				'multiselect'    => [
					'label'            => __( 'Multi-Select', 'fieldcraft-for-woocommerce' ),
					'category'         => 'selection',
					'premium'          => true,
					'block_compatible' => false,
				],
				'multicheckbox'  => [
					'label'            => __( 'Multi-Checkbox', 'fieldcraft-for-woocommerce' ),
					'category'         => 'selection',
					'premium'          => true,
					'block_compatible' => false,
				],
				// Date & Time
				'datepicker'     => [
					'label'            => __( 'Date Picker', 'fieldcraft-for-woocommerce' ),
					'category'         => 'datetime',
					'premium'          => false,
					'block_compatible' => true,
				],
				'timepicker'     => [
					'label'            => __( 'Time Picker', 'fieldcraft-for-woocommerce' ),
					'category'         => 'datetime',
					'premium'          => true,
					'block_compatible' => true,
				],
				'datetimepicker' => [
					'label'            => __( 'Date-Time Picker', 'fieldcraft-for-woocommerce' ),
					'category'         => 'datetime',
					'premium'          => true,
					'block_compatible' => true,
				],
				'daterange'      => [
					'label'            => __( 'Date Range', 'fieldcraft-for-woocommerce' ),
					'category'         => 'datetime',
					'premium'          => true,
					'block_compatible' => true,
				],
				// Upload
				'file'           => [
					'label'            => __( 'File Upload (Premium)', 'fieldcraft-for-woocommerce' ),
					'category'         => 'upload',
					'premium'          => true,
					'disabled'         => true,
					'block_compatible' => false,
				],
				// Display
				'paragraph'      => [
					'label'            => __( 'Paragraph', 'fieldcraft-for-woocommerce' ),
					'category'         => 'display',
					'premium'          => false,
					'block_compatible' => false,
				],
				// Special
				'colorpicker'    => [
					'label'            => __( 'Color Picker', 'fieldcraft-for-woocommerce' ),
					'category'         => 'special',
					'premium'          => true,
					'block_compatible' => true,
				],
			];

			return apply_filters( 'wpccf_field_types', $types );
		}

		/**
		 * Get default WooCommerce checkout fields.
		 */
		public static function get_default_fields() {
			return [
				'billing'  => [
					'billing_first_name' => [
						'type'     => 'text',
						'label'    => __( 'First name', 'fieldcraft-for-woocommerce' ),
						'required' => true,
						'default'  => true,
						'priority' => 10,
						'width'    => 'half-left',
					],
					'billing_last_name'  => [
						'type'     => 'text',
						'label'    => __( 'Last name', 'fieldcraft-for-woocommerce' ),
						'required' => true,
						'default'  => true,
						'priority' => 20,
						'width'    => 'half-right',
					],
					'billing_company'    => [
						'type'     => 'text',
						'label'    => __( 'Company name', 'fieldcraft-for-woocommerce' ),
						'required' => false,
						'default'  => true,
						'priority' => 30,
						'width'    => 'full',
					],
					'billing_country'    => [
						'type'     => 'country',
						'label'    => __( 'Country / Region', 'fieldcraft-for-woocommerce' ),
						'required' => true,
						'default'  => true,
						'priority' => 40,
						'width'    => 'full',
					],
					'billing_address_1'  => [
						'type'     => 'text',
						'label'    => __( 'Street address', 'fieldcraft-for-woocommerce' ),
						'required' => true,
						'default'  => true,
						'priority' => 50,
						'width'    => 'full',
					],
					'billing_address_2'  => [
						'type'     => 'text',
						'label'    => __( 'Apartment, suite, unit, etc.', 'fieldcraft-for-woocommerce' ),
						'required' => false,
						'default'  => true,
						'priority' => 60,
						'width'    => 'full',
					],
					'billing_city'       => [
						'type'     => 'text',
						'label'    => __( 'Town / City', 'fieldcraft-for-woocommerce' ),
						'required' => true,
						'default'  => true,
						'priority' => 70,
						'width'    => 'full',
					],
					'billing_state'      => [
						'type'     => 'state',
						'label'    => __( 'State / County', 'fieldcraft-for-woocommerce' ),
						'required' => true,
						'default'  => true,
						'priority' => 80,
						'width'    => 'half-left',
					],
					'billing_postcode'   => [
						'type'     => 'text',
						'label'    => __( 'Postcode / ZIP', 'fieldcraft-for-woocommerce' ),
						'required' => true,
						'default'  => true,
						'priority' => 90,
						'width'    => 'half-right',
					],
					'billing_phone'      => [
						'type'     => 'tel',
						'label'    => __( 'Phone', 'fieldcraft-for-woocommerce' ),
						'required' => true,
						'default'  => true,
						'priority' => 100,
						'width'    => 'half-left',
					],
					'billing_email'      => [
						'type'     => 'email',
						'label'    => __( 'Email address', 'fieldcraft-for-woocommerce' ),
						'required' => true,
						'default'  => true,
						'priority' => 110,
						'width'    => 'half-right',
					],
				],
				'shipping' => [
					'shipping_first_name' => [
						'type'     => 'text',
						'label'    => __( 'First name', 'fieldcraft-for-woocommerce' ),
						'required' => true,
						'default'  => true,
						'priority' => 10,
						'width'    => 'half-left',
					],
					'shipping_last_name'  => [
						'type'     => 'text',
						'label'    => __( 'Last name', 'fieldcraft-for-woocommerce' ),
						'required' => true,
						'default'  => true,
						'priority' => 20,
						'width'    => 'half-right',
					],
					'shipping_company'    => [
						'type'     => 'text',
						'label'    => __( 'Company name', 'fieldcraft-for-woocommerce' ),
						'required' => false,
						'default'  => true,
						'priority' => 30,
						'width'    => 'full',
					],
					'shipping_country'    => [
						'type'     => 'country',
						'label'    => __( 'Country / Region', 'fieldcraft-for-woocommerce' ),
						'required' => true,
						'default'  => true,
						'priority' => 40,
						'width'    => 'full',
					],
					'shipping_address_1'  => [
						'type'     => 'text',
						'label'    => __( 'Street address', 'fieldcraft-for-woocommerce' ),
						'required' => true,
						'default'  => true,
						'priority' => 50,
						'width'    => 'full',
					],
					'shipping_address_2'  => [
						'type'     => 'text',
						'label'    => __( 'Apartment, suite, unit, etc.', 'fieldcraft-for-woocommerce' ),
						'required' => false,
						'default'  => true,
						'priority' => 60,
						'width'    => 'full',
					],
					'shipping_city'       => [
						'type'     => 'text',
						'label'    => __( 'Town / City', 'fieldcraft-for-woocommerce' ),
						'required' => true,
						'default'  => true,
						'priority' => 70,
						'width'    => 'full',
					],
					'shipping_state'      => [
						'type'     => 'state',
						'label'    => __( 'State / County', 'fieldcraft-for-woocommerce' ),
						'required' => true,
						'default'  => true,
						'priority' => 80,
						'width'    => 'half-left',
					],
					'shipping_postcode'   => [
						'type'     => 'text',
						'label'    => __( 'Postcode / ZIP', 'fieldcraft-for-woocommerce' ),
						'required' => true,
						'default'  => true,
						'priority' => 90,
						'width'    => 'half-right',
					],
				],
				'order'    => [
					'order_comments' => [
						'type'     => 'textarea',
						'label'    => __( 'Order notes', 'fieldcraft-for-woocommerce' ),
						'required' => false,
						'default'  => true,
						'priority' => 10,
						'width'    => 'full',
					],
				],
			];
		}

		/**
		 * Get saved fields configuration for a section.
		 */
		public static function get_fields( $section = 'billing' ) {
			$fields = get_option( 'wpccf_fields_' . $section, [] );

			if ( empty( $fields ) ) {
				$defaults = self::get_default_fields();
				$fields   = $defaults[ $section ] ?? [];
			}

			return apply_filters( 'wpccf_get_fields', $fields, $section );
		}

		/**
		 * Save fields configuration for a section.
		 */
		public static function save_fields( $section, $fields ) {
			update_option( 'wpccf_fields_' . $section, $fields );
		}

		/**
		 * Get custom sections.
		 */
		public static function get_custom_sections() {
			return get_option( 'wpccf_custom_sections', [] );
		}

		/**
		 * Save custom sections.
		 */
		public static function save_custom_sections( $sections ) {
			update_option( 'wpccf_custom_sections', $sections );
		}

		/**
		 * Get available section positions for custom sections.
		 */
		public static function get_section_positions() {
			return [
				'before_customer_details'     => __( 'Before Customer Details', 'fieldcraft-for-woocommerce' ),
				'after_customer_details'      => __( 'After Customer Details', 'fieldcraft-for-woocommerce' ),
				'before_billing_form'         => __( 'Before Billing Form', 'fieldcraft-for-woocommerce' ),
				'after_billing_form'          => __( 'After Billing Form', 'fieldcraft-for-woocommerce' ),
				'before_shipping_form'        => __( 'Before Shipping Form', 'fieldcraft-for-woocommerce' ),
				'after_shipping_form'         => __( 'After Shipping Form', 'fieldcraft-for-woocommerce' ),
				'before_order_notes'          => __( 'Before Order Notes', 'fieldcraft-for-woocommerce' ),
				'after_order_notes'           => __( 'After Order Notes', 'fieldcraft-for-woocommerce' ),
				'before_registration_form'    => __( 'Before Registration Form', 'fieldcraft-for-woocommerce' ),
				'after_registration_form'     => __( 'After Registration Form', 'fieldcraft-for-woocommerce' ),
				'before_terms_and_conditions' => __( 'Before Terms & Conditions', 'fieldcraft-for-woocommerce' ),
				'after_terms_and_conditions'  => __( 'After Terms & Conditions', 'fieldcraft-for-woocommerce' ),
				'before_submit_button'        => __( 'Before Submit Button', 'fieldcraft-for-woocommerce' ),
				'after_submit_button'         => __( 'After Submit Button', 'fieldcraft-for-woocommerce' ),
			];
		}

		/**
		 * Generate a unique field key.
		 */
		public static function generate_field_key( $section = 'billing' ) {
			$prefix = $section . '_wpccf_';
			$key    = '';
			$chars  = 'abcdefghijklmnopqrstuvwxyz0123456789';

			for ( $i = 0; $i < 6; $i ++ ) {
				$key .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
			}

			return $prefix . $key;
		}

		/**
		 * Install default fields on first activation.
		 */
		public static function install_defaults() {
			$installed = get_option( 'wpccf_installed', false );

			if ( ! $installed ) {
				$defaults = self::get_default_fields();

				foreach ( $defaults as $section => $fields ) {
					// Set enabled for all default fields
					foreach ( $fields as $key => &$field ) {
						$field['enabled'] = true;
					}
					update_option( 'wpccf_fields_' . $section, $fields );
				}

				update_option( 'wpccf_installed', true );
				update_option( 'wpccf_settings', [
					'show_in_order'  => 'yes',
					'show_in_email'  => 'yes',
					'show_in_admin'  => 'yes',
					'validate_phone' => 'no',
				] );
			}
		}

		/**
		 * Get all checkout fields grouped by section for condition selectors.
		 * Returns [ 'field:billing_first_name' => 'Billing: First Name', ... ]
		 */
		public static function get_all_field_options() {
			$sections = [ 'billing', 'shipping', 'order' ];

			// Add custom section keys
			$custom_sections = self::get_custom_sections();
			foreach ( $custom_sections as $cs ) {
				if ( ! empty( $cs['key'] ) ) {
					$sections[] = $cs['key'];
				}
			}

			$section_labels = [
				'billing'  => __( 'Billing', 'fieldcraft-for-woocommerce' ),
				'shipping' => __( 'Shipping', 'fieldcraft-for-woocommerce' ),
				'order'    => __( 'Additional', 'fieldcraft-for-woocommerce' ),
			];

			foreach ( $custom_sections as $cs ) {
				if ( ! empty( $cs['key'] ) && ! empty( $cs['title'] ) ) {
					$section_labels[ $cs['key'] ] = $cs['title'];
				}
			}

			$result = [];

			foreach ( $sections as $section ) {
				$fields = self::get_fields( $section );
				$label_prefix = $section_labels[ $section ] ?? $section;

				foreach ( $fields as $key => $field ) {
					if ( ! ( $field['enabled'] ?? true ) ) {
						continue;
					}

					// Skip display-only fields
					if ( ( $field['type'] ?? '' ) === 'paragraph' ) {
						continue;
					}

					$field_label = $field['label'] ?? $key;
					$field_type  = $field['type'] ?? 'text';
					$options     = [];

					// Collect options for select/radio/checkbox types
					if ( in_array( $field_type, [ 'select', 'radio', 'multiselect', 'multicheckbox' ], true ) ) {
						$raw_options = $field['options'] ?? '';
						if ( is_string( $raw_options ) && ! empty( $raw_options ) ) {
							foreach ( explode( "\n", $raw_options ) as $opt ) {
								$opt = trim( $opt );
								if ( $opt !== '' ) {
									// Support "value|label" format
									if ( strpos( $opt, '|' ) !== false ) {
										list( $val, $lbl ) = explode( '|', $opt, 2 );
										$options[ trim( $val ) ] = trim( $lbl );
									} else {
										$options[ $opt ] = $opt;
									}
								}
							}
						}
					} elseif ( $field_type === 'checkbox' ) {
						$options = [ '1' => __( 'Checked', 'fieldcraft-for-woocommerce' ) ];
					}

					$result[ 'field:' . $key ] = [
						'label'   => $label_prefix . ': ' . $field_label,
						'section' => $section,
						'type'    => $field_type,
						'options' => $options,
					];
				}
			}

			return $result;
		}

		/**
		 * Get condition types for conditional logic.
		 */
		public static function get_condition_types() {
			return [
				// Cart
				'cart_subtotal' => [
					'label' => __( 'Cart subtotal', 'fieldcraft-for-woocommerce' ),
					'input' => 'number',
					'group' => 'cart',
				],
				'cart_total' => [
					'label' => __( 'Cart total', 'fieldcraft-for-woocommerce' ),
					'input' => 'number',
					'group' => 'cart',
				],
				'cart_count' => [
					'label' => __( 'Cart total quantity', 'fieldcraft-for-woocommerce' ),
					'input' => 'number',
					'group' => 'cart',
				],
				'cart_weight' => [
					'label' => __( 'Cart weight', 'fieldcraft-for-woocommerce' ),
					'input' => 'number',
					'group' => 'cart',
				],
				// Products
				'products' => [
					'label' => __( 'Specific products', 'fieldcraft-for-woocommerce' ),
					'input' => 'products',
					'group' => 'products',
				],
				// Taxonomies are added dynamically in render_condition_row()
				// Customer
				'user_role' => [
					'label' => __( 'User role', 'fieldcraft-for-woocommerce' ),
					'input' => 'roles',
					'group' => 'customer',
				],
				'user_logged_in' => [
					'label' => __( 'User is logged in', 'fieldcraft-for-woocommerce' ),
					'input' => 'none',
					'group' => 'customer',
				],
				'user_not_logged_in' => [
					'label' => __( 'User is not logged in', 'fieldcraft-for-woocommerce' ),
					'input' => 'none',
					'group' => 'customer',
				],
				'billing_country' => [
					'label' => __( 'Billing country', 'fieldcraft-for-woocommerce' ),
					'input' => 'countries',
					'group' => 'customer',
				],
				'shipping_country' => [
					'label' => __( 'Shipping country', 'fieldcraft-for-woocommerce' ),
					'input' => 'countries',
					'group' => 'customer',
				],
				// Other
				'payment_method' => [
					'label' => __( 'Payment method', 'fieldcraft-for-woocommerce' ),
					'input' => 'payment_methods',
					'group' => 'other',
				],
				'shipping_method' => [
					'label' => __( 'Shipping method', 'fieldcraft-for-woocommerce' ),
					'input' => 'shipping_methods',
					'group' => 'other',
				],
				// Time
				'date_range' => [
					'label' => __( 'Date range', 'fieldcraft-for-woocommerce' ),
					'input' => 'date_range',
					'group' => 'time',
				],
				'date_before' => [
					'label' => __( 'Before date', 'fieldcraft-for-woocommerce' ),
					'input' => 'date',
					'group' => 'time',
				],
				'date_after' => [
					'label' => __( 'After date', 'fieldcraft-for-woocommerce' ),
					'input' => 'date',
					'group' => 'time',
				],
				'time_range' => [
					'label' => __( 'Time range', 'fieldcraft-for-woocommerce' ),
					'input' => 'time_range',
					'group' => 'time',
				],
				'time_before' => [
					'label' => __( 'Before time', 'fieldcraft-for-woocommerce' ),
					'input' => 'time',
					'group' => 'time',
				],
				'time_after' => [
					'label' => __( 'After time', 'fieldcraft-for-woocommerce' ),
					'input' => 'time',
					'group' => 'time',
				],
				'weekly_every' => [
					'label' => __( 'Day of week', 'fieldcraft-for-woocommerce' ),
					'input' => 'day_of_week',
					'group' => 'time',
				],
				'monthly_every' => [
					'label' => __( 'Day of month', 'fieldcraft-for-woocommerce' ),
					'input' => 'number',
					'group' => 'time',
				],
				'month_no' => [
					'label' => __( 'Month', 'fieldcraft-for-woocommerce' ),
					'input' => 'month',
					'group' => 'time',
				],
			];
		}

		/**
		 * Get pricing types for dynamic pricing.
		 */
		public static function get_pricing_types() {
			return [
				'none'                => __( 'No Extra Price', 'fieldcraft-for-woocommerce' ),
				'fixed'               => __( 'Fixed Price', 'fieldcraft-for-woocommerce' ),
				'percent_subtotal'    => __( '% of Subtotal (Premium)', 'fieldcraft-for-woocommerce' ),
				'percent_subtotal_ex' => __( '% of Subtotal (excl. tax) (Premium)', 'fieldcraft-for-woocommerce' ),
				'percent_total'       => __( '% of Cart Total (Premium)', 'fieldcraft-for-woocommerce' ),
			];
		}

		/**
		 * Get pricing types that are only available in the premium version.
		 */
		public static function get_premium_pricing_types() {
			return [ 'percent_subtotal', 'percent_subtotal_ex', 'percent_total' ];
		}

		/**
		 * Check if a WPC plugin is active.
		 */
		public static function is_plugin_active( $plugin ) {
			$checks = [
				'bundles'    => 'woosb_init',
				'composite'  => 'wooco_init',
				'grouped'    => 'woosg_init',
				'wishlist'   => 'woosw_init',
				'compare'    => 'woosc_init',
				'quick_view' => 'woosq_init',
				'fly_cart'   => 'woofc_init',
			];

			if ( isset( $checks[ $plugin ] ) ) {
				return function_exists( $checks[ $plugin ] );
			}

			return false;
		}

		/**
		 * Get width CSS class for a field.
		 */
		public static function get_width_class( $width ) {
			$classes = [
				'full'       => 'form-row-wide',
				'half-left'  => 'form-row-first',
				'half-right' => 'form-row-last',
				'one-third'  => 'form-row-third',
			];

			return $classes[ $width ] ?? 'form-row-wide';
		}
	}

	function Wpccf_Helper() {
		return Wpccf_Helper::instance();
	}
}
