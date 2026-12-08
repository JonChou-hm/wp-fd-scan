<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpccf_Pricing' ) ) {
	class Wpccf_Pricing {
		protected static $instance = null;

		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}

			return self::$instance;
		}

		function __construct() {
			// Add fees to checkout
			add_action( 'woocommerce_cart_calculate_fees', [ $this, 'add_checkout_fees' ] );
		}

		/**
		 * Calculate and add fees based on checkout field pricing.
		 */
		public function add_checkout_fees( $cart ) {
			if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
				return;
			}

			$sections = [ 'billing', 'shipping', 'order' ];

			// Also check custom sections
			$custom_sections = Wpccf_Helper::get_custom_sections();
			foreach ( $custom_sections as $section ) {
				$sections[] = $section['key'] ?? '';
			}

			foreach ( $sections as $section ) {
				if ( empty( $section ) ) {
					continue;
				}

				$fields = Wpccf_Helper::get_fields( $section );

				foreach ( $fields as $key => $field ) {
					if ( empty( $field['pricing'] ) || ( $field['pricing']['type'] ?? 'none' ) === 'none' ) {
						continue;
					}

					if ( ! ( $field['enabled'] ?? true ) ) {
						continue;
					}

					// Determine if field is hidden by conditions
					if ( ! empty( $field['conditions'] ) ) {
						// Check if conditions include client-side evaluatable types
						$has_client_condition = false;
						$client_types         = [ 'payment_method', 'shipping_method', 'billing_country', 'shipping_country' ];

						foreach ( $field['conditions'] as $cond ) {
							$ctype = $cond['type'] ?? '';
							if ( in_array( $ctype, $client_types, true ) || strpos( $ctype, 'field:' ) === 0 ) {
								$has_client_condition = true;
								break;
							}
						}

						if ( $has_client_condition ) {
							// For client-side conditions, rely on JS-reported hidden fields
							// (server-side evaluation fails during update_checkout AJAX
							// because field values are not directly in $_POST)
							if ( WC()->session ) {
								$hidden_fields = WC()->session->get( 'wpccf_hidden_fields', [] );
								if ( in_array( $key, $hidden_fields, true ) ) {
									continue;
								}
							}
						} else {
							// For server-only conditions, evaluate server-side
							$logic  = $field['conditions_logic'] ?? 'and';
							$action = $field['conditions_action'] ?? 'show';
							$result = Wpccf_Conditions::evaluate( $field['conditions'], $logic );

							if ( ( $action === 'show' && ! $result ) || ( $action === 'hide' && $result ) ) {
								continue;
							}
						}
					}

					$posted_value = $this->get_posted_field_value( $key );

					// Paragraph fields always apply fee (display-only, no user input needed)
					if ( ( $field['type'] ?? '' ) !== 'paragraph' ) {
						// Only apply fee if field has a value
						if ( $posted_value === '' || $posted_value === null ) {
							continue;
						}

						// For checkbox, only apply if checked
						if ( ( $field['type'] ?? '' ) === 'checkbox' && ! $posted_value ) {
							continue;
						}
					}

					$fee_amount = $this->calculate_fee( $field['pricing'], $cart, $posted_value );
					$fee_label  = $field['pricing']['label'] ?? $field['label'] ?? __( 'Extra Fee', 'fieldcraft-for-woocommerce' );
					$taxable    = ! empty( $field['pricing']['taxable'] );

					if ( $fee_amount != 0 ) {
						$cart->add_fee( $fee_label, $fee_amount, $taxable );
					}
				}
			}
		}

		/**
		 * Calculate fee amount based on pricing configuration.
		 */
		protected function calculate_fee( $pricing, $cart, $posted_value ) {
			$type   = $pricing['type'] ?? 'none';
			$amount = (float) ( $pricing['amount'] ?? 0 );

			switch ( $type ) {
				case 'fixed':
					return $amount;

				default:
					return 0;
			}
		}

		/**
		 * Get posted checkout field value from session/POST.
		 */
		protected function get_posted_field_value( $key ) {
			// Check POST data (during checkout process)
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Called from woocommerce_cart_calculate_fees, which only runs after WooCommerce verifies its own nonce (woocommerce-process-checkout-nonce on checkout, update-order-review-security on AJAX refresh). The value is sanitized and only used to calculate a fee.
			if ( isset( $_POST[ $key ] ) ) {
				return sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			// Check session data (during AJAX updates)
			if ( WC()->session ) {
				$posted = WC()->session->get( 'wpccf_posted_fields', [] );
				if ( isset( $posted[ $key ] ) ) {
					return $posted[ $key ];
				}
			}

			return '';
		}
	}
}
