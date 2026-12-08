<?php
namespace Academy\Classes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


class ExportBase {
	public function array_to_xml( $data, &$xml ) {
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				$subNode = $xml->addChild( $key );
				$this->array_to_xml( $value, $subNode );
			} else {
				$xml->addChild( $key, htmlspecialchars( $value ) );
			}
		}
	}

	public function flatten_array( $data, $prefix = '' ) {
		if ( ! is_iterable( $data ) ) {
			return [];
		}
		$result = array();
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				$result = array_merge( $result, $this->flatten_array( $value, $prefix . $key . '_' ) );
			} else {
				$result[ $prefix . $key ] = $value;
			}
		}
		return $result;
	}

	/**
	 * Neutralise spreadsheet formula injection: a text cell starting with
	 * = + - @ (or a tab / carriage return) is prefixed with a single quote so
	 * Excel/Sheets treat it as text. Numbers and non-strings are untouched.
	 *
	 * @param mixed $value Cell value.
	 * @return mixed
	 */
	public static function csv_safe_cell( $value ) {
		if ( is_string( $value ) && '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $value ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Undo csv_safe_cell() when an exported file is imported back, so a title
	 * such as "-Intro" does not come back as "'-Intro".
	 *
	 * @param mixed $value Cell value read from a CSV file.
	 * @return mixed
	 */
	public static function csv_restore_cell( $value ) {
		if ( is_string( $value ) && isset( $value[1] ) && "'" === $value[0] && self::csv_safe_cell( substr( $value, 1 ) ) === $value ) {
			return substr( $value, 1 );
		}
		return $value;
	}

	public function write_nested_csv( $rows, $fp ) {
		foreach ( $rows as $row ) {
			$flattenRow = array_map( array( __CLASS__, 'csv_safe_cell' ), $this->flatten_array( $row ) );
			fputcsv( $fp, $flattenRow, ',', '"', '\\' ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_fputcsv -- writes to php://output (download stream), not the filesystem
		}
	}

	/**
	 * Builds the same CSV this class streams to the browser, but returns it
	 * as a string instead — for callers (like the Settings Log REST API)
	 * that need to hand the CSV back inside a JSON response rather than as
	 * a direct file download.
	 *
	 * @param array $data         Rows to write; the first row's keys form the header.
	 * @param bool  $allow_header Whether to write the header row.
	 * @param bool  $utf8_bom     Whether to start the file with a UTF-8 BOM.
	 * @return string
	 */
	public function array_to_csv_string( $data, $allow_header = true, $utf8_bom = false ) {
		$f = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- in-memory stream

		if ( $utf8_bom ) {
			fwrite( $f, "\xEF\xBB\xBF" ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- in-memory stream
		}

		// Write the CSV header row
		if ( $allow_header && ! empty( $data ) ) {
			$headerRow = array_keys( $this->flatten_array( $data[0] ) );
			fputcsv( $f, $headerRow, ',', '"', '\\' ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_fputcsv -- in-memory stream
		}

		$this->write_nested_csv( $data, $f );

		rewind( $f );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_stream_get_contents
		$csv = stream_get_contents( $f );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fclose, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- in-memory stream
		fclose( $f );

		return $csv;
	}

	public function array_to_csv_download( $data, $filename = 'export.csv', $allow_header = true, $utf8_bom = false ) {
		header( 'Content-Type: application/csv' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '";' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo $this->array_to_csv_string( $data, $allow_header, $utf8_bom );
	}
}
