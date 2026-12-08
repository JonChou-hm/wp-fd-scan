<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Checkout {

	public static function init() {

		if ( is_admin() ) {
			add_action( 'woocommerce_admin_field_hupiko_payment_fees', array( __CLASS__, 'render_payment_fees_field' ) );
			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_checkout_payment_fees', array( __CLASS__, 'sanitize_payment_fees' ), 10, 3 );
		}

		if ( hupiko_on( 'hupiko_checkout_payment_fee_enabled' ) ) {
			add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'apply_payment_fee' ), 20 );

			add_filter( 'woocommerce_cart_totals_get_fees_from_cart_taxes', array( __CLASS__, 'strip_payment_fee_tax' ), 10, 2 );
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'payment_fee_js' ) );
		}

		if ( hupiko_on( 'hupiko_checkout_phone_normalize' ) ) {
			add_filter( 'woocommerce_checkout_posted_data', array( __CLASS__, 'normalize_posted_phones' ), 10 );
			add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_phones' ), 10, 2 );
			add_filter( 'woocommerce_process_myaccount_field_billing_phone', array( __CLASS__, 'normalize_account_phone' ) );
			add_filter( 'woocommerce_process_myaccount_field_shipping_phone', array( __CLASS__, 'normalize_account_phone' ) );
		}

		if ( hupiko_on( 'hupiko_checkout_account_checked' ) ) {
			add_filter( 'woocommerce_create_account_default_checked', '__return_true' );
		}

		if ( hupiko_on( 'hupiko_checkout_terms_checked' ) ) {
			add_filter( 'woocommerce_terms_is_checked', '__return_true' );
			add_filter( 'woocommerce_terms_is_checked_default', '__return_true' );
		}

		if ( hupiko_on( 'hupiko_checkout_hide_single_country' ) ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'hide_single_country_css' ) );
		}

		if ( hupiko_on( 'hupiko_checkout_hide_postcode' ) ) {
			add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'remove_postcode_fields' ), 20 );

			add_filter( 'woocommerce_billing_fields', array( __CLASS__, 'account_remove_postcode' ), 30 );
			add_filter( 'woocommerce_shipping_fields', array( __CLASS__, 'account_remove_postcode' ), 30 );
		}

		if ( hupiko_on( 'hupiko_checkout_address_textarea' ) ) {
			add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'address_textarea_fields' ), 20 );

			add_filter( 'woocommerce_checkout_posted_data', array( __CLASS__, 'flatten_posted_address' ), 30 );

			add_filter( 'woocommerce_get_country_locale', array( __CLASS__, 'address_textarea_locale' ), 115 );

			add_filter( 'woocommerce_billing_fields', array( __CLASS__, 'account_address_textarea' ), 30 );
			add_filter( 'woocommerce_shipping_fields', array( __CLASS__, 'account_address_textarea' ), 30 );
			add_filter( 'woocommerce_process_myaccount_field_billing_address_1', array( __CLASS__, 'flatten_account_address' ), 20 );
			add_filter( 'woocommerce_process_myaccount_field_shipping_address_1', array( __CLASS__, 'flatten_account_address' ), 20 );
		}

		if ( hupiko_on( 'hupiko_checkout_phone_required' ) ) {
			add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'phone_required_field' ), 25 );

			add_filter( 'woocommerce_get_country_locale', array( __CLASS__, 'phone_required_locale' ), 120 );
		}

		if ( hupiko_on( 'hupiko_checkout_shipping_phone' ) ) {

			add_filter( 'woocommerce_shipping_fields', array( __CLASS__, 'shipping_phone_field' ), 15 );

			add_filter( 'woocommerce_country_locale_field_selectors', array( __CLASS__, 'shipping_phone_locale_selector' ), 20 );

			add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'shipping_phone_errors' ), 20, 2 );
		}

		if ( hupiko_on( 'hupiko_checkout_hide_shipping_company' ) ) {

			add_filter( 'woocommerce_shipping_fields', array( __CLASS__, 'remove_shipping_company' ), 50 );

			add_filter( 'woocommerce_checkout_posted_data', array( __CLASS__, 'copy_billing_company_to_shipping' ), 5 );
		}

		if ( hupiko_on( 'hupiko_checkout_address_labels' ) && ( ! is_admin() || wp_doing_ajax() ) ) {

			add_filter( 'gettext_woocommerce', array( __CLASS__, 'address_label_gettext' ), 10, 2 );

			add_action( 'woocommerce_before_checkout_billing_form', array( __CLASS__, 'address_label_billing_note' ), 5 );
			add_action( 'woocommerce_before_checkout_shipping_form', array( __CLASS__, 'address_label_shipping_heading' ), 5 );

			add_action( 'woocommerce_before_order_notes', array( __CLASS__, 'address_label_order_notes_heading' ), 5 );
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'address_labels_js' ) );
		}

		if ( hupiko_on( 'hupiko_checkout_invoice_fields' ) ) {

			add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'invoice_fields' ), 35 );
			add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_invoice_fields' ), 10, 2 );
			add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_invoice_fields' ), 10, 2 );
			add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'admin_invoice_fields' ) );
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'invoice_fields_js' ) );
		}

		if ( hupiko_on( 'hupiko_checkout_store_note' ) ) {

			add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'note_fields' ), 40 );
			add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_store_note' ), 10, 2 );
		}

		add_action( 'woocommerce_admin_order_data_after_order_details', array( __CLASS__, 'admin_store_note' ) );
		add_action( 'woocommerce_email_order_meta', array( __CLASS__, 'email_store_note' ), 10, 4 );

		if ( hupiko_on( 'hupiko_checkout_field_order' ) ) {

			add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'reorder_fields' ), 30 );

			add_filter( 'woocommerce_get_country_locale', array( __CLASS__, 'reorder_locale' ), 110 );

			add_filter( 'woocommerce_billing_fields', array( __CLASS__, 'account_reorder_fields' ), 40 );
			add_filter( 'woocommerce_shipping_fields', array( __CLASS__, 'account_reorder_fields' ), 40 );

			add_filter( 'woocommerce_country_locale_field_selectors', array( __CLASS__, 'locale_phone_selector' ) );
		}
	}

	public static function reorder_locale( $locale ) {
		$priorities = array(
			'first_name' => 10,
			'last_name'  => 15,
			'phone'      => 20,
			'email'      => 25,
			'state'      => 35,
			'city'       => 40,
			'address_1'  => 50,
			'address_2'  => 55,
			'postcode'   => 60,
		);
		foreach ( $priorities as $key => $priority ) {
			$locale['TR'][ $key ]['priority'] = $priority;
		}

		$locale['TR']['phone']['class'] = array( 'form-row-first' );
		$locale['TR']['email']['class'] = array( 'form-row-last' );

		return $locale;
	}

	public static function address_textarea_locale( $locale ) {
		$locale['TR']['address_1']['label']       = __( 'Address', 'hupiko' );
		$locale['TR']['address_1']['placeholder'] = __( 'Neighborhood, street, building no, apartment…', 'hupiko' );
		return $locale;
	}

	public static function apply_payment_fee( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		$chosen = WC()->session ? (string) WC()->session->get( 'chosen_payment_method' ) : '';

		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			$available = WC()->payment_gateways() ? WC()->payment_gateways()->get_available_payment_gateways() : array();
			if ( '' === $chosen || ! isset( $available[ $chosen ] ) ) {
				$chosen = $available ? (string) key( $available ) : '';
			}
		} else {

			return;
		}

		if ( '' === $chosen ) {
			return;
		}

		$config = get_option( 'hupiko_checkout_payment_fees', array() );
		if ( empty( $config[ $chosen ] ) || ! is_array( $config[ $chosen ] ) ) {
			return;
		}

		$row    = self::normalize_fee_row( $config[ $chosen ] );
		$amount = self::signed_fee_amount( $row );
		if ( 0.0 === $amount ) {
			return;
		}
		$type = $row['type'];
		$base   = $cart->get_cart_contents_total() + $cart->get_cart_contents_tax()
			+ $cart->get_shipping_total() + $cart->get_shipping_tax();

		$fee = 'percent' === $type ? $base * $amount / 100 : $amount;

		if ( $fee < 0 ) {
			$fee = max( $fee, -$base );
		}
		if ( abs( $fee ) < 0.001 ) {
			return;
		}

		$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		$title    = isset( $gateways[ $chosen ] ) ? $gateways[ $chosen ]->get_title() : $chosen;
		if ( $fee > 0 ) {
			/* translators: %s: payment method title */
			$label = sprintf( __( '%s surcharge', 'hupiko' ), $title );
		} else {
			/* translators: %s: payment method title */
			$label = sprintf( __( '%s discount', 'hupiko' ), $title );
		}

		self::$payment_fee_label = $label;
		$cart->add_fee( $label, $fee, false );
	}

	private static $payment_fee_label = '';

	public static function strip_payment_fee_tax( $taxes, $fee ) {
		if ( '' !== self::$payment_fee_label && isset( $fee->object->name ) && $fee->object->name === self::$payment_fee_label ) {
			return array();
		}
		return $taxes;
	}

	public static function payment_fee_js() {
		if ( ! is_checkout() ) {
			return;
		}
		wp_register_script( 'hupiko-payment-fee', false, array( 'jquery' ), HUPIKO_VERSION, true );
		wp_enqueue_script( 'hupiko-payment-fee' );
		wp_add_inline_script( 'hupiko-payment-fee', "
			jQuery( function ( $ ) {
				$( document.body ).on( 'change', 'input[name=\"payment_method\"]', function () {
					$( document.body ).trigger( 'update_checkout' );
				} );
			} );
		" );
	}

	public static function normalize_fee_row( $row ) {
		$row    = is_array( $row ) ? $row : array();
		$amount = isset( $row['amount'] ) && is_numeric( $row['amount'] ) ? (float) $row['amount'] : 0.0;
		$kind   = isset( $row['kind'] ) && in_array( $row['kind'], array( 'discount', 'fee' ), true ) ? $row['kind'] : '';
		if ( $amount < 0 ) {
			$kind   = 'discount';
			$amount = abs( $amount );
		} elseif ( '' === $kind ) {
			$kind = 'fee';
		}
		return array(
			'kind'   => $kind,
			'amount' => $amount,
			'type'   => ( isset( $row['type'] ) && 'percent' === $row['type'] ) ? 'percent' : 'fixed',
		);
	}

	public static function signed_fee_amount( $row ) {
		$row = self::normalize_fee_row( $row );
		return 'discount' === $row['kind'] ? -$row['amount'] : $row['amount'];
	}

	public static function payment_hub_rows() {
		$config = get_option( 'hupiko_checkout_payment_fees', array() );
		if ( ! is_array( $config ) || ! $config ) {
			return array();
		}
		$module   = hupiko_on( 'hupiko_checkout_payment_fee_enabled' );
		$gateways = ( function_exists( 'WC' ) && WC()->payment_gateways() ) ? WC()->payment_gateways()->payment_gateways() : array();

		$switched = function_exists( 'switch_to_locale' ) && get_locale() !== determine_locale() && switch_to_locale( get_locale() );
		$rows     = array();
		foreach ( $config as $gid => $raw ) {
			$row = self::normalize_fee_row( $raw );
			if ( $row['amount'] <= 0 ) {
				continue;
			}
			$gateway = $gateways[ $gid ] ?? null;
			$title   = $gateway ? $gateway->get_title() : (string) $gid;
			$value   = 'percent' === $row['type']
				/* translators: %s: yüzde sayısı */
				? sprintf( _x( '%s%%', 'percentage amount', 'hupiko' ), wc_format_localized_decimal( $row['amount'] + 0 ) )
				: hupiko_money( $row['amount'] );
			$gw_on   = $gateway && 'yes' === $gateway->enabled;
			$rows[]  = array(
				'kind'     => 'payment',
				'gateway'  => (string) $gid,
				'fee_kind' => $row['kind'],
				'name'     => $title,
				'scope'    => __( 'Order total', 'hupiko' ),
				/* translators: %s: tutar ya da yüzde */
				'offer'    => 'discount' === $row['kind'] ? sprintf( __( 'Discount: %s', 'hupiko' ), $value ) : sprintf( __( 'Surcharge: %s', 'hupiko' ), $value ),
				'status'   => ( $module && $gw_on ) ? 'active' : 'inactive',
				'warn'     => ( $module && ! $gw_on ) ? __( 'This payment method is turned off in WooCommerce.', 'hupiko' ) : '',
				/* translators: %s: payment method title */
				'labels'   => array( sprintf( __( '%s discount', 'hupiko' ), $title ), sprintf( __( '%s surcharge', 'hupiko' ), $title ) ),
			);
		}
		if ( $switched ) {
			restore_previous_locale();
		}
		return $rows;
	}

	public static function render_payment_fees_field( $value ) {
		$config   = is_array( $value['value'] ) ? $value['value'] : array();
		$gateways = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		$requires = isset( $value['custom_attributes']['data-hupiko-requires'] )
			? (string) $value['custom_attributes']['data-hupiko-requires']
			: '';
		?>
		<tr>
			<th scope="row" class="titledesc"><?php echo esc_html( $value['title'] ); ?></th>
			<td class="forminp hupiko-payment-fees-field">
				<?php  ?>
				<div class="hk-table-card" style="max-width:680px;">
				<table class="hk-table hupiko-payment-fees-table" id="hupiko_checkout_payment_fees">
					<thead>
						<tr>
							<th><?php echo esc_html__( 'Payment method', 'hupiko' ); ?></th>
							<th style="width:130px;"><?php echo esc_html__( 'Discount / Surcharge', 'hupiko' ); ?></th>
							<th style="width:130px;"><?php echo esc_html__( 'Amount', 'hupiko' ); ?></th>
							<th style="width:110px;"><?php echo esc_html__( 'Type', 'hupiko' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php foreach ( $gateways as $id => $gateway ) :
						if ( 'yes' !== $gateway->enabled ) {
							continue;
						}

						$row_norm   = isset( $config[ $id ] ) ? self::normalize_fee_row( $config[ $id ] ) : null;
						$row_amount = ( $row_norm && $row_norm['amount'] > 0 ) ? wc_format_decimal( $row_norm['amount'] ) : '';
						$row_type   = $row_norm ? $row_norm['type'] : 'fixed';

						$row_kind   = $row_norm ? $row_norm['kind'] : '';
						$row_title  = $gateway->get_title();
						/* translators: %s: payment method title */
						$amount_label = sprintf( __( '%s amount', 'hupiko' ), $row_title );
						/* translators: %s: payment method title */
						$type_label = sprintf( __( '%s fee type', 'hupiko' ), $row_title );
						/* translators: %s: payment method title */
						$kind_label = sprintf( __( '%s discount or surcharge', 'hupiko' ), $row_title );
						?>
						<tr>
							<td data-label="<?php echo esc_attr__( 'Payment method', 'hupiko' ); ?>"><?php echo esc_html( $row_title ); ?></td>
							<td data-label="<?php echo esc_attr__( 'Discount / Surcharge', 'hupiko' ); ?>">
								<select<?php echo '' !== $requires ? ' data-hupiko-requires="' . esc_attr( $requires ) . '"' : ''; ?>
									name="<?php echo esc_attr( $value['id'] ); ?>[<?php echo esc_attr( $id ); ?>][kind]"
									aria-label="<?php echo esc_attr( $kind_label ); ?>">
									<option value="" <?php selected( $row_kind, '' ); ?>><?php echo esc_html__( 'Choose', 'hupiko' ); ?></option>
									<option value="discount" <?php selected( $row_kind, 'discount' ); ?>><?php echo esc_html__( 'Discount', 'hupiko' ); ?></option>
									<option value="fee" <?php selected( $row_kind, 'fee' ); ?>><?php echo esc_html__( 'Surcharge', 'hupiko' ); ?></option>
								</select>
							</td>
							<td data-label="<?php echo esc_attr__( 'Amount', 'hupiko' ); ?>">
								<input type="number" min="0" step="0.01" style="width:110px;"<?php echo '' !== $requires ? ' data-hupiko-requires="' . esc_attr( $requires ) . '"' : ''; ?>
									name="<?php echo esc_attr( $value['id'] ); ?>[<?php echo esc_attr( $id ); ?>][amount]"
									value="<?php echo esc_attr( $row_amount ); ?>" placeholder="0"
									aria-label="<?php echo esc_attr( $amount_label ); ?>">
							</td>
							<td data-label="<?php echo esc_attr__( 'Type', 'hupiko' ); ?>">
								<select<?php echo '' !== $requires ? ' data-hupiko-requires="' . esc_attr( $requires ) . '"' : ''; ?>
									name="<?php echo esc_attr( $value['id'] ); ?>[<?php echo esc_attr( $id ); ?>][type]"
									aria-label="<?php echo esc_attr( $type_label ); ?>">
									<option value="fixed" <?php selected( $row_type, 'fixed' ); ?>>TL</option>
									<option value="percent" <?php selected( $row_type, 'percent' ); ?>>%</option>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
				<?php if ( ! empty( $value['desc'] ) ) : ?>
					<p class="description"><?php echo wp_kses_post( $value['desc'] ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	public static function sanitize_payment_fees( $sanitized, $option, $raw_value ) {
		$clean = array();
		if ( is_array( $raw_value ) ) {
			foreach ( $raw_value as $gateway_id => $row ) {

				if ( is_array( $row ) && array_key_exists( 'kind', $row ) && '' === $row['kind']
					&& isset( $row['amount'] ) && is_numeric( $row['amount'] ) && 0.0 !== (float) $row['amount'] ) {
					if ( class_exists( 'Hupiko_Settings' ) ) {
						Hupiko_Settings::note_save_correction( __( 'Payment method fee: Discount or Surcharge was not chosen for a row with an amount, so that row was not saved.', 'hupiko' ) );
					}
					continue;
				}
				$row = self::normalize_fee_row( $row );
				if ( 0.0 === $row['amount'] ) {
					continue;
				}
				$clean[ sanitize_key( $gateway_id ) ] = $row;
			}
		}

		$existing = get_option( 'hupiko_checkout_payment_fees', array() );
		if ( is_array( $existing ) ) {
			foreach ( $existing as $gateway_id => $row ) {
				if ( ! isset( $clean[ $gateway_id ] ) && ( ! is_array( $raw_value ) || ! array_key_exists( $gateway_id, $raw_value ) ) ) {

					$clean[ $gateway_id ] = self::normalize_fee_row( $row );
				}
			}
		}
		return $clean;
	}

	public static function phone_required_field( $fields ) {
		if ( isset( $fields['billing']['billing_phone'] ) ) {
			$fields['billing']['billing_phone']['required'] = true;
		}
		return $fields;
	}

	public static function shipping_phone_field( $fields ) {
		$field = isset( $fields['shipping_phone'] ) && is_array( $fields['shipping_phone'] ) ? $fields['shipping_phone'] : array(
			'class'        => array( 'form-row-wide' ),
			'autocomplete' => 'section-shipping shipping tel',
			'priority'     => 100,
		);
		$field['label']    = __( 'Phone', 'hupiko' );
		$field['type']     = 'tel';
		$field['required'] = true;
		$field['validate'] = array( 'phone' );

		$fields['shipping_phone'] = $field;
		return $fields;
	}

	public static function shipping_phone_errors( $data, $errors ) {
		$label    = '<strong>' . esc_html__( 'Shipping phone', 'hupiko' ) . '</strong>';
		$messages = array(
			/* translators: %s: field name */
			'shipping_phone_required'   => sprintf( __( '%s is a required field.', 'hupiko' ), $label ),
			/* translators: %s: phone number */
			'shipping_phone_validation' => sprintf( __( '%s is not a valid phone number.', 'hupiko' ), $label ),
		);
		foreach ( $messages as $code => $message ) {
			if ( ! in_array( $code, $errors->get_error_codes(), true ) ) {
				continue;
			}
			$error_data = $errors->get_error_data( $code );
			$errors->remove( $code );
			$errors->add( $code, $message, $error_data );
		}
	}

	public static function shipping_phone_locale_selector( $selectors ) {
		if ( ! isset( $selectors['phone'] ) ) {
			return $selectors;
		}
		$targets = array_filter( array_map( 'trim', explode( ',', (string) $selectors['phone'] ) ), function ( $target ) {
			return '' !== $target && '#shipping_phone_field' !== $target;
		} );
		if ( $targets ) {
			$selectors['phone'] = implode( ', ', $targets );
		} else {
			unset( $selectors['phone'] );
		}
		return $selectors;
	}

	private static $shipping_company_existed = false;

	public static function remove_shipping_company( $fields ) {
		self::$shipping_company_existed = isset( $fields['shipping_company'] );
		unset( $fields['shipping_company'] );
		return $fields;
	}

	public static function copy_billing_company_to_shipping( $data ) {
		if ( self::$shipping_company_existed && empty( $data['ship_to_different_address'] )
			&& array_key_exists( 'shipping_country', $data ) && ! array_key_exists( 'shipping_company', $data ) ) {
			$data['shipping_company'] = isset( $data['billing_company'] ) ? $data['billing_company'] : '';
		}
		return $data;
	}

	private static function address_labels_context() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return false;
		}
		return ! ( is_wc_endpoint_url( 'order-received' ) || is_wc_endpoint_url( 'order-pay' ) );
	}

	private static function address_labels_ships() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return false;
		}
		return wc_ship_to_billing_address_only() ? (bool) WC()->cart->needs_shipping() : true === WC()->cart->needs_shipping_address();
	}

	private static function address_labels_split_initial() {
		if ( wc_ship_to_billing_address_only() || ! self::address_labels_ships() ) {
			return false;
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- applies WooCommerce core's own filter to mirror its checkout behavior.
		return 1 === (int) apply_filters( 'woocommerce_ship_to_different_address_checked', 'shipping' === get_option( 'woocommerce_ship_to_destination' ) ? 1 : 0 );
	}

	public static function address_label_texts() {
		return array(
			'combined'      => __( 'Billing and Shipping Details', 'hupiko' ),
			'billing'       => __( 'Billing Details', 'hupiko' ),
			'billing_note'  => __( 'Your order will be delivered to this address.', 'hupiko' ),
			'invoice_note'  => __( 'The invoice will be issued to these details.', 'hupiko' ),
			'toggle'        => __( 'Ship to another address or person', 'hupiko' ),
			'shipping'      => __( 'Shipping Address', 'hupiko' ),
			'shipping_note' => __( 'The package will be delivered to this address and person.', 'hupiko' ),
			'order_notes'   => __( 'Order Note', 'hupiko' ),
		);
	}

	public static function address_label_gettext( $translation, $text ) {
		if ( 'Billing details' !== $text && 'Billing &amp; Shipping' !== $text && 'Ship to a different address?' !== $text && 'Additional information' !== $text ) {
			return $translation;
		}
		if ( ! self::address_labels_context() ) {
			return $translation;
		}
		$t = self::address_label_texts();
		if ( 'Additional information' === $text ) {

			return $t['order_notes'];
		}
		if ( 'Ship to a different address?' === $text ) {
			return $t['toggle'];
		}
		if ( 'Billing &amp; Shipping' === $text ) {
			return $t['combined'];
		}
		return self::address_labels_ships() && ! self::address_labels_split_initial() ? $t['combined'] : $t['billing'];
	}

	public static function address_label_billing_note() {
		if ( ! self::address_labels_ships() ) {
			return;
		}
		$t     = self::address_label_texts();
		$split = self::address_labels_split_initial();
		printf(
			'<p class="hupiko-address-note" data-hupiko-address-note="billing" data-single="%1$s" data-split="%2$s">%3$s</p>',
			esc_attr( $t['billing_note'] ),
			esc_attr( $t['invoice_note'] ),
			esc_html( $split ? $t['invoice_note'] : $t['billing_note'] )
		);
	}

	public static function address_label_shipping_heading() {
		$t = self::address_label_texts();
		echo '<h3 class="hupiko-shipping-heading">' . esc_html( $t['shipping'] ) . '</h3>';
		echo '<p class="hupiko-address-note" data-hupiko-address-note="shipping">' . esc_html( $t['shipping_note'] ) . '</p>';
	}

	public static function address_label_order_notes_heading() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || ! WC()->cart->needs_shipping() || wc_ship_to_billing_address_only() ) {
			return;
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- applies WooCommerce core's own filter to mirror its checkout behavior.
		if ( ! apply_filters( 'woocommerce_enable_order_notes_field', 'yes' === get_option( 'woocommerce_enable_order_comments', 'yes' ) ) || ! WC()->checkout()->get_checkout_fields( 'order' ) ) {
			return;
		}
		$t = self::address_label_texts();
		echo '<h3 class="hupiko-order-notes-heading">' . esc_html( $t['order_notes'] ) . '</h3>';
	}

	public static function address_labels_js() {
		if ( ! self::address_labels_context() ) {
			return;
		}
		$t = self::address_label_texts();
		wp_register_script( 'hupiko-address-labels', false, array( 'jquery' ), HUPIKO_VERSION, true );
		wp_enqueue_script( 'hupiko-address-labels' );
		wp_add_inline_script( 'hupiko-address-labels', 'window.hupikoAddressLabels = ' . wp_json_encode( array( 'combined' => $t['combined'], 'billing' => $t['billing'] ) ) . ";
			jQuery( function ( $ ) {
				var L = window.hupikoAddressLabels;
				function hupikoAddressLabelsSync() {
					var cb = $( '#ship-to-different-address-checkbox' );
					if ( ! cb.length ) {
						return;
					}
					var split = cb.is( ':checked' );
					$( '.woocommerce-billing-fields' ).each( function () {
						var h = $( this ).find( 'h3' ).first(), text = $.trim( h.text() );
						if ( text === L.combined || text === L.billing ) {
							h.text( split ? L.billing : L.combined );
						}
					} );
					$( '[data-hupiko-address-note=\"billing\"]' ).each( function () {
						var n = $( this );
						n.text( split ? n.attr( 'data-split' ) : n.attr( 'data-single' ) );
					} );
				}
				$( document.body ).on( 'change', '#ship-to-different-address-checkbox', hupikoAddressLabelsSync );
				$( document.body ).on( 'updated_checkout', hupikoAddressLabelsSync );
				hupikoAddressLabelsSync();
			} );
		" );
	}

	public static function phone_required_locale( $locale ) {
		$locale['TR']['phone']['required'] = true;
		return $locale;
	}

	public static function invoice_fields( $fields ) {

		if ( isset( $fields['billing']['billing_address_2']['priority'] ) ) {
			$base = (int) $fields['billing']['billing_address_2']['priority'] + 1;
		} elseif ( isset( $fields['billing']['billing_address_1']['priority'] ) ) {
			$base = (int) $fields['billing']['billing_address_1']['priority'] + 1;
		} else {
			$base = 51;
		}

		$fields['billing']['billing_invoice_type'] = array(
			'type'     => 'radio',
			'label'    => __( 'Invoice Type', 'hupiko' ),
			'required' => true,
			'options'  => array(
				'bireysel' => __( 'Individual', 'hupiko' ),
				'kurumsal' => __( 'Corporate', 'hupiko' ),
			),
			'default'  => 'bireysel',
			'class'    => array( 'form-row-wide', 'hupiko-invoice-type' ),
			'priority' => $base,
		);

		$fields['billing']['billing_company'] = array_merge(
			isset( $fields['billing']['billing_company'] ) ? $fields['billing']['billing_company'] : array(),
			array(
				'type'     => 'text',
				'label'    => __( 'Company Name', 'hupiko' ),
				'required' => true,
				'class'    => array( 'form-row-wide' ),
				'priority' => $base + 1,
			)
		);

		$fields['billing']['billing_tax_number'] = array(
			'type'              => 'text',
			'label'             => __( 'Turkish ID Number / Tax Number', 'hupiko' ),
			'required'          => true,
			'class'             => array( 'form-row-first' ),
			'priority'          => $base + 2,
			'custom_attributes' => array(
				'inputmode' => 'numeric',
				'maxlength' => '11',
			),
		);

		$fields['billing']['billing_tax_office'] = array(
			'type'     => 'text',
			'label'    => __( 'Tax Office', 'hupiko' ),
			'required' => true,
			'class'    => array( 'form-row-last' ),
			'priority' => $base + 3,
		);

		return $fields;
	}

	public static function validate_invoice_fields( $data, $errors ) {
		$type = isset( $data['billing_invoice_type'] ) ? $data['billing_invoice_type'] : 'bireysel';

		if ( 'kurumsal' !== $type ) {

			hupiko_remove_field_error( $errors, 'billing_company', __( 'Company Name', 'hupiko' ) );
			hupiko_remove_field_error( $errors, 'billing_tax_office', __( 'Tax Office', 'hupiko' ) );
			hupiko_remove_field_error( $errors, 'billing_tax_number', __( 'Turkish ID Number', 'hupiko' ) );
			return;
		}

		if ( ! self::is_valid_company_name( isset( $data['billing_company'] ) ? (string) $data['billing_company'] : '' ) ) {
			$errors->add( 'validation', __( 'Enter the full <strong>Company Name</strong> (at least two words) for a corporate invoice.', 'hupiko' ) );
		}

		$tax = preg_replace( '/\D/', '', isset( $data['billing_tax_number'] ) ? (string) $data['billing_tax_number'] : '' );
		if ( '' === $tax ) {
			return;
		}
		if ( 11 === strlen( $tax ) ) {
			if ( ! self::is_valid_tckn( $tax ) ) {
				$errors->add( 'validation', __( 'The <strong>Turkish ID Number</strong> entered appears to be invalid - please check it.', 'hupiko' ) );
			}
		} elseif ( 10 === strlen( $tax ) ) {
			if ( ! self::is_valid_vkn( $tax ) ) {
				$errors->add( 'validation', __( 'The <strong>Tax Number</strong> entered appears to be invalid - please check it.', 'hupiko' ) );
			}
		} else {
			$errors->add( 'validation', __( 'Turkish ID Number must be 11 digits, Tax Number must be 10 digits.', 'hupiko' ) );
		}
	}

	public static function is_valid_company_name( $company ) {
		$company = trim( (string) $company );
		return '' === $company || count( preg_split( '/\s+/u', $company ) ) >= 2;
	}

	public static function is_valid_tckn( $tckn ) {
		if ( ! preg_match( '/^[1-9][0-9]{10}$/', $tckn ) ) {
			return false;
		}
		$d    = array_map( 'intval', str_split( $tckn ) );
		$odd  = $d[0] + $d[2] + $d[4] + $d[6] + $d[8];
		$even = $d[1] + $d[3] + $d[5] + $d[7];
		if ( ( ( ( $odd * 7 - $even ) % 10 ) + 10 ) % 10 !== $d[9] ) {
			return false;
		}
		return array_sum( array_slice( $d, 0, 10 ) ) % 10 === $d[10];
	}

	public static function is_valid_vkn( $vkn ) {
		if ( ! preg_match( '/^[0-9]{10}$/', $vkn ) ) {
			return false;
		}
		$d   = array_map( 'intval', str_split( $vkn ) );
		$sum = 0;
		for ( $i = 0; $i < 9; $i++ ) {
			$t    = ( $d[ $i ] + 10 - ( $i + 1 ) ) % 10;
			$sum += ( 9 === $t ) ? 9 : ( $t * ( 2 ** ( 10 - ( $i + 1 ) ) ) ) % 9;
		}
		return ( 10 - ( $sum % 10 ) ) % 10 === $d[9];
	}

	public static function save_invoice_fields( $order, $data ) {
		$type = isset( $data['billing_invoice_type'] ) ? sanitize_key( $data['billing_invoice_type'] ) : '';
		if ( $type ) {
			$order->update_meta_data( '_billing_invoice_type', $type );
		}

		$tax    = '';
		$office = '';
		if ( 'kurumsal' === $type ) {
			$tax = preg_replace( '/\D/', '', isset( $data['billing_tax_number'] ) ? (string) $data['billing_tax_number'] : '' );
			if ( '' !== $tax ) {
				$order->update_meta_data( '_billing_tax_number', $tax );
			}

			$office = isset( $data['billing_tax_office'] ) ? sanitize_text_field( $data['billing_tax_office'] ) : '';
			if ( '' !== $office ) {
				$order->update_meta_data( '_billing_tax_office', $office );
			}
		} else {

			$order->set_billing_company( '' );
		}

		self::mirror_invoice_meta( $order, $type, $tax, $office );
	}

	private static function mirror_invoice_meta( $order, $type, $tax, $office ) {
		if ( ! hupiko_on( 'hupiko_checkout_invoice_mirror' ) ) {
			return;
		}
		$map = array(
			'hupiko_checkout_invoice_mirror_type'       => $type,
			'hupiko_checkout_invoice_mirror_tax_number' => $tax,
			'hupiko_checkout_invoice_mirror_tax_office' => $office,
		);
		foreach ( $map as $option => $value ) {
			$key = preg_replace( '/[^A-Za-z0-9_\-]/', '', trim( (string) get_option( $option, '' ) ) );
			if ( '' === $key || '' === (string) $value ) {
				continue;
			}
			$order->update_meta_data( $key, $value );
		}
	}

	public static function admin_invoice_fields( $order ) {
		$type = $order->get_meta( '_billing_invoice_type' );
		if ( ! $type ) {
			return;
		}
		echo '<p><strong>' . esc_html__( 'Invoice Type', 'hupiko' ) . ':</strong> ' . esc_html( 'kurumsal' === $type ? __( 'Corporate', 'hupiko' ) : __( 'Individual', 'hupiko' ) );
		$tax = $order->get_meta( '_billing_tax_number' );
		if ( $tax ) {
			echo '<br><strong>' . esc_html( 11 === strlen( $tax ) ? __( 'Turkish ID Number', 'hupiko' ) : __( 'Tax Number', 'hupiko' ) ) . ':</strong> ' . esc_html( $tax );
		}
		$office = $order->get_meta( '_billing_tax_office' );
		if ( $office ) {
			echo '<br><strong>' . esc_html__( 'Tax Office', 'hupiko' ) . ':</strong> ' . esc_html( $office );
		}
		echo '</p>';
	}

	public static function note_fields( $fields ) {
		if ( ! isset( $fields['order'] ) || ! is_array( $fields['order'] ) ) {
			$fields['order'] = array();
		}

		if ( isset( $fields['order']['order_comments'] ) ) {
			$fields['order']['order_comments']['label']       = __( 'Gift note', 'hupiko' );
			$fields['order']['order_comments']['placeholder'] = __( 'Your note to add to the package…', 'hupiko' );
			$fields['order']['order_comments']['description'] = __( 'For the person receiving the order; added to the package.', 'hupiko' );
		}

		$base = isset( $fields['order']['order_comments']['priority'] )
			? (int) $fields['order']['order_comments']['priority'] + 1
			: 110;

		$fields['order']['hupiko_store_note'] = array(
			'type'        => 'textarea',
			'label'       => __( 'Note to store', 'hupiko' ),
			'placeholder' => __( 'Your packaging/delivery request…', 'hupiko' ),
			'description' => __( 'Visible only to store management.', 'hupiko' ),
			'required'    => false,
			'class'       => array( 'notes' ),
			'priority'    => $base,
		);

		return $fields;
	}

	public static function save_store_note( $order, $data ) {
		$note = isset( $data['hupiko_store_note'] ) ? sanitize_textarea_field( (string) $data['hupiko_store_note'] ) : '';
		if ( '' !== trim( $note ) ) {
			$order->update_meta_data( '_hupiko_store_note', $note );
		}
	}

	public static function admin_store_note( $order ) {
		$note = (string) $order->get_meta( '_hupiko_store_note' );
		if ( '' === trim( $note ) ) {
			return;
		}
		echo '<p class="form-field form-field-wide"><strong>' . esc_html__( 'Note to store', 'hupiko' ) . ':</strong><br>' . nl2br( esc_html( $note ) ) . '</p>';
	}

	public static function email_store_note( $order, $sent_to_admin, $plain_text, $email ) {
		if ( ! $sent_to_admin ) {
			return;
		}
		$note = (string) $order->get_meta( '_hupiko_store_note' );
		if ( '' === trim( $note ) ) {
			return;
		}
		$heading = __( 'Note to store', 'hupiko' );
		if ( $plain_text ) {
			echo "\n" . esc_html( $heading ) . "\n" . esc_html( $note ) . "\n";
		} else {
			echo '<h2>' . esc_html( $heading ) . '</h2><p>' . nl2br( esc_html( $note ) ) . '</p>';
		}
	}

	public static function invoice_fields_js() {
		if ( ! is_checkout() ) {
			return;
		}

		wp_register_style( 'hupiko-invoice-fields', false, array(), HUPIKO_VERSION );
		wp_enqueue_style( 'hupiko-invoice-fields' );
		wp_add_inline_style( 'hupiko-invoice-fields',

			'.hupiko-invoice-type .woocommerce-input-wrapper{display:flex;align-items:center;gap:8px;flex-wrap:wrap;}'
			. '.hupiko-invoice-type .woocommerce-input-wrapper label.radio{display:inline-flex;align-items:center;margin:0 20px 0 0;padding:0;cursor:pointer;}'
			. '.hupiko-invoice-type .woocommerce-input-wrapper label.radio:last-of-type{margin-right:0;}'
			. '.hupiko-invoice-type input.input-radio{margin:0;}'
			. '.hupiko-invoice-type label.radio .required{display:none;}'

			. '.woocommerce-billing-fields__field-wrapper::after{content:"";display:block;clear:both;}'
			. '#ship-to-different-address{clear:both;}'
		);

		wp_register_script( 'hupiko-invoice-fields', false, array( 'jquery' ), HUPIKO_VERSION, true );
		wp_enqueue_script( 'hupiko-invoice-fields' );
		wp_add_inline_script( 'hupiko-invoice-fields', "
			jQuery( function ( $ ) {
				function hupikoInvoiceToggle() {
					var corporate = 'kurumsal' === $( 'input[name=\"billing_invoice_type\"]:checked' ).val();
					$( '#billing_tax_number_field, #billing_tax_office_field, #billing_company_field' ).toggle( corporate );
				}
				$( document.body ).on( 'change', 'input[name=\"billing_invoice_type\"]', hupikoInvoiceToggle );
				$( document.body ).on( 'updated_checkout', hupikoInvoiceToggle );
				hupikoInvoiceToggle();
			} );
		" );
	}

	public static function reorder_fields( $fields ) {
		foreach ( array( 'billing', 'shipping' ) as $section ) {
			$fields[ $section ] = self::apply_field_order( $fields[ $section ], $section );
		}
		return $fields;
	}

	public static function apply_field_order( $group_fields, $section ) {

		if ( isset( $group_fields[ $section . '_phone' ], $group_fields[ $section . '_email' ] ) ) {
			$group_fields[ $section . '_phone' ]['class'] = array( 'form-row-first' );
			$group_fields[ $section . '_email' ]['class'] = array( 'form-row-last' );
		} elseif ( isset( $group_fields[ $section . '_phone' ] ) ) {
			$group_fields[ $section . '_phone' ]['class'] = array( 'form-row-wide' );
		}
		$priorities = array(
			'first_name'   => 10,
			'last_name'    => 15,
			'phone'        => 20,
			'email'        => 25,
			'country'      => 30,
			'state'        => 35,
			'city'         => 40,
			'neighborhood' => 45,
			'address_1'    => 50,
			'address_2'    => 55,
			'postcode'     => 60,

		);

		foreach ( $priorities as $key => $priority ) {
			$field_key = $section . '_' . $key;
			if ( isset( $group_fields[ $field_key ] ) ) {
				$group_fields[ $field_key ]['priority'] = $priority;
			}
		}
		return $group_fields;
	}

	public static function locale_phone_selector( $selectors ) {

		if ( hupiko_is_account_address_context() ) {
			unset( $selectors['phone'] );
			return $selectors;
		}
		$selectors['phone'] = '#billing_phone_field';
		return $selectors;
	}

	public static function account_reorder_fields( $fields ) {
		if ( ! hupiko_is_account_address_context() ) {
			return $fields;
		}
		$section = 'woocommerce_shipping_fields' === current_filter() ? 'shipping' : 'billing';
		return self::apply_field_order( $fields, $section );
	}

	public static function flatten_posted_address( $data ) {
		foreach ( array( 'billing_address_1', 'shipping_address_1' ) as $key ) {
			if ( ! empty( $data[ $key ] ) ) {
				$data[ $key ] = trim( preg_replace( '/\s+/u', ' ', $data[ $key ] ) );
			}
		}
		return $data;
	}

	public static function address_textarea_fields( $fields ) {
		foreach ( array( 'billing', 'shipping' ) as $section ) {
			$fields[ $section ] = self::address_textarea_group( $fields[ $section ], $section );
		}
		return $fields;
	}

	public static function address_textarea_group( $group_fields, $section ) {
		$key = $section . '_address_1';
		if ( isset( $group_fields[ $key ] ) ) {
			$group_fields[ $key ]['type']        = 'textarea';
			$group_fields[ $key ]['label']       = __( 'Address', 'hupiko' );
			$group_fields[ $key ]['placeholder'] = __( 'Neighborhood, street, building no, apartment…', 'hupiko' );
			$group_fields[ $key ]['custom_attributes']['rows'] = '3';
		}
		unset( $group_fields[ $section . '_address_2' ] );
		return $group_fields;
	}

	public static function account_address_textarea( $fields ) {
		if ( ! hupiko_is_account_address_context() ) {
			return $fields;
		}
		$section = 'woocommerce_shipping_fields' === current_filter() ? 'shipping' : 'billing';
		return self::address_textarea_group( $fields, $section );
	}

	public static function flatten_account_address( $value ) {
		return trim( preg_replace( '/\s+/u', ' ', (string) $value ) );
	}

	public static function hide_single_country_css() {
		if ( ( ! is_checkout() && ! hupiko_is_account_address_context() ) || ! WC()->countries ) {
			return;
		}

		$selectors = array();

		if ( 1 === count( WC()->countries->get_allowed_countries() ) ) {
			$selectors[] = '#billing_country_field';
		}
		if ( 1 === count( WC()->countries->get_shipping_countries() ) ) {
			$selectors[] = '#shipping_country_field';
		}

		if ( ! $selectors ) {
			return;
		}

		wp_register_style( 'hupiko-checkout', false, array(), HUPIKO_VERSION );
		wp_enqueue_style( 'hupiko-checkout' );
		wp_add_inline_style( 'hupiko-checkout', implode( ', ', $selectors ) . ' { display: none !important; }' );
	}

	public static function remove_postcode_fields( $fields ) {
		unset( $fields['billing']['billing_postcode'], $fields['shipping']['shipping_postcode'] );
		return $fields;
	}

	public static function account_remove_postcode( $fields ) {
		if ( ! hupiko_is_account_address_context() ) {
			return $fields;
		}
		unset( $fields['billing_postcode'], $fields['shipping_postcode'] );
		return $fields;
	}

	public static function normalize_tr_phone( $raw ) {
		$digits = preg_replace( '/[^0-9]/', '', (string) $raw );

		if ( '' === $digits ) {
			return false;
		}

		if ( 0 === strpos( $digits, '0090' ) ) {
			$digits = substr( $digits, 4 );
		} elseif ( 12 === strlen( $digits ) && 0 === strpos( $digits, '90' ) ) {
			$digits = substr( $digits, 2 );
		}

		if ( 11 === strlen( $digits ) && '0' === $digits[0] ) {
			$digits = substr( $digits, 1 );
		}

		if ( 10 !== strlen( $digits ) || ! preg_match( '/^[2-58]/', $digits ) ) {
			return false;
		}

		return $digits;
	}

	public static function format_tr_phone( $digits ) {
		$style = get_option( 'hupiko_checkout_phone_format', 'national_spaced' );
		$parts = array( substr( $digits, 0, 3 ), substr( $digits, 3, 3 ), substr( $digits, 6, 2 ), substr( $digits, 8, 2 ) );

		switch ( $style ) {
			case 'intl_spaced':
				return '+90 ' . implode( ' ', $parts );
			case 'intl_plain':
				return '+90' . $digits;
			case 'national_plain':
				return '0' . $digits;
			default:
				return '0' . $parts[0] . ' ' . $parts[1] . ' ' . $parts[2] . ' ' . $parts[3];
		}
	}

	public static function normalize_posted_phones( $data ) {
		foreach ( array( 'billing_phone', 'shipping_phone' ) as $key ) {
			if ( empty( $data[ $key ] ) ) {
				continue;
			}
			$digits = self::normalize_tr_phone( $data[ $key ] );
			if ( false !== $digits ) {
				$data[ $key ] = self::format_tr_phone( $digits );
			}

		}
		return $data;
	}

	public static function validate_phones( $data, $errors ) {
		$labels = array(
			'billing_phone'  => _x( 'billing', 'phone number type', 'hupiko' ),
			'shipping_phone' => _x( 'shipping', 'phone number type', 'hupiko' ),
		);

		foreach ( $labels as $key => $label ) {
			if ( empty( $data[ $key ] ) ) {
				continue;
			}
			if ( false === self::normalize_tr_phone( $data[ $key ] ) ) {
				$errors->add(
					'validation',
					/* translators: %s: phone number type (billing or shipping) */
					sprintf( __( 'Please enter a valid %s phone number (e.g. 0555 555 55 55).', 'hupiko' ), $label )
				);
			}
		}
	}

	public static function normalize_account_phone( $value ) {
		if ( '' === (string) $value ) {
			return $value;
		}

		$digits = self::normalize_tr_phone( $value );
		if ( false === $digits ) {
			wc_add_notice( __( 'Please enter a valid phone number (e.g. 0555 555 55 55).', 'hupiko' ), 'error' );
			return $value;
		}

		return self::format_tr_phone( $digits );
	}

	public static function settings_fields() {

		$map = array(
			'hupiko_address_picker_enabled'         => 'address',
			'hupiko_address_book_enabled'           => 'address',
			'hupiko_checkout_address_textarea'      => 'address',
			'hupiko_checkout_hide_single_country'   => 'address',
			'hupiko_checkout_hide_postcode'         => 'address',
			'hupiko_checkout_account_checked'       => 'behavior',
			'hupiko_checkout_terms_checked'         => 'behavior',
			'hupiko_checkout_btn_text'              => 'behavior',
			'hupiko_checkout_payment_fee_enabled'   => 'fees',
			'hupiko_checkout_payment_fees'          => 'fees',
		);

		$flow  = Hupiko_Settings::flow_notice();
		$descs = array( 'fields' => $flow, 'address' => $flow, 'behavior' => $flow, 'fees' => $flow );

		return Hupiko_Settings::section_fields( array(
			array(
				'title' => __( 'Checkout', 'hupiko' ),
				'type'  => 'title',
				'id'    => 'hupiko_checkout_section',
			),
			array(
				'title'    => __( 'Phone standardization', 'hupiko' ),
				'desc'     => __( 'Validate and format', 'hupiko' ),
				'desc_tip' => __( 'The phone number the customer enters is saved in a single standard format.', 'hupiko' ),
				'hupiko_more' => __( 'The phone number entered by the customer (905555555555, 0555 555 55 55, +90(555)555-55-55, 5555555555 etc.) is converted to a single standard format before saving; entries that cannot be reduced to a valid Turkey number produce an error at checkout. Applies to billing and shipping phones as well as My Account &gt; Addresses.', 'hupiko' ),
				'id'       => 'hupiko_checkout_phone_normalize',
				'type'     => 'checkbox',
				'default'  => 'no',
			),

			array(
				'title'   => __( 'Phone output format', 'hupiko' ),
				'desc'    => __( 'The standard format in which phone numbers are saved on orders and customer records.', 'hupiko' ),
				'hupiko_more' => __( 'E.g. all numbers are kept as 0555 555 55 55.', 'hupiko' ),
				'id'      => 'hupiko_checkout_phone_format',
				'type'    => 'select',
				'default' => 'national_spaced',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_checkout_phone_normalize' ),
				'options' => array(
					'national_spaced' => '0555 555 55 55',
					'national_plain'  => '05555555555',
					'intl_spaced'     => '+90 555 555 55 55',
					'intl_plain'      => '+905555555555',
				),
			),
			array(
				'title'    => __( 'Phone requirement', 'hupiko' ),
				'desc'     => __( 'Make the field required', 'hupiko' ),
				'desc_tip' => __( 'The phone field becomes required on the checkout page (overrides WooCommerce\'s "optional" default).', 'hupiko' ),
				'id'       => 'hupiko_checkout_phone_required',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'    => __( 'Shipping phone', 'hupiko' ),
				'desc'     => __( 'Ask for a phone number with the shipping address', 'hupiko' ),
				'desc_tip' => __( 'A required Phone field is added to the shipping address when shipping to another address.', 'hupiko' ),
				'hupiko_more' => __( 'When the customer chooses to ship to another address at checkout, a required Phone field is added to the shipping address so the courier can reach the recipient; otherwise the billing phone is used. Also added to the My Account &gt; Addresses shipping form and saved as the order\'s shipping phone (<code>shipping_phone</code>).', 'hupiko' ),
				'id'       => 'hupiko_checkout_shipping_phone',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'    => __( 'Shipping company name', 'hupiko' ),
				'desc'     => __( 'Hide the company name in the shipping address', 'hupiko' ),
				'desc_tip' => __( 'The "Company name" field is hidden in the shipping address when shipping to another address.', 'hupiko' ),
				'hupiko_more' => __( 'When the customer chooses to ship to another address at checkout, the "Company name (optional)" field is not shown in the shipping address; it is also removed from the My Account &gt; Addresses shipping form. The billing company name (Corporate invoice) is not affected, and company names already saved on orders stay as they are.', 'hupiko' ),
				'id'       => 'hupiko_checkout_hide_shipping_company',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'    => __( 'Address headings', 'hupiko' ),
				'desc'     => __( 'Clarify the billing and shipping headings', 'hupiko' ),
				'desc_tip' => __( 'The billing and shipping headings on the checkout page become clearer.', 'hupiko' ),
				'hupiko_more' => __( 'The billing and shipping headings on the checkout page become clearer, so the customer can tell from the heading where the order goes. Only the texts change; fields, their order and how they are saved stay the same. On the checkout page the "Billing details" heading becomes "Billing and Shipping Details" with the line "Your order will be delivered to this address." below it, and the "Ship to a different address?" box becomes "Ship to another address or person". When the box is ticked, the headings change to "Billing Details" and "Shipping Address" with a short note under each. The order note section always gets an "Order Note" heading.', 'hupiko' ),
				'id'       => 'hupiko_checkout_address_labels',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'    => __( 'Field order', 'hupiko' ),
				'desc'     => __( 'Apply the TR layout', 'hupiko' ),
				'desc_tip' => __( 'Checkout fields are arranged in a Turkey-friendly order (first name, last name, phone, province...).', 'hupiko' ),
				'hupiko_more' => __( 'Checkout page fields are arranged in this order: First name → Last name → Phone | Email (side by side) → Province → District → Neighborhood → Address. Visible fields not in the list are moved to the end. The same order is applied to the My Account &gt; Addresses edit form.', 'hupiko' ),
				'id'       => 'hupiko_checkout_field_order',
				'type'     => 'checkbox',
				'default'  => 'no',
			),

			Hupiko_Address_Picker::settings_field(),
			Hupiko_Address_Book::settings_field(),
			array(
				'title'    => __( 'Invoice type fields', 'hupiko' ),
				'desc'     => __( 'Add Individual / Corporate choice', 'hupiko' ),
				'desc_tip' => __( 'Adds a required invoice type (Individual/Corporate) and Turkish ID / Tax Number field to checkout.', 'hupiko' ),
				'hupiko_more' => __( 'A required "Invoice Type" (Individual/Corporate) choice and a "Turkish ID Number / Tax Number" field are added to the checkout page; when Corporate is selected, a required "Company Name" field appears. Values are validated (11 digits for Turkish ID, 10 for Tax Number) and saved to the order. Technical details for e-invoice integrations: the invoice type is written to the _billing_invoice_type, the tax/ID number to _billing_tax_number, the tax office to _billing_tax_office and the company name to billing_company order meta keys.', 'hupiko' ),
				'id'       => 'hupiko_checkout_invoice_fields',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'             => __( 'External invoice service compatibility', 'hupiko' ),
				'desc'              => __( 'Also write to custom meta keys', 'hupiko' ),
				'desc_tip'          => __( 'Also writes the invoice values to the extra order meta keys you choose.', 'hupiko' ),
				'hupiko_more'       => __( 'Writes the invoice values (tax/ID number, tax office, invoice type) to order meta keys you choose, in addition to Hupiko\'s own fields. Applies to new orders only. Use this when an external e-invoice/e-archive service expects its own fixed meta keys: the data reaches that service without you giving up Hupiko\'s fields.', 'hupiko' ),
				'id'                => 'hupiko_checkout_invoice_mirror',
				'type'              => 'checkbox',
				'default'           => 'no',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_checkout_invoice_fields' ),
			),
			array(
				'title'             => __( 'Tax/ID number meta key', 'hupiko' ),
				'desc'              => __( 'The order meta key the external service reads the tax/ID number from (e.g. <code>billing_tckno</code>).', 'hupiko' ),
				'hupiko_more'       => __( 'Leave empty to skip.', 'hupiko' ),
				'id'                => 'hupiko_checkout_invoice_mirror_tax_number',
				'type'              => 'text',
				'default'           => '',
				'css'               => 'min-width:280px;font-family:monospace;',
				'placeholder'       => 'billing_tckno',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_checkout_invoice_mirror' ),
			),
			array(
				'title'             => __( 'Tax office meta key', 'hupiko' ),
				'desc'              => __( 'The order meta key the external service reads the tax office from (e.g. <code>billing_vergi_dairesi</code>).', 'hupiko' ),
				'hupiko_more'       => __( 'Leave empty to skip.', 'hupiko' ),
				'id'                => 'hupiko_checkout_invoice_mirror_tax_office',
				'type'              => 'text',
				'default'           => '',
				'css'               => 'min-width:280px;font-family:monospace;',
				'placeholder'       => 'billing_vergi_dairesi',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_checkout_invoice_mirror' ),
			),
			array(
				'title'             => __( 'Invoice type meta key', 'hupiko' ),
				'desc'              => __( 'The order meta key the external service reads the invoice type from; the raw value (bireysel/kurumsal) is written.', 'hupiko' ),
				'hupiko_more'       => __( 'Leave empty to skip.', 'hupiko' ),
				'id'                => 'hupiko_checkout_invoice_mirror_type',
				'type'              => 'text',
				'default'           => '',
				'css'               => 'min-width:280px;font-family:monospace;',
				'placeholder'       => 'billing_invoice_kind',
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_checkout_invoice_mirror' ),
			),

			array(
				'title'    => __( 'Address field', 'hupiko' ),
				'desc'     => __( 'Use a single multi-line field', 'hupiko' ),
				'desc_tip' => __( 'The street address becomes a 3-row free text box and the second address line is removed.', 'hupiko' ),
				'hupiko_more' => __( 'The street address field becomes a 3-row free text area (textarea), and the "Apartment, suite, unit, etc." second address line is removed. The customer can comfortably type the address into a single box; on save, line breaks are converted to spaces and the address is stored as a single line. Also applies to the My Account &gt; Addresses edit form.', 'hupiko' ),
				'id'       => 'hupiko_checkout_address_textarea',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'    => __( 'Country field', 'hupiko' ),
				'desc'     => __( 'Hide if single country', 'hupiko' ),
				'desc_tip' => __( 'The country field on the checkout page is hidden when you sell or ship to a single country.', 'hupiko' ),
				'hupiko_more' => __( 'If WooCommerce settings sell to a single country, the country field in the billing section is hidden on the checkout page; if shipping goes to a single country, the one in the shipping section is hidden. The country value stays automatically filled in the background; tax and shipping calculations are not affected. Also applies to the My Account &gt; Addresses edit form.', 'hupiko' ),
				'id'       => 'hupiko_checkout_hide_single_country',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'    => __( 'Postcode field', 'hupiko' ),
				'desc'     => __( 'Hide on the checkout page', 'hupiko' ),
				'desc_tip' => __( 'The billing and shipping postcode fields are removed and no longer required.', 'hupiko' ),
				'hupiko_more' => __( 'The billing and shipping postcode fields are removed from the checkout page and the My Account &gt; Addresses edit form, and are no longer required. <strong>Note:</strong> Do not enable this setting if you calculate shipping zones or taxes by postcode.', 'hupiko' ),
				'id'       => 'hupiko_checkout_hide_postcode',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'    => __( '"Create account" checkbox', 'hupiko' ),
				'desc'     => __( 'Checked by default', 'hupiko' ),
				'desc_tip' => __( 'The "Create account" checkbox on the checkout page is checked by default; the customer can uncheck it if they prefer.', 'hupiko' ),
				'id'       => 'hupiko_checkout_account_checked',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'    => __( '"Terms and conditions" checkbox', 'hupiko' ),
				'desc'     => __( 'Checked by default', 'hupiko' ),
				'desc_tip' => __( 'The terms and conditions checkbox comes checked by default.', 'hupiko' ),
				'hupiko_more' => __( '<strong>Warning:</strong> The Distance Contracts Regulation and KVKK require consent to be given actively by the consumer; enabling this setting may create legal risk.', 'hupiko' ),
				'id'       => 'hupiko_checkout_terms_checked',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'    => __( 'Payment method fee/discount', 'hupiko' ),
				'desc'     => __( 'Enable', 'hupiko' ),
				'desc_tip' => __( 'An extra fee or a discount is automatically applied to the cart based on the selected payment method.', 'hupiko' ),
				'hupiko_more' => __( 'It appears as a separate line in the order summary and is saved to the order.', 'hupiko' ),
				'id'       => 'hupiko_checkout_payment_fee_enabled',
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'title'             => __( 'Per-method amounts', 'hupiko' ),
				'desc'              => __( 'Set a discount or surcharge for each payment method (amount or percentage).', 'hupiko' ),
				'hupiko_more'       => __( 'For each method choose Discount or Surcharge and enter a positive amount (e.g. Surcharge 200 TL for cash on delivery, Discount 5 % for bank transfer). Percentages are calculated on the order total after coupons, shipping and taxes included; methods left empty or at 0 are not touched.', 'hupiko' ),
				'id'                => 'hupiko_checkout_payment_fees',
				'type'              => 'hupiko_payment_fees',
				'default'           => array(),
				'custom_attributes' => array( 'data-hupiko-requires' => 'hupiko_checkout_payment_fee_enabled' ),
			),
			array(
				'title'   => __( 'Order button text', 'hupiko' ),
				'desc'    => __( 'Default text of the order button shown where you place the <code>[hupiko-orderbutton]</code> shortcode.', 'hupiko' ),
				'hupiko_more' => __( 'E.g. "Complete Payment".', 'hupiko' ),
				'id'      => 'hupiko_checkout_btn_text',
				'type'    => 'text',
				'default' => 'Siparişi Oluştur →',
				'css'     => 'min-width:300px;',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_checkout_section',
			),
		), $map, $descs );
	}
}
