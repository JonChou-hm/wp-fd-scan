<?php
/**
 * Storage and gap-free sequential numbering of issued documents.
 *
 * A number is taken and the document row written inside one transaction
 * that holds a row lock on the series counter, so concurrent requests are
 * serialised per series, a failed insert gives the number back, and the
 * unique (series, number) and source_key indexes make duplicates impossible
 * even if something bypasses this class.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Documents;

use BulCommerce\Install\Schema;
use BulCommerce\Store;

final class DocumentRepository {

	/**
	 * Issue a document, or return the one already issued for $source_key.
	 *
	 * @param array{type:string,order_id:int,shop?:string,refund_id?:int|null,related_id?:int|null,source_key:string,tax_event_date?:string|null,currency:string,net_minor:int,vat_minor:int,gross_minor:int,payload:array,guard?:callable} $doc
	 *        guard: runs while the series lock is held, before the number is taken; it
	 *        re-checks anything that depends on other documents in the series and throws to abort.
	 * @return array{document:Document,created:bool}
	 */
	/** How many times a transaction that hit a deadlock / lock-wait timeout is retried before giving up. */
	private const MAX_ISSUE_ATTEMPTS = 3;

	public function issue( array $doc ): array {
		global $wpdb;

		if ( ! DocumentType::is_valid( $doc['type'] ) ) {
			throw new \InvalidArgumentException( 'Unknown document type.' );
		}
		// The serialized numbering relies on the transaction + SELECT … FOR UPDATE, which are no-ops on
		// MyISAM; refuse with a clear message rather than silently losing serialization on such a host.
		self::assert_engine();

		$series    = DocumentType::series( $doc['type'] );
		$documents = Schema::documents_table();
		$sequences = Schema::sequences_table();

		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$sequences} (series, next_number) VALUES (%s, 1)", $series ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter

		for ( $attempt = 1; ; $attempt++ ) {
			$this->must( $wpdb->query( 'START TRANSACTION' ), 'start transaction' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables; values are prepared.
			try {
				$next = $wpdb->get_var( $wpdb->prepare( "SELECT next_number FROM {$sequences} WHERE series = %s FOR UPDATE", $series ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				if ( null === $next ) {
					// null is ambiguous: a genuinely missing row, or a deadlock / lock-wait timeout that
					// returned no row. Tag it so the catch can tell them apart from $wpdb->last_error.
					throw new \RuntimeException( self::SELECT_NEXT_FAILED );
				}

				// Checked under the series lock, so two requests for the same source cannot both pass.
				$existing = $this->find_by_source_key( $doc['source_key'] );
				if ( $existing ) {
					$wpdb->query( 'COMMIT' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables; values are prepared.
					return array(
						'document' => $existing,
						'created'  => false,
					);
				}

				if ( isset( $doc['guard'] ) ) {
					( $doc['guard'] )();
				}

				$number  = (int) $next;
				$now     = current_datetime();
				$payload = $doc['payload'];

				$payload['number']     = DocumentType::format_number( $number );
				$payload['issued_at']  = $now->format( 'Y-m-d H:i:s' );
				$payload['issue_date'] = $now->format( 'Y-m-d' );

				$inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the plugin's own tables; values are prepared.
					$documents,
					array(
						'doc_type'       => $doc['type'],
						'series'         => $series,
						'number'         => $number,
						'order_id'       => $doc['order_id'],
						'shop'           => self::shop( $doc['shop'] ?? '' ),
						'refund_id'      => $doc['refund_id'] ?? null,
						'related_id'     => $doc['related_id'] ?? null,
						'source_key'     => $doc['source_key'],
						'issued_at'      => $payload['issued_at'],
						'tax_event_date' => $doc['tax_event_date'] ?? null,
						'currency'       => $doc['currency'],
						'net_minor'      => $doc['net_minor'],
						'vat_minor'      => $doc['vat_minor'],
						'gross_minor'    => $doc['gross_minor'],
						'payload'        => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE ),
						'created_by'     => get_current_user_id(),
					),
					array( '%s', '%s', '%d', '%d', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%d' )
				);
				$this->must( $inserted, 'insert document' );
				$id = (int) $wpdb->insert_id;

				$this->must( $wpdb->query( $wpdb->prepare( "UPDATE {$sequences} SET next_number = %d WHERE series = %s", $number + 1, $series ) ), 'advance series' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$this->must( $wpdb->query( 'COMMIT' ), 'commit' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables; values are prepared.

				return array(
					'document' => $this->find( $id ),
					'created'  => true,
				);
			} catch ( \Throwable $e ) {
				$error = (string) $wpdb->last_error; // capture before ROLLBACK clears it
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables; values are prepared.
				// A deadlock or lock-wait timeout is transient: back off briefly and try the whole
				// transaction again a couple of times before surfacing it.
				if ( self::is_lock_error( $error ) && $attempt < self::MAX_ISSUE_ATTEMPTS ) {
					usleep( 100000 * $attempt );
					continue;
				}
				if ( self::SELECT_NEXT_FAILED === $e->getMessage() ) {
					// phpcs:disable WordPress.Security.EscapeOutput -- a database error string in an exception message, escaped where it is displayed.
					throw new \RuntimeException(
						self::is_lock_error( $error )
						? 'Document numbering is busy (database lock timeout); please try again in a moment.'
						: 'Numbering series row is missing: ' . $error
					);
					// phpcs:enable WordPress.Security.EscapeOutput
				}
				throw $e;
			}
		}
	}

	/** Marker for "SELECT next_number returned null", resolved to a real message in the catch. */
	private const SELECT_NEXT_FAILED = 'bulcom:select-next-failed';

	/** A MySQL deadlock (1213) or lock-wait timeout (1205), which is worth retrying. */
	private static function is_lock_error( string $error ): bool {
		return '' !== $error && ( false !== stripos( $error, 'deadlock' ) || false !== stripos( $error, 'lock wait timeout' ) || str_contains( $error, '1205' ) || str_contains( $error, '1213' ) );
	}

	/** Refuse issuance on a storage engine that cannot honour the transactional numbering (once per request). */
	private static function assert_engine(): void {
		static $problem = false; // false = not checked yet; null = ok; string = the problem
		if ( false === $problem ) {
			$problem = Schema::engine_problem();
		}
		if ( null !== $problem ) {
			throw new \RuntimeException( 'Cannot issue documents: ' . $problem ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- escaped where displayed.
		}
	}

	public function find( int $id ): ?Document {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::documents_table() . ' WHERE id = %d', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return $row ? Document::from_row( $row ) : null;
	}

	public function find_by_source_key( string $source_key ): ?Document {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::documents_table() . ' WHERE source_key = %s', $source_key ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return $row ? Document::from_row( $row ) : null;
	}

	/**
	 * The shop an order belongs to, defaulting to WooCommerce.
	 *
	 * Order ids are a shop's own counting, so the same number exists in both shops; every lookup by
	 * order id says which shop it means, and what a row does not say is WooCommerce, as it was before
	 * a second shop was possible.
	 */
	private static function shop( string $shop ): string {
		return Store::FLUENT === $shop ? Store::FLUENT : Store::WOO;
	}

	/** @return Document[] oldest first */
	public function for_order( int $order_id, string $shop = Store::WOO ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Schema::documents_table() . ' WHERE order_id = %d AND shop = %s ORDER BY id ASC', $order_id, self::shop( $shop ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return array_map( array( Document::class, 'from_row' ), $rows ?: array() );
	}

	/**
	 * Documents of several orders in one query, so a list screen does not run a query per row.
	 *
	 * @param int[] $order_ids
	 * @return array<int,\BulCommerce\Documents\Document[]> order_id => documents; every requested id is present (empty array when it has none)
	 */
	public function for_orders( array $order_ids, string $shop = Store::WOO ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $order_ids ) ) ) );
		$out = array_fill_keys( $ids, array() );
		if ( ! $ids ) {
			return $out;
		}
		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows         = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Schema::documents_table() . " WHERE order_id IN ($placeholders) AND shop = %s ORDER BY order_id ASC, id ASC", ...array_merge( $ids, array( self::shop( $shop ) ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		foreach ( $rows ?: array() as $row ) {
			$out[ (int) $row['order_id'] ][] = Document::from_row( $row );
		}
		return $out;
	}

	/**
	 * Which of these documents were annulled, and with which protocol number.
	 *
	 * @param int[] $ids
	 * @return array<int,string> document id => protocol number
	 */
	public function annulled_among( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$in   = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT related_id, series, number FROM ' . Schema::documents_table() . " WHERE doc_type = %s AND related_id IN ($in)", ...array_merge( array( DocumentType::ANNULMENT ), $ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['related_id'] ] = DocumentType::format_number( (int) $row['number'] );
		}
		return $out;
	}

	/** The annulment protocol of a document, if it was annulled (Art. 116 of the VAT Act). */
	public function annulment_for( int $document_id ): ?Document {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::documents_table() . ' WHERE related_id = %d AND doc_type = %s ORDER BY id DESC LIMIT 1', $document_id, DocumentType::ANNULMENT ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return $row ? Document::from_row( $row ) : null;
	}

	/**
	 * SQL that leaves out annulled documents. An annulled document is kept and can be read,
	 * but it is no longer a sale: it is not reported, not credited and not counted.
	 */
	private function not_annulled( string $column = 'id' ): string {
		return " AND {$column} NOT IN ( SELECT related_id FROM " . Schema::documents_table() . " WHERE doc_type = '" . DocumentType::ANNULMENT . "' AND related_id IS NOT NULL )";
	}

	/** Latest invoice or sales document for an order that is still in force. */
	public function latest_sale_record( int $order_id, string $shop = Store::WOO ): ?Document {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Schema::documents_table() . ' WHERE order_id = %d AND shop = %s AND doc_type IN (%s, %s)' . $this->not_annulled() . ' ORDER BY id DESC LIMIT 1', $order_id, self::shop( $shop ), DocumentType::INVOICE, DocumentType::RECEIPT ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return $row ? Document::from_row( $row ) : null;
	}

	/**
	 * Invoices and sales documents whose tax event (delivery) date — or issue date when
	 * none is recorded — falls within the period, in number order.
	 *
	 * @return Document[]
	 */
	public function sale_records_between( string $from_date, string $to_date ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Schema::documents_table() . ' WHERE doc_type IN (%s, %s) AND COALESCE(tax_event_date, DATE(issued_at)) BETWEEN %s AND %s' . $this->not_annulled() . ' ORDER BY series ASC, number ASC', DocumentType::INVOICE, DocumentType::RECEIPT, $from_date, $to_date ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return array_map( array( Document::class, 'from_row' ), $rows ?: array() );
	}

	/**
	 * Invoices and credit notes issued in the period (by issue date), in issue order.
	 *
	 * @return Document[]
	 */
	public function invoices_and_credit_notes_between( string $from_date, string $to_date ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Schema::documents_table() . ' WHERE doc_type IN (%s, %s) AND issued_at >= %s AND issued_at <= %s' . $this->not_annulled() . ' ORDER BY issued_at ASC, id ASC', DocumentType::INVOICE, DocumentType::CREDIT_NOTE, $from_date . ' 00:00:00', $to_date . ' 23:59:59' ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return array_map( array( Document::class, 'from_row' ), $rows ?: array() );
	}

	/**
	 * Documents of the given types issued in the period (by issue date), in issue order.
	 *
	 * @param string[] $types
	 * @return Document[]
	 */
	/**
	 * How many documents of each type the period holds and what they come to, without loading them.
	 * A credit note counts its money back off, as the register does; an annulled document is not a
	 * sale any more and is left out, exactly as DocumentArchive::summary() leaves it out.
	 *
	 * @param string[] $types
	 * @return array<string,array{type:string,count:int,gross:int,currency:string}> keyed by type:currency
	 */
	public function totals_between( string $from_date, string $to_date, array $types ): array {
		global $wpdb;
		$types = array_values( array_intersect( $types, DocumentType::all() ) );
		if ( ! $types ) {
			return array();
		}
		$in   = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$sign = 'CASE WHEN doc_type = %s THEN -gross_minor ELSE gross_minor END';
		$sql  = "SELECT doc_type, currency, COUNT(*) AS n, SUM( $sign ) AS gross FROM " . Schema::documents_table()
			. " WHERE doc_type IN ($in) AND issued_at >= %s AND issued_at <= %s" . $this->not_annulled()
			. ' GROUP BY doc_type, currency';
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...array_merge( array( DocumentType::CREDIT_NOTE ), $types, array( $from_date . ' 00:00:00', $to_date . ' 23:59:59' ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row['doc_type'] . ':' . $row['currency'] ] = array(
				'type'     => (string) $row['doc_type'],
				'count'    => (int) $row['n'],
				'gross'    => (int) $row['gross'],
				'currency' => (string) $row['currency'],
			);
		}
		return $out;
	}

	public function issued_between( string $from_date, string $to_date, array $types, int $limit = 0 ): array {
		global $wpdb;
		$types = array_values( array_intersect( $types, DocumentType::all() ) );
		if ( ! $types ) {
			return array();
		}
		$in   = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$sql  = 'SELECT * FROM ' . Schema::documents_table() . " WHERE doc_type IN ($in) AND issued_at >= %s AND issued_at <= %s ORDER BY issued_at ASC, id ASC" . ( $limit > 0 ? ' LIMIT ' . (int) $limit : '' );
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...array_merge( $types, array( $from_date . ' 00:00:00', $to_date . ' 23:59:59' ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return array_map( array( Document::class, 'from_row' ), $rows ?: array() );
	}

	/** Sale documents of the order that are still in force (annulled ones do not count). */
	public function count_sale_records( int $order_id, string $shop = Store::WOO ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Schema::documents_table() . ' WHERE order_id = %d AND shop = %s AND doc_type IN (%s, %s)' . $this->not_annulled(), $order_id, self::shop( $shop ), DocumentType::INVOICE, DocumentType::RECEIPT ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Every sale document the order ever had, annulled ones included. Source keys are built
	 * from this count: an annulled document keeps its key, so a key must never be reused.
	 */
	public function count_sale_records_ever( int $order_id, string $shop = Store::WOO ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Schema::documents_table() . ' WHERE order_id = %d AND shop = %s AND doc_type IN (%s, %s)', $order_id, self::shop( $shop ), DocumentType::INVOICE, DocumentType::RECEIPT ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * @param int[] $order_ids
	 * @return array<int,true> the orders that have an invoice or receipt
	 */
	public function orders_with_sale_records( array $order_ids, string $shop = Store::WOO ): array {
		global $wpdb;
		$order_ids = array_values( array_unique( array_filter( array_map( 'intval', $order_ids ) ) ) );
		if ( ! $order_ids ) {
			return array();
		}
		$placeholders = implode( ',', array_fill( 0, count( $order_ids ), '%d' ) );
		$rows         = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT order_id FROM ' . Schema::documents_table() . " WHERE doc_type IN (%s, %s) AND shop = %s AND order_id IN ($placeholders)" . $this->not_annulled(), DocumentType::INVOICE, DocumentType::RECEIPT, self::shop( $shop ), ...$order_ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return array_fill_keys( array_map( 'intval', $rows ), true );
	}

	/**
	 * The orders that ever had an invoice or receipt, annulled ones included. The bulk form of
	 * count_sale_records_ever(), for telling "never documented" from "documented, then annulled"
	 * over a whole period without a query per order.
	 *
	 * @param int[] $order_ids
	 * @return array<int,true>
	 */
	public function orders_with_sale_records_ever( array $order_ids, string $shop = Store::WOO ): array {
		global $wpdb;
		$order_ids = array_values( array_unique( array_filter( array_map( 'intval', $order_ids ) ) ) );
		if ( ! $order_ids ) {
			return array();
		}
		$placeholders = implode( ',', array_fill( 0, count( $order_ids ), '%d' ) );
		$rows         = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT order_id FROM ' . Schema::documents_table() . " WHERE doc_type IN (%s, %s) AND shop = %s AND order_id IN ($placeholders)", DocumentType::INVOICE, DocumentType::RECEIPT, self::shop( $shop ), ...$order_ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return array_fill_keys( array_map( 'intval', $rows ), true );
	}

	/** @return Document[] */
	public function credit_notes_for( int $document_id ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Schema::documents_table() . ' WHERE related_id = %d AND doc_type = %s ORDER BY id ASC', $document_id, DocumentType::CREDIT_NOTE ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return array_map( array( Document::class, 'from_row' ), $rows ?: array() );
	}

	/** @return array<string,int> series => next number */
	public function next_numbers(): array {
		global $wpdb;
		$next = array();
		foreach ( DocumentType::all_series() as $series ) {
			$next[ $series ] = 1;
		}
		foreach ( (array) $wpdb->get_results( 'SELECT series, next_number FROM ' . Schema::sequences_table(), ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			if ( isset( $next[ $row['series'] ] ) ) {
				$next[ $row['series'] ] = (int) $row['next_number'];
			}
		}
		return $next;
	}

	public function count_in_series( string $series ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Schema::documents_table() . ' WHERE series = %s', $series ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
	}

	/**
	 * Set where a series starts (e.g. continuing numbering from previous
	 * software). Allowed only while the series has no documents here, so an
	 * issued sequence can never get a gap or a reused number.
	 */
	public function set_start( string $series, int $next ): void {
		global $wpdb;
		if ( $next < 1 || $next > 9999999999 ) {
			throw new \InvalidArgumentException( __( 'The number must be between 1 and 9999999999.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$sequences = Schema::sequences_table();
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$sequences} (series, next_number) VALUES (%s, 1)", $series ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$this->must( $wpdb->query( 'START TRANSACTION' ), 'start transaction' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables; values are prepared.
		try {
			$wpdb->get_var( $wpdb->prepare( "SELECT next_number FROM {$sequences} WHERE series = %s FOR UPDATE", $series ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $this->count_in_series( $series ) > 0 ) {
				throw new \RuntimeException( __( 'Documents have already been issued in this series; its numbering can no longer be changed.', 'bulcommerce' ) );
			}
			$this->must( $wpdb->query( $wpdb->prepare( "UPDATE {$sequences} SET next_number = %d WHERE series = %s", $next, $series ) ), 'update series' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$this->must( $wpdb->query( 'COMMIT' ), 'commit' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables; values are prepared.
		} catch ( \Throwable $e ) {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables; values are prepared.
			throw $e;
		}
	}

	/** @param int|bool $result */
	private function must( $result, string $step ): void {
		global $wpdb;
		if ( false === $result ) {
			throw new \RuntimeException( sprintf( 'Database error during %s: %s', $step, $wpdb->last_error ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
	}
}
