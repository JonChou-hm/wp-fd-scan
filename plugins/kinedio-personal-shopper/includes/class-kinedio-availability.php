<?php
/**
 * Central gate: should the storefront chat be shown and usable?
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Availability
 */
class Kinedio_Availability {

	const OPTION_CHAT_PAUSED              = 'kinedio_chat_paused';
	const OPTION_AUTOHIDE_ON_CREDIT_ERROR = 'kinedio_autohide_on_credit_error';
	const OPTION_CREDIT_BLOCK_STATE       = 'kinedio_credit_block_state';
	const OPTION_PAUSED_MESSAGE           = 'kinedio_paused_message';
	const OPTION_CREDIT_ALERT_EMAIL_ON    = 'kinedio_credit_alert_email_enabled';
	const OPTION_CREDIT_ALERT_EMAIL_TO    = 'kinedio_credit_alert_email_to';

	/**
	 * Hook filters used by the floating chat visibility pipeline.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'kinedio_floating_is_visible', array( __CLASS__, 'filter_floating_visibility' ), 10, 1 );
	}

	/**
	 * Whether the chat is blocked for the current storefront request.
	 *
	 * Manual pause always wins. Credit block applies only when auto-hide is enabled.
	 *
	 * @return bool
	 */
	public static function is_blocked() {
		if ( self::is_manually_paused() ) {
			return true;
		}
		if ( self::is_autohide_on_credit_error_enabled() && self::is_credit_blocked() ) {
			return true;
		}
		return false;
	}

	/**
	 * Whether the chat should render and accept turns for the current user.
	 *
	 * Manual pause hides the chat for everyone. Credit auto-hide keeps the chat
	 * available to store managers so they can verify API recovery and auto-clear.
	 *
	 * @return bool
	 */
	public static function is_available_for_current_user() {
		if ( self::is_manually_paused() ) {
			return false;
		}
		if ( self::is_autohide_on_credit_error_enabled() && self::is_credit_blocked() ) {
			return self::admin_can_bypass();
		}
		return true;
	}

	/**
	 * Whether chat is available (alias for current-user check).
	 *
	 * @return bool
	 */
	public static function is_available() {
		return self::is_available_for_current_user();
	}

	/**
	 * Block reason slug: manual|credit|''.
	 *
	 * @return string
	 */
	public static function blocked_reason() {
		if ( self::is_manually_paused() ) {
			return 'manual';
		}
		if ( self::is_autohide_on_credit_error_enabled() && self::is_credit_blocked() ) {
			return 'credit';
		}
		return '';
	}

	/**
	 * HTML shown instead of the inline shortcode when blocked. Empty string hides completely.
	 *
	 * @return string
	 */
	public static function notice_html() {
		if ( self::is_available_for_current_user() ) {
			return '';
		}

		$message = self::get_paused_message();
		if ( '' === $message ) {
			return '';
		}

		$html = '<div class="kinedio-chat-unavailable" role="status">' . esc_html( $message ) . '</div>';

		/**
		 * Override the storefront HTML shown when chat is unavailable.
		 *
		 * @param string $html    Escaped notice markup.
		 * @param string $reason  manual|credit.
		 * @param string $message Plain-text message before escaping.
		 */
		return (string) apply_filters( 'kinedio_unavailable_html', $html, self::blocked_reason(), $message );
	}

	/**
	 * User-facing AJAX error when chat is unavailable.
	 *
	 * @return string
	 */
	public static function ajax_error_message() {
		$message = self::get_paused_message();
		if ( '' !== $message ) {
			return $message;
		}
		return __( 'The shopping assistant is temporarily unavailable. Please try again later.', 'kinedio-personal-shopper' );
	}

	/**
	 * Mark credit block when an API error indicates billing or quota issues.
	 *
	 * @param \WP_Error $error API/client error.
	 * @return void
	 */
	public static function maybe_mark_credit_blocked_from_error( WP_Error $error ) {
		if ( ! self::is_autohide_on_credit_error_enabled() ) {
			return;
		}

		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
		if ( ! in_array( $status, array( 400, 403 ), true ) ) {
			return;
		}

		$err_type = is_array( $data ) && isset( $data['error_type'] ) ? (string) $data['error_type'] : '';
		$message  = $error->get_error_message();

		if ( ! self::is_credit_error( $err_type, $message ) ) {
			return;
		}

		self::mark_credit_blocked( $status, $err_type, $message );
	}

