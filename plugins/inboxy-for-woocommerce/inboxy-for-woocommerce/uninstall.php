<?php
/**
 * Inboxy for WooCommerce — uninstall handler (WP-LIFECYCLE-001).
 *
 * WHAT WAS WRONG
 * --------------
 * This file did not exist. WordPress runs `uninstall.php` when a plugin is
 * DELETED, and with no such file "Delete" removed the plugin's code and
 * nothing else. Every one of these survived deletion, on every store:
 *
 *   - `inboxy_wc_api_token_encrypted`   — the encrypted Inboxy API token
 *   - `inboxy_wc_webhook_secret_encrypted` — the per-company HMAC secret
 *   - `inboxy_wc_encryption_key`        — the per-install key protecting both
 *   - the WooCommerce `read_write` API key this plugin created, still valid
 *     and still able to read and write the entire store
 *   - all 8 WooCommerce webhooks, still POSTing every order to api.inboxy.chat
 *   - `wp_inboxy_abandoned_carts` — shoppers' emails, phones, names, IP
 *     addresses and user agents, retained indefinitely
 *
 * A merchant who deletes the plugin has withdrawn consent for all of it. This
 * file is what makes "delete" mean delete.
 *
 * ORDER MATTERS: revoke remote/live access first (webhooks, then the store API
 * key), then destroy local secrets, then drop the PII table. If the process
 * dies halfway, everything still completed is a strict reduction in exposure.
 *
 * @package Inboxy_For_WooCommerce
 */

// Only ever run as WordPress' uninstall handler.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

// WordPress runs this file on its own: the plugin's bootstrap never executes
// during an uninstall, so nothing else in `includes/` is loaded. The log sink
// is the one class this file uses, so it is the one class it loads.
require_once __DIR__ . '/includes/class-inboxy-log.php';

/*
 * ------------------------------------------------------------------
 * 1. Stop WooCommerce delivering to Inboxy — delete our webhooks.
 * ------------------------------------------------------------------
 */
// Owned name first, legacy second: a store that upgraded has the owned one,
// a store that never ran the migration still has the legacy one, and uninstall
// has to find the webhooks either way.
$inboxy_webhook_ids = get_option( 'inboxy2_webhook_ids', get_option( 'inboxy_wc_webhook_ids', array() ) );

if ( function_exists( 'wc_get_webhook' ) ) {
	foreach ( (array) $inboxy_webhook_ids as $inboxy_webhook_id ) {
		try {
			$inboxy_webhook = wc_get_webhook( $inboxy_webhook_id );
			if ( $inboxy_webhook ) {
				$inboxy_webhook->delete( true );
			}
		} catch ( Exception $e ) {
			// Fall through to the direct delete below; the row is removed
			// from wp_wc_webhooks regardless, so uninstall still
			// completes. Record why WooCommerce's own delete() failed.
			Inboxy_Log::debug( 'webhook delete during uninstall failed for ID ' . $inboxy_webhook_id . ': ' . $e->getMessage() );
		}
	}
}

// WooCommerce may already be deactivated by the time we run, and orphaned
// webhooks (created by an older version, or by a failed rollback) are not in
// the stored id list. Sweep the table by our name prefix either way.
$inboxy_webhooks_table = $wpdb->prefix . 'wc_webhooks';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $inboxy_webhooks_table ) ) === $inboxy_webhooks_table ) {
	$wpdb->query(
		$wpdb->prepare(
			'DELETE FROM %i WHERE name LIKE %s',
			$inboxy_webhooks_table,
			'Inboxy - %'
		)
	);
}

/*
 * ------------------------------------------------------------------
 * 2. Revoke the WooCommerce REST key this plugin created.
 *    A live read_write key outliving the plugin is the single worst
 *    leftover here — it grants full store access to whoever holds it.
 * ------------------------------------------------------------------
 */
