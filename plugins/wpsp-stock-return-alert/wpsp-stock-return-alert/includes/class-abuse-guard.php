<?php
/**
 * Spam protection for the public "Notify me" form.
 *
 * @package WPSPStockReturnAlert
 */

declare(strict_types=1);

namespace WPSPStockReturnAlert;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stops bots from filling the waitlist: a hidden honeypot field, a per-visitor
 * rate limit on form submissions, and a per-address limit on confirmation emails.
 *
 * @since 1.4.0
 */
class Abuse_Guard {

	/**
	 * Name of the hidden field real visitors never see, and therefore never fill.
	 *
	 * @since 1.4.0
	 * @var   string
	 */
	const HONEYPOT_FIELD = 'wpsp_sra_hp';

	/**
	 * The field's name before 1.4.1. Browsers autofill a field called "website", which marked a real
	 * visitor as a bot and dropped their request without telling them, so it was renamed. Pages cached
	 * with the old form still send it, so a value in either one marks a bot.
	 *
	 * @since 1.4.1
	 * @var   string
	 */
	const LEGACY_HONEYPOT_FIELD = 'website';

	/**
	 * Whether the submitted request filled the honeypot field.
	 *
	 * @since  1.4.0
	 * @param  array<string, mixed> $request Raw request values, as submitted.
	 * @return bool
	 */
	public static function honeypot_filled( array $request ): bool {
		return ! empty( $request[ self::HONEYPOT_FIELD ] ) || ! empty( $request[ self::LEGACY_HONEYPOT_FIELD ] );
	}

	/**
	 * Counts one submission for the current visitor and reports whether they have gone over the limit.
	 *
	 * Visitors are told apart by a salted hash of their IP address, so the address itself is never stored.
	 * Without a persistent object cache the counter lives in a short-lived transient.
	 *
	 * @since  1.4.0
	 * @param  string $bucket    Which counter. Only 'optin' (sign-up requests) is used today.
	 * @param  int    $allowance Default number of requests allowed in the window for this bucket.
	 * @param  int    $window    Length of the window in seconds.
	 * @return bool True when the visitor has sent too many requests in the current window.
	 */
	public static function is_rate_limited( string $bucket = 'optin', int $allowance = 10, int $window = HOUR_IN_SECONDS ): bool {
		/**
		 * Filters how many form submissions one visitor may send in the window.
		 *
		 * @since 1.4.0
		 * @since 1.4.1 Added the $bucket argument.
		 * @param int    $limit  Submissions allowed in the window. Default 10 an hour.
		 * @param string $bucket Which counter this is for.
		 */
		$limit = (int) apply_filters( 'wpsp_stock_return_alert/rate_limit', $allowance, $bucket ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- slash format is this plugin family's hook-name convention.
		if ( $limit < 1 ) {
			return false;
		}

		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filters the address the limits are counted against.
		 *
		 * Behind a reverse proxy or CDN REMOTE_ADDR is the proxy's address, so every visitor would share one
		 * allowance; return the real visitor address here when you know it can be trusted.
		 *
		 * @since 1.4.1
		 * @param string $address Visitor address. Default REMOTE_ADDR.
		 */
		$address = (string) apply_filters( 'wpsp_stock_return_alert/client_address', $address ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- slash format is this plugin family's hook-name convention.
		$key     = 'wpsp_stock_return_alert_rl_' . $bucket . '_' . substr( hash_hmac( 'sha256', $address, wp_salt( 'nonce' ) ), 0, 32 );

		return self::count_in_window( $key, $window ) > $limit;
	}

	/**
	 * Counts one confirmation email for an address and reports whether it may still be sent.
	 *
	 * Anyone can type any address into the form, so a visitor rotating IP addresses could otherwise use the
	 * confirmation email to flood a stranger's inbox. One address gets only a few of them an hour, across
	 * every product.
	 *
	 * @since  1.4.1
	 * @param  string $email The address the confirmation would go to.
	 * @return bool True when the email may be sent.
	 */
	public static function may_send_confirmation( string $email ): bool {
		/**
		 * Filters how many confirmation emails one address may receive per hour.
		 *
		 * @since 1.4.1
		 * @param int $limit Confirmation emails per address per hour. Default 3.
		 */
		$limit = (int) apply_filters( 'wpsp_stock_return_alert/confirmation_limit', 3 ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- slash format is this plugin family's hook-name convention.
		if ( $limit < 1 ) {
			return true;
		}

		$key = 'wpsp_stock_return_alert_ce_' . substr( hash_hmac( 'sha256', strtolower( $email ), wp_salt( 'nonce' ) ), 0, 32 );

		return self::count_in_window( $key, HOUR_IN_SECONDS ) <= $limit;
	}

	/**
	 * Adds one to a fixed-window counter kept in a transient and returns the new count.
	 *
	 * @since  1.4.1
	 * @param  string $key    Transient name.
	 * @param  int    $window Window length in seconds; the counter starts over when it has passed.
	 * @return int
	 */
	private static function count_in_window( string $key, int $window ): int {
		$now  = time();
		$data = get_transient( $key );

		if ( ! is_array( $data ) || ! isset( $data['count'], $data['start'] ) || ( $now - (int) $data['start'] ) >= $window ) {
			$data = array(
				'count' => 0,
				'start' => $now,
			);
		}

		++$data['count'];
		set_transient( $key, $data, max( 1, $window - ( $now - (int) $data['start'] ) ) );

		return (int) $data['count'];
	}
}
