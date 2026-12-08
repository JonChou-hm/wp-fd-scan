<?php
/**
 * Bounded library CSV downloads with spreadsheet-safe cells.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** CSV exports disclose filenames and reference IDs, never server storage paths. */
final class Csv_Export {
	/** Register an authenticated download action. */
	public static function init(): void {
		add_action( 'admin_post_safe_media_cleaner_csv', array( __CLASS__, 'download' ) );
	}


	/**
	 * Return an authorized inventory-download link; no public download capability.
	 *
	 * @param string $kind Inventory or operation history.
	 * @return string Nonce URL or empty for an unauthorized user.
	 */
	public static function url( string $kind = 'inventory' ): string {
		if ( ! current_user_can( Plugin::capability() ) ) {
			return '';
		}
		return html_entity_decode(
			wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'safe_media_cleaner_csv',
						'kind'   => 'operations' === $kind ? 'operations' : 'inventory',
					),
					admin_url( 'admin-post.php' )
				),
				'safe_media_cleaner_csv'
			),
			ENT_QUOTES,
			'UTF-8'
		);
	}

	/**
	 * Neutralize spreadsheet formulas, including ones hidden behind whitespace.
	 *
	 * @param mixed $value Scalar cell content.
	 * @return string CSV cell.
	 */
	public static function cell( $value ): string {
		$value = str_replace( "\0", '', (string) $value );
		return preg_match( '/^[\s\x00-\x20]*[=+@-]|^[\t\r\n]/', $value ) ? "'" . $value : $value;
	}

	/** Authenticate before sending headers or querying the inventory. */
	public static function download(): void {
		if ( ! current_user_can( Plugin::capability() ) ) {
			wp_die( esc_html__( 'You cannot export this media inventory.', 'rapid-media-reclaim' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'safe_media_cleaner_csv' );
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification -- Nonce checked immediately above.
		$kind   = isset( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : 'inventory'; // phpcs:ignore WordPress.Security.NonceVerification -- Nonce checked above.
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="rapid-media-reclaim-' . ( 'operations' === $kind ? 'operations' : 'inventory' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Rapid-Media-Reclaim-Max-Rows: 10000' );
		$stream = fopen( 'php://output', 'w' );
		if ( false === $stream ) {
			return;
		}
		if ( 'operations' === $kind ) {
			self::operations( $stream, isset( $_GET['after'] ) ? absint( $_GET['after'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- Nonce checked above.
		} else {
			self::write( $stream, $status );
		}
		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming a PHP output resource, never a filesystem path.
		exit;
	}

	/**
	 * Stream pages rather than loading the library into memory.
	 *
	 * Evidence is restricted to source type/ID/match/strength, deliberately excluding
	 * freeform contexts, field values, URLs, manifests and absolute storage paths.
	 * Metadata and completion rows make all caps explicit inside the downloaded CSV.
	 *
	 * @param resource $stream Writable caller-owned stream.
	 * @param string   $status Inventory status.
	 * @param int      $max_rows At most 10,000 media rows.
	 * @return array Completion and cap information.
	 */
	public static function write( $stream, string $status = 'all', int $max_rows = 10000 ): array {
		if ( ! current_user_can( Plugin::capability() ) ) {
			return array(
				'exported' => 0,
				'capped'   => true,
				'error'    => 'forbidden',
			);
		}
		$status   = in_array( $status, array( 'all', 'unused', 'used', 'quarantined', 'kept' ), true ) ? $status : 'all';
		$max_rows = max( 1, min( 10000, $max_rows ) );
		$header   = array( 'record_type', 'attachment_id', 'title', 'filename', 'status', 'confidence', 'bytes', 'known_references', 'evidence', 'evidence_limited', 'note' );
		self::row( $stream, $header );
		self::row( $stream, array( 'metadata', '', '', '', '', '', '', '', '', '', 'At most ' . $max_rows . ' media rows, 100 pages, 30 seconds and 50 evidence references per item. Filenames only; no server paths. Export is not a recovery backup. Inventory may change while paging.' ) );
		$count    = 0;
		$total    = 0;
		$capped   = false;
		$deadline = microtime( true ) + 30;
		for ( $page = 1; $page <= 100 && $count < $max_rows; ++$page ) {
			$result = Index::query(
				array(
					'status'   => $status,
					'page'     => $page,
					'per_page' => 100,
					'orderby'  => 'date',
					'order'    => 'asc',
				)
			);
			$total  = (int) $result['total'];
			foreach ( $result['items'] as $item ) {
				if ( $count >= $max_rows || microtime( true ) >= $deadline ) {
					$capped = true;
					break 2;
				}
				$detail     = Index::item( (int) $item['id'] );
				$references = array();
				foreach ( array(
					'refs' => 'strong',
					'weak' => 'weak',
				) as $key => $strength ) {
					foreach ( $detail[ $key ] ?? array() as $reference ) {
						$reference['strength'] = $strength;
						$references[]          = $reference;
					}
				}
				$evidence = array();
				foreach ( array_slice( $references, 0, 50 ) as $reference ) {
					$evidence[] = array_intersect_key( $reference, array_flip( array( 'source_type', 'source_id', 'match_type', 'strength' ) ) );
				}
				self::row( $stream, array( 'media', (int) $item['id'], $item['title'], wp_basename( str_replace( '\\', '/', (string) $item['filename'] ) ), $item['status'], $item['confidence'] ?? '', (int) $item['bytes'], (int) $item['refs'], wp_json_encode( $evidence ), count( $references ) >= 50 ? 'yes' : 'no', '' ) );
				++$count;
			}
			if ( $page >= $result['pages'] || ! $result['items'] ) {
				break;
			}
		}
		$capped = $capped || $count < $total;
		self::row(
			$stream,
			array(
				'completion',
				'',
				'',
				'',
				'',
				'',
				'',
				'',
				'',
				'',
				wp_json_encode(
					array(
						'exported'        => $count,
						'inventory_total' => $total,
						'capped'          => $capped,
					)
				),
			)
		);
		return array(
			'exported' => $count,
			'total'    => $total,
			'capped'   => $capped,
		);
	}

	/**
	 * Stream formula-safe, capped operation pages; completion carries a resume cursor.
	 *
	 * @param resource $stream Writable stream.
	 * @param int      $after Exclusive ID.
	 * @param int      $max_rows Maximum 10,000 events.
	 */
	public static function operations( $stream, int $after = 0, int $max_rows = 10000 ): array {
		if ( ! current_user_can( Plugin::capability() ) ) {
			return array(
				'error'    => 'forbidden',
				'exported' => 0,
			);
		}
		self::row( $stream, array( 'record_type', 'event_id', 'recovery_record', 'attachment_id', 'operation', 'result', 'logical_bytes', 'verified_bytes', 'file_count', 'coverage', 'started_utc', 'updated_utc', 'note' ) );
		$report = Savings_Report::status();
		self::row( $stream, array( 'metadata', '', '', '', '', '', '', '', '', '', '', '', wp_json_encode( $report ) ) );
		$deadline = microtime( true ) + 30;
		$count    = 0;
		$next     = max( 0, $after );
		$max_rows = max( 1, min( 10000, $max_rows ) );
		do {
			$page = Savings_Report::history( $next, min( 100, $max_rows - $count ) );
			foreach ( $page['items'] as $row ) {
				self::row( $stream, array( 'operation', $row['id'], $row['record_id'], $row['attachment_id'], $row['operation'], $row['result'], $row['bytes'], $row['verified_bytes'], $row['count'], $row['coverage'], $row['created_at'], $row['updated_at'], '' ) );
				$next = (int) $row['id'];
				++$count;
			}
		} while ( null !== $page['next'] && $count < $max_rows && microtime( true ) < $deadline );
		$result = array(
			'exported' => $count,
			'capped'   => null !== $page['next'],
			'after'    => $next,
			'status'   => $page['status'],
		);
		self::row( $stream, array( 'completion', '', '', '', '', '', '', '', '', '', '', '', wp_json_encode( $result ) ) );
		return $result;
	}

	/**
	 * Quote and encode every cell using the standard CSV writer.
	 *
	 * @param resource $stream Writable stream.
	 * @param array    $cells Cells.
	 */
	private static function row( $stream, array $cells ): void {
		fputcsv( $stream, array_map( array( __CLASS__, 'cell' ), $cells ), ',', '"', '' );
	}
}