	/**
	 * Persist credit-block state from an Anthropic error response.
	 *
	 * @param int    $http_status HTTP status from Anthropic.
	 * @param string $error_type  API error type when present.
	 * @param string $message     API error message.
	 * @return void
	 */
	public static function mark_credit_blocked( $http_status, $error_type, $message ) {
		$was_blocked = self::is_credit_blocked();
		update_option(
			self::OPTION_CREDIT_BLOCK_STATE,
			array(
				'blocked'     => true,
				'ts'          => time(),
				'http_status' => max( 0, (int) $http_status ),
				'error_type'  => sanitize_text_field( (string) $error_type ),
				'message'     => sanitize_text_field( (string) $message ),
			),
			false
		);
		if ( ! $was_blocked ) {
			if ( class_exists( 'Kinedio_Turn_Logger' ) ) {
				Kinedio_Turn_Logger::log_availability_event(
					'credit_blocked',
					array(
						'http_status' => max( 0, (int) $http_status ),
						'error_type'  => sanitize_text_field( (string) $error_type ),
						'api_message' => sanitize_text_field( (string) $message ),
					)
				);
			}
			self::maybe_send_credit_alert_email( (string) $message );
		}
	}

	/**
	 * Send a one-off admin alert when the chat is freshly auto-hidden by a credit error.
	 *
	 * Fired only on the transition into the blocked state (guarded by the caller),
	 * so customers' repeated failed turns never trigger duplicate emails. Requires the
	 * credit auto-hide gate and the alert toggle to both be enabled.
	 *
	 * @param string $api_message Error message returned by Anthropic.
	 * @return void
	 */
	private static function maybe_send_credit_alert_email( $api_message ) {
		if ( ! self::is_autohide_on_credit_error_enabled() ) {
			return;
		}
		if ( ! self::is_credit_alert_email_enabled() ) {
			return;
		}

		$recipient = self::get_credit_alert_email_recipient();
		if ( '' === $recipient ) {
			return;
		}

		$site_name = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		if ( '' === trim( $site_name ) ) {
			$site_name = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		}

		$detected_on = wp_date(
			get_option( 'date_format' ) . ' ' . get_option( 'time_format' )
		);

		$reported_error = trim( (string) $api_message );
		if ( '' === $reported_error ) {
			$reported_error = __( 'No additional detail was provided by Anthropic.', 'kinedio-personal-shopper' );
		}

		/* translators: %s: site name. */
		$subject = sprintf( __( '[%s] Shopping assistant disabled: Anthropic billing/credit error', 'kinedio-personal-shopper' ), $site_name );

		$body = sprintf(
			/* translators: 1: site name, 2: date and time of detection, 3: error message returned by Anthropic. */
			__(
				"The AI shopping assistant on %1\$s has been automatically hidden.\n\nAnthropic returned a billing or credit error, so the chat was disabled to avoid showing errors to your customers.\n\nDetected on: %2\$s\nReported error: %3\$s\n\nWhat to do:\n1. Check your Anthropic account credit balance and billing status.\n2. Once resolved, open the plugin's \"Usage\" tab and click \"Verify and reactivate\" to run a live API check and re-enable the chat.\n\nThis is an automated message. You are receiving it because alert emails are enabled in the plugin settings.",
				'kinedio-personal-shopper'
			),
			$site_name,
			$detected_on,
			$reported_error
		);

		wp_mail( $recipient, $subject, $body );
	}

	/**
	 * Whether credit-alert emails are enabled.
	 *
	 * @return bool
	 */
	private static function is_credit_alert_email_enabled() {
		return (bool) get_option( self::OPTION_CREDIT_ALERT_EMAIL_ON, false );
	}

	/**
	 * Recipient for the credit alert email; falls back to the site admin address.
	 *
	 * @return string Valid email address, or empty string when none is available.
	 */
	private static function get_credit_alert_email_recipient() {
		$stored = sanitize_email( (string) get_option( self::OPTION_CREDIT_ALERT_EMAIL_TO, '' ) );
		if ( '' !== $stored && is_email( $stored ) ) {
			return $stored;
		}

		$admin = sanitize_email( (string) get_option( 'admin_email', '' ) );
		if ( '' !== $admin && is_email( $admin ) ) {
			return $admin;
		}

		return '';
	}

	/**
	 * Clear the credit-block state.
	 *
	 * @param string $source auto_clear|admin_verify.
	 * @return void
	 */
	public static function clear_credit_block( $source = 'auto_clear' ) {
		if ( ! self::is_credit_blocked() ) {
			return;
		}
		update_option( self::OPTION_CREDIT_BLOCK_STATE, array(), false );
		if ( class_exists( 'Kinedio_Turn_Logger' ) ) {
			Kinedio_Turn_Logger::log_availability_event(
				'credit_cleared',
				array(
					'source' => sanitize_key( (string) $source ),
				)
			);
		}
	}

