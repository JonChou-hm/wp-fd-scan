<?php
/**
 * Tells Inboxy which plugin version a connected store runs (EC-06 / EC08-M1).
 *
 * WHY
 * ---
 * A merchant installs the zip once and a plugin cannot be recalled, so support
 * needs to know which version a store is actually running before it can say
 * "update" or "that was fixed in 2.0.9". Until now the only record was the
 * `X-Inboxy-Connector-Version` header on abandoned-cart posts, which a store
 * with no abandoned cart never sent.
 *
 * WHAT IS SENT
 * ------------
 * Three version numbers and the site URL, to `POST /woocommerce/connector-status`
 * with the same API token every other call uses, and only once the store is
 * connected: this plugin version, the WordPress version and the WooCommerce
 * version. Nothing about shoppers or orders. The site URL lets Inboxy refuse a
 * report from a store its company has since replaced. Disclosed in readme.txt
 * under "External services".
 *
 * WHEN
 * ----
 * Right after connecting, on the first request after the plugin version
 * changes (an update), and once a day. Always from WP-Cron, never inline in a
 * page load. A failed report is retried an hour later, not on every request.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Schedules and sends the version report, and remembers the last answer so
 * the settings page can show it.
 */
class Inboxy_Version_Report {

	/**
	 * WP-Cron hook for the daily report.
	 */
	const HOOK = 'inboxy_report_connector_version';

	/**
	 * WP-Cron hook for a one-off report (after connecting, after an update).
	 *
	 * A separate hook from the daily one on purpose: `wp_next_scheduled()` and
	 * the duplicate guard in `wp_schedule_single_event()` both look at the hook
	 * name only, so with one name a queued one-off hid the daily event (it was
	 * never scheduled) and the daily event swallowed a one-off queued within ten
	 * minutes of it. Found by apps/wordpress-plugin/e2e/run-lifecycle.sh.
	 */
	const ONCE_HOOK = 'inboxy_report_connector_version_once';

	/**
	 * Option holding the last successful report: version, time.
	 */
	const OPTION = 'inboxy_version_report';

	/**
	 * Transient set after a failed report so it is not retried on every request.
	 */
	const RETRY_TRANSIENT = 'inboxy_version_report_retry';

	/**
	 * Register the cron callback and make sure a report is on the way when the
	 * version Inboxy last heard about is not the one running. Called on every
	 * connected request, so it must stay cheap: two option reads and one
	 * `wp_next_scheduled`.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'send' ) );
		add_action( self::ONCE_HOOK, array( __CLASS__, 'send' ) );

		if ( ! Inboxy_Consent::is_enabled( 'share_versions' ) ) {
			if ( wp_next_scheduled( self::HOOK ) || wp_next_scheduled( self::ONCE_HOOK ) ) {
				self::clear();
			}
			return;
		}

		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, 'daily', self::HOOK );
		}

		$last = self::last();
		if ( ( null === $last || INBOXY_WC_VERSION !== $last['version'] ) && ! get_transient( self::RETRY_TRANSIENT ) ) {
			// A plugin update replaces the files without any hook firing, so
			// "the version changed" can only be noticed by comparing.
			self::queue_now();
		}
	}

	/**
	 * Ask WP-Cron to send a report in the next few seconds. Safe to call twice:
	 * `wp_schedule_single_event` ignores an identical event already queued.
	 *
	 * @return void
	 */
	public static function queue_now() {
		if ( Inboxy_Consent::is_enabled( 'share_versions' ) ) {
			wp_schedule_single_event( time() + 10, self::ONCE_HOOK );
		}
	}

	/**
	 * Remove every scheduled report: on disconnect, deactivation and uninstall.
	 *
	 * @return void
	 */
	public static function clear() {
		wp_clear_scheduled_hook( self::HOOK );
		wp_clear_scheduled_hook( self::ONCE_HOOK );
		delete_transient( self::RETRY_TRANSIENT );
	}

	/**
	 * What Inboxy last accepted.
	 *
	 * @return array|null `array( 'version' => string, 'at' => string )`, or null when nothing was ever accepted.
	 */
	public static function last() {
		$value = get_option( self::OPTION, null );
		if ( ! is_array( $value ) || empty( $value['version'] ) || empty( $value['at'] ) ) {
			return null;
		}
		return array(
			'version' => (string) $value['version'],
			'at'      => (string) $value['at'],
		);
	}

	/**
	 * The report body. Versions and the site URL, nothing else.
	 *
	 * @return array
	 */
	public static function payload() {
		return array(
			'connectorVersion' => INBOXY_WC_VERSION,
			'wpVersion'        => get_bloginfo( 'version' ),
			'wcVersion'        => defined( 'WC_VERSION' ) ? WC_VERSION : '',
			'storeUrl'         => get_site_url(),
		);
	}

	/**
	 * Send the report now. WP-Cron callback, also used right after connecting.
	 *
	 * Does nothing for a store that is not connected: nothing leaves a site
	 * that never connected.
	 *
	 * @return bool True when Inboxy accepted the report.
	 */
	public static function send() {
		if ( ! Inboxy_Options::get( 'inboxy2_connected' ) || ! Inboxy_Consent::is_enabled( 'share_versions' ) ) {
			return false;
		}

		$security = new Inboxy_Security();
		$token    = $security->get_api_token();
		if ( ! $token ) {
			return false;
		}

		$api    = new Inboxy_API( $token );
		$result = $api->report_connector_status( self::payload() );

		if ( is_wp_error( $result ) ) {
			// An older Inboxy answers 404 (no such route yet) and a token
			// without the woocommerce:write scope answers 403. Neither is fixed
			// by asking again in a minute, so back off for an hour either way.
			set_transient( self::RETRY_TRANSIENT, 1, HOUR_IN_SECONDS );
			Inboxy_Log::debug( 'version report failed - ' . $result->get_error_message() );
			return false;
		}

		delete_transient( self::RETRY_TRANSIENT );
		update_option(
			self::OPTION,
			array(
				'version' => INBOXY_WC_VERSION,
				'at'      => gmdate( 'Y-m-d H:i:s' ),
			),
			false
		);
		return true;
	}
}
