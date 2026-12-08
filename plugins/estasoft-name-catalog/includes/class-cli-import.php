<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `wp wpned import <file> [--batch-size=<n>]`
 *
 * A command-line counterpart to the browser-based importer, meant for
 * the one-time job of loading a full 500,000-row dataset. Unlike the
 * browser importer (which must work in small AJAX batches to survive
 * a web request's timeout), a WP-CLI command has no such limit, so
 * this reads straight through the whole file in one pass with a
 * progress bar - simpler and faster for a single big load, while the
 * browser importer stays the right tool for smaller, everyday additions.
 *
 * Deliberately reuses WPNED_Importer's own normalization
 * (CSV/JSON/XLSX -> one internal CSV format) and row-import logic
 * (WPNED_Importer::import_row()) rather than re-implementing
 * either - so a name imported via WP-CLI is sanitized, validated, and
 * inserted in exactly the same way as one imported through the
 * browser, and a future bug fix to that shared logic fixes both paths
 * at once instead of needing to be applied twice.
 */
class WPNED_CLI_Import {

	const FLUSH_EVERY = 500;

	/**
	 * Imports names from a CSV, JSON, or Excel (.xlsx) file.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Path to the CSV, JSON, or .xlsx file to import.
	 *
	 * [--batch-size=<number>]
	 * : How many rows to process between progress bar updates. Purely
	 * cosmetic - does not change what gets imported. Default: 500.
	 *
	 * [--update]
	 * : Update existing published names (matched by exact title)
	 * instead of always creating a new one. Anything not matched is
	 * still created as new. Use this to correct data in bulk: export,
	 * fix in a spreadsheet, then re-import with this flag.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wpned import names.csv
	 *     wp wpned import names.xlsx --batch-size=1000
	 *     wp wpned import corrected-names.csv --update
	 *
	 * @param array $args
	 * @param array $assoc_args
	 */
	public function __invoke( $args, $assoc_args ) {
		$file_path   = $args[0] ?? '';
		$update_mode = ! empty( $assoc_args['update'] );

		if ( '' === $file_path || ! file_exists( $file_path ) ) {
			WP_CLI::error( 'File not found: ' . $file_path );
			return;
		}

		$ext = strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'csv', 'json', 'xlsx' ), true ) ) {
			WP_CLI::error( 'Unsupported file type. Please provide a .csv, .json, or .xlsx file.' );
			return;
		}

		$csv_path = self::normalize_to_csv( $file_path, $ext );
		if ( ! $csv_path ) {
			return; // normalize_to_csv() already called WP_CLI::error()
		}

		$header = WPNED_Importer::read_header( $csv_path );
		if ( ! $header || ! WPNED_Importer::header_has_name_column( $header ) ) {
			WP_CLI::error( 'The file must include a "name" column.' );
			self::cleanup_temp_file( $csv_path, $file_path );
			return;
		}

		$total = WPNED_Importer::count_data_rows( $csv_path );
		if ( 0 === $total ) {
			WP_CLI::warning( 'The file has no data rows - nothing to import.' );
			self::cleanup_temp_file( $csv_path, $file_path );
			return;
		}

		WP_CLI::log(
			sprintf(
				'Importing %d rows from %s%s...',
				$total,
				basename( $file_path ),
				$update_mode ? ' (update mode: matching existing names by title)' : ''
			)
		);

		$progress = WP_CLI\Utils\make_progress_bar( 'Importing names', $total );

		$handle = fopen( $csv_path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- reads the CSV given to WP-CLI one line at a time; WP_Filesystem has no streaming reader.
		fgetcsv( $handle ); // skip the header row we already read above

		$created   = 0;
		$updated   = 0;
		$skipped   = 0;
		$processed = 0;

		while ( false !== ( $row = fgetcsv( $handle ) ) ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			$processed++;

			if ( ! WPNED_Importer::is_blank_row( $row ) ) {
				$mapped = WPNED_Importer::map_row( $header, $row );
				$result = WPNED_Importer::import_row( $mapped, $update_mode );

				if ( 'created' === $result ) {
					$created++;
				} elseif ( 'updated' === $result ) {
					$updated++;
				} else {
					$skipped++;
				}
			}

			$progress->tick();

			// Periodically release WordPress's runtime object cache so
			// memory doesn't climb unbounded across a very large import.
			if ( 0 === $processed % self::FLUSH_EVERY ) {
				if ( function_exists( 'wp_cache_flush_runtime' ) ) {
					wp_cache_flush_runtime();
				} elseif ( function_exists( 'wp_cache_flush' ) ) {
					wp_cache_flush();
				}
			}
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- closes the stream opened above.
		$progress->finish();

		self::cleanup_temp_file( $csv_path, $file_path );

		WP_CLI::success( sprintf( 'Done: %d names created, %d updated, %d rows skipped.', $created, $updated, $skipped ) );
	}

	/**
	 * Normalizes the given file to a plain CSV, reusing
	 * WPNED_Importer's own format-specific readers. Returns
	 * the CSV path, or false (after printing a WP_CLI error) on failure.
	 *
	 * @param string $file_path
	 * @param string $ext
	 * @return string|false
	 */
	private static function normalize_to_csv( $file_path, $ext ) {
		if ( 'csv' === $ext ) {
			return $file_path;
		}

		$csv_path = $file_path . '.wpned-normalized.csv';

		try {
			if ( 'json' === $ext ) {
				WPNED_Importer::normalize_json_to_csv( $file_path, $csv_path );
			} else {
				WPNED_Importer::normalize_xlsx_to_csv( $file_path, $csv_path );
			}
		} catch ( Exception $e ) {
			WP_CLI::error( $e->getMessage() );
			return false;
		}

		return $csv_path;
	}

	/**
	 * Removes the temporary normalized CSV, but only if we created one
	 * (i.e. the original file wasn't already a CSV).
	 *
	 * @param string $csv_path
	 * @param string $original_path
	 */
	private static function cleanup_temp_file( $csv_path, $original_path ) {
		if ( $csv_path !== $original_path && file_exists( $csv_path ) ) {
			wp_delete_file( $csv_path );
		}
	}
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command( 'wpned import', 'WPNED_CLI_Import' );
}