	/**
	 * Run a minimal Anthropic request; clear the credit block only on HTTP 200.
	 *
	 * @return true|\WP_Error
	 */
	public static function verify_and_clear_credit_block() {
		$client = new Kinedio_Anthropic_Client();
		$result = $client->messages(
			array(
				'model'      => Kinedio_Model_Tiers::get_selected_model_id(),
				'max_tokens' => 1,
				'messages'   => array(
					array(
						'role'    => 'user',
						'content' => 'ping',
					),
				),
			)
		);

		if ( is_wp_error( $result ) ) {
			if ( class_exists( 'Kinedio_Turn_Logger' ) ) {
				Kinedio_Turn_Logger::log_availability_event(
					'credit_verify_failed',
					array(
						'wp_error_code'    => $result->get_error_code(),
						'wp_error_message' => $result->get_error_message(),
					)
				);
			}
			return $result;
		}

		self::clear_credit_block( 'admin_verify' );
		return true;
	}

	/**
	 * Log an AJAX chat rejection caused by the availability gate.
	 *
	 * @return void
	 */
	public static function log_chat_unavailable_rejection() {
		if ( ! class_exists( 'Kinedio_Turn_Logger' ) ) {
			return;
		}
		Kinedio_Turn_Logger::log_availability_event(
			'chat_unavailable',
			array(
				'reason' => self::blocked_reason(),
				'source' => 'ajax_chat',
			)
		);
	}

	/**
	 * Whether an Anthropic error should be treated as a credit/billing issue.
	 *
	 * @param string $error_type API error type.
	 * @param string $message    API error message.
	 * @return bool
	 */
	public static function is_credit_error( $error_type, $message ) {
		$is_credit = self::match_credit_markers( (string) $error_type, (string) $message );

		/**
		 * Whether an Anthropic error should trigger the credit auto-hide block.
		 *
		 * @param bool   $is_credit  Default match result.
		 * @param string $error_type API error type.
		 * @param string $message    API error message.
		 */
		return (bool) apply_filters( 'kinedio_is_credit_error', $is_credit, $error_type, $message );
	}

	/**
	 * Credit block state for admin UI.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_credit_block_state() {
		$raw = get_option( self::OPTION_CREDIT_BLOCK_STATE, array() );
		if ( ! is_array( $raw ) ) {
			return array();
		}
		return $raw;
	}

	/**
	 * Filter floating launcher visibility through the availability gate.
	 *
	 * @param bool $visible Floating visibility before this filter.
	 * @return bool
	 */
	public static function filter_floating_visibility( $visible ) {
		if ( ! $visible ) {
			return false;
		}
		return self::is_available_for_current_user();
	}

	/**
	 * Default paused-message copy when none is configured.
	 *
	 * @return string
	 */
	public static function default_paused_message() {
		return __( 'The shopping assistant is temporarily unavailable. Please try again later.', 'kinedio-personal-shopper' );
	}

	/**
	 * Return the configured paused message, or the default.
	 *
	 * @return string
	 */
	private static function get_paused_message() {
		$stored = get_option( self::OPTION_PAUSED_MESSAGE, false );
		if ( false === $stored ) {
			return self::default_paused_message();
		}
		return trim( sanitize_textarea_field( (string) $stored ) );
	}

	/**
	 * Whether the chat is manually paused in settings.
	 *
	 * @return bool
	 */
	private static function is_manually_paused() {
		return (bool) get_option( self::OPTION_CHAT_PAUSED, false );
	}

	/**
	 * Whether auto-hide on credit error is enabled.
	 *
	 * @return bool
	 */
	private static function is_autohide_on_credit_error_enabled() {
		$default = true;
		return (bool) get_option( self::OPTION_AUTOHIDE_ON_CREDIT_ERROR, $default );
	}

	/**
	 * Whether the credit-block flag is currently set.
	 *
	 * @return bool
	 */
	private static function is_credit_blocked() {
		$state = self::get_credit_block_state();
		return ! empty( $state['blocked'] );
	}

	/**
	 * Whether the current user can bypass availability blocks.
	 *
	 * @return bool
	 */
	private static function admin_can_bypass() {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Match known credit and billing markers in API error text.
	 *
	 * @param string $error_type API error type.
	 * @param string $message    API error message.
	 * @return bool
	 */
	private static function match_credit_markers( $error_type, $message ) {
		$haystack = strtolower( trim( $error_type . ' ' . $message ) );
		if ( '' === $haystack ) {
			return false;
		}

		$needles = array(
			'billing',
			'billing_error',
			'credit balance is too low',
			'credit',
			'insufficient',
			'payment',
			'purchase credits',
			'quota',
		);

		foreach ( $needles as $needle ) {
			if ( false !== strpos( $haystack, $needle ) ) {
				return true;
			}
		}

		return false;
	}
}
