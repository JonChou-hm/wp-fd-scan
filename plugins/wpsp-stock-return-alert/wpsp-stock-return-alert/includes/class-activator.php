<?php
/**
 * Activation/deactivation lifecycle, and the restock-detection + email logic.
 *
 * @package WPSPStockReturnAlert
 */

declare(strict_types=1);

namespace WPSPStockReturnAlert;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates the opt-ins table on activation, and watches for WooCommerce stock
 * status changes to notify anyone waiting on a product that just came back
 * in stock.
 *
 * @since 1.0.0
 */
class Activator {

	/**
	 * Runs on plugin activation.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public static function activate(): void {
		self::create_table();
		self::maybe_schedule_purge();
	}

	/**
	 * Runs on plugin deactivation. Clears any pending/re-queued
	 * notification-batch event so it doesn't fire — and keep re-queuing
	 * itself — while the plugin is inactive.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public static function deactivate(): void {
		// wp_clear_scheduled_hook() only removes events scheduled with exactly the arguments given, and every batch carries its own.
		wp_unschedule_hook( self::NOTIFY_HOOK );
		wp_clear_scheduled_hook( self::PURGE_HOOK );
	}

	/**
	 * Creates the opt-ins table.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public static function create_table(): void {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$table           = $wpdb->prefix . Config::OPTINS_TABLE;

		$sql = "CREATE TABLE {$table} (
			id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			product_id bigint(20) UNSIGNED NOT NULL,
			email varchar(255) NOT NULL,
			notified tinyint(1) NOT NULL DEFAULT 0,
			confirmed tinyint(1) NOT NULL DEFAULT 1,
			token varchar(32) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			notified_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY product_id (product_id),
			KEY email (email(191))
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		update_option( Config::OPTION_DB_VERSION, Config::DB_VERSION );
	}

	/**
	 * Adds columns introduced after the first release to an already-installed table.
	 *
	 * The activation hook does not run when a plugin is updated, so a site that
	 * updates without reactivating gets its table changed here instead.
	 *
	 * @since  1.4.0
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( Config::DB_VERSION === get_option( Config::OPTION_DB_VERSION, '' ) ) {
			return;
		}

		self::create_table();
	}

	/**
	 * Makes sure the daily clean-up is scheduled.
	 *
	 * Runs on activation and on every load, because the activation hook does not run when the plugin is
	 * updated, and an update is how a site gets this event for the first time.
	 *
	 * @since  1.4.1
	 * @return void
	 */
	public static function maybe_schedule_purge(): void {
		if ( ! wp_next_scheduled( self::PURGE_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::PURGE_HOOK );
		}
	}

	/**
	 * Cron hook that sends one batch of restock emails.
	 *
	 * @since 1.0.0
	 * @var   string
	 */
	const NOTIFY_HOOK = 'wpsp_stock_return_alert/send_notifications';

	/**
	 * Cron hook that deletes requests that are no longer needed.
	 *
	 * @since 1.4.1
	 * @var   string
	 */
	const PURGE_HOOK = 'wpsp_stock_return_alert/daily_purge';

	/**
	 * Most emails sent per cron run, so a large waitlist can't time a request out.
	 *
	 * @since 1.0.0
	 * @var   int
	 */
	const BATCH_SIZE = 50;

