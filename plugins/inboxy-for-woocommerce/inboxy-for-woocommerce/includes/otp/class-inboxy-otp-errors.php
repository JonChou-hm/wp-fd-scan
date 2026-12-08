<?php
/**
 * What the WhatsApp login screens say when something goes wrong (EC-06).
 *
 * Two audiences, deliberately kept apart:
 *
 *  - the MERCHANT activating WhatsApp login, who needs to know what Meta
 *    refused and what to do next ("This WhatsApp Business account does not
 *    have permission to create message template" is accurate and no use to a
 *    shop owner), and
 *  - the SHOPPER asking for a code, who must never be shown a merchant's
 *    configuration problem ("OTP feature requires a paid plan") and needs one
 *    way forward instead.
 *
 * The merchant advice mirrors apps/api/src/modules/otp/otp-template-errors.ts
 * (the API sends the same explanation in English and Arabic; this plugin keeps
 * its own copy in translatable strings so it also works against an Inboxy that
 * does not send it yet). A refusal this class does not know keeps Meta's own
 * words.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Maps Inboxy/Meta failures to the sentence each audience should see.
 */
class Inboxy_OTP_Errors {

	/**
	 * Meta error codes that mean "slow down".
	 */
	const RATE_LIMIT_CODES = array( '4', '17', '32', '613', '80008' );

	/**
	 * Advice for a merchant, from a failed Inboxy OTP call.
	 *
	 * @param array $result The array Inboxy_OTP_Api returned: 'error' (string), optionally 'status', 'errorCode' and 'guidance' (array with 'en' and 'ar').
	 * @return string Plain text, advice first and Meta's own reason in brackets after it.
	 */
	public static function merchant_message( array $result ) {
		$reason = isset( $result['error'] ) && is_string( $result['error'] ) ? $result['error'] : '';
		$code   = isset( $result['errorCode'] ) && is_scalar( $result['errorCode'] ) ? (string) $result['errorCode'] : '';

		$advice = self::advice_for( $code, $reason );

		if ( '' === $advice && ! empty( $result['guidance'] ) && is_array( $result['guidance'] ) ) {
			// An unknown refusal that a newer Inboxy already explains.
			$key    = self::is_arabic_site() ? 'ar' : 'en';
			$advice = isset( $result['guidance'][ $key ] ) && is_string( $result['guidance'][ $key ] ) ? $result['guidance'][ $key ] : '';
		}

		if ( '' === $advice ) {
			return '' !== $reason ? $reason : __( 'Setup failed.', 'inboxy-for-woocommerce' );
		}

		return ( '' !== $reason && false === strpos( $advice, $reason ) )
			/* translators: 1: advice for the merchant, 2: the reason Meta or Inboxy gave. */
			? sprintf( __( '%1$s (%2$s)', 'inboxy-for-woocommerce' ), $advice, $reason )
			: $advice;
	}

	/**
	 * The advice for one known refusal, or '' when it is not one we know.
	 *
	 * @param string $code   Meta's numeric error code, '' if none.
	 * @param string $reason Meta's or Inboxy's sentence, '' if none.
	 * @return string
	 */
	private static function advice_for( $code, $reason ) {
		if ( '2388185' === $code || false !== stripos( $reason, 'does not have permission to create message template' ) ) {
			return __( 'Meta did not allow this WhatsApp Business account to create a login-code template. This usually means the account is still being set up or reviewed, is restricted, or the Inboxy connection does not have full access to it. Reconnect WhatsApp in Inboxy, then check the account status in Meta Business Suite under WhatsApp Manager. WhatsApp login stays off until this is fixed; your shoppers can still sign in the normal way.', 'inboxy-for-woocommerce' );
		}

		if ( '2388023' === $code ) {
			return __( 'Meta is still deleting an earlier login-code template in this language, and does not allow a new one for several weeks. Choose the other language now, or try again later.', 'inboxy-for-woocommerce' );
		}

		if ( false !== stripos( $reason, 'whatsapp not connected' ) ) {
			return __( 'WhatsApp is not connected in Inboxy yet. Connect your WhatsApp Business number in Inboxy first, then turn WhatsApp login on here.', 'inboxy-for-woocommerce' );
		}

		if ( '190' === $code ) {
			return __( 'Meta rejected the WhatsApp connection (it has expired or was revoked). Reconnect WhatsApp in Inboxy, then try again.', 'inboxy-for-woocommerce' );
		}

		if ( '368' === $code ) {
			return __( 'Meta has restricted this WhatsApp Business account, so it cannot create templates right now. Open WhatsApp Manager in Meta Business Suite to see the restriction and how long it lasts.', 'inboxy-for-woocommerce' );
		}

		if ( in_array( $code, self::RATE_LIMIT_CODES, true ) ) {
			return __( 'Meta is limiting how fast this WhatsApp account can submit templates. Wait a few minutes and try again.', 'inboxy-for-woocommerce' );
		}

		return '';
	}

