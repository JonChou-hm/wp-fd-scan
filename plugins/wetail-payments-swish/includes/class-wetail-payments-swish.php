<?php
/**
 * Entrypoint
 *
 * @package Wetail\Swish
 */

namespace Wetail\Payments\Swish;

defined( __NAMESPACE__ . '\PATH' ) || die();

if ( class_exists( __NAMESPACE__ . '\Wetail_Payments_Swish' ) ) {
	return;
}

/**
 * Class Wetail_Payments_Swish
 *
 * Plugin loader
 *
 * @package Wetail\Swish
 */
final class Wetail_Payments_Swish {

	/**
	 * Load all required classes
	 */
	public static function load(): void {
		Wetail_Payments_Swish_Admin::init();
		Wetail_Payments_Swish_Checkout::init();
		Wetail_Payments_Swish_Callbacks::instance();
		add_action( 'init', array( __CLASS__, 'init_handler' ) );
		Wetail_Payments_Swish_Utils::maybe_init_wp_cli_commands();
	}

	/**
	 * Initializes the handler by loading the plugin text domain if the WordPress version is below 4.6.
	 *
	 * @return void
	 */
	public static function init_handler() {
		if ( version_compare( get_bloginfo( 'version' ), '4.6', '<' ) ) {
			load_plugin_textdomain( 'wetail-payments-swish', false, 'wetail-payments-swish' . '/languages' );
		}
	}

	/**
	 * Logs debug messages if WP_DEBUG mode is enabled.
	 *
	 * @param mixed $msg The debug message to log.
	 * @param bool  $include_backtrace Whether to include the backtrace in the log. Defaults to false.
	 * @param int   $offset The stack offset for backtrace logging. Defaults to 0.
	 *
	 * @return void
	 */
	public static function debug( $msg, $include_backtrace = false, $offset = 0 ) {
		self::log( $msg, \WC_Log_Levels::DEBUG, $include_backtrace, $offset + 1 );
	}

