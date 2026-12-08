<?php
/**
 * FieldCraft for WooCommerce — WooCommerce Checkout Block Integration.
 *
 * Registers custom fields using the WooCommerce Additional Checkout Fields API
 * (woocommerce_register_additional_checkout_field) for Block-based checkout.
 *
 * Supported field type mappings:
 *   text, email, tel, url, password, number → 'text' (with attributes)
 *   select, radio                          → 'select'
 *   checkbox                               → 'checkbox'
 *
 * Unsupported types (textarea, file, datepicker, etc.) are skipped with admin notice.
 *
 * @package WPCCF
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpccf_Block_Checkout' ) ) {
	class Wpccf_Block_Checkout {
		protected static $instance = null;

		/**
		 * WPCCF field types that map to WC Block 'text' type.
		 */
		private $text_types = [ 'text', 'email', 'tel', 'url', 'password', 'number', 'datepicker', 'timepicker', 'datetimepicker', 'daterange', 'colorpicker' ];

		/**
		 * WPCCF field types that map to WC Block 'select' type.
		 */
		private $select_types = [ 'select', 'radio' ];

		/**
		 * WPCCF field types that map to WC Block 'checkbox' type.
		 */
		private $checkbox_types = [ 'checkbox' ];

		/**
		 * Track incompatible fields for admin notice.
		 */
		private $incompatible_fields = [];

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		function __construct() {
			// Register fields via the WC Block API
			add_action( 'woocommerce_init', [ $this, 'register_block_fields' ] );

			// Enqueue picker scripts on checkout
			add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ] );

			// Sync field values to WPCCF session for pricing calculation
			add_action( 'woocommerce_set_additional_field_value', [ $this, 'sync_field_to_session' ], 10, 4 );

			// Save field values to order meta (using WPCCF meta key format)
			add_action( 'woocommerce_set_additional_field_value', [ $this, 'save_field_value' ], 10, 4 );

			// Hook into Store API checkout to add fees to the order
			add_action( 'woocommerce_store_api_checkout_update_order_from_request', [ $this, 'add_fees_from_block_checkout' ], 10, 2 );

			// Admin notice for incompatible fields
			add_action( 'admin_notices', [ $this, 'show_incompatible_notice' ] );
		}

		/**
		 * Enqueue picker scripts/styles for Block Checkout.
		 */
		public function enqueue_scripts() {
			if ( ! is_checkout() ) {
				return;
			}

			$picker_types = [ 'datepicker', 'timepicker', 'datetimepicker', 'daterange', 'colorpicker' ];

			// Collect fields that need picker enhancement
			$picker_fields = [];
			$sections      = [ 'billing', 'shipping', 'order' ];

			$custom_sections = Wpccf_Helper::get_custom_sections();
			foreach ( $custom_sections as $cs ) {
				if ( ! empty( $cs['key'] ) ) {
					$sections[] = $cs['key'];
				}
			}

			foreach ( $sections as $section ) {
				$fields = Wpccf_Helper::get_fields( $section );
				foreach ( $fields as $key => $field ) {
					if ( ! ( $field['enabled'] ?? true ) || ! empty( $field['default'] ) ) {
						continue;
					}
					$type = $field['type'] ?? '';
					if ( in_array( $type, $picker_types, true ) ) {
						$picker_fields[ $key ] = [
							'type'        => $type,
							'placeholder' => $field['placeholder'] ?? '',
						];
					}
				}
			}

			if ( empty( $picker_fields ) ) {
				return;
			}

			// Enqueue wpcdpk datepicker library
			wp_enqueue_style( 'wpcdpk', WPCCF_URI . 'assets/libs/wpcdpk/css/datepicker.css', [], WPCCF_VERSION );
			wp_enqueue_script( 'wpcdpk', WPCCF_URI . 'assets/libs/wpcdpk/js/datepicker.js', [ 'jquery' ], WPCCF_VERSION, true );

			// Enqueue block checkout enhancements
			wp_enqueue_style( 'wpccf-block-checkout', WPCCF_URI . 'assets/css/block-checkout.css', [ 'wpcdpk' ], WPCCF_VERSION );
			wp_enqueue_script( 'wpccf-block-checkout', WPCCF_URI . 'assets/js/block-checkout.js', [ 'jquery', 'wpcdpk' ], WPCCF_VERSION, true );

			wp_localize_script( 'wpccf-block-checkout', 'wpccf_block', [
				'picker_fields' => $picker_fields,
			] );
		}

		/**
		 * Register custom checkout fields using WC Block API.
		 */
		public function register_block_fields() {
			if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
				return;
			}

			$sections_map = [
				'billing'  => 'address',
				'shipping' => 'address',
				'order'    => 'order',
			];

			foreach ( $sections_map as $section => $location ) {
				$fields = Wpccf_Helper::get_fields( $section );

				foreach ( $fields as $key => $field ) {
					// Skip disabled and default WC fields
					if ( ! ( $field['enabled'] ?? true ) || ! empty( $field['default'] ) ) {
						continue;
					}

					// Skip display-only fields
					if ( in_array( $field['type'] ?? '', [ 'paragraph', 'heading' ], true ) ) {
						continue;
					}

					$this->register_single_field( $key, $field, $location );
				}
			}

			// Register custom section fields in 'order' location
			$custom_sections = Wpccf_Helper::get_custom_sections();
			foreach ( $custom_sections as $cs ) {
				$section_key = $cs['key'] ?? '';
				if ( empty( $section_key ) ) {
					continue;
				}

				$fields = Wpccf_Helper::get_fields( $section_key );
				foreach ( $fields as $key => $field ) {
					if ( ! ( $field['enabled'] ?? true ) ) {
						continue;
					}
					if ( in_array( $field['type'] ?? '', [ 'paragraph', 'heading' ], true ) ) {
						continue;
					}

					$this->register_single_field( $key, $field, 'order' );
				}
			}
		}

		/**
		 * Register a single field via the WC Block API.
		 *
		 * @param string $key   Field key.
		 * @param array  $field Field configuration from WPCCF.
		 * @param string $location WC Block location (address, contact, order).
		 */
		private function register_single_field( $key, $field, $location ) {
			$field_type = $field['type'] ?? 'text';
			$block_type = $this->map_field_type( $field_type );

			if ( ! $block_type ) {
				// Track incompatible field for admin notice
				$this->incompatible_fields[] = [
					'key'   => $key,
					'label' => $field['label'] ?? $key,
					'type'  => $field_type,
				];
				return;
			}

			$options = [
				'id'       => 'wpccf/' . $key,
				'label'    => $field['label'] ?? $key,
				'location' => $location,
				'type'     => $block_type,
				'required' => ! empty( $field['required'] ),
			];

			// Add attributes for text fields
			if ( 'text' === $block_type ) {
				$attributes = [];

				// Set placeholder from field config (if defined)
				if ( ! empty( $field['placeholder'] ) ) {
					$options['placeholder'] = $field['placeholder'];
				}

				if ( ! empty( $field['max_length'] ) ) {
					$attributes['maxLength'] = (int) $field['max_length'];
				}

				// Map autocomplete hints based on original type
				$autocomplete_map = [
					'email' => 'email',
					'tel'   => 'tel',
					'url'   => 'url',
				];
				if ( isset( $autocomplete_map[ $field_type ] ) ) {
					$attributes['autocomplete'] = $autocomplete_map[ $field_type ];
				}

				if ( ! empty( $attributes ) ) {
					$options['attributes'] = $attributes;
				}
			}

			// Add options for select fields
			if ( 'select' === $block_type ) {
				$options['options'] = $this->parse_select_options( $field );
			}

			// Add sanitize callback
			$options['sanitize_callback'] = function ( $value ) use ( $field_type ) {
				if ( 'email' === $field_type ) {
					return sanitize_email( $value );
				}
				if ( 'url' === $field_type ) {
					return esc_url_raw( $value );
				}
				if ( 'number' === $field_type ) {
					return is_numeric( $value ) ? $value : '';
				}
				return sanitize_text_field( $value );
			};

			// Add validate callback
			$options['validate_callback'] = function ( $value ) use ( $field, $field_type ) {
				if ( 'email' === $field_type && ! empty( $value ) && ! is_email( $value ) ) {
					return new \WP_Error(
						'wpccf_invalid_email',
						/* translators: %s: field label */
						sprintf( __( '%s is not a valid email address.', 'fieldcraft-for-woocommerce' ), esc_html( $field['label'] ?? '' ) )
					);
				}

				if ( 'number' === $field_type && ! empty( $value ) ) {
					if ( ! is_numeric( $value ) ) {
						return new \WP_Error(
							'wpccf_invalid_number',
							/* translators: %s: field label */
							sprintf( __( '%s must be a number.', 'fieldcraft-for-woocommerce' ), esc_html( $field['label'] ?? '' ) )
						);
					}
					if ( ! empty( $field['num_min'] ) && (float) $value < (float) $field['num_min'] ) {
						return new \WP_Error(
							'wpccf_min_value',
							/* translators: 1: field label, 2: minimum value */
							sprintf( __( '%1$s must be at least %2$s.', 'fieldcraft-for-woocommerce' ), esc_html( $field['label'] ?? '' ), esc_html( $field['num_min'] ) )
						);
					}
					if ( ! empty( $field['num_max'] ) && (float) $value > (float) $field['num_max'] ) {
						return new \WP_Error(
							'wpccf_max_value',
							/* translators: 1: field label, 2: maximum value */
							sprintf( __( '%1$s must be no more than %2$s.', 'fieldcraft-for-woocommerce' ), esc_html( $field['label'] ?? '' ), esc_html( $field['num_max'] ) )
						);
					}
				}

				if ( ! empty( $field['min_length'] ) && ! empty( $value ) && strlen( $value ) < (int) $field['min_length'] ) {
					return new \WP_Error(
						'wpccf_min_length',
						/* translators: 1: field label, 2: minimum characters */
						sprintf( __( '%1$s requires at least %2$d characters.', 'fieldcraft-for-woocommerce' ), esc_html( $field['label'] ?? '' ), (int) $field['min_length'] )
					);
				}

				// Validate date/time/color formats
				if ( ! empty( $value ) ) {
					$label = esc_html( $field['label'] ?? '' );

					if ( 'datepicker' === $field_type && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
						return new \WP_Error(
							'wpccf_invalid_date',
							/* translators: %s: field label */
							sprintf( __( '%s must be in YYYY-MM-DD format.', 'fieldcraft-for-woocommerce' ), $label )
						);
					}

					if ( 'timepicker' === $field_type && ! preg_match( '/^\d{2}:\d{2}$/', $value ) ) {
						return new \WP_Error(
							'wpccf_invalid_time',
							/* translators: %s: field label */
							sprintf( __( '%s must be in HH:MM format.', 'fieldcraft-for-woocommerce' ), $label )
						);
					}

					if ( 'datetimepicker' === $field_type && ! preg_match( '/^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}$/', $value ) ) {
						return new \WP_Error(
							'wpccf_invalid_datetime',
							/* translators: %s: field label */
							sprintf( __( '%s must be in YYYY-MM-DD HH:MM format.', 'fieldcraft-for-woocommerce' ), $label )
						);
					}

					if ( 'colorpicker' === $field_type && ! preg_match( '/^#[0-9a-fA-F]{6}$/', $value ) ) {
						return new \WP_Error(
							'wpccf_invalid_color',
							/* translators: %s: field label */
							sprintf( __( '%s must be a valid hex color (e.g. #FF0000).', 'fieldcraft-for-woocommerce' ), $label )
						);
					}
				}

				return true;
			};

			try {
				woocommerce_register_additional_checkout_field( $options );
			} catch ( \Exception $e ) {
				// Field registration failed — log silently
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					error_log( 'WPCCF Block Checkout: Failed to register field "' . $key . '": ' . $e->getMessage() );
				}
			}
		}

		/**
		 * Map WPCCF field type to WC Block supported type.
		 *
		 * @param string $type WPCCF field type.
		 * @return string|false WC Block type or false if unsupported.
		 */
		private function map_field_type( $type ) {
			if ( in_array( $type, $this->text_types, true ) ) {
				return 'text';
			}
			if ( in_array( $type, $this->select_types, true ) ) {
				return 'select';
			}
			if ( in_array( $type, $this->checkbox_types, true ) ) {
				return 'checkbox';
			}
			return false;
		}

		/**
		 * Parse WPCCF options string/array into WC Block select format.
		 *
		 * @param array $field Field config.
		 * @return array Array of [ 'value' => '', 'label' => '' ].
		 */
		private function parse_select_options( $field ) {
			$raw_options = $field['options'] ?? '';
			$result      = [];

			if ( is_string( $raw_options ) ) {
				$lines = array_filter( array_map( 'trim', explode( "\n", $raw_options ) ) );
				foreach ( $lines as $line ) {
					if ( strpos( $line, '|' ) !== false ) {
						list( $value, $label ) = explode( '|', $line, 2 );
						$result[] = [
							'value' => sanitize_text_field( trim( $value ) ),
							'label' => sanitize_text_field( trim( $label ) ),
						];
					} else {
						$result[] = [
							'value' => sanitize_title( $line ),
							'label' => sanitize_text_field( $line ),
						];
					}
				}
			} elseif ( is_array( $raw_options ) ) {
				foreach ( $raw_options as $value => $label ) {
					$result[] = [
						'value' => sanitize_text_field( (string) $value ),
						'label' => sanitize_text_field( (string) $label ),
					];
				}
			}

			return $result;
		}

		/**
		 * Sync field value to WPCCF session store when set via Block API.
		 * This makes field values available to Wpccf_Pricing during cart fee calculation.
		 *
		 * @param string $key       The field key (e.g., 'wpccf/billing_company_name').
		 * @param mixed  $value     The field value.
		 * @param string $group     The group (billing, shipping, other).
		 * @param mixed  $wc_object The WC order or customer object.
		 */
		public function sync_field_to_session( $key, $value, $group, $wc_object ) {
			if ( strpos( $key, 'wpccf/' ) !== 0 ) {
				return;
			}

			$field_key = substr( $key, 6 ); // Remove 'wpccf/' prefix

			if ( WC()->session ) {
				$posted = WC()->session->get( 'wpccf_posted_fields', [] );
				$posted[ $field_key ] = sanitize_text_field( $value );
				WC()->session->set( 'wpccf_posted_fields', $posted );
			}
		}

		/**
		 * Save field value to order meta using WPCCF meta key format.
		 *
		 * @param string $key       The field key (e.g., 'wpccf/billing_company_name').
		 * @param mixed  $value     The field value.
		 * @param string $group     The group (billing, shipping, other).
		 * @param mixed  $wc_object The WC order or customer object.
		 */
		public function save_field_value( $key, $value, $group, $wc_object ) {
			// Only handle our fields
			if ( strpos( $key, 'wpccf/' ) !== 0 ) {
				return;
			}

			// Extract the original field key
			$field_key = substr( $key, 6 ); // Remove 'wpccf/' prefix

			if ( $wc_object instanceof \WC_Order && ! empty( $value ) ) {
				$wc_object->update_meta_data( '_' . $field_key, sanitize_text_field( $value ) );
				$wc_object->save();
			}
		}

		/**
		 * Add fees from Block checkout fields directly to the order.
		 *
		 * In Block checkout, field values are submitted with the order request.
		 * We read them from the request and add fees to the order.
		 *
		 * @param \WC_Order          $order   The order object.
		 * @param \WP_REST_Request   $request The Store API request.
		 */
		public function add_fees_from_block_checkout( $order, $request ) {
			$additional_fields = $request->get_param( 'additional_fields' ) ?? [];

			if ( empty( $additional_fields ) ) {
				return;
			}

			// Sync all WPCCF field values to session for pricing
			foreach ( $additional_fields as $field_id => $value ) {
				if ( strpos( $field_id, 'wpccf/' ) === 0 ) {
					$field_key = substr( $field_id, 6 );
					if ( WC()->session ) {
						$posted = WC()->session->get( 'wpccf_posted_fields', [] );
						$posted[ $field_key ] = sanitize_text_field( $value );
						WC()->session->set( 'wpccf_posted_fields', $posted );
					}
				}
			}

			// Recalculate cart fees with the new field values
			if ( WC()->cart ) {
				WC()->cart->calculate_fees();
				WC()->cart->calculate_totals();

				// Update the order totals from the recalculated cart
				$order->set_total( WC()->cart->get_total( 'edit' ) );
			}
		}

		/**
		 * Display custom fields in admin order detail (billing + order + custom sections).
		 */
		public function display_admin_order( $order ) {
			if ( Wpccf_Helper::get_setting( 'show_in_admin', 'yes' ) !== 'yes' ) {
				return;
			}

			$this->display_fields_for_section( $order, 'billing' );
			$this->display_fields_for_section( $order, 'order' );

			$custom_sections = Wpccf_Helper::get_custom_sections();
			foreach ( $custom_sections as $cs ) {
				if ( ! empty( $cs['key'] ) ) {
					$this->display_fields_for_section( $order, $cs['key'] );
				}
			}
		}

		/**
		 * Display custom fields in admin order detail (shipping).
		 */
		public function display_admin_order_shipping( $order ) {
			if ( Wpccf_Helper::get_setting( 'show_in_admin', 'yes' ) !== 'yes' ) {
				return;
			}

			$this->display_fields_for_section( $order, 'shipping' );
		}

		/**
		 * Display custom fields on My Account order detail.
		 */
		public function display_order_detail( $order ) {
			$output = $this->collect_fields_for_display( $order );

			if ( empty( $output ) ) {
				return;
			}

			echo '<div class="wpccf-order-fields">';
			echo '<h2>' . esc_html__( 'Additional Information', 'fieldcraft-for-woocommerce' ) . '</h2>';
			echo '<table class="woocommerce-table"><tbody>';
			foreach ( $output as $item ) {
				echo '<tr><th>' . esc_html( $item['label'] ) . '</th><td>' . esc_html( $item['value'] ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
		}

		/**
		 * Display custom fields in order emails.
		 */
		public function display_order_email( $order, $sent_to_admin, $plain_text, $email ) {
			if ( Wpccf_Helper::get_setting( 'show_in_email', 'yes' ) !== 'yes' ) {
				return;
			}

			$output = $this->collect_fields_for_display( $order );

			if ( empty( $output ) ) {
				return;
			}

			if ( $plain_text ) {
				echo "\n" . esc_html__( 'Additional Information', 'fieldcraft-for-woocommerce' ) . "\n";
				foreach ( $output as $item ) {
					echo esc_html( $item['label'] ) . ': ' . esc_html( $item['value'] ) . "\n";
				}
			} else {
				echo '<h2>' . esc_html__( 'Additional Information', 'fieldcraft-for-woocommerce' ) . '</h2>';
				echo '<table cellspacing="0" cellpadding="6" border="1" style="width:100%;"><tbody>';
				foreach ( $output as $item ) {
					echo '<tr><th>' . esc_html( $item['label'] ) . '</th><td>' . esc_html( $item['value'] ) . '</td></tr>';
				}
				echo '</tbody></table>';
			}
		}

		/**
		 * Display fields for a specific section in admin order.
		 */
		private function display_fields_for_section( $order, $section ) {
			$fields     = Wpccf_Helper::get_fields( $section );
			$has_output = false;

			foreach ( $fields as $key => $field ) {
				if ( ! empty( $field['default'] ) || ! ( $field['enabled'] ?? true ) ) {
					continue;
				}
				if ( in_array( $field['type'] ?? '', [ 'paragraph' ], true ) ) {
					continue;
				}

				$value = $order->get_meta( '_' . $key );
				if ( $value !== '' && $value !== false ) {
					if ( ! $has_output ) {
						echo '<div class="wpccf-admin-fields" style="margin-top:12px;">';
						$has_output = true;
					}
					echo '<p><strong>' . esc_html( $field['label'] ?? $key ) . ':</strong> ' . esc_html( $value ) . '</p>';
				}
			}

			if ( $has_output ) {
				echo '</div>';
			}
		}

		/**
		 * Collect all custom fields for order display.
		 */
		private function collect_fields_for_display( $order ) {
			$output = [];

			foreach ( [ 'billing', 'shipping', 'order' ] as $section ) {
				$fields = Wpccf_Helper::get_fields( $section );
				foreach ( $fields as $key => $field ) {
					if ( ! empty( $field['default'] ) || ! ( $field['enabled'] ?? true ) ) {
						continue;
					}
					if ( in_array( $field['type'] ?? '', [ 'paragraph' ], true ) ) {
						continue;
					}

					$value = $order->get_meta( '_' . $key );
					if ( $value !== '' && $value !== false ) {
						$output[] = [
							'label' => $field['label'] ?? $key,
							'value' => $value,
						];
					}
				}
			}

			// Custom sections
			$custom_sections = Wpccf_Helper::get_custom_sections();
			foreach ( $custom_sections as $cs ) {
				$section_key = $cs['key'] ?? '';
				if ( empty( $section_key ) ) {
					continue;
				}

				$fields = Wpccf_Helper::get_fields( $section_key );
				foreach ( $fields as $key => $field ) {
					if ( ! ( $field['enabled'] ?? true ) ) {
						continue;
					}
					if ( in_array( $field['type'] ?? '', [ 'paragraph' ], true ) ) {
						continue;
					}

					$value = $order->get_meta( '_' . $key );
					if ( $value !== '' && $value !== false ) {
						$output[] = [
							'label' => $field['label'] ?? $key,
							'value' => $value,
						];
					}
				}
			}

			return $output;
		}

		/**
		 * Show admin notice when incompatible fields are detected.
		 */
		public function show_incompatible_notice() {
			if ( empty( $this->incompatible_fields ) ) {
				return;
			}

			// Only show on WooCommerce or plugin settings pages
			$screen = get_current_screen();
			if ( ! $screen || ! in_array( $screen->id, [ 'woocommerce_page_wpccf', 'woocommerce_page_wc-settings' ], true ) ) {
				return;
			}

			$field_list = array_map( function ( $f ) {
				return sprintf( '<strong>%s</strong> (%s)', esc_html( $f['label'] ), esc_html( $f['type'] ) );
			}, $this->incompatible_fields );

			echo '<div class="notice notice-warning">';
			echo '<p><strong>' . esc_html__( 'FieldCraft for WooCommerce — Block Checkout Compatibility', 'fieldcraft-for-woocommerce' ) . '</strong></p>';
			echo '<p>' . esc_html__( 'The following fields are not compatible with the WooCommerce Checkout Block and will not be displayed:', 'fieldcraft-for-woocommerce' ) . '</p>';
			echo '<p>' . wp_kses_post( implode( ', ', $field_list ) ) . '</p>';
			echo '<p>' . esc_html__( 'Supported field types for Block Checkout: Text, Email, Phone, URL, Number, Password, Select, Radio, Checkbox.', 'fieldcraft-for-woocommerce' ) . '</p>';
			echo '</div>';
		}

		/**
		 * Check if the current checkout page uses the Block checkout.
		 *
		 * @return bool
		 */
		public static function is_block_checkout() {
			$checkout_page_id = wc_get_page_id( 'checkout' );

			if ( $checkout_page_id <= 0 ) {
				return false;
			}

			$post = get_post( $checkout_page_id );
			if ( ! $post ) {
				return false;
			}

			return has_block( 'woocommerce/checkout', $post );
		}
	}
}
