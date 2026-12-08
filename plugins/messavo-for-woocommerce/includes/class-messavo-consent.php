<?php
/**
 * Customer SMS consent controls.
 *
 * @package Messavo_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

final class Messavo_WC_Consent {
	private const META_KEY       = '_messavo_sms_consent';
	private const BLOCK_META_KEY = '_wc_other/messavo/sms-consent';

	public static function boot(): void {
		add_action( 'woocommerce_init', array( __CLASS__, 'register_block_field' ) );
		add_action( 'woocommerce_after_order_notes', array( __CLASS__, 'render_classic_field' ) );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_classic_order' ), 20, 2 );
		add_action( 'woocommerce_register_form', array( __CLASS__, 'render_registration_fields' ) );
		add_filter( 'woocommerce_registration_errors', array( __CLASS__, 'validate_registration_fields' ), 20, 3 );
		add_action( 'woocommerce_created_customer', array( __CLASS__, 'save_registration_fields' ), 5, 3 );
		add_action( 'woocommerce_edit_account_form', array( __CLASS__, 'render_account_field' ) );
		add_action( 'woocommerce_save_account_details', array( __CLASS__, 'save_account_field' ), 20, 1 );
	}

	public static function register_block_field(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		woocommerce_register_additional_checkout_field(
			array(
				'id'            => 'messavo/sms-consent',
				'label'         => __( 'Send me transactional SMS updates about this order', 'messavo-for-woocommerce' ),
				'optionalLabel' => __( 'Send me transactional SMS updates about this order', 'messavo-for-woocommerce' ),
				'location'      => 'order',
				'type'          => 'checkbox',
				'required'      => false,
			)
		);
	}

	public static function render_classic_field( $checkout ): void {
		woocommerce_form_field(
			'messavo_sms_consent',
			array(
				'type'     => 'checkbox',
				'class'    => array( 'form-row-wide' ),
				'label'    => __( 'Send me transactional SMS updates about this order', 'messavo-for-woocommerce' ),
				'required' => false,
			),
			'0'
		);
	}

	/** @param WC_Order $order */
	public static function save_classic_order( $order, $data ): void {
		if ( ! $order instanceof WC_Order ) return;
		// Checkout nonce is verified by WooCommerce before this hook.
		$value = isset( $_POST['messavo_sms_consent'] ) ? 'yes' : 'no'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$order->update_meta_data( self::META_KEY, $value );
	}

	public static function render_registration_fields(): void {
		$country = isset( $_POST['messavo_billing_country'] ) ? wc_clean( wp_unslash( $_POST['messavo_billing_country'] ) ) : WC()->countries->get_base_country(); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- registration form nonce is rendered later by WooCommerce.
		$phone   = isset( $_POST['messavo_billing_phone'] ) ? wc_clean( wp_unslash( $_POST['messavo_billing_phone'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		woocommerce_form_field(
			'messavo_billing_country',
			array( 'type' => 'country', 'label' => __( 'SMS country', 'messavo-for-woocommerce' ), 'required' => false ),
			$country
		);
		woocommerce_form_field(
			'messavo_billing_phone',
			array( 'type' => 'tel', 'label' => __( 'SMS phone', 'messavo-for-woocommerce' ), 'required' => false ),
			$phone
		);
		woocommerce_form_field(
			'messavo_account_sms_consent',
			array( 'type' => 'checkbox', 'label' => __( 'Send account and security updates to this phone by SMS', 'messavo-for-woocommerce' ), 'required' => false ),
			'0'
		);
	}

	public static function validate_registration_fields( WP_Error $errors, string $username, string $email ): WP_Error {
		if ( empty( $_POST['messavo_account_sms_consent'] ) ) return $errors; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce validates the registration nonce before account creation.
		$phone   = isset( $_POST['messavo_billing_phone'] ) ? wc_clean( wp_unslash( $_POST['messavo_billing_phone'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$country = isset( $_POST['messavo_billing_country'] ) ? wc_clean( wp_unslash( $_POST['messavo_billing_country'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( '' === Messavo_WC_Notifications::normalize_phone( $phone, $country ) ) {
			$errors->add( 'messavo_invalid_sms_phone', __( 'Enter a valid SMS phone number and country, or leave SMS account updates unchecked.', 'messavo-for-woocommerce' ) );
		}
		return $errors;
	}

	public static function save_registration_fields( int $user_id, array $data = array(), bool $password_generated = false ): void {
		if ( empty( $_POST['woocommerce-register-nonce'] ) ) return; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified this nonce before creating the customer.
		$granted = ! empty( $_POST['messavo_account_sms_consent'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		update_user_meta( $user_id, self::META_KEY, $granted ? 'yes' : 'no' );
		if ( ! $granted ) return;
		$phone   = isset( $_POST['messavo_billing_phone'] ) ? wc_clean( wp_unslash( $_POST['messavo_billing_phone'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$country = isset( $_POST['messavo_billing_country'] ) ? strtoupper( wc_clean( wp_unslash( $_POST['messavo_billing_country'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$phone   = Messavo_WC_Notifications::normalize_phone( $phone, $country );
		if ( $phone ) {
			update_user_meta( $user_id, 'billing_phone', $phone );
			update_user_meta( $user_id, 'billing_country', $country );
		}
	}

	public static function render_account_field(): void {
		$granted = self::user_granted( get_current_user_id() );
		?>
		<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
			<label><input type="checkbox" name="messavo_sms_consent" value="yes" <?php checked( $granted ); ?>> <?php esc_html_e( 'Send account and security updates to my billing phone by SMS', 'messavo-for-woocommerce' ); ?></label>
		</p>
		<?php
	}

	public static function save_account_field( int $user_id ): void {
		// WooCommerce validates its edit-account nonce before this hook.
		update_user_meta( $user_id, self::META_KEY, isset( $_POST['messavo_sms_consent'] ) ? 'yes' : 'no' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	}

	public static function order_granted( WC_Order $order ): bool {
		$value = $order->get_meta( self::META_KEY, true );
		if ( '' === $value ) {
			$value = $order->get_meta( self::BLOCK_META_KEY, true );
		}
		$granted = in_array( $value, array( 'yes', '1', 1, true ), true );
		return (bool) apply_filters( 'messavo_wc_sms_consent_granted', $granted, $order, null );
	}

	public static function user_granted( int $user_id ): bool {
		$value   = get_user_meta( $user_id, self::META_KEY, true );
		$granted = in_array( $value, array( 'yes', '1', 1, true ), true );
		return (bool) apply_filters( 'messavo_wc_sms_consent_granted', $granted, null, $user_id );
	}

	public static function user_withdrew( int $user_id ): bool {
		return 'no' === get_user_meta( $user_id, self::META_KEY, true );
	}
}
