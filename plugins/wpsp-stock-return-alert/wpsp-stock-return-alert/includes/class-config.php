<?php
/**
 * Centralized configuration constants.
 *
 * @package WPSPStockReturnAlert
 */

declare(strict_types=1);

namespace WPSPStockReturnAlert;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Holds the option name, table name, and default settings shared across the plugin.
 *
 * @since 1.0.0
 */
class Config {

	/**
	 * Option name for the single settings array.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	const OPTION_SETTINGS = 'wpsp_stock_return_alert_settings';

	/**
	 * Settings API option group.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	const OPTION_GROUP = 'wpsp_stock_return_alert_settings_group';

	/**
	 * Name of the opt-ins table (without $wpdb->prefix).
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	const OPTINS_TABLE = 'wpsp_stock_return_alert_optins';

	/**
	 * Version of the database schema, bumped whenever the opt-ins table gains a column.
	 *
	 * @since 1.4.0
	 * @var   string
	 */
	const DB_VERSION = '1.1';

	/**
	 * Option that remembers the installed schema version.
	 *
	 * @since 1.4.0
	 * @var   string
	 */
	const OPTION_DB_VERSION = 'wpsp_stock_return_alert_db_version';

	/**
	 * Value of the `notified` column for a request still waiting for a restock.
	 *
	 * @since 1.4.1
	 * @var   int
	 */
	const STATE_WAITING = 0;

	/**
	 * Value of the `notified` column once the restock email went out.
	 *
	 * @since 1.4.1
	 * @var   int
	 */
	const STATE_NOTIFIED = 1;

	/**
	 * Value of the `notified` column while a send is in progress. The row is claimed before the email goes
	 * out, so two overlapping runs cannot both email it; a claim older than SENDING_LEASE is treated as
	 * abandoned (the run was killed) and the row is sent again.
	 *
	 * @since 1.4.1
	 * @var   int
	 */
	const STATE_SENDING = 2;

	/**
	 * Seconds a claimed row stays reserved for the run that claimed it.
	 *
	 * @since 1.4.1
	 * @var   int
	 */
	const SENDING_LEASE = 600;

	/**
	 * Returns the default settings array.
	 *
	 * @since  1.0.0
	 * @return array<string, mixed>
	 */
	public static function get_defaults(): array {
		return array(
			'enabled'                    => true,
			'form_heading'               => __( 'Out of stock', 'wpsp-stock-return-alert' ),
			'form_message'               => __( 'Enter your email and we\'ll let you know the moment this is back in stock.', 'wpsp-stock-return-alert' ),
			'email_placeholder'          => __( 'Your email address', 'wpsp-stock-return-alert' ),
			'button_label'               => __( 'Notify Me', 'wpsp-stock-return-alert' ),
			'success_message'            => __( 'Thanks! We\'ll email you the moment this is back in stock.', 'wpsp-stock-return-alert' ),
			'already_subscribed_message' => __( 'You\'re already on the list for this product.', 'wpsp-stock-return-alert' ),
			'double_optin'               => true,
			'confirm_message'            => __( 'Almost done! We sent a confirmation link to your email address. Click it and we\'ll let you know the moment this is back in stock.', 'wpsp-stock-return-alert' ),
			'confirm_subject'            => __( 'Please confirm: back-in-stock alert for {product_name}', 'wpsp-stock-return-alert' ),
			'confirm_body'               => __( "Hi,\n\nSomeone, hopefully you, asked to be told when {product_name} is back in stock.\n\nConfirm your email address here: {confirm_url}\n\nIf this wasn't you, ignore this email and nothing will happen.", 'wpsp-stock-return-alert' ),
			'email_subject'              => __( 'Good news — {product_name} is back in stock!', 'wpsp-stock-return-alert' ),
			'email_body'                 => __( "Hi,\n\nThe item you asked about, {product_name}, is back in stock.\n\nGet it here before it sells out again: {product_url}", 'wpsp-stock-return-alert' ),
		);
	}
}
