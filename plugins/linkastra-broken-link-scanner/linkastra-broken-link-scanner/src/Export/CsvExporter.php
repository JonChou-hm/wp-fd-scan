<?php
/**
 * CSV export of scan results, safe against formula (CSV) injection.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Export;

use Linkastra\BrokenLinkScanner\Admin\Labels;
use Linkastra\BrokenLinkScanner\Reports\ReportRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Streams result rows as RFC 4180 CSV (UTF-8 with BOM).
 *
 * Every cell goes through cell(): values a spreadsheet would treat as a
 * formula are prefixed with an apostrophe, so Excel, LibreOffice and Google
 * Sheets show them as text. Rows come from ReportRepository::results(), the
 * same query as the Results table, read in chunks so memory stays flat.
 */
final class CsvExporter {

	/** Default maximum rows per export (filter: linkastra_bls_export_max_rows). */
	const DEFAULT_MAX_ROWS = 50000;

	/** Rows read per query (ReportRepository caps a page at 500). */
	const CHUNK = 500;

	/** UTF-8 byte order mark (lets Excel detect the encoding). */
	const BOM = "\xEF\xBB\xBF";

	/**
	 * Characters that make a spreadsheet treat a cell as a formula or command
	 * (ASCII and their full-width forms, which some spreadsheets normalise).
	 */
	const TRIGGERS = array( '=', '+', '-', '@', "\t", "\r", "\n", '＝', '＋', '－', '＠' );

	/**
	 * Reports.
	 *
	 * @var ReportRepository
	 */
	private $reports;

	/**
	 * Constructor.
	 *
	 * @param ReportRepository|null $reports Reports.
	 */
	public function __construct( $reports = null ) {
		$this->reports = $reports ? $reports : new ReportRepository();
	}

	/**
	 * Neutralise one cell value.
	 *
	 * Leading whitespace and control characters are looked through, because
	 * spreadsheets ignore them when deciding whether a cell is a formula.
	 * Control characters (other than tab/newline inside the text) are removed.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function cell( $value ) {
		if ( null === $value || is_bool( $value ) ) {
			$value = $value ? '1' : '';
		}

		$text = (string) $value;

		// Drop NUL and other C0 controls except tab, LF, CR (kept as data, quoted by fputcsv).
		$text = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text );

		if ( '' === $text ) {
			return '';
		}

		// Pure numbers (IDs, HTTP codes, counts) are safe and stay numeric, including negatives like "-1".
		if ( preg_match( '/^-?\d+(\.\d+)?$/', $text ) ) {
			return $text;
		}

		$trimmed = ltrim( $text, " \t\r\n\x0B\xC2\xA0" );
		$first   = '' === $trimmed ? $text : $trimmed;

		foreach ( self::TRIGGERS as $trigger ) {
			if ( 0 === strpos( $text, $trigger ) || 0 === strpos( $first, $trigger ) ) {
				return "'" . $text;
			}
		}

		return $text;
	}

	/**
	 * Header row (translated).
	 *
	 * @return string[]
	 */
	public static function headers() {
		return array(
			__( 'Post ID', 'linkastra-broken-link-scanner' ),
			__( 'Post title', 'linkastra-broken-link-scanner' ),
			__( 'Content type', 'linkastra-broken-link-scanner' ),
			__( 'Post URL', 'linkastra-broken-link-scanner' ),
			__( 'Link URL', 'linkastra-broken-link-scanner' ),
			__( 'Status', 'linkastra-broken-link-scanner' ),
			__( 'Status code', 'linkastra-broken-link-scanner' ),
			__( 'Reason', 'linkastra-broken-link-scanner' ),
			__( 'Final URL', 'linkastra-broken-link-scanner' ),
			__( 'Anchor text', 'linkastra-broken-link-scanner' ),
			__( 'Found in', 'linkastra-broken-link-scanner' ),
			__( 'Occurrences', 'linkastra-broken-link-scanner' ),
			__( 'Checked at', 'linkastra-broken-link-scanner' ),
		);
	}

	/**
	 * Maximum rows per export.
	 *
	 * @return int
	 */
	public static function max_rows() {
		/**
		 * Filters the maximum number of rows in one CSV export.
		 *
		 * @param int $max Default 50000.
		 */
		return max( 1, (int) apply_filters( 'linkastra_bls_export_max_rows', self::DEFAULT_MAX_ROWS ) );
	}

	/**
	 * Download file name, e.g. linkastra-broken-links-20261130-1851.csv (site time).
	 *
	 * @param string $tab      Status tab exported.
	 * @param bool   $selected Rows picked by hand (bulk "Export selected").
	 * @return string
	 */
	public static function filename( $tab = 'all', $selected = false ) {
		$part = in_array( $tab, ReportRepository::TABS, true ) && 'all' !== $tab ? str_replace( '_', '-', $tab ) : 'all';
		$part = $selected ? 'selected' : $part;

		return 'linkastra-links-' . $part . '-' . wp_date( 'Ymd-Hi' ) . '.csv';
	}