	/**
	 * Registers the restock-watching hook and the batch sender.
	 *
	 * @since  1.0.0
	 * @return void
	 */
	public function init_hooks(): void {
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ) );
		add_action( 'init', array( __CLASS__, 'maybe_schedule_purge' ) );
		add_action( self::PURGE_HOOK, array( Subscription::class, 'purge_unconfirmed' ) );
		add_action( 'woocommerce_product_set_stock_status', array( $this, 'maybe_notify_subscribers' ), 10, 2 );
		add_action( self::NOTIFY_HOOK, array( $this, 'send_batch' ), 10, 2 );
	}

	/**
	 * Fires on every WooCommerce stock-status write. When the new status is
	 * "in stock" it queues a background send — it never emails inside the
	 * request that saved the product, so restocking a product with a long
	 * waitlist doesn't make the admin wait.
	 *
	 * Safe to call on every status change (including ones that aren't really
	 * a restock): the sender only ever matches rows that haven't been
	 * notified yet, so nobody is emailed twice.
	 *
	 * @since  1.0.0
	 * @param  int    $product_id Product (or variation) ID.
	 * @param  string $status     New stock status ('instock', 'outofstock', 'onbackorder').
	 * @return void
	 */
	public function maybe_notify_subscribers( int $product_id, string $status ): void {
		if ( 'instock' !== $status ) {
			return;
		}

		self::schedule_send( $product_id, time() );
	}

	/**
	 * Queues a send for a product when it is in stock right now.
	 *
	 * Used when a request is confirmed: the product may have been restocked while the confirmation email
	 * sat unread, and that request would otherwise only be answered by the restock after it.
	 *
	 * @since  1.4.1
	 * @param  int $product_id Product ID.
	 * @return void
	 */
	public static function queue_if_in_stock( int $product_id ): void {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : false;
		if ( $product && $product->is_in_stock() ) {
			self::schedule_send( $product_id, time() );
		}
	}

	/**
	 * Schedules the first batch for a product.
	 *
	 * WordPress itself drops an identical event that is already due within ten minutes, so repeated restock
	 * signals queue one send; a sweep scheduled further out does not block an immediate one.
	 *
	 * @since  1.4.1
	 * @param  int $product_id Product ID.
	 * @param  int $when       Unix time to run at.
	 * @return void
	 */
	private static function schedule_send( int $product_id, int $when ): void {
		wp_schedule_single_event( $when, self::NOTIFY_HOOK, array( $product_id, 0 ) );
	}

	/**
	 * Emails one batch of waiting subscribers for a restocked product.
	 *
	 * Nothing is sent unless the product is published and in stock at this moment: the batch may run long
	 * after the restock that queued it, and the stock may be gone again. The waiting requests then simply
	 * stay waiting for the next restock.
	 *
	 * Subscribers are taken in id order after $after_id. Each row is claimed before its email goes out and
	 * marked as notified right after, so overlapping runs cannot email anyone twice and a run that dies
	 * midway loses at most the rows it had claimed, which a later sweep picks up again. A row whose email
	 * fails to send goes back to waiting and is retried on the next restock. If the batch was full the next
	 * one is queued before this one starts sending, so a long waitlist is not cut short by a timeout.
	 *
	 * @since  1.0.0
	 * @param  int $product_id Product ID.
	 * @param  int $after_id   Only consider opt-ins with an id greater than this.
	 * @return void
	 */
	public function send_batch( int $product_id, int $after_id = 0 ): void {
		global $wpdb;
		$table = $wpdb->prefix . Config::OPTINS_TABLE;

		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : false;
		if ( ! $product || 'publish' !== $product->get_status() || ! $product->is_in_stock() ) {
			return;
		}

		$lease_end = wp_date( 'Y-m-d H:i:s', time() - Config::SENDING_LEASE );
		$rows      = $wpdb->get_results( $wpdb->prepare( 'SELECT id, email, token FROM %i WHERE product_id = %d AND confirmed = 1 AND ( notified = %d OR ( notified = %d AND notified_at < %s ) ) AND id > %d ORDER BY id ASC LIMIT %d', $table, $product_id, Config::STATE_WAITING, Config::STATE_SENDING, $lease_end, $after_id, self::BATCH_SIZE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.

		if ( empty( $rows ) ) {
			return;
		}

		// Queued first, so a timeout in the loop below cannot drop the rest of a long waitlist.
		if ( count( $rows ) === self::BATCH_SIZE ) {
			$last = end( $rows );
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::NOTIFY_HOOK, array( $product_id, (int) $last->id ) );
		}

		// A sweep for rows this run claims but never finishes: it finds nothing when the run completes.
		self::schedule_send( $product_id, time() + Config::SENDING_LEASE + MINUTE_IN_SECONDS );

		$settings     = wp_parse_args( get_option( Config::OPTION_SETTINGS, array() ), Config::get_defaults() );
		$product_name = $product->get_name();
		$product_url  = get_permalink( $product->get_parent_id() ? $product->get_parent_id() : $product_id );

		$subject = str_replace( '{product_name}', $product_name, $settings['email_subject'] );
		$body    = str_replace( array( '{product_name}', '{product_url}' ), array( $product_name, $product_url ), $settings['email_body'] );

		foreach ( $rows as $row ) {
			if ( ! self::claim( (int) $row->id, $lease_end ) ) {
				continue;
			}

			// Every email carries its own unsubscribe link, in the body and in the List-Unsubscribe headers.
			$unsubscribe_url = Subscription::link( Subscription::UNSUBSCRIBE_ACTION, (int) $row->id, Subscription::ensure_token( $row ) );
			$message         = str_replace( '{unsubscribe_url}', $unsubscribe_url, $body );
			if ( false === strpos( $body, '{unsubscribe_url}' ) ) {
				$message .= "\n\n" . __( 'To stop receiving this email, unsubscribe here:', 'wpsp-stock-return-alert' ) . ' ' . $unsubscribe_url;
			}

			self::finish( (int) $row->id, wp_mail( $row->email, $subject, $message, Subscription::unsubscribe_headers( $unsubscribe_url ) ) );
		}
	}

	/**
	 * Reserves a waiting row for this run. Fails when another run already holds it or it was emailed meanwhile.
	 *
	 * @since  1.4.1
	 * @param  int    $id        Request id.
	 * @param  string $lease_end Site-time cutoff: a claim older than this is abandoned and may be taken over.
	 * @return bool Whether the row is now this run's to send.
	 */
	private static function claim( int $id, string $lease_end ): bool {
		global $wpdb;

		$claimed = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$wpdb->prepare(
				'UPDATE %i SET notified = %d, notified_at = %s WHERE id = %d AND ( notified = %d OR ( notified = %d AND notified_at < %s ) )',
				$wpdb->prefix . Config::OPTINS_TABLE,
				Config::STATE_SENDING,
				current_time( 'mysql' ),
				$id,
				Config::STATE_WAITING,
				Config::STATE_SENDING,
				$lease_end
			)
		);

		return 1 === (int) $claimed;
	}

	/**
	 * Records the outcome of a send for a claimed row: notified on success, back to waiting on failure.
	 *
	 * @since  1.4.1
	 * @param  int  $id   Request id.
	 * @param  bool $sent Whether the email was handed to the mail system.
	 * @return void
	 */
	private static function finish( int $id, bool $sent ): void {
		global $wpdb;
		$table = $wpdb->prefix . Config::OPTINS_TABLE;

		if ( $sent ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET notified = %d, notified_at = %s WHERE id = %d AND notified = %d', $table, Config::STATE_NOTIFIED, current_time( 'mysql' ), $id, Config::STATE_SENDING ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			return;
		}

		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET notified = %d, notified_at = NULL WHERE id = %d AND notified = %d', $table, Config::STATE_WAITING, $id, Config::STATE_SENDING ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
	}
}