$inboxy_keys_table = $wpdb->prefix . 'woocommerce_api_keys';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $inboxy_keys_table ) ) === $inboxy_keys_table ) {
	$inboxy_key_id = get_option( 'inboxy2_api_key_id', get_option( 'inboxy_wc_api_key_id' ) );
	if ( $inboxy_key_id ) {
		$wpdb->delete(
			$inboxy_keys_table,
			array(
				'key_id'      => (int) $inboxy_key_id,
				'description' => 'Inboxy WooCommerce Connector',
			),
			array( '%d', '%s' )
		);
	}
}

/*
 * ------------------------------------------------------------------
 * 3. Stop our scheduled work.
 * ------------------------------------------------------------------
 */
wp_clear_scheduled_hook( 'inboxy_check_abandoned_carts' );
// 2.1.3: the sweep is also an Action Scheduler action. Unscheduling only marks
// it cancelled, and every past run is kept as a row, so the rows themselves go
// (WooCommerce may already be gone, so by table name).
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'inboxy_check_abandoned_carts', array(), 'inboxy-for-woocommerce' );
}
$inboxy_as_actions = $wpdb->prefix . 'actionscheduler_actions';
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $inboxy_as_actions ) ) === $inboxy_as_actions ) {
	$inboxy_as_logs = $wpdb->prefix . 'actionscheduler_logs';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $inboxy_as_logs ) ) === $inboxy_as_logs ) {
		$wpdb->query( $wpdb->prepare( 'DELETE l FROM %i l INNER JOIN %i a ON a.action_id = l.action_id WHERE a.hook = %s', $inboxy_as_logs, $inboxy_as_actions, 'inboxy_check_abandoned_carts' ) );
	}
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE hook = %s', $inboxy_as_actions, 'inboxy_check_abandoned_carts' ) );
}
wp_clear_scheduled_hook( 'inboxy_report_connector_version' );
wp_clear_scheduled_hook( 'inboxy_report_connector_version_once' );

/*
 * ------------------------------------------------------------------
 * 4. Destroy local secrets and settings.
 * ------------------------------------------------------------------
 */
$inboxy_options = array(
	// The names this plugin owns (STAB-WP-001 follow-up). Listed before the
	// legacy ones because these are where a current install actually keeps
	// its credentials; the legacy names below are cleaned up too, since a
	// merchant deleting this plugin wants both gone.
	'inboxy2_api_token_encrypted',
	'inboxy2_webhook_secret_encrypted',
	'inboxy2_encryption_key',
	'inboxy2_connected',
	'inboxy2_connected_at',
	'inboxy2_api_key_id',
	'inboxy_connector_access',
	'inboxy2_webhook_ids',

	'inboxy_wc_api_token_encrypted',
	'inboxy_wc_webhook_secret_encrypted',
	'inboxy_wc_encryption_key',
	'inboxy_wc_connected',
	'inboxy_wc_connected_at',
	'inboxy_wc_deactivated_at',
	'inboxy_wc_api_key_id',
	'inboxy_wc_webhook_ids',
	'inboxy_wc_db_version',
	'inboxy_wc_last_cart_cleanup',
	'inboxy_wc_cart_consent_default',
	'inboxy_wc_cart_sweep_lock',
	'inboxy_merge_carryover_done',

	// EC-06: what Inboxy last accepted as this store's plugin version.
	'inboxy_version_report',

	// STAB-WP-007: the storefront chat settings and the cached widget id.
	'inboxy_widget',
	'inboxy_widget_id',

	// 2.1.0: the cached product-reviews config (Inboxy_Reviews::OPTION). Added
	// in 2.1.0 without a line here, so it survived a delete (found by
	// apps/wordpress-plugin/e2e/run-lifecycle.sh step 11).
	'inboxy_reviews',

	// The merchant's Data Sharing choices (Inboxy_Consent::OPTION). Written
	// by every Data Sharing save and never listed here, so it was the one
	// setting that survived a delete (found by apps/wordpress-plugin/e2e).
	'inboxy_wc_data_sharing',
	'inboxy_wc_sharing_applied',

	// The OTP module's own options, plus the ones left behind by the
	// standalone inboxy-otp-login plugin this one replaces. A merchant who
	// deletes this plugin should not be left with an encrypted token and a
	// per-install key from a plugin that no longer exists.
	// STAB-WP-004: the one settings array, plus the marker that says the four
	// loose options were folded into it.
	'inboxy_otp',
	'inboxy_otp_settings_migrated',

	'inboxy_otp_configured',
	'inboxy_otp_company_name',
	'inboxy_otp_language',
	'inboxy_otp_token_prefix',
	'inboxy_otp_api_token_encrypted',
	'inboxy_otp_encryption_key',
);

