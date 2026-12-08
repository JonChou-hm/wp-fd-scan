<?php
/**
 * Customer-initiated binding of an existing WooCommerce account to a verified phone.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/** Re-enrol from My Account after authenticating independently of the phone. */
class Inboxy_OTP_Account_Phone {

	/**
	 * The billing number is a delivery address only. Binding also requires
	 * the current account password and a fresh code sent to this number.
	 *
	 * @param int $user_id Current customer.
	 * @return string International digits, or an empty string.
	 */
	private static function phone( $user_id ) {
		$digits = preg_replace( '/\D/', '', (string) get_user_meta( $user_id, 'billing_phone', true ) );
		return preg_match( '/^[1-9][0-9]{7,14}$/D', $digits ) ? $digits : '';
	}

	/** Render the linking form inside the signed-in customer's dashboard. */
	public static function render() {
		$user = wp_get_current_user();
		if ( ! ( new Inboxy_OTP_User_Login() )->user_can_otp_login( $user ) ) {
			return;
		}

		$phone = self::phone( $user->ID );
		$bound = get_user_meta( $user->ID, Inboxy_OTP_User_Login::META_VERIFIED_PHONE, true );
		if ( '' === $phone || ( is_string( $bound ) && hash_equals( Inboxy_OTP_User_Login::bound_value( '+' . $phone ), $bound ) ) ) {
			return;
		}
		?>
		<form method="post" action="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>">
			<h3><?php esc_html_e( 'Link WhatsApp login to this account', 'inboxy-for-woocommerce' ); ?></h3>
			<p>
			<?php
				/* translators: %s: international billing phone. */
				printf( esc_html__( 'Send a code to %s, then enter the code and your current account password.', 'inboxy-for-woocommerce' ), esc_html( '+' . $phone ) );
			?>
			</p>
			<?php wp_nonce_field( 'inboxy_otp_link_account', 'inboxy_otp_link_nonce' ); ?>
			<button type="submit" name="inboxy_otp_link_action" value="send"><?php esc_html_e( 'Send code', 'inboxy-for-woocommerce' ); ?></button>
			<p><label><?php esc_html_e( 'WhatsApp code', 'inboxy-for-woocommerce' ); ?>
				<input type="text" name="inboxy_otp_link_code" inputmode="numeric" maxlength="6" autocomplete="one-time-code" />
			</label></p>
			<p><label><?php esc_html_e( 'Current password', 'inboxy-for-woocommerce' ); ?>
				<input type="password" name="inboxy_otp_link_password" autocomplete="current-password" />
			</label></p>
			<button type="submit" name="inboxy_otp_link_action" value="verify"><?php esc_html_e( 'Link this number', 'inboxy-for-woocommerce' ); ?></button>
		</form>
		<?php
	}

	/** Verify a signed-in customer's request and return to their dashboard. */
	public static function handle() {
		if ( ! is_account_page() || ! is_user_logged_in() || ! isset( $_POST['inboxy_otp_link_action'] ) ) {
			return;
		}
		check_admin_referer( 'inboxy_otp_link_account', 'inboxy_otp_link_nonce' );

		$user     = wp_get_current_user();
		$phone    = self::phone( $user->ID );
		$login    = new Inboxy_OTP_User_Login();
		$throttle = new Inboxy_OTP_Throttle();
		$action   = sanitize_key( wp_unslash( $_POST['inboxy_otp_link_action'] ) );
		$message  = __( 'Unable to link this number. Check your account password and WhatsApp code, or contact the store.', 'inboxy-for-woocommerce' );
		$type     = 'error';
		if ( '' !== $phone && $login->user_can_otp_login( $user ) ) {
			$api = new Inboxy_OTP_Api();
			if ( 'send' === $action && $throttle->allow_send( $phone ) ) {
				$result = $api->send_otp( $phone );
				if ( ! empty( $result['success'] ) ) {
					$message = __( 'Check WhatsApp for your verification code.', 'inboxy-for-woocommerce' );
					$type    = 'success';
				}
			} elseif ( 'verify' === $action && $throttle->allow_verify( $phone ) ) {
				$code = isset( $_POST['inboxy_otp_link_code'] ) ? sanitize_text_field( wp_unslash( $_POST['inboxy_otp_link_code'] ) ) : '';
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- A password must reach wp_check_password byte-for-byte.
				$password = isset( $_POST['inboxy_otp_link_password'] ) && is_string( $_POST['inboxy_otp_link_password'] ) ? wp_unslash( $_POST['inboxy_otp_link_password'] ) : '';
				if ( preg_match( '/^[0-9]{6}$/D', $code ) && wp_check_password( $password, $user->user_pass, $user->ID ) ) {
					$result = $api->verify_otp( $phone, $code );
					if ( ! empty( $result['success'] ) && ! is_wp_error( $login->enrol_verified_phone( $phone, '', $user ) ) ) {
						$message = __( 'You can now use WhatsApp to sign in to this account.', 'inboxy-for-woocommerce' );
						$type    = 'success';
					}
				}
			}
		}
		wc_add_notice( $message, $type );
		wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
		exit;
	}
}
