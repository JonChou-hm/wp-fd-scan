<?php
/**
 * CSV Exporter
 *
 * Exports form submissions to CSV format.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Forms\Submissions\Export;

use MobiusStudio\SweipeWidgets\Forms\Submissions\SubmissionsManager;

/**
 * Class CsvExporter
 *
 * Handles CSV export of submissions.
 */
class CsvExporter {

	/**
	 * Submissions manager.
	 *
	 * @var SubmissionsManager
	 */
	private SubmissionsManager $manager;

	/**
	 * Constructor.
	 *
	 * @param SubmissionsManager $manager Submissions manager.
	 */
	public function __construct( SubmissionsManager $manager ) {
		$this->manager = $manager;
	}

	/**
	 * Export submissions to CSV.
	 *
	 * @param array $args Query arguments.
	 * @return void
	 */
	public function export( array $args = array() ): void {
		$submissions = $this->manager->get_all( $args );

		if ( empty( $submissions ) ) {
			wp_die( esc_html__( 'No submissions to export.', 'sweipe-widgets-for-elementor' ) );
		}

		// Get all submissions with values.
		$data = array();
		foreach ( $submissions as $submission ) {
			$full_submission = $this->manager->get( (int) $submission['id'] );
			if ( $full_submission ) {
				$data[] = $this->manager->format_submission( $full_submission );
			}
		}

		if ( empty( $data ) ) {
			wp_die( esc_html__( 'No submissions to export.', 'sweipe-widgets-for-elementor' ) );
		}

		// Collect all field IDs.
		$field_columns = $this->collect_field_columns( $data );

		// Generate filename.
		$filename = $this->generate_filename( $args );

		// Send headers.
		$this->send_headers( $filename );

		// Open output stream.
		$output = fopen( 'php://output', 'w' );

		// Add UTF-8 BOM for Excel compatibility.
		fwrite( $output, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- php://output, not the filesystem.

		// Write header row.
		$headers = $this->get_headers( $field_columns );
		fputcsv( $output, $headers, ',', '"', '\\' );

		// Write data rows.
		foreach ( $data as $submission ) {
			$row = $this->format_row( $submission, $field_columns );
			fputcsv( $output, $row, ',', '"', '\\'  );
		}

		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- php://output, not the filesystem.
		exit;
	}

	/**
	 * Collect all field columns from submissions.
	 *
	 * @param array $data Formatted submissions.
	 * @return array Field columns (id => label).
	 */
	private function collect_field_columns( array $data ): array {
		$columns = array();

		foreach ( $data as $submission ) {
			if ( isset( $submission['fields'] ) && is_array( $submission['fields'] ) ) {
				foreach ( $submission['fields'] as $field_id => $field ) {
					if ( ! isset( $columns[ $field_id ] ) ) {
						$columns[ $field_id ] = $field['label'] ?: $field_id;
					}
				}
			}
		}

		return $columns;
	}

	/**
	 * Generate filename.
	 *
	 * @param array $args Query arguments.
	 * @return string
	 */
	private function generate_filename( array $args ): string {
		$parts = array( 'sweipe-form-submissions' );

		if ( ! empty( $args['form_id'] ) ) {
			$parts[] = sanitize_file_name( $args['form_id'] );
		}

		$parts[] = gmdate( 'Y-m-d' );

		return implode( '-', $parts ) . '.csv';
	}

	/**
	 * Send HTTP headers for CSV download.
	 *
	 * @param string $filename Filename.
	 * @return void
	 */
	private function send_headers( string $filename ): void {
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );
	}

	/**
	 * Get CSV header row.
	 *
	 * @param array $field_columns Field columns.
	 * @return array
	 */
	private function get_headers( array $field_columns ): array {
		$headers = array(
			__( 'ID', 'sweipe-widgets-for-elementor' ),
			__( 'Form', 'sweipe-widgets-for-elementor' ),
			__( 'Date', 'sweipe-widgets-for-elementor' ),
			__( 'Status', 'sweipe-widgets-for-elementor' ),
		);

		foreach ( $field_columns as $label ) {
			$headers[] = $label;
		}

		$headers[] = __( 'IP Address', 'sweipe-widgets-for-elementor' );
		$headers[] = __( 'Page URL', 'sweipe-widgets-for-elementor' );
		$headers[] = __( 'User', 'sweipe-widgets-for-elementor' );

		return array_map( array( $this, 'escape_cell' ), $headers );
	}

	/**
	 * Format submission row for CSV.
	 *
	 * @param array $submission Formatted submission.
	 * @param array $field_columns Field columns.
	 * @return array
	 */
	private function format_row( array $submission, array $field_columns ): array {
		$row = array(
			$submission['id'],
			$submission['form_name'],
			$submission['created_at'],
			$submission['status'],
		);

		// Add field values.
		foreach ( array_keys( $field_columns ) as $field_id ) {
			if ( isset( $submission['fields'][ $field_id ] ) ) {
				$value = $submission['fields'][ $field_id ]['value'];
				$row[] = $this->format_value( $value );
			} else {
				$row[] = '';
			}
		}

		// Add meta data.
		$row[] = $submission['user_ip'];
		$row[] = $submission['page_url'];
		$row[] = $submission['user_name'];

		return array_map( array( $this, 'escape_cell' ), $row );
	}

	/**
	 * Keep a cell from being read as a formula.
	 *
	 * Excel, LibreOffice and Google Sheets evaluate a cell that starts with =, +, -, @, a tab
	 * or a carriage return, and nearly every cell here is something a visitor typed (or, like
	 * the page URL, a header their browser sent). A leading single quote makes the spreadsheet
	 * show the text as text. The cost: a phone number such as +44… or a negative number
	 * exports with that quote in front of it.
	 *
	 * @param mixed $cell Cell value.
	 * @return mixed
	 */
	private function escape_cell( $cell ) {
		if ( ! is_string( $cell ) || '' === $cell ) {
			return $cell;
		}

		return in_array( $cell[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ? "'" . $cell : $cell;
	}

	/**
	 * Format field value for CSV.
	 *
	 * @param mixed $value Field value.
	 * @return string
	 */
	private function format_value( $value ): string {
		if ( is_array( $value ) ) {
			return implode( ', ', $value );
		}

		if ( is_bool( $value ) ) {
			return $value ? 'Yes' : 'No';
		}

		return (string) $value;
	}
}
