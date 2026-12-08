<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Address_Book {

	const META_KEY      = '_hupiko_addresses';
	const MAX_ADDRESSES = 10;

	private static $record_keys = array(
		'id', 'label', 'first_name', 'last_name', 'phone', 'country', 'state',
		'city', 'neighborhood', 'address_1', 'postcode',
		'invoice_type', 'company', 'tax_number', 'tax_office', 'updated',
	);

	public static function init() {
		if ( ! hupiko_on( 'hupiko_address_book_enabled' ) ) {
			return;
		}

		add_action( 'init', array( __CLASS__, 'register_endpoint_override' ), 20 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_post' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'account_styles' ), 99999 );

		add_action( 'woocommerce_before_checkout_billing_form', array( __CLASS__, 'checkout_cards_billing' ) );
		add_action( 'woocommerce_before_checkout_shipping_form', array( __CLASS__, 'checkout_cards_shipping' ) );

		add_action( 'woocommerce_checkout_after_customer_details', array( __CLASS__, 'checkout_edit_modal' ) );

		add_action( 'woocommerce_checkout_update_customer', array( __CLASS__, 'checkout_save_new_address' ), 20, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'checkout_assets' ) );

		add_action( 'wc_ajax_hupiko_ab_save', array( __CLASS__, 'ajax_save' ) );

		add_action( 'woocommerce_checkout_update_order_review', array( __CLASS__, 'guard_order_review_during_edit' ), 5 );
	}

	public static function register_endpoint_override() {
		remove_action( 'woocommerce_account_edit-address_endpoint', 'woocommerce_account_edit_address' );
		add_action( 'woocommerce_account_edit-address_endpoint', array( __CLASS__, 'render_endpoint' ) );
	}

	public static function get_addresses( $user_id ) {
		$raw = get_user_meta( $user_id, self::META_KEY, true );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		$list = array();
		foreach ( $raw as $record ) {
			if ( is_array( $record ) && ! empty( $record['id'] ) ) {
				$list[ $record['id'] ] = self::sanitize_record( $record );
			}
		}
		return $list;
	}

	public static function get_address( $user_id, $id ) {
		$list = self::get_addresses( $user_id );
		return isset( $list[ $id ] ) ? $list[ $id ] : null;
	}

	public static function get_last_used( $user_id, $type = 'billing', $customer = null ) {
		$list = self::get_addresses( $user_id );
		if ( ! $list ) {
			return null;
		}
		if ( ! $customer instanceof WC_Customer || (int) $customer->get_id() !== (int) $user_id ) {
			$customer = new WC_Customer( $user_id );
		}
		$address_1 = 'shipping' === $type ? $customer->get_shipping_address_1() : $customer->get_billing_address_1();
		$city      = 'shipping' === $type ? $customer->get_shipping_city() : $customer->get_billing_city();
		$state     = 'shipping' === $type ? $customer->get_shipping_state() : $customer->get_billing_state();
		if ( '' === trim( (string) $address_1 ) ) {
			return null;
		}

		foreach ( $list as $record ) {
			if ( Hupiko_Address_Picker::normalize( $record['address_1'] ) !== Hupiko_Address_Picker::normalize( $address_1 ) ) {
				continue;
			}
			if ( '' !== trim( (string) $city ) && Hupiko_Address_Picker::normalize( $record['city'] ) !== Hupiko_Address_Picker::normalize( $city ) ) {
				continue;
			}
			if ( '' !== trim( (string) $state ) && $record['state'] !== $state ) {
				continue;
			}
			return $record;
		}
		return null;
	}

	private static function sanitize_record( $record ) {
		$clean = array();
		foreach ( self::$record_keys as $key ) {
			if ( 'updated' === $key ) {
				$clean[ $key ] = isset( $record[ $key ] ) ? (int) $record[ $key ] : 0;
			} else {
				$clean[ $key ] = isset( $record[ $key ] ) ? sanitize_text_field( (string) $record[ $key ] ) : '';
			}
		}
		return $clean;
	}

	private static function persist( $user_id, $list ) {
		update_user_meta( $user_id, self::META_KEY, array_values( $list ) );
	}

	public static function save_record( $user_id, $record ) {
		$list = self::get_addresses( $user_id );

		if ( empty( $record['id'] ) ) {
			if ( count( $list ) >= self::MAX_ADDRESSES ) {
				/* translators: %d: maximum number of addresses */
				return new WP_Error( 'hupiko_ab_limit', sprintf( __( 'You can save up to %d addresses.', 'hupiko' ), self::MAX_ADDRESSES ) );
			}

			do {
				$record['id'] = substr( md5( uniqid( (string) $user_id, true ) ), 0, 8 );
			} while ( isset( $list[ $record['id'] ] ) );
		} elseif ( ! isset( $list[ $record['id'] ] ) ) {
			return new WP_Error( 'hupiko_ab_missing', __( 'Address not found.', 'hupiko' ) );
		}

		$record['updated'] = time();

		$list[ $record['id'] ] = self::sanitize_record( $record );
		self::persist( $user_id, $list );
		return $record['id'];
	}

	public static function delete_record( $user_id, $id ) {
		$list = self::get_addresses( $user_id );
		if ( ! isset( $list[ $id ] ) ) {
			return new WP_Error( 'hupiko_ab_missing', __( 'Address not found.', 'hupiko' ) );
		}
		unset( $list[ $id ] );
		self::persist( $user_id, $list );
		return true;
	}

	public static function seed_from_profile( $user_id ) {
		if ( self::get_addresses( $user_id ) ) {
			return;
		}
		$customer = new WC_Customer( $user_id );
		if ( '' === trim( (string) $customer->get_billing_address_1() ) ) {
			return;
		}
		self::save_record( $user_id, array(
			'label'        => __( 'My address', 'hupiko' ),
			'first_name'   => $customer->get_billing_first_name(),
			'last_name'    => $customer->get_billing_last_name(),
			'phone'        => $customer->get_billing_phone(),
			'country'      => $customer->get_billing_country() ? $customer->get_billing_country() : WC()->countries->get_base_country(),
			'state'        => $customer->get_billing_state(),
			'city'         => $customer->get_billing_city(),
			'neighborhood' => (string) $customer->get_meta( 'billing_neighborhood', true ),
			'address_1'    => $customer->get_billing_address_1(),
			'postcode'     => $customer->get_billing_postcode(),
			'company'      => $customer->get_billing_company(),
		) );
	}

	public static function form_fields() {
		$country = WC()->countries->get_base_country();
		$fields  = WC()->countries->get_address_fields( $country, 'billing_' );
		unset( $fields['billing_email'] );

		if ( isset( $fields['billing_phone'] ) ) {
			$fields['billing_phone']['class'] = array( 'form-row-wide' );
		}

		$fields = array_merge( array(
			'hupiko_addr_label' => array(
				'type'        => 'text',
				'label'       => __( 'Address title', 'hupiko' ),
				'placeholder' => __( 'Home, Work…', 'hupiko' ),
				'required'    => false,
				'priority'    => 1,
				'class'       => array( 'form-row-wide' ),
			),
		), $fields );

		if ( hupiko_on( 'hupiko_checkout_invoice_fields' ) ) {
			$base = isset( $fields['billing_address_1']['priority'] ) ? (int) $fields['billing_address_1']['priority'] + 1 : 51;
			$fields['billing_invoice_type'] = array(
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
			$fields['billing_company'] = array(
				'type'     => 'text',
				'label'    => __( 'Company Name', 'hupiko' ),
				'required' => true,
				'class'    => array( 'form-row-wide' ),
				'priority' => $base + 1,
			);
			$fields['billing_tax_number'] = array(
				'type'              => 'text',
				'label'             => __( 'Turkish ID Number / Tax Number', 'hupiko' ),
				'required'          => true,
				'class'             => array( 'form-row-first' ),
				'priority'          => $base + 2,
				'custom_attributes' => array( 'inputmode' => 'numeric', 'maxlength' => '11' ),
			);
			$fields['billing_tax_office'] = array(
				'type'     => 'text',
				'label'    => __( 'Tax Office', 'hupiko' ),
				'required' => true,
				'class'    => array( 'form-row-last' ),
				'priority' => $base + 3,
			);
			uasort( $fields, 'wc_checkout_fields_uasort_comparison' );
		}

		return $fields;
	}

	private static function record_key( $field_key ) {
		if ( 'hupiko_addr_label' === $field_key ) {
			return 'label';
		}
		return 0 === strpos( $field_key, 'billing_' ) ? substr( $field_key, 8 ) : $field_key;
	}

	public static function handle_post() {
		if ( ! is_user_logged_in() || ! hupiko_is_account_address_context() || ! isset( $_POST['hupiko_ab_action'] ) ) {
			return;
		}
		$nonce = isset( $_POST['_hupiko_ab_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_hupiko_ab_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'hupiko-address-book' ) ) {
			return;
		}
		wc_nocache_headers();

		$user_id = get_current_user_id();
		$action  = sanitize_key( wp_unslash( $_POST['hupiko_ab_action'] ) );
		$id      = isset( $_POST['hupiko_ab_id'] ) ? sanitize_text_field( wp_unslash( $_POST['hupiko_ab_id'] ) ) : '';
		$back    = wc_get_endpoint_url( 'edit-address', '', wc_get_page_permalink( 'myaccount' ) );

		if ( 'delete' === $action ) {
			$result = self::delete_record( $user_id, $id );
			wc_add_notice( is_wp_error( $result ) ? $result->get_error_message() : __( 'Address deleted.', 'hupiko' ), is_wp_error( $result ) ? 'error' : 'success' );
			wp_safe_redirect( $back );
			exit;
		}

		if ( 'save' !== $action ) {
			return;
		}

		$record = self::record_from_post( $id );
		if ( is_wp_error( $record ) ) {
			foreach ( $record->get_error_messages() as $message ) {
				wc_add_notice( $message, 'error' );
			}
			return;
		}

		$saved = self::save_record( $user_id, $record );
		if ( is_wp_error( $saved ) ) {
			wc_add_notice( $saved->get_error_message(), 'error' );
			return;
		}
		wc_add_notice( __( 'Address saved.', 'hupiko' ), 'success' );
		wp_safe_redirect( $back );
		exit;
	}

	// phpcs:disable WordPress.Security.NonceVerification.Missing
	private static function record_from_post( $id ) {
		$errors = new WP_Error();
		$fields = self::form_fields();
		$record = array( 'id' => $id );

		$invoice_on   = isset( $fields['billing_invoice_type'] );
		$invoice_type = $invoice_on && isset( $_POST['billing_invoice_type'] ) ? sanitize_key( wp_unslash( $_POST['billing_invoice_type'] ) ) : 'bireysel';

		foreach ( $fields as $key => $field ) {
			$value = isset( $_POST[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ) : '';

			if ( 'kurumsal' !== $invoice_type && in_array( $key, array( 'billing_company', 'billing_tax_number', 'billing_tax_office' ), true ) ) {
				$record[ self::record_key( $key ) ] = '';
				continue;
			}

			if ( 'billing_neighborhood' === $key ) {
				continue;
			}

			if ( ! empty( $field['required'] ) && '' === $value ) {
				/* translators: %s: field label */
				$errors->add( $key . '_required', sprintf( __( '%s is a required field.', 'hupiko' ), '<strong>' . esc_html( $field['label'] ) . '</strong>' ) );
				continue;
			}
			$record[ self::record_key( $key ) ] = $value;
		}

		if ( ! empty( $record['phone'] ) && hupiko_on( 'hupiko_checkout_phone_normalize' ) ) {
			$digits = Hupiko_Checkout::normalize_tr_phone( $record['phone'] );
			if ( false === $digits ) {
				$errors->add( 'phone_invalid', __( 'Please enter a valid phone number (e.g. 0555 555 55 55).', 'hupiko' ) );
			} else {
				$record['phone'] = Hupiko_Checkout::format_tr_phone( $digits );
			}
		}

		if ( ! empty( $record['address_1'] ) ) {
			$record['address_1'] = trim( preg_replace( '/\s+/u', ' ', $record['address_1'] ) );
		}

		if ( isset( $fields['billing_neighborhood'] ) ) {
			$neighborhood = isset( $_POST['billing_neighborhood'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['billing_neighborhood'] ) ) ) : '';
			$state        = isset( $record['state'] ) ? $record['state'] : '';
			$city         = isset( $record['city'] ) ? $record['city'] : '';
			if ( '' !== $neighborhood ) {
				$check = Hupiko_Address_Picker::check_neighborhood_consistency( $state, $city, $neighborhood );
				$record['neighborhood'] = 'invalid' === $check['status'] ? '' : $check['value'];
				if ( '' !== $record['neighborhood'] ) {

					$record['address_1'] = Hupiko_Address_Picker::strip_neighborhood_prefix( isset( $record['address_1'] ) ? $record['address_1'] : '', $record['neighborhood'] );
				}
			} elseif ( Hupiko_Address_Picker::district_has_neighborhoods( $state, $city ) ) {
				/* translators: %s: field label */
				$errors->add( 'billing_neighborhood_required', sprintf( __( '%s is a required field.', 'hupiko' ), '<strong>' . esc_html__( 'Neighborhood', 'hupiko' ) . '</strong>' ) );
			} else {
				$record['neighborhood'] = '';
			}
		}

		if ( $invoice_on ) {
			$record['invoice_type'] = 'kurumsal' === $invoice_type ? 'kurumsal' : 'bireysel';
			if ( 'kurumsal' === $invoice_type && ! Hupiko_Checkout::is_valid_company_name( isset( $record['company'] ) ? $record['company'] : '' ) ) {
				$errors->add( 'company_invalid', __( 'Enter the full <strong>Company Name</strong> (at least two words) for a corporate invoice.', 'hupiko' ) );
			}
			if ( 'kurumsal' === $invoice_type && ! empty( $record['tax_number'] ) ) {
				$tax = preg_replace( '/\D/', '', $record['tax_number'] );
				if ( 11 === strlen( $tax ) && ! Hupiko_Checkout::is_valid_tckn( $tax ) ) {
					$errors->add( 'tax_invalid', __( 'The <strong>Turkish ID Number</strong> entered appears to be invalid - please check it.', 'hupiko' ) );
				} elseif ( 10 === strlen( $tax ) && ! Hupiko_Checkout::is_valid_vkn( $tax ) ) {
					$errors->add( 'tax_invalid', __( 'The <strong>Tax Number</strong> entered appears to be invalid - please check it.', 'hupiko' ) );
				} elseif ( ! in_array( strlen( $tax ), array( 10, 11 ), true ) ) {
					$errors->add( 'tax_invalid', __( 'Turkish ID Number must be 11 digits, Tax Number must be 10 digits.', 'hupiko' ) );
				} else {
					$record['tax_number'] = $tax;
				}
			}
		}

		return $errors->has_errors() ? $errors : $record;
	}
	// phpcs:enable WordPress.Security.NonceVerification.Missing

	public static function assets() {
		if ( ! hupiko_is_account_address_context() || ! is_user_logged_in() ) {
			return;
		}

		wp_enqueue_script( 'wc-country-select' );
		wp_enqueue_script( 'wc-address-i18n' );
	}

	public static function account_styles() {
		if ( ! hupiko_is_account_address_context() || ! is_user_logged_in() ) {
			return;
		}
		wp_enqueue_style( 'hupiko-address-book', HUPIKO_URL . 'assets/address-book.css', array(), HUPIKO_VERSION );
	}

	public static function render_endpoint( $type ) {
		$type = wc_edit_address_i18n( sanitize_title( (string) $type ), true );
		if ( 'billing' === $type || 'shipping' === $type ) {
			woocommerce_account_edit_address( $type );
			return;
		}

		$user_id = get_current_user_id();
		self::seed_from_profile( $user_id );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- yalnız görünüm seçimi (hangi form), yazma yok.
		$editing = isset( $_GET['hupiko-address'] ) ? sanitize_text_field( wp_unslash( $_GET['hupiko-address'] ) ) : '';
		if ( '' !== $editing ) {
			$record = 'new' === $editing ? array() : self::get_address( $user_id, $editing );
			if ( null === $record ) {
				wc_print_notice( __( 'Address not found.', 'hupiko' ), 'error' );
				self::render_cards( $user_id );
				return;
			}
			self::render_form( $user_id, $record );
			return;
		}
		self::render_cards( $user_id );
	}

	private static function render_cards( $user_id ) {
		$list = self::get_addresses( $user_id );
		$base = wc_get_endpoint_url( 'edit-address', '', wc_get_page_permalink( 'myaccount' ) );
		?>
		<div class="hupiko-ab-grid">
			<?php foreach ( $list as $record ) : ?>
				<div class="hupiko-ab-card">
					<?php
 ?>
					<?php if ( hupiko_on( 'hupiko_checkout_invoice_fields' ) ) : ?>
						<span class="hupiko-ab-type-badge<?php echo 'kurumsal' === $record['invoice_type'] ? ' kurumsal' : ''; ?>"><?php echo 'kurumsal' === $record['invoice_type'] ? esc_html__( 'Corporate', 'hupiko' ) : esc_html__( 'Individual', 'hupiko' ); ?></span>
					<?php endif; ?>
					<h4><?php echo esc_html( '' !== $record['label'] ? $record['label'] : trim( $record['first_name'] . ' ' . $record['last_name'] ) ); ?></h4>
					<address>
						<?php echo esc_html( trim( $record['first_name'] . ' ' . $record['last_name'] ) ); ?><br>
						<?php echo esc_html( trim( ( '' !== $record['neighborhood'] ? Hupiko_Address_Picker::neighborhood_label( $record['neighborhood'] ) . ' ' : '' ) . $record['address_1'] ) ); ?><br>
						<?php echo esc_html( trim( $record['city'] . ' / ' . self::state_label( $record['country'], $record['state'] ), ' /' ) ); ?>
						<?php if ( '' !== $record['phone'] ) : ?><br><?php echo esc_html( $record['phone'] ); ?><?php endif; ?>
						<?php  ?>
						<?php if ( 'kurumsal' === $record['invoice_type'] && '' !== $record['company'] ) : ?><br><?php echo esc_html( $record['company'] ); ?><?php endif; ?>
					</address>
					<?php

 ?>
					<div class="hupiko-ab-actions">
						<a class="hupiko-ab-edit-btn" href="<?php echo esc_url( add_query_arg( 'hupiko-address', $record['id'], $base ) ); ?>"><?php esc_html_e( 'Edit', 'hupiko' ); ?></a>
						<form method="post" onsubmit="return window.confirm('<?php echo esc_js( __( 'Are you sure you want to delete this address?', 'hupiko' ) ); ?>');">
							<?php self::action_inputs( 'delete', $record['id'] ); ?>
							<button type="submit" class="hupiko-ab-link hupiko-ab-delete"><?php esc_html_e( 'Delete', 'hupiko' ); ?></button>
						</form>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php if ( count( $list ) < self::MAX_ADDRESSES ) : ?>
			<a class="button" href="<?php echo esc_url( add_query_arg( 'hupiko-address', 'new', $base ) ); ?>"><?php esc_html_e( 'Add new address', 'hupiko' ); ?></a>
		<?php else : ?>
			<?php /* translators: %d: maximum number of addresses */ ?>
			<p><?php echo esc_html( sprintf( __( 'You can save up to %d addresses.', 'hupiko' ), self::MAX_ADDRESSES ) ); ?></p>
		<?php endif;
	}

	private static function action_inputs( $action, $id ) {
		echo '<input type="hidden" name="hupiko_ab_action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="hupiko_ab_id" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'hupiko-address-book', '_hupiko_ab_nonce' );
	}

	private static function state_label( $country, $state ) {
		$states = WC()->countries->get_states( $country ? $country : WC()->countries->get_base_country() );
		return isset( $states[ $state ] ) ? $states[ $state ] : $state;
	}

	private static function render_form( $user_id, $record ) {
		$fields = self::form_fields();
		$base   = wc_get_endpoint_url( 'edit-address', '', wc_get_page_permalink( 'myaccount' ) );
		$is_new = empty( $record['id'] );
		?>
		<form method="post" class="woocommerce-address-fields hupiko-ab-form">
			<div class="woocommerce-address-fields__field-wrapper">
				<?php
				foreach ( $fields as $key => $field ) {

					// phpcs:ignore WordPress.Security.NonceVerification.Missing -- yalnız yeniden çizim değeri; kayıt handle_post'ta nonce'ludur.
					if ( isset( $_POST[ $key ] ) ) {
						$value = sanitize_text_field( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- re-render value only; saving is nonce-checked in handle_post.
					} else {
						$record_key = self::record_key( $key );
						$value      = isset( $record[ $record_key ] ) && '' !== $record[ $record_key ]
							? $record[ $record_key ]
							: ( isset( $field['default'] ) ? $field['default'] : '' );
						if ( 'billing_country' === $key && '' === (string) $value ) {
							$value = WC()->countries->get_base_country();
						}
					}
					woocommerce_form_field( $key, $field, $value );
				}
				?>
			</div>
			<p>
				<input type="hidden" name="hupiko_ab_action" value="save">
				<input type="hidden" name="hupiko_ab_id" value="<?php echo esc_attr( $is_new ? '' : $record['id'] ); ?>">
				<?php wp_nonce_field( 'hupiko-address-book', '_hupiko_ab_nonce' ); ?>
				<button type="submit" class="button"><?php esc_html_e( 'Save address', 'hupiko' ); ?></button>
				<a href="<?php echo esc_url( $base ); ?>" style="margin-left:12px;"><?php esc_html_e( 'Back to addresses', 'hupiko' ); ?></a>
			</p>
		</form>
		<?php
		if ( isset( $fields['billing_invoice_type'] ) ) {

			wc_enqueue_js( "
				function hupikoAbInvoiceToggle() {
					var corporate = 'kurumsal' === jQuery( 'input[name=\"billing_invoice_type\"]:checked' ).val();
					jQuery( '#billing_tax_number_field, #billing_tax_office_field, #billing_company_field' ).toggle( corporate );
				}
				jQuery( document.body ).on( 'change', 'input[name=\"billing_invoice_type\"]', hupikoAbInvoiceToggle );
				hupikoAbInvoiceToggle();
			" );
		}
	}

	private static $card_fields = array(
		'first_name', 'last_name', 'phone', 'country', 'state', 'city',
		'neighborhood', 'address_1', 'postcode', 'company',
		'invoice_type', 'tax_number', 'tax_office',
	);

	public static function checkout_cards_billing() {
		self::render_checkout_cards( 'billing' );
	}

	public static function checkout_cards_shipping() {
		self::render_checkout_cards( 'shipping' );
	}

	private static function render_checkout_cards( $group ) {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$user_id = get_current_user_id();
		self::seed_from_profile( $user_id );
		$list = self::get_addresses( $user_id );
		if ( ! $list ) {
			return;
		}

		$customer = function_exists( 'WC' ) && WC()->customer instanceof WC_Customer ? WC()->customer : null;
		$default  = self::get_last_used( $user_id, $group, $customer );
		$hide_ship_company = hupiko_on( 'hupiko_checkout_hide_shipping_company' );
		?>
		<?php

 ?>
		<div class="hupiko-cab" data-hupiko-cab="<?php echo esc_attr( $group ); ?>" style="display:none">
			<div class="hupiko-cab-bar">
				<?php

 ?>
				<div class="hupiko-cab-row">
					<button type="button" class="button hupiko-cab-open">+ <?php esc_html_e( 'Add / Change Address', 'hupiko' ); ?></button>
				</div>
				<button type="button" class="hupiko-cab-selected"></button>
			</div>
			<?php
 ?>
			<div class="hupiko-cab-modal" data-group="<?php echo esc_attr( $group ); ?>" style="display:none">
				<?php $panel_title = 'billing' === $group ? __( 'Billing address', 'hupiko' ) : __( 'Shipping address', 'hupiko' ); ?>
				<?php
 ?>
				<div class="hupiko-cab-panel" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr( $panel_title ); ?>" tabindex="-1">
					<div class="hupiko-cab-head">
						<strong><?php echo esc_html( $panel_title ); ?></strong>
						<button type="button" class="hupiko-cab-close" aria-label="<?php echo esc_attr__( 'Close', 'hupiko' ); ?>">&times;</button>
					</div>
					<div class="hupiko-cab-cards">
						<?php foreach ( $list as $record ) :
							$payload = array(
								'label'           => $record['label'],
								'state_label'     => self::state_label( $record['country'], $record['state'] ),

								'display_address' => trim( ( '' !== $record['neighborhood'] ? Hupiko_Address_Picker::neighborhood_label( $record['neighborhood'] ) . ' ' : '' ) . $record['address_1'] ),
								'display_region'  => trim( $record['city'] . ' / ' . self::state_label( $record['country'], $record['state'] ), ' /' ),
							);
							foreach ( self::$card_fields as $key ) {
								$payload[ $key ] = $record[ $key ];
							}
							?>
							<label class="hupiko-cab-card">
								<input type="radio" name="hupiko_cab_<?php echo esc_attr( $group ); ?>" value="<?php echo esc_attr( $record['id'] ); ?>"
									data-hupiko-record="<?php echo esc_attr( wp_json_encode( $payload ) ); ?>"
									<?php checked( $default && $default['id'] === $record['id'] ); ?>>
								<span class="hupiko-cab-body">
									<strong><?php echo esc_html( '' !== $record['label'] ? $record['label'] : trim( $record['first_name'] . ' ' . $record['last_name'] ) ); ?></strong>
									<span class="hupiko-cab-meta"><?php echo esc_html( trim( $record['first_name'] . ' ' . $record['last_name'] ) ); ?><?php echo '' !== $record['phone'] ? esc_html( ' | ' . $record['phone'] ) : ''; ?></span><br>
									<?php echo esc_html( trim( ( '' !== $record['neighborhood'] ? Hupiko_Address_Picker::neighborhood_label( $record['neighborhood'] ) . ' ' : '' ) . $record['address_1'] ) ); ?><br>
									<?php echo esc_html( trim( $record['city'] . ' / ' . self::state_label( $record['country'], $record['state'] ), ' /' ) ); ?>
									<?php

 ?>
									<?php if ( 'kurumsal' === $record['invoice_type'] && ! ( 'shipping' === $group && $hide_ship_company ) ) : ?>
										<br><?php echo esc_html( trim( __( 'Corporate', 'hupiko' ) . ' - ' . $record['company'], ' -' ) ); ?>
									<?php endif; ?>
								</span>
								<button type="button" class="hupiko-cab-edit" data-id="<?php echo esc_attr( $record['id'] ); ?>"><?php esc_html_e( 'Edit', 'hupiko' ); ?></button>
							</label>
						<?php endforeach; ?>
					</div>
					<button type="button" class="hupiko-cab-addnew">+ <?php esc_html_e( 'Add new address', 'hupiko' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}

	public static function checkout_edit_modal() {
		if ( ! is_user_logged_in() || ! self::get_addresses( get_current_user_id() ) ) {
			return;
		}
		?>
		<div class="hupiko-cab-editmodal" style="display:none">
			<div class="hupiko-cab-panel" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr__( 'Address', 'hupiko' ); ?>" tabindex="-1">
				<div class="hupiko-cab-head">
					<strong class="hupiko-cab-edit-title"></strong>
					<button type="button" class="hupiko-cab-close" aria-label="<?php echo esc_attr__( 'Close', 'hupiko' ); ?>">&times;</button>
				</div>
				<ul class="hupiko-cab-errors" style="display:none"></ul>
				<p class="form-row form-row-wide">
					<label><?php esc_html_e( 'Address title', 'hupiko' ); ?></label>
					<input type="text" name="hupiko_addr_label" class="input-text" placeholder="<?php echo esc_attr__( 'Home, Work…', 'hupiko' ); ?>">
				</p>
				<div class="hupiko-cab-editbody"></div>
				<input type="hidden" name="hupiko_ab_id" value="">
				<?php

 ?>
				<?php wp_nonce_field( 'hupiko-address-book', '_hupiko_ab_nonce' ); ?>
				<p class="hupiko-cab-foot">
					<button type="button" class="button alt hupiko-cab-savebtn"><?php esc_html_e( 'Save', 'hupiko' ); ?></button>
					<button type="button" class="hupiko-cab-cancel"><?php esc_html_e( 'Cancel', 'hupiko' ); ?></button>
				</p>
			</div>
		</div>
		<?php
	}

	public static function guard_order_review_during_edit( $post_data ) {
		if ( ! is_user_logged_in() ) {
			return;
		}
		parse_str( (string) $post_data, $data );
		if ( empty( $data['hupiko_cab_editing'] ) ) {
			return;
		}
		$customer          = WC()->customer;
		$_POST['country']   = $customer->get_billing_country();
		$_POST['state']     = $customer->get_billing_state();
		$_POST['postcode']  = $customer->get_billing_postcode();
		$_POST['city']      = $customer->get_billing_city();
		$_POST['address']   = $customer->get_billing_address_1();
		$_POST['address_2'] = $customer->get_billing_address_2();
	}

	public static function ajax_save() {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'messages' => array( __( 'Address not found.', 'hupiko' ) ) ), 403 );
		}
		$nonce = isset( $_POST['_hupiko_ab_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_hupiko_ab_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'hupiko-address-book' ) ) {
			wp_send_json_error( array( 'messages' => array( __( 'Address not found.', 'hupiko' ) ) ), 403 );
		}
		$id = isset( $_POST['hupiko_ab_id'] ) ? sanitize_text_field( wp_unslash( $_POST['hupiko_ab_id'] ) ) : '';
		$record = self::record_from_post( $id );
		if ( is_wp_error( $record ) ) {
			wp_send_json_error( array( 'messages' => $record->get_error_messages() ) );
		}
		$saved = self::save_record( get_current_user_id(), $record );
		if ( is_wp_error( $saved ) ) {
			wp_send_json_error( array( 'messages' => array( $saved->get_error_message() ) ) );
		}
		wp_send_json_success( array( 'id' => $saved ) );
	}

	public static function checkout_save_new_address( $customer, $data ) {

		if ( ! is_user_logged_in() ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WC process_checkout nonce'u doğrulamıştır; bunlar ek tercih alanları.
		$edit_request = isset( $_POST['hupiko_cab_edit_id'] ) ? sanitize_text_field( wp_unslash( $_POST['hupiko_cab_edit_id'] ) ) : '';

		if ( empty( $_POST['hupiko_cab_save'] ) && '' === $edit_request ) {
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$record = array();
		foreach ( self::$card_fields as $key ) {
			$record[ $key ] = isset( $data[ 'billing_' . $key ] ) ? sanitize_text_field( (string) $data[ 'billing_' . $key ] ) : '';
		}
		if ( '' === $record['address_1'] ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce'u WC process_checkout doğrular.
		$record['label'] = isset( $_POST['hupiko_cab_label'] ) ? sanitize_text_field( wp_unslash( $_POST['hupiko_cab_label'] ) ) : '';
		$edit_id         = $edit_request;

		$record['invoice_type'] = 'kurumsal' === $record['invoice_type'] ? 'kurumsal' : 'bireysel';
		if ( 'kurumsal' === $record['invoice_type'] && '' !== $record['tax_number'] ) {
			$tax   = preg_replace( '/\D/', '', $record['tax_number'] );
			$valid = ( 11 === strlen( $tax ) && Hupiko_Checkout::is_valid_tckn( $tax ) )
				|| ( 10 === strlen( $tax ) && Hupiko_Checkout::is_valid_vkn( $tax ) );
			$record['tax_number'] = $valid ? $tax : '';
		}

		if ( '' !== $edit_id ) {
			$existing = self::get_address( $customer->get_id(), $edit_id );
			if ( $existing ) {
				$record['id'] = $edit_id;
				if ( '' === $record['label'] ) {
					$record['label'] = $existing['label'];
				}
				self::save_record( $customer->get_id(), $record );
				return;
			}

		}

		foreach ( self::get_addresses( $customer->get_id() ) as $existing ) {
			if ( Hupiko_Address_Picker::normalize( $existing['address_1'] ) === Hupiko_Address_Picker::normalize( $record['address_1'] )
				&& Hupiko_Address_Picker::normalize( $existing['city'] ) === Hupiko_Address_Picker::normalize( $record['city'] )
				&& $existing['state'] === $record['state'] ) {
				return;
			}
		}
		self::save_record( $customer->get_id(), $record );
	}

	public static function checkout_assets() {
		if ( ! is_user_logged_in() || ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url() ) {
			return;
		}
		$checkout_page = wc_get_page_id( 'checkout' );
		if ( $checkout_page > 0 && has_block( 'woocommerce/checkout', $checkout_page ) ) {
			return;
		}
		if ( ! self::get_addresses( get_current_user_id() ) ) {
			return;
		}
		$src  = HUPIKO_URL . 'assets/checkout-address-book.js';
		$file = HUPIKO_DIR . 'assets/checkout-address-book.js';
		$ver  = is_readable( $file ) ? (string) filemtime( $file ) : HUPIKO_VERSION;

		$deps = array( 'jquery', 'wc-checkout' );
		if ( hupiko_on( 'hupiko_address_picker_enabled' ) ) {
			$deps[] = 'hupiko-checkout-address';
		}
		wp_enqueue_script( 'hupiko-checkout-address-book', $src, $deps, $ver, true );
		wp_localize_script( 'hupiko-checkout-address-book', 'HupikoCab', array(
			'ajax' => WC_AJAX::get_endpoint( 'hupiko_ab_save' ),

			'hideShippingCompany' => hupiko_on( 'hupiko_checkout_hide_shipping_company' ),
			'i18n' => array(
				'add'        => __( 'Add address', 'hupiko' ),
				'edit'       => __( 'Edit address', 'hupiko' ),
				'individual' => __( 'Individual', 'hupiko' ),
				'corporate'  => __( 'Corporate', 'hupiko' ),
			),
		) );

		wp_register_style( 'hupiko-cab', false, array(), HUPIKO_VERSION );
		wp_enqueue_style( 'hupiko-cab' );
		wp_add_inline_style( 'hupiko-cab',

			'.hupiko-cab-bar{display:flex;flex-direction:column;gap:16px;margin:0 0 18px;}'

			. '.hupiko-cab-row{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px 16px;}'
			. '.hupiko-cab-row .hupiko-address-note{margin:0!important;flex:1 1 12em;min-width:0;}'
			. '.hupiko-cab-open{flex:none;white-space:nowrap;margin-left:auto!important;}'

			. '.hupiko-cab-selected{display:block!important;width:100%;min-width:0;text-align:left!important;'
			. 'background:#fff!important;border:1px solid var(--hupiko-color)!important;box-shadow:0 0 0 1px var(--hupiko-color)!important;'
			. 'border-radius:8px!important;padding:12px 14px!important;cursor:pointer;font-size:.92em!important;'
			. 'line-height:1.5!important;color:inherit!important;font-weight:400!important;text-transform:none!important;'
			. 'letter-spacing:normal!important;height:auto!important;margin:0!important;}'

			. '.hupiko-cab-selected.hupiko-cab-hidden{display:none!important;}'
			. '.hupiko-cab-selected strong{font-weight:600;}'
			. '.hupiko-cab-selected:hover{background:rgba(var(--hupiko-color-rgb),.07)!important;}'
			. '.hupiko-cab-selected .hupiko-cab-meta{margin-left:0;}'

			. '.hupiko-cab-selected{position:relative!important;}'
			. '.hupiko-cab-type-badge{position:absolute;top:0;right:12px;transform:translateY(-55%);border-radius:4px;padding:2px 10px;font-size:.82em;background:#f0f0f0;color:#555;}'
			. '.hupiko-cab-type-badge.kurumsal{background:rgba(var(--hupiko-color-rgb),.12);color:var(--hupiko-color-soft-ink,#3c6e14);}'

			. '.hupiko-cab-modal,.hupiko-cab-editmodal{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:100000;align-items:center;justify-content:center;padding:20px;animation:hupiko-cab-fade .2s ease;}'

			. '@keyframes hupiko-cab-fade{from{opacity:0}to{opacity:1}}'
			. '@keyframes hupiko-cab-pop{from{opacity:0;transform:translateY(12px) scale(.97)}to{opacity:1;transform:none}}'
			. '@keyframes hupiko-cab-fadeout{from{opacity:1}to{opacity:0}}'
			. '.hupiko-cab-closing{animation:hupiko-cab-fadeout .17s ease forwards;}'
			. '@media (prefers-reduced-motion:reduce){.hupiko-cab-modal,.hupiko-cab-editmodal,.hupiko-cab-panel{animation-duration:.01ms !important;}}'

			. 'html.hupiko-cab-noscroll,html.hupiko-cab-noscroll body{overflow:hidden!important;}'

			. 'html.hupiko-cab-noscroll .select2-container--open{z-index:100010!important;}'

			. '.hupiko-cab-panel:focus{outline:none;}'
			. '.hupiko-cab-panel{background:#fff;border-radius:12px;max-width:640px;width:100%;max-height:88vh;overflow:auto;padding:20px 22px;box-shadow:0 12px 40px rgba(0,0,0,.25);animation:hupiko-cab-pop .24s cubic-bezier(.2,.8,.3,1);}'
			. '.hupiko-cab-head{display:flex;justify-content:space-between;align-items:center;margin:0 0 14px;font-size:1.1em;}'

			. '.hupiko-cab-close{background:none;border:none;font-size:26px;line-height:1;cursor:pointer;padding:0;color:#666;min-width:40px;min-height:40px;display:flex;align-items:center;justify-content:center;margin:-8px -10px -8px 0;}'

			. '.hupiko-cab-cards{display:flex;flex-direction:column;gap:10px;margin:0 0 14px;}'
			. '.hupiko-cab-card{border:1px solid #ddd;border-radius:8px;padding:12px 14px;display:grid;grid-template-columns:auto 1fr;column-gap:10px;row-gap:8px;align-items:start;cursor:pointer;margin:0;font-size:.92em;line-height:1.5;}'
			. '.hupiko-cab-card input{margin-top:4px;}'
			. '.hupiko-cab-card .hupiko-cab-body{min-width:0;}'
			. '.hupiko-cab-meta{opacity:.7;margin-left:8px;font-weight:normal;}'
			. '.hupiko-cab-card:has(input:checked){border-color:var(--hupiko-color);box-shadow:0 0 0 1px var(--hupiko-color);background:rgba(var(--hupiko-color-rgb),.07);}'
			. '.hupiko-cab-edit{grid-column:2;justify-self:end;background:none;border:1px solid #ccc;border-radius:6px;min-height:40px;box-sizing:border-box;padding:0 18px;display:inline-flex;align-items:center;font-size:.9em;text-decoration:none;cursor:pointer;color:inherit;opacity:.85;}'
			. '.hupiko-cab-edit:hover{opacity:1;border-color:var(--hupiko-color);}'
			. '.hupiko-cab-addnew{display:block;width:100%;background:none;border:1px dashed #aaa;border-radius:8px;padding:12px;cursor:pointer;margin:0 0 14px;font-size:.95em;}'
			. '.hupiko-cab-errors{color:#b32d2e;margin:0 0 12px;padding-left:18px;}'
			. '.hupiko-cab-foot{display:flex;gap:14px;align-items:center;margin:14px 0 0;}'

			. '.hupiko-cab-cancel{background:none;border:none;text-decoration:underline;cursor:pointer;padding:10px 12px;margin:-10px -12px;color:inherit;}'

			. '.hupiko-cab-editbody{display:flow-root;}'

			. '.hupiko-cab-editbody .form-row{display:block!important;float:none!important;width:100%!important;'
			. 'margin-left:0!important;margin-right:0!important;clear:both!important;}'

			. '@media (max-width:782px){'
			. '.hupiko-cab-editmodal input:not([type=hidden]):not([type=radio]):not([type=checkbox]),'
			. '.hupiko-cab-editmodal select,.hupiko-cab-editmodal textarea{font-size:16px!important;}'
			. '.select2-container--open .select2-search__field{font-size:16px!important;}'
			. '}'
		);
	}

	public static function settings_field() {
		return array(
			'title'    => __( 'Address book', 'hupiko' ),
			'desc'     => __( 'Enable', 'hupiko' ),
			'desc_tip' => __( 'Customers can save multiple addresses with titles like "Home" and "Work".', 'hupiko' ),
			'hupiko_more' => __( 'My Account &gt; Addresses becomes an address book (add/edit/delete); at checkout, the last used address is preselected and saved addresses can be picked, edited or added in a popup.', 'hupiko' ),
			'id'       => 'hupiko_address_book_enabled',
			'type'     => 'checkbox',
			'default'  => 'no',
		);
	}
}
