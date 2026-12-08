<?php
/**
 * Clearing the documents a shop issued while it was testing, and opening its numbering again.
 *
 * Demo mode takes no number, so a shop that starts in it never needs this. It exists for the shop
 * that found demo mode too late: it placed a few orders of its own, real invoices came out of them
 * with numbers 1, 2, 3, and from that moment the series is locked - the start can no longer be set
 * and the first customer's invoice carries on from the tests.
 *
 * Deleting an issued document is not something this plugin does anywhere else, and art. 116 of the
 * VAT Act does not allow it for a document that was really issued to a buyer. That is why this is
 * not a general "delete" but one way out of one situation, fenced in as tightly as it can be:
 *
 * - demo mode must be on, so the shop has already said it is not live;
 * - no accounting period of those documents may be closed;
 * - no order of theirs may carry a fiscal receipt, because that was printed on a real device and
 *   went to the NRA, which no button here can take back;
 * - the shop must type the confirmation word, and sees how many documents will go first;
 * - what was done is written down and shown on the screen afterwards.
 *
 * Afterwards the numbering is open again and the question of where it continues is asked anew, so
 * the first real document starts where the shop decides.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Documents;

use BulCommerce\Install\NumberingCheck;
use BulCommerce\Install\Schema;
use BulCommerce\Orders\SaleOrders;

final class TestDocumentsReset {

	/** What was cleared, by whom and when: the last time only, for the screen. */
	public const LOG_OPTION = 'bulcom_test_documents_cleared';

	/** More than this is not a shop that was testing, whatever its switches say. */
	private const MAX_DOCUMENTS = 500;

	/** How many documents would go. */
	public static function count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::documents_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the plugin's own table name, not input.
	}

	/**
	 * Everything standing in the way, in words the shop can act on. Empty means it can be done.
	 *
	 * @return string[]
	 */
	public static function blockers(): array {
		global $wpdb;
		$out   = array();
		$count = self::count();
		if ( 0 === $count ) {
			$out[] = __( 'There is no document to clear: the numbering is already open.', 'bulcommerce' );
			return $out;
		}
		if ( ! DemoMode::on() ) {
			// Returned here rather than gathered with the rest: the checks below read every order of
			// every document, which is work this screen should not do for a shop that is selling.
			$out[] = __( 'Demo mode is off. Switch it on first: this clears the documents of a shop that is being set up, not of one that is selling.', 'bulcommerce' );
			return $out;
		}
		if ( $count > self::MAX_DOCUMENTS ) {
			/* translators: %d: number of documents */
			$out[] = sprintf( __( 'This shop has %d documents, which is more than a shop that was only testing. Talk to your accountant instead.', 'bulcommerce' ), $count );
			return $out;
		}
		$rows = (array) $wpdb->get_results( 'SELECT id, order_id, shop, issued_at, tax_event_date FROM ' . Schema::documents_table(), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the plugin's own table name, not input.
		foreach ( $rows as $row ) {
			$date   = (string) ( $row['tax_event_date'] ?: substr( (string) $row['issued_at'], 0, 10 ) );
			$closed = (string) apply_filters( 'bulcommerce_period_closed', '', $date, 'annul' );
			if ( '' !== $closed ) {
				$out[] = $closed;
				break;
			}
		}
		foreach ( $rows as $row ) {
			if ( self::fiscalised( (int) $row['order_id'], (string) $row['shop'] ) ) {
				/* translators: %s: order number */
				$out[] = sprintf( __( 'Order %s has a fiscal receipt printed on a device and reported to the NRA. That cannot be undone from here, so these documents stay.', 'bulcommerce' ), (string) $row['order_id'] );
				break;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** Whether this order was ever fiscalised: a real receipt is the one thing no button here undoes. */
	private static function fiscalised( int $order_id, string $shop ): bool {
		$order = $order_id > 0 ? SaleOrders::find( $order_id, $shop ) : null;
		if ( ! $order ) {
			return false;
		}
		foreach ( array( \BulCommerce\Fiscal\FiscalService::RECEIPT_META, \BulCommerce\Fiscal\FiscalService::REVERSAL_META ) as $meta ) {
			if ( '' !== trim( (string) $order->get_meta( $meta ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Delete them and open the numbering again.
	 *
	 * @return int how many documents went, or -1 when something stood in the way
	 */
	public static function clear(): int {
		global $wpdb;
		if ( self::blockers() ) {
			return -1;
		}
		$count = self::count();
		$wpdb->query( 'DELETE FROM ' . Schema::documents_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the plugin's own table name, not input.
		// The counters go with them: a series with no document is a series that has not started, and
		// next_numbers() reads 1 again, which is what makes the start settable.
		$wpdb->query( 'DELETE FROM ' . Schema::sequences_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the plugin's own table name, not input.
		// The NRA snapshots were built from those documents, so they describe months that no longer
		// have any; left behind, the audit screen would offer a file for documents that are gone.
		delete_option( \BulCommerce\Nra\AuditHistory::OPTION );
		// And the question is worth asking again: this shop is back to the state of one that has orders
		// and no documents, which is exactly when the numbering has to be decided.
		update_option( NumberingCheck::OPTION, 'pending', true );
		$user = wp_get_current_user();
		update_option(
			self::LOG_OPTION,
			array(
				'at'    => current_datetime()->format( 'Y-m-d H:i:s' ),
				'user'  => is_object( $user ) ? (string) $user->user_login : '',
				'count' => $count,
			),
			false
		);
		return $count;
	}

	/** The last clearing, for the screen. @return array{at:string,user:string,count:int}|null */
	public static function last(): ?array {
		$log = get_option( self::LOG_OPTION );
		if ( ! is_array( $log ) || empty( $log['at'] ) ) {
			return null;
		}
		return array(
			'at'    => (string) $log['at'],
			'user'  => (string) ( $log['user'] ?? '' ),
			'count' => (int) ( $log['count'] ?? 0 ),
		);
	}

	/** The word the merchant types to confirm. Translated, because it is typed by a person. */
	public static function confirmation_word(): string {
		return __( 'DELETE', 'bulcommerce' );
	}
}
