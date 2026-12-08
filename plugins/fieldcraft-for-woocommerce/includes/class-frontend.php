<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpccf_Frontend' ) ) {
	class Wpccf_Frontend {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		function __construct() {
			// Modify checkout fields
			add_filter( 'woocommerce_checkout_fields', [ $this, 'modify_checkout_fields' ], 99 );
			add_filter( 'woocommerce_form_field_paragraph', [ $this, 'render_paragraph_field' ], 10, 4 );

			// Validate custom fields
			add_action( 'woocommerce_checkout_process', [ $this, 'validate_fields' ] );

			// Save custom field values to order
			add_action( 'woocommerce_checkout_update_order_meta', [ $this, 'save_fields' ] );

			// Display custom fields on order detail pages
			add_action( 'woocommerce_admin_order_data_after_billing_address', [ $this, 'display_admin_order' ] );
			add_action( 'woocommerce_admin_order_data_after_shipping_address', [ $this, 'display_admin_order_shipping' ] );
			add_action( 'woocommerce_order_details_after_order_table', [ $this, 'display_order_detail' ] );
			add_action( 'woocommerce_email_after_order_table', [ $this, 'display_order_email' ], 10, 4 );

			// Enqueue frontend assets
			add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_scripts' ] );

			// Custom sections hooks
			add_action( 'woocommerce_checkout_before_customer_details', [ $this, 'render_sections_before_customer' ] );
			add_action( 'woocommerce_checkout_after_customer_details', [ $this, 'render_sections_after_customer' ] );
			add_action( 'woocommerce_before_checkout_billing_form', [ $this, 'render_sections_before_billing' ] );
			add_action( 'woocommerce_after_checkout_billing_form', [ $this, 'render_sections_after_billing' ] );
			add_action( 'woocommerce_before_checkout_shipping_form', [ $this, 'render_sections_before_shipping' ] );
			add_action( 'woocommerce_after_checkout_shipping_form', [ $this, 'render_sections_after_shipping' ] );
			add_action( 'woocommerce_before_order_notes', [ $this, 'render_sections_before_order_notes' ] );
			add_action( 'woocommerce_after_order_notes', [ $this, 'render_sections_after_order_notes' ] );
			add_action( 'woocommerce_before_checkout_registration_form', [ $this, 'render_sections_before_registration' ] );
			add_action( 'woocommerce_after_checkout_registration_form', [ $this, 'render_sections_after_registration' ] );
			add_action( 'woocommerce_checkout_before_terms_and_conditions', [ $this, 'render_sections_before_terms' ] );
			add_action( 'woocommerce_checkout_after_terms_and_conditions', [ $this, 'render_sections_after_terms' ] );
			add_action( 'woocommerce_review_order_before_submit', [ $this, 'render_sections_before_submit' ] );
			add_action( 'woocommerce_review_order_after_submit', [ $this, 'render_sections_after_submit' ] );

			// AJAX handler for dynamic field updates
			add_action( 'wp_ajax_wpccf_update_fields', [ $this, 'ajax_update_fields' ] );
			add_action( 'wp_ajax_nopriv_wpccf_update_fields', [ $this, 'ajax_update_fields' ] );
		}

		/**
		 * Enqueue frontend assets on checkout page.
		 */
		function enqueue_scripts() {
			if ( ! is_checkout() ) {
				return;
			}

			wp_enqueue_style( 'wpcdpk', WPCCF_URI . 'assets/libs/wpcdpk/css/datepicker.css', [], WPCCF_VERSION );
			wp_enqueue_script( 'wpcdpk', WPCCF_URI . 'assets/libs/wpcdpk/js/datepicker.js', [ 'jquery' ], WPCCF_VERSION, true );

			wp_enqueue_style( 'wpccf-frontend', WPCCF_URI . 'assets/css/frontend.css', [ 'wpcdpk' ], WPCCF_VERSION );
			wp_enqueue_script( 'wpccf-frontend', WPCCF_URI . 'assets/js/frontend.js', [ 'jquery', 'wpcdpk' ], WPCCF_VERSION, true );

			// Collect all conditional fields data for JS
			$conditions_data = [];
			foreach ( [ 'billing', 'shipping', 'order' ] as $section ) {
				$fields = Wpccf_Helper::get_fields( $section );
				$conditions_data = array_merge(
					$conditions_data,
					Wpccf_Conditions::get_frontend_conditions( $fields, $section )
				);
			}

			// Also collect conditions from custom section fields
			$custom_sections = Wpccf_Helper::get_custom_sections();
			foreach ( $custom_sections as $cs ) {
				$cs_key = $cs['key'] ?? '';
				if ( ! empty( $cs_key ) ) {
					$fields = Wpccf_Helper::get_fields( $cs_key );
					$conditions_data = array_merge(
						$conditions_data,
						Wpccf_Conditions::get_frontend_conditions( $fields, $cs_key )
					);
				}
			}

			wp_localize_script( 'wpccf-frontend', 'wpccf_vars', [
				'ajax_url'   => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'wpccf_frontend' ),
				'conditions' => $conditions_data,
				'i18n'       => [
					'required'     => __( 'This field is required.', 'fieldcraft-for-woocommerce' ),
					'invalid_email' => __( 'Please enter a valid email address.', 'fieldcraft-for-woocommerce' ),
					'invalid_phone' => __( 'Please enter a valid phone number.', 'fieldcraft-for-woocommerce' ),
					'invalid_url'   => __( 'Please enter a valid URL.', 'fieldcraft-for-woocommerce' ),
					/* translators: %d: minimum number of characters */
					'min_length'    => __( 'Minimum %d characters required.', 'fieldcraft-for-woocommerce' ),
					/* translators: %d: maximum number of characters */
					'max_length'    => __( 'Maximum %d characters allowed.', 'fieldcraft-for-woocommerce' ),
				],
			] );
		}

		/**
		 * Modify WooCommerce checkout fields based on saved configuration.
		 */
		function modify_checkout_fields( $fields ) {
			$sections_map = [
				'billing'  => 'billing',
				'shipping' => 'shipping',
				'order'    => 'order',
			];

			foreach ( $sections_map as $wc_key => $our_key ) {
				$saved_fields = Wpccf_Helper::get_fields( $our_key );

				if ( empty( $saved_fields ) ) {
					continue;
				}

				$new_fields = [];

				foreach ( $saved_fields as $field_key => $field_data ) {
					// Skip disabled fields
					if ( ! ( $field_data['enabled'] ?? true ) ) {
						continue;
					}

					// Check conditions server-side
					$initially_hidden = false;
					if ( ! empty( $field_data['conditions'] ) ) {
						$logic  = $field_data['conditions_logic'] ?? 'and';
						$action = $field_data['conditions_action'] ?? 'show';
						$result = Wpccf_Conditions::evaluate( $field_data['conditions'], $logic );

						if ( ( $action === 'show' && ! $result ) || ( $action === 'hide' && $result ) ) {
							// Check if any condition is client-side evaluatable
							$has_client_condition = false;
							$client_types = [ 'payment_method', 'shipping_method', 'billing_country', 'shipping_country' ];
							foreach ( $field_data['conditions'] as $cond ) {
								$ctype = $cond['type'] ?? '';
								if ( in_array( $ctype, $client_types, true ) || strpos( $ctype, 'field:' ) === 0 ) {
									$has_client_condition = true;
									break;
								}
							}

							if ( $has_client_condition ) {
								// Render the field but mark it as initially hidden for JS to toggle
								$initially_hidden = true;
							} else {
								continue;
							}
						}
					}

					// Display-only types — add with their own type
					if ( in_array( $field_data['type'] ?? '', [ 'paragraph' ], true ) ) {
						$wc_field = [
							'type'     => $field_data['type'],
							'label'    => $field_data['label'] ?? '',
							'required' => false,
							'class'    => [ Wpccf_Helper::get_width_class( $field_data['width'] ?? 'full' ), 'wpccf-display-field' ],
							'priority' => $field_data['priority'] ?? 50,
							'default'  => $field_data['display_text'] ?? '',
						];

						if ( ! empty( $field_data['css_class'] ) ) {
							$wc_field['class'][] = $field_data['css_class'];
						}

						if ( $initially_hidden ) {
							$wc_field['class'][] = 'wpccf-hidden';
						}

						$new_fields[ $field_key ] = $wc_field;
						continue;
					}

					$wc_field = [
						'type'        => $this->map_field_type( $field_data['type'] ?? 'text' ),
						'label'       => $field_data['label'] ?? '',
						'placeholder' => $field_data['placeholder'] ?? '',
						'required'    => ! empty( $field_data['required'] ),
						'class'       => [ Wpccf_Helper::get_width_class( $field_data['width'] ?? 'full' ) ],
						'priority'    => $field_data['priority'] ?? 50,
						'default'     => $field_data['default_value'] ?? '',
					];

					// Add custom CSS class
					if ( ! empty( $field_data['css_class'] ) ) {
						$wc_field['class'][] = $field_data['css_class'];
					}

					// Add wpccf identifier class
					if ( empty( $field_data['default'] ) ) {
						$wc_field['class'][] = 'wpccf-custom-field';
					}

					// Initially hide fields with client-side conditions that haven't matched yet
					if ( $initially_hidden ) {
						$wc_field['class'][] = 'wpccf-hidden';
					}

					// Add input classes for JS initiation
					$wc_field['input_class'] = [ 'wpccf-input' ];
					if ( in_array( $field_data['type'] ?? '', [ 'datepicker', 'timepicker', 'datetimepicker', 'daterange', 'colorpicker' ], true ) ) {
						$wc_field['input_class'][] = 'wpccf-' . $field_data['type'];
					}

					// Handle select/radio/multi-checkbox/multi-select options
					if ( in_array( $field_data['type'], [ 'select', 'radio', 'multiselect', 'multicheckbox' ], true ) ) {
						$options = $this->parse_options( $field_data['options'] ?? '' );
						if ( $field_data['type'] === 'select' ) {
							// Add placeholder option
							$options = [ '' => $field_data['placeholder'] ?? __( '— Please select —', 'fieldcraft-for-woocommerce' ) ] + $options;
						}
						$wc_field['options'] = $options;
					}

					// Add custom_attributes for number fields (min/max/step)
					if ( ( $field_data['type'] ?? '' ) === 'number' ) {
						$custom_attrs = [];
						if ( isset( $field_data['num_min'] ) && $field_data['num_min'] !== '' ) {
							$custom_attrs['min'] = $field_data['num_min'];
						}
						if ( isset( $field_data['num_max'] ) && $field_data['num_max'] !== '' ) {
							$custom_attrs['max'] = $field_data['num_max'];
						}
						if ( isset( $field_data['num_step'] ) && $field_data['num_step'] !== '' ) {
							$custom_attrs['step'] = $field_data['num_step'];
						}
						if ( ! empty( $custom_attrs ) ) {
							$wc_field['custom_attributes'] = $custom_attrs;
						}
					}

					// Add maxlength attribute for text-like fields
					if ( ! empty( $field_data['max_length'] ) ) {
						$wc_field['custom_attributes'] = array_merge(
							$wc_field['custom_attributes'] ?? [],
							[ 'maxlength' => (int) $field_data['max_length'] ]
						);
					}

					$new_fields[ $field_key ] = $wc_field;
				}

				$fields[ $wc_key ] = $new_fields;
			}

			return $fields;
		}

		/**
		 * Map custom field type to WooCommerce field type.
		 */
		protected function map_field_type( $type ) {
			$map = [
				'text'           => 'text',
				'textarea'       => 'textarea',
				'number'         => 'number',
				'email'          => 'email',
				'tel'            => 'tel',
				'url'            => 'url',
				'password'       => 'password',
				'hidden'         => 'hidden',
				'select'         => 'select',
				'radio'          => 'radio',
				'checkbox'       => 'checkbox',
				'multiselect'    => 'select',
				'multicheckbox'  => 'checkbox',
				'datepicker'     => 'text',
				'timepicker'     => 'text',
				'datetimepicker' => 'text',
				'daterange'      => 'text',
				'colorpicker'    => 'text',
				'country'        => 'country',
				'state'          => 'state',
			];

			return $map[ $type ] ?? 'text';
		}

		/**
		 * Parse options string to array.
		 */
		protected function parse_options( $options_string ) {
			if ( is_array( $options_string ) ) {
				return $options_string;
			}

			$options = [];
			$lines   = array_filter( array_map( 'trim', explode( "\n", $options_string ) ) );

			foreach ( $lines as $line ) {
				if ( strpos( $line, '|' ) !== false ) {
					list( $value, $label ) = explode( '|', $line, 2 );
					$options[ trim( $value ) ] = trim( $label );
				} else {
					$options[ sanitize_title( $line ) ] = $line;
				}
			}

			return $options;
		}

		/**
		 * Validate custom fields during checkout.
		 */
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified by WooCommerce checkout
		function validate_fields() {
			// Validate standard section fields
			foreach ( [ 'billing', 'shipping', 'order' ] as $section ) {
				$this->validate_section_fields( $section );
			}

			// Validate custom section fields
			$custom_sections = Wpccf_Helper::get_custom_sections();
			foreach ( $custom_sections as $cs ) {
				$cs_key = $cs['key'] ?? '';
				if ( ! empty( $cs_key ) && ( $cs['enabled'] ?? true ) ) {
					$this->validate_section_fields( $cs_key );
				}
			}
		}

		/**
		 * Validate fields within a specific section.
		 */
		protected function validate_section_fields( $section ) {
			$fields = Wpccf_Helper::get_fields( $section );

			foreach ( $fields as $key => $field ) {
				if ( ! ( $field['enabled'] ?? true ) ) {
					continue;
				}

				// Skip default WC fields (they handle their own validation)
				if ( ! empty( $field['default'] ) ) {
					continue;
				}

				$value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';

				// Required validation
				if ( ! empty( $field['required'] ) && empty( $value ) ) {
					/* translators: %s: field label */
					wc_add_notice( sprintf( __( '%s is a required field.', 'fieldcraft-for-woocommerce' ), '<strong>' . esc_html( $field['label'] ) . '</strong>' ), 'error' );
				}

				// Email validation
				if ( ( $field['type'] ?? '' ) === 'email' && ! empty( $value ) && ! is_email( $value ) ) {
					/* translators: %s: field label */
					wc_add_notice( sprintf( __( '%s is not a valid email address.', 'fieldcraft-for-woocommerce' ), '<strong>' . esc_html( $field['label'] ) . '</strong>' ), 'error' );
				}

				// Min/Max length validation (text-like fields)
				if ( ! empty( $field['min_length'] ) && ! empty( $value ) && strlen( $value ) < (int) $field['min_length'] ) {
					/* translators: 1: field label, 2: minimum length */
					wc_add_notice( sprintf( __( '%1$s must be at least %2$d characters.', 'fieldcraft-for-woocommerce' ), '<strong>' . esc_html( $field['label'] ) . '</strong>', (int) $field['min_length'] ), 'error' );
				}

				if ( ! empty( $field['max_length'] ) && ! empty( $value ) && strlen( $value ) > (int) $field['max_length'] ) {
					/* translators: 1: field label, 2: maximum length */
					wc_add_notice( sprintf( __( '%1$s must be less than %2$d characters.', 'fieldcraft-for-woocommerce' ), '<strong>' . esc_html( $field['label'] ) . '</strong>', (int) $field['max_length'] ), 'error' );
				}

				// Number min/max validation
				if ( ( $field['type'] ?? '' ) === 'number' && $value !== '' ) {
					$num_value = floatval( $value );

					if ( isset( $field['num_min'] ) && $field['num_min'] !== '' && $num_value < floatval( $field['num_min'] ) ) {
						/* translators: 1: field label, 2: minimum value */
						wc_add_notice( sprintf( __( '%1$s must be at least %2$s.', 'fieldcraft-for-woocommerce' ), '<strong>' . esc_html( $field['label'] ) . '</strong>', esc_html( $field['num_min'] ) ), 'error' );
					}

					if ( isset( $field['num_max'] ) && $field['num_max'] !== '' && $num_value > floatval( $field['num_max'] ) ) {
						/* translators: 1: field label, 2: maximum value */
						wc_add_notice( sprintf( __( '%1$s must be no more than %2$s.', 'fieldcraft-for-woocommerce' ), '<strong>' . esc_html( $field['label'] ) . '</strong>', esc_html( $field['num_max'] ) ), 'error' );
					}
				}

				// Multi-selection min/max validation (multiselect, multicheckbox)
				if ( in_array( $field['type'] ?? '', [ 'multiselect', 'multicheckbox' ], true ) ) {
					$selected = isset( $_POST[ $key ] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST[ $key ] ) ) : [];
					$count    = count( array_filter( $selected ) );

					if ( ! empty( $field['min_selections'] ) && $count > 0 && $count < (int) $field['min_selections'] ) {
						/* translators: 1: field label, 2: minimum selections */
						wc_add_notice( sprintf( __( '%1$s requires at least %2$d selections.', 'fieldcraft-for-woocommerce' ), '<strong>' . esc_html( $field['label'] ) . '</strong>', (int) $field['min_selections'] ), 'error' );
					}

					if ( ! empty( $field['max_selections'] ) && $count > (int) $field['max_selections'] ) {
						/* translators: 1: field label, 2: maximum selections */
						wc_add_notice( sprintf( __( '%1$s allows at most %2$d selections.', 'fieldcraft-for-woocommerce' ), '<strong>' . esc_html( $field['label'] ) . '</strong>', (int) $field['max_selections'] ), 'error' );
					}
				}
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		/**
		 * Save custom field values to order meta.
		 */
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce verified by WooCommerce checkout
		function save_fields( $order_id ) {
			$order = wc_get_order( $order_id );

			if ( ! $order ) {
				return;
			}

			foreach ( [ 'billing', 'shipping', 'order' ] as $section ) {
				$fields = Wpccf_Helper::get_fields( $section );

				foreach ( $fields as $key => $field ) {
					// Skip disabled and default fields
					if ( ! ( $field['enabled'] ?? true ) || ! empty( $field['default'] ) ) {
						continue;
					}

					// Skip display-only fields
					if ( in_array( $field['type'] ?? '', [ 'paragraph' ], true ) ) {
						continue;
					}

					if ( isset( $_POST[ $key ] ) ) {
						// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below per field type
						$raw_value = wp_unslash( $_POST[ $key ] );

						$value = sanitize_text_field( $raw_value );

						if ( $value !== '' ) {
							$order->update_meta_data( '_' . $key, $value );
						}
					}
				}
			}

			// Save custom section fields
			$custom_sections = Wpccf_Helper::get_custom_sections();
			foreach ( $custom_sections as $section ) {
				$section_key = $section['key'] ?? '';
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
					
					if ( isset( $_POST[ $key ] ) ) {
						// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below per field type
						$raw_value = wp_unslash( $_POST[ $key ] );

						$value = sanitize_text_field( $raw_value );

						if ( $value !== '' ) {
							$order->update_meta_data( '_' . $key, $value );
						}
					}
				}
			}

			$order->save();
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		/**
		 * Display custom fields in admin order detail (billing).
		 */
		function display_admin_order( $order ) {
			$this->display_custom_fields_for_order( $order, 'billing' );
			$this->display_custom_fields_for_order( $order, 'order' );

			// Custom sections
			$custom_sections = Wpccf_Helper::get_custom_sections();
			foreach ( $custom_sections as $cs ) {
				if ( ! empty( $cs['key'] ) ) {
					$this->display_custom_fields_for_order( $order, $cs['key'] );
				}
			}
		}

		/**
		 * Display custom fields in admin order detail (shipping).
		 */
		function display_admin_order_shipping( $order ) {
			$this->display_custom_fields_for_order( $order, 'shipping' );
		}


		/**
		 * Display custom fields on My Account order detail.
		 * Skip when Block Checkout is active — WC Block renders fields in its own section.
		 */
		function display_order_detail( $order ) {
			if ( class_exists( 'Wpccf_Block_Checkout' ) && Wpccf_Block_Checkout::is_block_checkout() ) {
				return;
			}

			$this->display_custom_fields_table( $order );
		}

		/**
		 * Display custom fields in order emails.
		 */
		function display_order_email( $order, $sent_to_admin, $plain_text, $email ) {
			if ( Wpccf_Helper::get_setting( 'show_in_email', 'yes' ) !== 'yes' ) {
				return;
			}

			$this->display_custom_fields_table( $order, $plain_text );
		}

		/**
		 * Render custom fields for order display.
		 */
		protected function display_custom_fields_for_order( $order, $section ) {
			if ( Wpccf_Helper::get_setting( 'show_in_admin', 'yes' ) !== 'yes' ) {
				return;
			}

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
					
					$rendered_value = esc_html( $value );
					
					echo '<p><strong>' . esc_html( $field['label'] ?? $key ) . ':</strong> ' . wp_kses_post( $rendered_value ) . '</p>';
				}
			}

			if ( $has_output ) {
				echo '</div>';
			}
		}

		/**
		 * Display custom fields table on frontend/emails.
		 */
		protected function display_custom_fields_table( $order, $plain_text = false ) {
			$output = [];

			// Standard sections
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
						$display_value = $value;
						$is_html = false;

						$output[] = [
							'label'   => $field['label'] ?? $key,
							'value'   => $display_value,
							'is_html' => $is_html,
						];
					}
				}
			}

			// Custom sections
			$custom_sections = Wpccf_Helper::get_custom_sections();
			foreach ( $custom_sections as $cs ) {
				$cs_key = $cs['key'] ?? '';
				if ( empty( $cs_key ) ) {
					continue;
				}

				$fields = Wpccf_Helper::get_fields( $cs_key );
				foreach ( $fields as $key => $field ) {
					if ( ! ( $field['enabled'] ?? true ) ) {
						continue;
					}
					if ( in_array( $field['type'] ?? '', [ 'paragraph' ], true ) ) {
						continue;
					}
					$value = $order->get_meta( '_' . $key );
					if ( $value !== '' && $value !== false ) {
						$display_value = $value;
						$is_html = false;

						$output[] = [
							'label'   => $field['label'] ?? $key,
							'value'   => $display_value,
							'is_html' => $is_html,
						];
					}
				}
			}

			if ( empty( $output ) ) {
				return;
			}

			if ( $plain_text ) {
				echo "\n" . esc_html__( 'Additional Information:', 'fieldcraft-for-woocommerce' ) . "\n";
				foreach ( $output as $item ) {
					echo esc_html( $item['label'] ) . ': ' . esc_html( $item['value'] ) . "\n";
				}
			} else {
				echo '<div class="wpccf-order-fields">';
				echo '<h2>' . esc_html__( 'Additional Information', 'fieldcraft-for-woocommerce' ) . '</h2>';
				echo '<table class="woocommerce-table"><tbody>';
				foreach ( $output as $item ) {
					$rendered_value = ! empty( $item['is_html'] ) ? $item['value'] : esc_html( $item['value'] );
					echo '<tr><th>' . esc_html( $item['label'] ) . '</th><td>' . wp_kses_post( $rendered_value ) . '</td></tr>';
				}
				echo '</tbody></table></div>';
			}
		}

		/**
		 * Render custom sections at specific positions.
		 */
		protected function render_custom_section_at( $position ) {
			$sections = Wpccf_Helper::get_custom_sections();

			foreach ( $sections as $section ) {
				if ( ( $section['position'] ?? '' ) !== $position || ! ( $section['enabled'] ?? true ) ) {
					continue;
				}

				$section_key = $section['key'] ?? '';

				if ( empty( $section_key ) ) {
					continue;
				}

				$fields = Wpccf_Helper::get_fields( $section_key );

				// Filter to enabled fields only
				$active_fields = array_filter( $fields, function ( $f ) {
					return ( $f['enabled'] ?? true );
				} );

				if ( empty( $active_fields ) ) {
					continue;
				}

				echo '<div class="wpccf-custom-section wpccf-section-' . esc_attr( $section_key ) . '">';

				if ( ! empty( $section['title'] ) ) {
					echo '<h3>' . esc_html( $section['title'] ) . '</h3>';
				}

				foreach ( $active_fields as $key => $field ) {
					// Display-only types — render via woocommerce_form_field filter
					if ( in_array( $field['type'] ?? '', [ 'paragraph' ], true ) ) {
						woocommerce_form_field( $key, [
							'type'     => $field['type'],
							'label'    => $field['label'] ?? '',
							'required' => false,
							'class'    => [ Wpccf_Helper::get_width_class( $field['width'] ?? 'full' ), 'wpccf-display-field' ],
							'default'  => $field['display_text'] ?? '',
						] );
						continue;
					}

					$field_args = [
						'type'        => $this->map_field_type( $field['type'] ?? 'text' ),
						'label'       => $field['label'] ?? '',
						'placeholder' => $field['placeholder'] ?? '',
						'required'    => ! empty( $field['required'] ),
						'class'       => [ Wpccf_Helper::get_width_class( $field['width'] ?? 'full' ), 'wpccf-custom-field' ],
						'default'     => $field['default_value'] ?? '',
						'input_class' => [ 'wpccf-input' ],
					];

					// Add input classes for JS initiation
					if ( in_array( $field['type'] ?? '', [ 'datepicker', 'timepicker', 'datetimepicker', 'daterange', 'colorpicker' ], true ) ) {
						$field_args['input_class'][] = 'wpccf-' . $field['type'];
					}

					// Add options for select/radio types
					if ( in_array( $field['type'] ?? '', [ 'select', 'radio', 'multiselect', 'multicheckbox' ], true ) ) {
						$options = $this->parse_options( $field['options'] ?? '' );
						if ( ( $field['type'] ?? '' ) === 'select' ) {
							$options = [ '' => $field['placeholder'] ?? __( '— Please select —', 'fieldcraft-for-woocommerce' ) ] + $options;
						}
						$field_args['options'] = $options;
					}

					woocommerce_form_field( $key, $field_args );
				}

				echo '</div>';
			}
		}

		// Position hook methods
		function render_sections_before_customer() { $this->render_custom_section_at( 'before_customer_details' ); }
		function render_sections_after_customer() { $this->render_custom_section_at( 'after_customer_details' ); }
		function render_sections_before_billing() { $this->render_custom_section_at( 'before_billing_form' ); }
		function render_sections_after_billing() { $this->render_custom_section_at( 'after_billing_form' ); }
		function render_sections_before_shipping() { $this->render_custom_section_at( 'before_shipping_form' ); }
		function render_sections_after_shipping() { $this->render_custom_section_at( 'after_shipping_form' ); }
		function render_sections_before_order_notes() { $this->render_custom_section_at( 'before_order_notes' ); }
		function render_sections_after_order_notes() { $this->render_custom_section_at( 'after_order_notes' ); }
		function render_sections_before_registration() { $this->render_custom_section_at( 'before_registration_form' ); }
		function render_sections_after_registration() { $this->render_custom_section_at( 'after_registration_form' ); }
		function render_sections_before_terms() { $this->render_custom_section_at( 'before_terms_and_conditions' ); }
		function render_sections_after_terms() { $this->render_custom_section_at( 'after_terms_and_conditions' ); }
		function render_sections_before_submit() { $this->render_custom_section_at( 'before_submit_button' ); }
		function render_sections_after_submit() { $this->render_custom_section_at( 'after_submit_button' ); }

		/**
		 * Render a paragraph display field.
		 * Allows basic HTML tags for headings, images, links, etc.
		 */
		function render_paragraph_field( $field, $key, $args, $value ) {
			$container_class = esc_attr( implode( ' ', array_unique( $args['class'] ?? [ 'form-row-wide' ] ) ) );
			$label = $args['label'] ?? '';
			$text  = $args['default'] ?? '';

			$allowed_tags = [
				'h1'     => [ 'class' => [], 'id' => [], 'style' => [] ],
				'h2'     => [ 'class' => [], 'id' => [], 'style' => [] ],
				'h3'     => [ 'class' => [], 'id' => [], 'style' => [] ],
				'h4'     => [ 'class' => [], 'id' => [], 'style' => [] ],
				'h5'     => [ 'class' => [], 'id' => [], 'style' => [] ],
				'h6'     => [ 'class' => [], 'id' => [], 'style' => [] ],
				'p'      => [ 'class' => [], 'id' => [], 'style' => [] ],
				'br'     => [],
				'hr'     => [ 'class' => [], 'style' => [] ],
				'strong' => [ 'class' => [] ],
				'b'      => [],
				'em'     => [ 'class' => [] ],
				'i'      => [ 'class' => [] ],
				'u'      => [],
				'a'      => [ 'href' => [], 'target' => [], 'rel' => [], 'class' => [], 'title' => [] ],
				'img'    => [ 'src' => [], 'alt' => [], 'width' => [], 'height' => [], 'class' => [], 'style' => [] ],
				'ul'     => [ 'class' => [], 'style' => [] ],
				'ol'     => [ 'class' => [], 'style' => [] ],
				'li'     => [ 'class' => [], 'style' => [] ],
				'span'   => [ 'class' => [], 'id' => [], 'style' => [] ],
				'div'    => [ 'class' => [], 'id' => [], 'style' => [] ],
				'blockquote' => [ 'class' => [], 'style' => [] ],
			];

			$html = '<div class="' . $container_class . '" id="' . esc_attr( $key ) . '_field">';
			if ( ! empty( $label ) ) {
				$html .= '<label class="wpccf-display-paragraph-label">' . esc_html( $label ) . '</label>';
			}
			if ( ! empty( $text ) ) {
				$html .= '<div class="wpccf-display-paragraph">' . wp_kses( $text, $allowed_tags ) . '</div>';
			}
			$html .= '</div>';

			return $html;
		}

		/**
		 * AJAX handler for dynamic field updates.
		 */
		function ajax_update_fields() {
			check_ajax_referer( 'wpccf_frontend', 'nonce' );

			// Store posted field values in session for pricing calculation
			$posted = [];
			if ( ! empty( $_POST['fields'] ) && is_array( $_POST['fields'] ) ) {
				foreach ( wp_unslash( $_POST['fields'] ?? '' ) as $key => $value ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized below
					$posted[ sanitize_text_field( $key ) ] = sanitize_text_field( $value );
				}
			}

			// Store hidden field keys for pricing exclusion
			$hidden = [];
			if ( ! empty( $_POST['hidden_fields'] ) && is_array( $_POST['hidden_fields'] ) ) {
				$hidden = array_map( 'sanitize_text_field', wp_unslash( $_POST['hidden_fields'] ?? [] ) );
			}

			if ( WC()->session ) {
				WC()->session->set( 'wpccf_posted_fields', $posted );
				WC()->session->set( 'wpccf_hidden_fields', $hidden );
			}

			wp_send_json_success();
		}
	}
}
