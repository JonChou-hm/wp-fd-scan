<?php
/**
 * The plugin's one diagnostic log sink.
 *
 * WordPress gives a plugin no logger, so the honest options are `error_log()`
 * or nothing. Eight scattered `error_log()` calls each carrying their own
 * `phpcs:ignore` is the shape that gets a plugin a review comment, and it also
 * means a merchant's PHP error log fills with our routine chatter on a site
 * that never asked for it.
 *
 * So: one place, gated on the site's own debug setting. `WP_DEBUG` off — which
 * is every production store — and the plugin writes nothing at all. Turning
 * `WP_DEBUG` on is exactly what a merchant or a support engineer does when
 * they are trying to find out why a webhook did not arrive, and it is the
 * switch WordPress already trained them to reach for.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Writes plugin diagnostics to the PHP error log when WP_DEBUG is enabled.
 */
class Inboxy_Log {

	/**
	 * Record one diagnostic line.
	 *
	 * Callers must not pass an API token, a webhook secret, an encryption key
	 * or a customer's personal data: the destination is a plain file on the
	 * merchant's host, often world-readable, and often shipped to a log
	 * aggregator nobody audited. Identifiers and failure reasons only.
	 *
	 * @param string $message Human-readable diagnostic, without a trailing newline and without secrets or customer data.
	 * @return void
	 */
	public static function debug( $message ) {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the one intentional sink; WordPress offers a plugin no logger, and this line is unreachable unless the site owner has turned WP_DEBUG on.
		error_log( 'Inboxy for WooCommerce: ' . $message );
	}
}
