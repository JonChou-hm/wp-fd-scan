<?php
/**
 * Shared helper functions.
 *
 * @package Revenuza\RevenueAutomation
 */

namespace Revenuza\RevenueAutomation\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Class Helpers
 */
final class Helpers {

	/**
	 * Default plugin option values.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_options(): array {
		return array(
			'revenuza_store_name'                  => get_bloginfo( 'name' ),
			'revenuza_default_country'             => 'IN',
			'revenuza_default_language'            => 'en',
			'revenuza_logging_level'               => 'errors',
			'revenuza_delete_data_on_uninstall'    => 'no',
			'revenuza_onboarding_completed'        => 'no',
			'revenuza_data_retention_days'         => 365,
			'revenuza_consent_required'            => 'yes',
			'revenuza_abandoned_cart_enabled'      => 'no',
			'revenuza_abandonment_timeout'         => 30,
			'revenuza_payment_recovery_enabled'    => 'no',
			'revenuza_cod_verification_enabled'    => 'no',
			'revenuza_order_notifications_enabled' => 'no',
			'revenuza_campaign_batch_size'         => 50,
			'revenuza_campaign_batch_delay'        => 60,
		);
	}

	/**
	 * Get all known plugin option names.
	 *
	 * @return array<int, string>
	 */
	public static function option_names(): array {
		return array_keys( self::default_options() );
	}

	/**
	 * Sanitize a yes/no value.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_yes_no( $value ): string {
		return 'yes' === $value ? 'yes' : 'no';
	}

	/**
	 * Sanitize a logging level.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_logging_level( $value ): string {
		$allowed = array( 'off', 'errors', 'standard', 'debug' );

		$value = sanitize_key( (string) $value );

		return in_array( $value, $allowed, true ) ? $value : 'errors';
	}

	/**
	 * Sanitize a country code.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_country_code( $value ): string {
		$value = strtoupper( sanitize_text_field( (string) $value ) );

		if ( 2 !== strlen( $value ) ) {
			return 'IN';
		}

		return $value;
	}

	/**
	 * Sanitize a language code.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_language_code( $value ): string {
		$value = sanitize_key( (string) $value );

		if ( '' === $value ) {
			return 'en';
		}

		return $value;
	}

	/**
	 * Sanitize a positive integer.
	 *
	 * @param mixed $value    Raw value.
	 * @param int   $minimum  Minimum allowed value.
	 * @param int   $fallback Fallback value.
	 * @return int
	 */
	public static function sanitize_positive_int( $value, int $minimum = 1, int $fallback = 1 ): int {
		$value = absint( $value );

		if ( $value < $minimum ) {
			return $fallback;
		}

		return $value;
	}

	/**
	 * Sanitize an integer within a specific min and max range.
	 *
	 * @param mixed $value         Raw value.
	 * @param int   $min           Minimum allowed value.
	 * @param int   $max           Maximum allowed value.
	 * @param int   $default_value Default fallback value.
	 * @return int
	 */
	public static function sanitize_int_range( $value, int $min = 1, int $max = 10080, int $default_value = 1 ): int {
		$value = absint( $value );

		if ( $value < $min || $value > $max ) {
			return $default_value;
		}

		return $value;
	}

	/**
	 * Perform a safe redirect and terminate execution.
	 *
	 * Preserves secure redirect-and-exit semantics in production while
	 * allowing automated tests to intercept redirection without abruptly
	 * terminating the PHPUnit test runner process.
	 *
	 * @param string $url    Target URL.
	 * @param int    $status HTTP status code. Defaults to 302.
	 * @return void
	 * @throws \RuntimeException In testing environments when REVENUZA_RA_TESTING is defined.
	 */
	public static function redirect_and_exit( string $url, int $status = 302 ): void {
		wp_safe_redirect( $url, $status );

		$do_exit = ! ( defined( 'REVENUZA_RA_TESTING' ) && REVENUZA_RA_TESTING );

		if ( function_exists( 'apply_filters' ) ) {
			/**
			 * Filters whether to terminate execution after redirect.
			 *
			 * @param bool   $do_exit Whether to exit.
			 * @param string $url     Redirect URL.
			 * @param int    $status  HTTP status code.
			 */
			$do_exit = (bool) apply_filters( 'revenuza_redirect_do_exit', $do_exit, $url, $status );
		}

		if ( $do_exit ) {
			exit;
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- test exception intercepted by test harness.
		throw new \RuntimeException( 'REDIRECT_EXIT:' . esc_url_raw( $url ), (int) $status );
	}
}