	/**
	 * Log a message with additional context, such as backtrace and caller details.
	 *
	 * @param mixed|\WP_Error $msg The message to log. Can be a string, array, or instance of WP_Error.
	 * @param string          $level The log level (e.g., 'info', 'error'). Defaults to 'info'.
	 * @param bool            $include_backtrace Whether to include backtrace in the log. Defaults to false.
	 * @param int             $offset Offset for determining caller details in the backtrace. Defaults to 0.
	 *
	 * @return void
	 * @noinspection \PhpComposerExtensionStubsInspection
	 */
	public static function log( $msg, $level = 'info', $include_backtrace = false, $offset = 0 ) {
		if ( is_wp_error( $msg ) ) {
			$msg = 'WP_Error: ' . Wetail_Payments_Swish_Utils::sanitize_error_code_for_note( $msg->get_error_code() ) . ' - ' . $msg->get_error_message();
		}
		$message = is_string( $msg ) ? $msg : wp_json_encode( $msg );
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
		$bt            = debug_backtrace( DEBUG_BACKTRACE_PROVIDE_OBJECT, 3 );
		$caller_file   = $bt[ 0 + $offset ][ 'file' ];
		$caller_line   = $bt[ 0 + $offset ][ 'line' ];
		$caller_class  = $bt[ 1 + $offset ][ 'class' ] ? $bt[ 1 + $offset ][ 'class' ] : '';
		$caller_method = $bt[ 1 + $offset ][ 'function' ] ? $bt[ 1 + $offset ][ 'function' ] : 'unknown closure';
		$message       = is_string( $message ) ? $message : wp_json_encode( $message );
		$api_type      = get_option( 'woocommerce_wetail_swish_settings', array( 'api_type' => 'unset' ) )[ 'api_type' ];

		$message = "$caller_class::$caller_method($caller_line) (" . current_action() . ") : $message";
		$message = str_replace( PHP_EOL, ' ', $message );

		$message = self::maybe_mask_sensitive_info( $message );

		if ( $include_backtrace ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_wp_debug_backtrace_summary
			$message .= ' ' . wp_debug_backtrace_summary();
		}

		$message = '[' . $api_type . '] ' . $message;

		if ( function_exists( 'wc_get_logger' ) ) {
			$logger = wc_get_logger();
			$logger->log( $level, $message, array( 'source' => SLUG ) );
		} elseif ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$message = SLUG . ': ' . $message;
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( $message );
		}
	}

	/**
	 * Masks sensitive information such as email addresses and phone numbers in the provided message.
	 *
	 * Email addresses are masked by keeping the first three characters of the username
	 * (if available), followed by a hash of the full email, and then the domain.
	 * Phone numbers are masked by keeping the country code, the first three digits,
	 * a hash of the full phone number, and the last three digits.
	 *
	 * @param string $message The message that may contain sensitive information such as email addresses or phone numbers.
	 *
	 * @return string The message with sensitive information masked.
	 */
	private static function maybe_mask_sensitive_info( $message ) {
		// Email masking: keep first 3 characters, then [EMAIL_MASKED-{md5}], then @domain
		$email_regex = '/([a-zA-Z0-9._%+-]+)@([a-zA-Z0-9.-]+\.[a-zA-Z]{2,})/';
		$message     = preg_replace_callback( $email_regex, function ( $matches ) {
			$username   = $matches[ 1 ];
			$domain     = $matches[ 2 ];
			$full_email = $matches[ 0 ];

			// Only show first 3 chars if username has at least 3 chars, otherwise show nothing
			$visible_part = ( strlen( $username ) >= 3 ) ? substr( $username, 0, 3 ) : '';

			$masked_email = $visible_part . '[EMAIL_MASKED-' . self::hash( 'sha256', $full_email ) . ']@' . $domain;

			return $masked_email;
		}, $message );

		// Phone masking: keep first 3 and last 3 digits
//		$phone_regex = '/(\+\d{1,4})[-.\s]?(\d+)/';
//		$message     = preg_replace_callback( $phone_regex, function ( $matches ) {
//			$country_code = $matches[ 1 ]; // +46...
//			$all_digits   = $matches[ 2 ];   // All the remaining digits
//			$full_phone   = $matches[ 0 ];   // Full phone number
//
//			// Get first 3 and last 3 digits from the number after country code
//			$first_three = substr( $all_digits, 0, min( 3, strlen( $all_digits ) ) );
//			$last_three  = '';
//			if ( strlen( $all_digits ) >= 3 ) {
//				$last_three = substr( $all_digits, - 3 );
//			}
//
//			// If number is less than 6 digits total, don't include last_three twice
//			if ( strlen( $all_digits ) <= 3 ) {
//				$masked_phone = $country_code . '[PHONE_MASKED-' . hash( 'sha256', $full_phone ) . ']';
//			} else {
//				$masked_phone = $country_code . $first_three . '[PHONE_MASKED-' . hash( 'sha256', $full_phone ) . ']' . $last_three;
//			}
//
//			return $masked_phone;
//		}, $message );


		// IP masking: replace full IP with [IP_MASKED-{sha256}]
		$ip_regex = '/\b(?:\d{1,3}\.){3}\d{1,3}\b|\b(?:[0-9a-fA-F]{1,4}:){7}[0-9a-fA-F]{1,4}\b/';
		$message  = preg_replace_callback( $ip_regex, function ( $matches ) {
			$full_ip   = $matches[ 0 ]; // Complete IP address (IPv4 or IPv6)
			$masked_ip = '[IP_MASKED-' . self::hash( 'sha256', $full_ip ) . ']';

			return $masked_ip;
		}, $message );

		return $message;
	}

	private static function hash( $algo, $data, $trim_length = 10 ) {
		$hash = hash( $algo, $data );
		return substr( $hash, 0, $trim_length );
	}
}