	/**
	 * What to tell a merchant about the code template's review state after a
	 * successful setup call.
	 *
	 * @param string $status Template status Inboxy reported: APPROVED, PENDING, REJECTED, PAUSED, DISABLED or ''.
	 * @return array|null `array( 'ok' => bool, 'message' => string )`, or null when Inboxy sent no status (an older Inboxy) and the caller keeps its plain confirmation.
	 */
	public static function template_outcome( $status ) {
		$status = strtoupper( (string) $status );

		if ( 'APPROVED' === $status ) {
			return array(
				'ok'      => true,
				'message' => __( 'WhatsApp login is on. Meta has approved the code template.', 'inboxy-for-woocommerce' ),
			);
		}

		if ( 'PENDING' === $status ) {
			return array(
				'ok'      => true,
				'message' => __( 'WhatsApp login is set up, but Meta is still reviewing the code template (usually minutes, sometimes a day). Codes cannot be sent until it is approved; until then a shopper who asks for one is told to try again later or continue without logging in.', 'inboxy-for-woocommerce' ),
			);
		}

		if ( in_array( $status, array( 'REJECTED', 'PAUSED', 'DISABLED' ), true ) ) {
			return array(
				'ok'      => false,
				'message' => sprintf(
					/* translators: %s: the template status Meta reports, for example REJECTED. */
					__( 'Meta did not approve the login-code template (status: %s), so codes cannot be sent. WhatsApp login stays off. Open WhatsApp → OTP in Inboxy to see the template and try again.', 'inboxy-for-woocommerce' ),
					$status
				),
			);
		}

		return null;
	}

	/**
	 * What a shopper sees when a code could not be sent.
	 *
	 * Inboxy's own answer is shown only when it is about the shopper: a
	 * mistyped number, a cooldown, a rate limit, a delivery that failed. Every
	 * other failure (the plan, OTP switched off, a bad token, Inboxy being down,
	 * the site being unable to reach it) is the merchant's problem, and the
	 * shopper gets one calm sentence with a way forward.
	 *
	 * @param array $result The array Inboxy_OTP_Api::send_otp() returned.
	 * @return string
	 */
	public static function shopper_send_message( array $result ) {
		$status = isset( $result['status'] ) ? (int) $result['status'] : 0;
		$error  = isset( $result['error'] ) && is_string( $result['error'] ) ? $result['error'] : '';

		// An error CODE (SEND_FAILED) is for programs, not for a shopper.
		if ( ( 400 === $status || 429 === $status ) && '' !== $error && ! preg_match( '/^[A-Z][A-Z0-9_]+$/', $error ) ) {
			return $error;
		}

		return __( 'We cannot send a WhatsApp code right now. Please try again in a few minutes, or continue without logging in.', 'inboxy-for-woocommerce' );
	}

	/**
	 * What a shopper sees when a code could not be checked.
	 *
	 * STAB-WP-020: Inboxy's answers about the code itself (expired, not
	 * correct, too many attempts) are HTTP 400/429 and are shown as they are.
	 * Anything without an HTTP status is a transport failure, whose text is
	 * WordPress's own (`cURL error 52: Empty reply from server`); it and every
	 * merchant-side refusal get the same calm sentence as the send path.
	 *
	 * @param array $result The array Inboxy_OTP_Api::verify_otp() returned.
	 * @return string
	 */
	public static function shopper_verify_message( array $result ) {
		return self::shopper_send_message( $result );
	}

	/**
	 * Whether the admin screen is in Arabic.
	 *
	 * @return bool
	 */
	private static function is_arabic_site() {
		return 0 === strpos( determine_locale(), 'ar' );
	}
}
