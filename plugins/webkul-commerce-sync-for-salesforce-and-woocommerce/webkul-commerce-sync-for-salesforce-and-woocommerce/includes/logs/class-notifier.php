<?php
/**
 * E-mail notifications for connection and sync errors.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Logs;

use Webkul\SalesforceConnector\Accounts\Account;
use Webkul\SalesforceConnector\Feeds\Feed;

defined( 'ABSPATH' ) || exit;

/**
 * Sends at most one e-mail per account and type per hour.
 */
class Notifier {

	/**
	 * Recipients of an account.
	 *
	 * @param Account $account Account.
	 * @return string[]
	 */
	private static function recipients( Account $account ) {
		$list = array_filter( array_map( 'trim', explode( ',', (string) $account->setting( 'error_emails', '' ) ) ), 'is_email' );
		return array_values( $list );
	}

	/**
	 * Throttled send.
	 *
	 * @param Account $account Account.
	 * @param string  $type    Type.
	 * @param string  $subject Subject.
	 * @param string  $body    Body.
	 */
	private static function send( Account $account, $type, $subject, $body ) {
		$to = self::recipients( $account );
		if ( ! $to ) {
			return;
		}
		$key = 'wksfc_notified_' . $account->id . '_' . $type;
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, HOUR_IN_SECONDS );
		wp_mail( $to, $subject, $body );
	}

	/**
	 * Connection error.
	 *
	 * @param Account   $account Account.
	 * @param \WP_Error $error   Error.
	 */
	public static function account_error( Account $account, \WP_Error $error ) {
		self::send(
			$account,
			'account',
			/* translators: 1: site name, 2: account name. */
			sprintf( __( '[%1$s] Salesforce account "%2$s" needs attention', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $account->name ),
			sprintf(
				/* translators: 1: account name, 2: error message, 3: settings URL. */
				__( "The connection to Salesforce account \"%1\$s\" failed:\n\n%2\$s\n\nReconnect the account here: %3\$s", 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				$account->name,
				$error->get_error_message(),
				admin_url( 'admin.php?page=wc-settings&tab=wksfc' )
			)
		);
	}

	/**
	 * Sync error.
	 *
	 * @param Feed  $feed Feed.
	 * @param array $log  Log entry.
	 */
	public static function sync_error( Feed $feed, array $log ) {
		$account = wksfc()->accounts()->get( $feed->account_id );
		if ( ! $account ) {
			return;
		}
		self::send(
			$account,
			'sync',
			/* translators: %s: site name. */
			sprintf( __( '[%s] Salesforce sync error', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			sprintf(
				/* translators: 1: feed name, 2: record type, 3: record id, 4: message, 5: logs URL. */
				__( "Feed \"%1\$s\" could not sync %2\$s #%3\$d:\n\n%4\$s\n\nFurther errors in the next hour are not e-mailed. See all logs: %5\$s", 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
				$feed->name,
				$log['wc_type'] ?? '',
				(int) ( $log['wc_id'] ?? 0 ),
				$log['message'] ?? '',
				admin_url( 'admin.php?page=wksfc#/logs' )
			)
		);
	}
}