foreach ( $inboxy_options as $inboxy_option ) {
	delete_option( $inboxy_option );
	// Multisite: the same options may exist at site level.
	if ( function_exists( 'delete_site_option' ) ) {
		delete_site_option( $inboxy_option );
	}
}

/*
 * Transients too. They are options with an expiry, so a stale one survives an
 * uninstall exactly as an option would — and `inboxy_oc_state` holds a cached
 * answer about the merchant's own account.
 */
$inboxy_transients = array(
	'inboxy_oc_state',
	'inboxy_recipes',
	'inboxy_messages_setup',
	'inboxy_connect_state',
	'inboxy_otp_activation_redirect',
	// EC-06: the cached update description and the report back-off.
	'inboxy_update_info',
	'inboxy_version_report_retry',
	// 2.1.0: the six-hour back-off on the reviews config refresh.
	'inboxy_reviews_refresh',
	// 2.1.3: the hourly "is the sweep in Action Scheduler?" marker.
	'inboxy_wc_cart_as_checked',
);

foreach ( $inboxy_transients as $inboxy_transient ) {
	delete_transient( $inboxy_transient );
	if ( function_exists( 'delete_site_transient' ) ) {
		delete_site_transient( $inboxy_transient );
	}
}

/*
 * Transients whose names carry a hash and so cannot be listed: the OTP
 * throttle counters (`iotp_<action>_<phone|ip>_<md5>`) and the one-time
 * verification tickets (`inboxy_otp_verified_<sha256>`). They expire on their
 * own within minutes, but a delete should not depend on waiting, and the
 * throttle keys are derived from shoppers' phone numbers and IP addresses.
 * Swept from the options table; a persistent object cache expires them.
 */
foreach ( array( 'iotp_', 'inboxy_otp_verified_' ) as $inboxy_transient_prefix ) {
	foreach ( array( '_transient_', '_transient_timeout_' ) as $inboxy_kind ) {
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE option_name LIKE %s',
				$wpdb->options,
				$wpdb->esc_like( $inboxy_kind . $inboxy_transient_prefix ) . '%'
			)
		);
	}
}

/*
 * The one piece of user meta this plugin owns: the phone number a customer
 * proved by WhatsApp OTP (Inboxy_OTP_User_Login::META_VERIFIED_PHONE). It is
 * this plugin's record, not WooCommerce's — `billing_phone` is left alone —
 * and it outlived the plugin on every account that ever signed in by OTP
 * (found by apps/wordpress-plugin/e2e). The accounts themselves stay: they
 * belong to the shop, not to this plugin.
 */
delete_metadata( 'user', 0, 'inboxy_verified_phone', '', true );
delete_metadata( 'user', 0, '_inboxy_otp_bound_phone', '', true );

/*
 * ------------------------------------------------------------------
 * 5. Drop the abandoned-cart table.
 *    It holds shopper PII — email, phone, name, IP, user agent — which has
 *    no lawful basis to persist once the merchant has removed the plugin
 *    that collected it.
 *
 *    `INBOXY_KEEP_CART_DATA_ON_UNINSTALL` lets a merchant who is
 *    deliberately reinstalling keep the table. It must be defined in
 *    wp-config.php BEFORE deleting the plugin; the default is to delete.
 * ------------------------------------------------------------------
 */
if ( ! defined( 'INBOXY_KEEP_CART_DATA_ON_UNINSTALL' ) || ! INBOXY_KEEP_CART_DATA_ON_UNINSTALL ) {
	$inboxy_carts_table = $wpdb->prefix . 'inboxy_abandoned_carts';
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $inboxy_carts_table ) );
}
