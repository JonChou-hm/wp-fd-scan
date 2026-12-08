<?php
/**
 * VAT number field: classic checkout, block checkout, emails and admin.
 *
 * @package Invoice_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Customer VAT number handling.
 */
class IFW_Vat {

	const BLOCK_FIELD = 'invoice-for-woocommerce/vat-number';

	/**
	 * Validation result of the current checkout request.
	 *
	 * @var array{vat:string,status:string}|null
	 */
	private static $checked = null;

	/**
	 * VAT number that needs an "unverified" order note once the order is saved.
	 *
	 * @var string
	 */
	private static $pending_note = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		// Always show existing VAT numbers in the admin and in emails.
		add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'admin_field' ), 10, 1 );
		add_filter( 'woocommerce_email_order_meta_fields', array( __CLASS__, 'email_fields' ), 10, 3 );
		add_action( 'woocommerce_order_details_after_customer_address', array( __CLASS__, 'order_details' ), 10, 2 );
		add_filter( 'render_block_woocommerce/order-confirmation-billing-address', array( __CLASS__, 'order_confirmation_block' ), 10, 1 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'add_pending_note' ) );

		if ( ! self::enabled() ) {
			return;
		}

		// Classic checkout.
		add_filter( 'woocommerce_billing_fields', array( __CLASS__, 'billing_field' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_classic' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_classic' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'scripts' ) );

		// Optional reverse charge for valid EU business customers (option "activate_digital_goods").
		if ( get_option( 'activate_digital_goods' ) ) {
			add_action( 'woocommerce_checkout_update_order_review', array( __CLASS__, 'exemption_from_review' ) );
			add_action( 'woocommerce_checkout_process', array( __CLASS__, 'exemption_from_post' ) );
		}

		// Block checkout (WooCommerce 8.9+).
		add_action( 'woocommerce_init', array( __CLASS__, 'register_block_field' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'save_block' ), 10, 2 );
	}

	/**
	 * Whether the VAT field is enabled.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) get_option( 'activate_all_VAT_fields' );
	}

	/**
	 * Field label.
	 *
	 * @return string
	 */
	public static function label() {
		$label = (string) get_option( 'VAT_fields_title', '' );
		return '' !== $label ? $label : __( 'VAT Number', 'invoice-for-woocommerce' );
	}

	/**
	 * Add the VAT field to the classic checkout billing form.
	 *
	 * @param array $fields Billing fields.
	 * @return array
	 */
	public static function billing_field( $fields ) {
		$fields['vat_number'] = array(
			'label'       => self::label(),
			'placeholder' => _x( 'EU VAT Number e.g. BG999999999', 'placeholder', 'invoice-for-woocommerce' ),
			'required'    => false,
			'clear'       => false,
			'type'        => 'text',
			'id'          => 'billing_eu_vat_number',
			'class'       => array( 'form-row-wide' ),
			'priority'    => 35,
			'maxlength'   => 20,
		);
		return $fields;
	}

	/**
	 * Validate a VAT number for a billing country.
	 *
	 * @param string $raw      Input.
	 * @param string $country  Billing country.
	 * @param string $postcode Billing postcode.
	 * @return array{vat:string,status:string,error:string}
	 */
	public static function validate( $raw, $country, $postcode = '' ) {
		$country = strtoupper( (string) $country );
		$raw     = trim( (string) $raw );
		if ( '' === $raw ) {
			return array(
				'vat'    => '',
				'status' => '',
				'error'  => '',
			);
		}

		$is_eu = invoice_for_woocommerce_isEU( $country ) || ( 'GB' === $country && 'XI' === IFW_Vies::prefix_for_country( $country, $postcode ) );
		if ( ! $is_eu ) {
			// Non-EU tax ID: keep it as entered, there is nothing to validate against.
			return array(
				'vat'    => substr( sanitize_text_field( $raw ), 0, 30 ),
				'status' => '',
				'error'  => '',
			);
		}

		$vat = IFW_Vies::normalize( $raw, $country, $postcode );
		if ( ! IFW_Vies::looks_valid( $vat ) || ! IFW_Vies::matches_country( $vat, $country ) ) {
			return array(
				'vat'    => $vat,
				'status' => IFW_Vies::INVALID,
				'error'  => __( 'Incorrect VAT Number.', 'invoice-for-woocommerce' ),
			);
		}

		$status = IFW_Vies::check( $vat );
		return array(
			'vat'    => $vat,
			'status' => $status,
			'error'  => IFW_Vies::INVALID === $status ? __( 'Incorrect VAT Number.', 'invoice-for-woocommerce' ) : '',
		);
	}

	/**
	 * Classic checkout validation.
	 *
	 * @param array    $data   Posted data.
	 * @param WP_Error $errors Errors.
	 */
	public static function validate_classic( $data, $errors ) {
		$raw = isset( $data['vat_number'] ) ? (string) $data['vat_number'] : '';
		if ( '' === trim( $raw ) ) {
			self::$checked = null;
			return;
		}
		$result = self::validate( $raw, isset( $data['billing_country'] ) ? $data['billing_country'] : '', isset( $data['billing_postcode'] ) ? $data['billing_postcode'] : '' );
		if ( '' !== $result['error'] ) {
			$errors->add( 'ifw_vat_number', $result['error'], array( 'id' => 'billing_eu_vat_number' ) );
		}
		self::$checked = $result;
	}

	/**
	 * Save the VAT number on the order (classic checkout).
	 *
	 * @param WC_Order $order Order.
	 * @param array    $data  Posted data.
	 */
	public static function save_classic( $order, $data ) {
		$raw = isset( $data['vat_number'] ) ? (string) $data['vat_number'] : '';
		if ( '' === trim( $raw ) ) {
			return;
		}
		$result = self::$checked ? self::$checked : self::validate( $raw, $order->get_billing_country(), $order->get_billing_postcode() );
		self::store_on_order( $order, $result );
	}

	/**
	 * Write VAT meta to an order (not saved here; the caller saves).
	 *
	 * @param WC_Order $order  Order.
	 * @param array    $result Validation result.
	 */
	private static function store_on_order( $order, $result ) {
		if ( '' === $result['vat'] ) {
			return;
		}
		$order->update_meta_data( 'vat_number', $result['vat'] );
		if ( '' !== $result['status'] ) {
			$order->update_meta_data( '_ifw_vat_status', IFW_Vies::UNAVAILABLE === $result['status'] ? 'unverified' : $result['status'] );
		}
		if ( IFW_Vies::UNAVAILABLE === $result['status'] ) {
			if ( $order->get_id() ) {
				self::unverified_note( $order, $result['vat'] );
			} else {
				self::$pending_note = $result['vat'];
			}
		}
	}

	/**
	 * Add the "could not be verified" note.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $vat   VAT number.
	 */
	private static function unverified_note( $order, $vat ) {
		/* translators: %s: VAT number */
		$order->add_order_note( sprintf( __( 'VAT number %s could not be verified because the VIES service was unavailable. Please check it manually.', 'invoice-for-woocommerce' ), $vat ) );
	}

	/**
	 * Add the pending note after the classic checkout saved the order.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function add_pending_note( $order ) {
		if ( '' !== self::$pending_note && $order instanceof WC_Order ) {
			self::unverified_note( $order, self::$pending_note );
			self::$pending_note = '';
		}
	}

	/**
	 * Register the VAT field for the block checkout.
	 */
	public static function register_block_field() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		try {
			woocommerce_register_additional_checkout_field(
				array(
					'id'         => self::BLOCK_FIELD,
					'label'      => self::label(),
					'location'   => 'order',
					'type'       => 'text',
					'required'   => false,
					'attributes' => array(
						'maxLength'    => 20,
						'autocomplete' => 'off',
					),
				)
			);
		} catch ( \Throwable $e ) {
			wc_get_logger()->error( 'Could not register VAT block field: ' . $e->getMessage(), array( 'source' => 'invoice-for-woocommerce' ) );
		}
	}

	/**
	 * Validate and save the VAT number from the block checkout.
	 *
	 * @param WC_Order        $order   Order.
	 * @param WP_REST_Request $request Request.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When the VAT number is invalid.
	 */
	public static function save_block( $order, $request ) {
		$fields = (array) $request->get_param( 'additional_fields' );
		$raw    = isset( $fields[ self::BLOCK_FIELD ] ) && is_scalar( $fields[ self::BLOCK_FIELD ] ) ? (string) $fields[ self::BLOCK_FIELD ] : '';
		if ( '' === trim( $raw ) ) {
			return;
		}
		$result = self::validate( $raw, $order->get_billing_country(), $order->get_billing_postcode() );
		if ( '' !== $result['error'] ) {
			if ( class_exists( '\Automattic\WooCommerce\StoreApi\Exceptions\RouteException' ) ) {
				throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'ifw_invalid_vat_number', esc_html( $result['error'] ), 400 );
			}
			return;
		}
		self::store_on_order( $order, $result );
	}

	/**
	 * Reverse charge: exempt valid EU business customers outside the shop base country.
	 *
	 * @param string $vat      VAT input.
	 * @param string $country  Billing country.
	 * @param string $postcode Billing postcode.
	 */
	private static function apply_exemption( $vat, $country, $postcode ) {
		if ( ! WC()->customer ) {
			return;
		}
		$exempt = false;
		if ( '' !== trim( (string) $vat ) && strtoupper( (string) $country ) !== WC()->countries->get_base_country() ) {
			$result = self::validate( $vat, $country, $postcode );
			$exempt = IFW_Vies::VALID === $result['status'];
		}
		WC()->customer->set_is_vat_exempt( (bool) apply_filters( 'ifw_vat_exempt', $exempt, $vat, $country ) );
	}

	/**
	 * Exemption while the checkout totals are refreshed.
	 *
	 * @param string $post_data Serialized checkout form.
	 */
	public static function exemption_from_review( $post_data ) {
		$data = array();
		parse_str( (string) $post_data, $data );
		self::apply_exemption(
			isset( $data['vat_number'] ) ? sanitize_text_field( $data['vat_number'] ) : '',
			isset( $data['billing_country'] ) ? sanitize_text_field( $data['billing_country'] ) : '',
			isset( $data['billing_postcode'] ) ? sanitize_text_field( $data['billing_postcode'] ) : ''
		);
	}

	/**
	 * Exemption when the order is placed.
	 */
	public static function exemption_from_post() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce verified the checkout nonce.
		self::apply_exemption(
			isset( $_POST['vat_number'] ) ? sanitize_text_field( wp_unslash( $_POST['vat_number'] ) ) : '',
			isset( $_POST['billing_country'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_country'] ) ) : '',
			isset( $_POST['billing_postcode'] ) ? sanitize_text_field( wp_unslash( $_POST['billing_postcode'] ) ) : ''
		);
		// phpcs:enable
	}

	/**
	 * Checkout scripts (classic checkout only).
	 */
	public static function scripts() {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() ) {
			return;
		}
		wp_enqueue_style( 'ifw-checkout', IFW_URL . 'assets/css/style.css', array(), IFW_VERSION );
		wp_enqueue_script( 'ifw-checkout', IFW_URL . 'assets/js/checkout.js', array( 'jquery' ), IFW_VERSION, true );
		wp_localize_script(
			'ifw-checkout',
			'ifwCheckout',
			array(
				'eu'            => ifw_eu_countries(),
				'updateTotals'  => (bool) get_option( 'activate_digital_goods' ),
			)
		);
	}

	/**
	 * VAT number in the admin order screen (with an input to edit it).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function admin_field( $order ) {
		$vat = IFW_Order::vat_number( $order );
		if ( '' === $vat && ! self::enabled() ) {
			return;
		}
		$status = (string) $order->get_meta( '_ifw_vat_status' );
		?>
		<div class="address ifw-vat-display">
			<p class="woo-vat form-row-wide">
				<strong><?php echo esc_html( self::label() ); ?>:</strong>
				<?php echo esc_html( $vat ); ?>
				<?php if ( 'valid' === $status ) : ?>
					<span class="dashicons dashicons-yes" style="color:#2B9100" title="<?php esc_attr_e( 'Valid (VIES)', 'invoice-for-woocommerce' ); ?>"></span>
				<?php elseif ( 'unverified' === $status ) : ?>
					<em><?php esc_html_e( '(not verified - VIES was unavailable)', 'invoice-for-woocommerce' ); ?></em>
				<?php endif; ?>
			</p>
		</div>
		<div class="edit_address">
			<p class="form-field form-field-wide">
				<label for="ifw_admin_vat_number"><?php echo esc_html( self::label() ); ?></label>
				<input id="ifw_admin_vat_number" type="text" name="ifw_admin_vat_number" maxlength="20" value="<?php echo esc_attr( $vat ); ?>" />
			</p>
		</div>
		<?php
	}

	/**
	 * VAT number in order emails.
	 *
	 * @param array    $fields        Fields.
	 * @param bool     $sent_to_admin Sent to admin.
	 * @param WC_Order $order         Order.
	 * @return array
	 */
	public static function email_fields( $fields, $sent_to_admin = false, $order = null ) {
		if ( $order instanceof WC_Order ) {
			$vat = IFW_Order::vat_number( $order );
			if ( '' !== $vat ) {
				$fields['ifw_vat_number'] = array(
					'label' => self::label(),
					'value' => $vat,
				);
			}
		}
		return $fields;
	}

	/**
	 * VAT number on the "Thank you" / "View order" page (classic templates).
	 *
	 * @param string   $type  Address type.
	 * @param WC_Order $order Order.
	 */
	public static function order_details( $type, $order = null ) {
		if ( 'billing' !== $type || ! $order instanceof WC_Order ) {
			return;
		}
		$vat = IFW_Order::vat_number( $order );
		if ( '' !== $vat ) {
			echo '<p class="ifw-vat-number"><strong>' . esc_html( self::label() ) . ':</strong> ' . esc_html( $vat ) . '</p>';
		}
	}

	/**
	 * VAT number in the order confirmation block (block themes).
	 *
	 * @param string $content Block HTML.
	 * @return string
	 */
	public static function order_confirmation_block( $content ) {
		$order_id = absint( get_query_var( 'order-received' ) );
		$key      = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		if ( ! $order || ! hash_equals( $order->get_order_key(), $key ) ) {
			return $content;
		}
		$vat = IFW_Order::vat_number( $order );
		if ( '' === $vat ) {
			return $content;
		}
		return $content . '<p class="ifw-vat-number"><strong>' . esc_html( self::label() ) . ':</strong> ' . esc_html( $vat ) . '</p>';
	}
}