	/**
	 * Write the CSV to a stream.
	 *
	 * @param resource $out  Writable stream (php://output for downloads).
	 * @param array    $args Filters for ReportRepository::results() (job_id required).
	 * @param int|null $max  Row cap (null = max_rows()).
	 * @return array{rows:int, truncated:bool, failed:bool}
	 */
	public function write( $out, array $args, $max = null ) {
		global $wpdb;

		$max    = null === $max ? self::max_rows() : max( 1, (int) $max );
		$count  = 0;
		$total  = 0;
		$failed = false;

		// Database error text must never end up inside the file.
		$suppressed = $wpdb->suppress_errors( true );
		$shown      = $wpdb->hide_errors();

		fwrite( $out, self::BOM ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_fwrite -- Writes to the HTTP response stream (php://output) or a caller's stream, not the file system.
		$this->put( $out, self::headers() );

		for ( $page = 1; $count < $max; $page++ ) {
			$result = $this->reports->results(
				array_merge(
					$args,
					array(
						'per_page' => self::CHUNK,
						'page'     => $page,
					)
				)
			);

			if ( '' !== (string) $wpdb->last_error ) {
				$failed = true;
				break;
			}

			if ( 1 === $page ) {
				$total = (int) $result['total'];
			}

			$rows = array_slice( $result['rows'], 0, $max - $count );

			if ( array() === $rows ) {
				break;
			}

			$posts = array_unique( array_map( 'intval', wp_list_pluck( $rows, 'post_id' ) ) );
			if ( $posts && function_exists( '_prime_post_caches' ) ) {
				_prime_post_caches( $posts, false, false );
			}

			foreach ( $rows as $row ) {
				$this->put( $out, $this->row( $row ) );
				++$count;
			}

			if ( count( $result['rows'] ) < self::CHUNK ) {
				break;
			}

			// Keep memory flat on long exports.
			if ( function_exists( 'wp_cache_flush_runtime' ) && function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		}//end for

		$truncated = $failed || $total > $count;

		if ( $failed ) {
			// Generic text only: database details never go into the file.
			$this->put( $out, array( __( 'The export stopped early because of a server problem. Please try again.', 'linkastra-broken-link-scanner' ) ) );
		} elseif ( $truncated ) {
			$this->put(
				$out,
				array(
					/* translators: 1: rows exported, 2: rows available. */
					sprintf( __( 'Export limited to %1$s of %2$s rows. Narrow the filters or use WP-CLI for the rest.', 'linkastra-broken-link-scanner' ), number_format_i18n( $count ), number_format_i18n( $total ) ),
				)
			);
		}

		$wpdb->suppress_errors( $suppressed );
		if ( $shown ) {
			$wpdb->show_errors();
		}

		return array(
			'rows'      => $count,
			'truncated' => $truncated,
			'failed'    => $failed,
		);
	}

	/**
	 * One CSV row for a result row.
	 *
	 * @param object $row Row from ReportRepository::results().
	 * @return array
	 */
	public function row( $row ) {
		$post      = get_post( (int) $row->post_id );
		$type      = $post ? get_post_type_object( $post->post_type ) : null;
		$status    = (int) $row->ignored ? 'ignored' : (string) $row->status;
		$checked   = ! empty( $row->last_checked_at ) ? wp_date( 'Y-m-d H:i:s', strtotime( $row->last_checked_at . ' UTC' ) ) : '';
		$permalink = $post && 'elementor_library' !== $post->post_type ? get_permalink( $post ) : '';

		return array(
			(int) $row->post_id,
			$post ? wp_strip_all_tags( (string) $post->post_title ) : '',
			$type ? $type->labels->singular_name : ( $post ? $post->post_type : '' ),
			$permalink ? $permalink : '',
			(string) $row->url,
			Labels::status( $status ),
			(int) $row->http_code ? (int) $row->http_code : '',
			Labels::reason( (string) $row->error_code ),
			(string) $row->final_url,
			(string) $row->anchor_text,
			Labels::source( (string) $row->source ),
			(int) $row->occurrences,
			$checked,
		);
	}

	/**
	 * Write one row with every cell neutralised and RFC 4180 quoting.
	 *
	 * @param resource $out   Stream.
	 * @param array    $cells Cells.
	 * @return void
	 */
	private function put( $out, array $cells ) {
		fputcsv( $out, array_map( array( __CLASS__, 'cell' ), $cells ), ',', '"', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv, WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_fputcsv -- Writes to the HTTP response stream (php://output) or a caller's stream, not the file system.
	}
}
