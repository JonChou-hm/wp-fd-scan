<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Download Sample Template" on the Import Names page.
 *
 * Builds the file fresh on every request rather than shipping a static
 * one, so the columns can never drift out of sync with what the
 * importer actually expects (both read from
 * WPNED_Export::get_columns()).
 */
class WPNED_Import_Samples {

	private static $instance = null;

	const ACTION = 'wpned_import_sample';

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_download' ) );
	}

	/**
	 * A handful of realistic example rows, in WPNED_Export::get_columns() order,
	 * deliberately demonstrating: a comma-separated spellings/root cell, a name with no gender/origin
	 * (showing those columns are optional), and non-Latin text (showing the format is UTF-8 safe).
	 *
	 * @return array<int, array<string,string>>
	 */
	public static function sample_rows() {
		return array(
			array(
				'name'            => 'Welat',
				'gender'          => 'Boy',
				'origin'          => 'Kurdish',
				'meaning'         => 'Homeland, country',
				'pronunciation'   => 'weh-LAHT',
				'spellings'       => 'Welat, Welaat',
				'root'            => 'Wel',
				'popularity_rank' => '42',
				'description'     => 'A name expressing love of one\'s homeland, common across Kurdish-speaking regions.',
			),
			array(
				'name'            => 'Hêvî',
				'gender'          => 'Girl',
				'origin'          => 'Kurdish',
				'meaning'         => 'Hope',
				'pronunciation'   => 'heh-VEE',
				'spellings'       => 'Hevi, Hêvî',
				'root'            => 'Hêv',
				'popularity_rank' => '17',
				'description'     => '',
			),
			array(
				'name'            => 'Aadya',
				'gender'          => 'Girl',
				'origin'          => 'Sanskrit',
				'meaning'         => 'First power',
				'pronunciation'   => '',
				'spellings'       => '',
				'root'            => 'Adi, Shakti',
				'popularity_rank' => '',
				'description'     => '',
			),
			array(
				'name'            => 'Roj',
				'gender'          => '',
				'origin'          => 'Kurdish',
				'meaning'         => 'Sun, day',
				'pronunciation'   => '',
				'spellings'       => 'Roj, Rojh',
				'root'            => 'Roj',
				'popularity_rank' => '',
				'description'     => '',
			),
			array(
				'name'            => 'Sana',
				'gender'          => 'Girl',
				'origin'          => 'Arabic',
				'meaning'         => 'Brilliance, radiance',
				'pronunciation'   => 'SAH-nah',
				'spellings'       => '',
				'root'            => '',
				'popularity_rank' => '128',
				'description'     => '',
			),
		);
	}

	public static function columns() {
		return class_exists( 'WPNED_Export' )
			? WPNED_Export::get_columns()
			: array( 'name', 'gender', 'origin', 'meaning', 'pronunciation', 'spellings', 'root', 'popularity_rank', 'description' );
	}

	/**
	 * Writes the sample CSV (with a UTF-8 BOM, so Excel opens non-Latin text correctly) to an
	 * open stream: php://temp when building a string, php://output for the download itself.
	 *
	 * @param resource $out A writable stream.
	 */
	private static function write_csv( $out ) {
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- writes to an in-memory or output stream, not a file on disk.
		fputcsv( $out, self::columns() );
		foreach ( self::sample_rows() as $row ) {
			$line = array();
			foreach ( self::columns() as $col ) {
				$line[] = $row[ $col ] ?? '';
			}
			fputcsv( $out, $line );
		}
	}

	/** @return string CSV text (with a UTF-8 BOM, so Excel opens non-Latin text correctly). */
	public static function build_csv() {
		$out = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- an in-memory stream, not a file on disk.
		self::write_csv( $out );
		rewind( $out );
		$csv = stream_get_contents( $out );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- closes the stream opened above.
		return $csv;
	}

	/** @return array[] The sample rows as ordered objects, one per row, in column order. */
	private static function json_rows() {
		$rows = array();
		foreach ( self::sample_rows() as $row ) {
			$ordered = array();
			foreach ( self::columns() as $col ) {
				$ordered[ $col ] = $row[ $col ] ?? '';
			}
			$rows[] = $ordered;
		}
		return $rows;
	}

	/**
	 * Only ever the fixed demo rows above - never site or user data. Default JSON escaping plus the HEX
	 * flags, so no markup character appears raw and non-Latin text is written as \uXXXX escapes, which any
	 * JSON reader (including this plugin's importer) turns back into the same characters.
	 */
	const JSON_FLAGS = JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP;

	/** @return string JSON text: an array of objects, one per sample row, in column order. */
	public static function build_json() {
		return wp_json_encode( self::json_rows(), self::JSON_FLAGS );
	}

	/**
	 * A minimal, valid single-sheet .xlsx file (a zip of a handful of small XML parts - the same
	 * format the importer's own XLSX reader already understands). Cells use inline strings, so no
	 * shared-strings table is needed for a file this small.
	 *
	 * @return string|false Raw .xlsx bytes, or false if the zip extension is unavailable.
	 */
	public static function build_xlsx() {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return false;
		}

		$rows = array_merge( array( self::columns() ), array_map(
			function ( $row ) {
				$line = array();
				foreach ( self::columns() as $col ) {
					$line[] = (string) ( $row[ $col ] ?? '' );
				}
				return $line;
			},
			self::sample_rows()
		) );

		$sheet_xml  = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
		$sheet_xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
		foreach ( $rows as $r => $row ) {
			$sheet_xml .= '<row r="' . ( $r + 1 ) . '">';
			foreach ( $row as $c => $value ) {
				$ref        = self::column_index_to_letters( $c ) . ( $r + 1 );
				$sheet_xml .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . self::esc_xml_text( $value ) . '</t></is></c>';
			}
			$sheet_xml .= '</row>';
		}
		$sheet_xml .= '</sheetData></worksheet>';

		$content_types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
			. '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
			. '</Types>';

		$root_rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
			. '</Relationships>';

		$workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<sheets><sheet name="Names" sheetId="1" r:id="rId1"/></sheets>'
			. '</workbook>';

		$workbook_rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
			. '</Relationships>';

		$tmp = wp_tempnam( 'wpned-sample.xlsx' );
		$zip = new ZipArchive();
		if ( true !== $zip->open( $tmp, ZipArchive::OVERWRITE ) ) {
			return false;
		}
		$zip->addFromString( '[Content_Types].xml', $content_types );
		$zip->addFromString( '_rels/.rels', $root_rels );
		$zip->addFromString( 'xl/workbook.xml', $workbook );
		$zip->addFromString( 'xl/_rels/workbook.xml.rels', $workbook_rels );
		$zip->addFromString( 'xl/worksheets/sheet1.xml', $sheet_xml );
		$zip->close();

		$bytes = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents
		wp_delete_file( $tmp );
		return false === $bytes ? false : $bytes;
	}

	/** 0-based column index -> spreadsheet letters (0 -> A, 25 -> Z, 26 -> AA...). */
	public static function column_index_to_letters( $index ) {
		$index  = max( 0, (int) $index );
		$letters = '';
		do {
			$letters = chr( 65 + ( $index % 26 ) ) . $letters;
			$index   = intdiv( $index, 26 ) - 1;
		} while ( $index >= 0 );
		return $letters;
	}

	/**
	 * @param string $format 'csv', 'xlsx', or 'json'.
	 * @return string The nonce'd admin-post.php download URL for that format.
	 */
	public static function download_url( $format ) {
		return wp_nonce_url(
			add_query_arg(
				array( 'action' => self::ACTION, 'format' => $format ),
				admin_url( 'admin-post.php' )
			),
			self::ACTION
		);
	}

	public function handle_download() {
		if ( ! current_user_can( WPNED_Importer::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'estasoft-name-catalog' ) );
		}
		check_admin_referer( self::ACTION );

		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : 'csv';

		switch ( $format ) {
			case 'json':
				nocache_headers();
				header( 'X-Content-Type-Options: nosniff' );
				header( 'Content-Type: application/json; charset=utf-8' );
				header( 'Content-Disposition: attachment; filename="wpned-sample.json"' );
				echo wp_json_encode( self::json_rows(), self::JSON_FLAGS );
				exit;

			case 'xlsx':
				$bytes = self::build_xlsx();
				if ( false === $bytes ) {
					wp_die( esc_html__( 'The PHP zip extension is required to generate an .xlsx file on this server. Try the CSV or JSON sample instead.', 'estasoft-name-catalog' ) );
				}
				nocache_headers();
				header( 'X-Content-Type-Options: nosniff' );
				header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
				header( 'Content-Disposition: attachment; filename="wpned-sample.xlsx"' );
				header( 'Content-Length: ' . strlen( $bytes ) );
				$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the php://output stream is the download itself, not a file on disk.
				fwrite( $out, $bytes ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- writes to the php://output stream, which is the download itself.
				fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- closes the stream opened above.
				exit;

			default:
				nocache_headers();
				header( 'X-Content-Type-Options: nosniff' );
				header( 'Content-Type: text/csv; charset=utf-8' );
				header( 'Content-Disposition: attachment; filename="wpned-sample.csv"' );
				$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- the php://output stream is the download itself, not a file on disk.
				self::write_csv( $out );
				fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- closes the stream opened above.
				exit;
		}
	}

	/**
	 * Escapes text for use inside XML element content (not an attribute): the five characters
	 * XML itself requires escaped, nothing more, so accented and non-Latin text passes through untouched.
	 *
	 * Kept as a method rather than a global function so it can't collide with a same-named
	 * helper another plugin or theme might declare.
	 *
	 * @param string $text
	 * @return string
	 */
	private static function esc_xml_text( $text ) {
		return str_replace(
			array( '&', '<', '>', '"', "'" ),
			array( '&amp;', '&lt;', '&gt;', '&quot;', '&apos;' ),
			(string) $text
		);
	}
}
