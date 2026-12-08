<?php
/**
 * JSON export generator — structured records streamed as a JSON array.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds UTF-8 JSON export files from filtered submission rows.
 */
class Sobiforms_Export_Json {

	const CHUNK_SIZE = 100;

	/**
	 * Generate a JSON file for an export job.
	 *
	 * @param array<string, mixed> $job       Hydrated export job row.
	 * @param string               $file_path Absolute destination path.
	 * @return array{row_count: int}|WP_Error
	 */
	public static function generate( $job, $file_path ) {
		$form_id = absint( $job['form_id'] ?? 0 );
		$form    = Sobiforms_Form_Repository::get_by_id( $form_id );
		if ( ! $form ) {
			return new WP_Error( 'sobiforms_export_form', __( 'Form not found.', 'sobi-forms' ) );
		}

		$column_keys = Sobiforms_Export_Jobs::get_column_keys( $job );
		if ( is_array( $column_keys ) && empty( $column_keys ) ) {
			return new WP_Error( 'sobiforms_export_columns', __( 'Select at least one column to export.', 'sobi-forms' ) );
		}

		$filter_args  = Sobiforms_Export_Jobs::get_filter_args( $job );
		$filter_state = Sobiforms_Admin::get_inbox_filter_state( $filter_args );
		$discovery    = Sobiforms_Export_Csv::discover_columns( $form, $filter_state );
		$columns      = Sobiforms_Export_Csv::filter_columns( $discovery['columns'], $column_keys );
		if ( empty( $columns ) ) {
			return new WP_Error( 'sobiforms_export_columns', __( 'Could not determine export columns.', 'sobi-forms' ) );
		}
		$field_cols = self::field_columns_from_discovery( $columns );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$handle = fopen( $file_path, 'wb' );
		if ( ! $handle ) {
			return new WP_Error( 'sobiforms_export_file', __( 'Could not create the export file.', 'sobi-forms' ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fwrite( $handle, "[\n" );

		$row_count = 0;
		$after_id  = 0;
		$first     = true;

		do {
			$chunk = Sobiforms_Submission_Store::get_export_chunk(
				$form_id,
				$filter_state,
				$after_id,
				self::CHUNK_SIZE
			);

			foreach ( $chunk as $row ) {
				$after_id = (int) $row['id'];
				$record   = self::build_record( $row, $form, $field_cols, $column_keys );
				$encoded  = wp_json_encode( $record, JSON_UNESCAPED_UNICODE );
				if ( ! is_string( $encoded ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
					fclose( $handle );
					return new WP_Error( 'sobiforms_export_encode', __( 'Could not encode export data.', 'sobi-forms' ) );
				}

				$prefix = $first ? '' : ",\n";
				$first  = false;
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
				fwrite( $handle, $prefix . $encoded );
				++$row_count;
			}
		} while ( count( $chunk ) === self::CHUNK_SIZE );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fwrite( $handle, "\n]\n" );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $handle );

		return array( 'row_count' => $row_count );
	}

	/**
	 * @param array<int, array<string, mixed>> $columns Column definitions from discover_columns().
	 * @return array<int, array<string, mixed>>
	 */
	private static function field_columns_from_discovery( $columns ) {
		$fields = array();
		foreach ( $columns as $column ) {
			if ( 'field' === ( $column['kind'] ?? '' ) ) {
				$fields[] = $column;
			}
		}
		return $fields;
	}

	/**
	 * @param array<string, mixed>             $row         Hydrated submission.
	 * @param array<string, mixed>             $form        Hydrated form.
	 * @param array<int, array<string, mixed>> $field_cols  Ordered field columns (already filtered).
	 * @param string[]|null                    $column_keys null = all meta; else selected catalog keys.
	 * @return array<string, mixed>
	 */
	private static function build_record( $row, $form, $field_cols, $column_keys = null ) {
		$wanted = null;
		if ( null !== $column_keys && is_array( $column_keys ) ) {
			$wanted = array();
			foreach ( $column_keys as $key ) {
				$key = sanitize_key( (string) $key );
				if ( '' !== $key ) {
					$wanted[ $key ] = true;
				}
			}
		}

		$include = static function ( $key ) use ( $wanted ) {
			return null === $wanted || isset( $wanted[ $key ] );
		};

		$values = is_array( $row['values'] ?? null ) ? $row['values'] : array();
		$fields = array();

		foreach ( $field_cols as $column ) {
			$field_id = (string) ( $column['key'] ?? '' );
			if ( '' === $field_id ) {
				continue;
			}

			$field_def = $column['field'] ?? array( 'id' => $field_id, 'type' => 'text' );
			$item      = $values[ $field_id ] ?? null;

			$fields[ $field_id ] = array(
				'label' => Sobiforms_Form_Repository::strip_linked_text_plain( (string) ( $column['label'] ?? $field_id ) ),
				'type'  => (string) ( $item['type'] ?? ( $field_def['type'] ?? 'text' ) ),
				'value' => self::normalize_field_value( $item, $field_def, $row ),
			);
		}

		$created = (string) ( $row['created_at'] ?? '' );
		$record  = array(
			'submission_id' => (int) ( $row['id'] ?? 0 ),
		);

		if ( $include( 'created_at' ) ) {
			$record['created_at'] = '' !== $created ? mysql2date( 'c', $created, false ) : '';
		}

		$form_obj = array(
			'id' => (int) ( $form['id'] ?? 0 ),
		);
		if ( $include( 'form_title' ) ) {
			$form_obj['title'] = (string) ( $form['title'] ?? '' );
		}
		if ( $include( 'form_slug' ) ) {
			$form_obj['slug'] = (string) ( $form['slug'] ?? '' );
		}
		$record['form'] = $form_obj;

		if ( $include( 'is_read' ) ) {
			$record['is_read'] = ! empty( $row['is_read'] );
		}
		if ( $include( 'is_starred' ) ) {
			$record['is_starred'] = ! empty( $row['is_starred'] );
		}
		if ( $include( 'source_path' ) ) {
			$record['source_path'] = (string) ( $row['source_path'] ?? '' );
		}

		$record['fields'] = $fields;

		return $record;
	}

	/**
	 * @param array<string, mixed>|null $item      Stored field entry.
	 * @param array<string, mixed>      $field_def Field definition.
	 * @param array<string, mixed>      $row       Submission row.
	 * @return mixed|null
	 */
	private static function normalize_field_value( $item, $field_def, $row ) {
		if ( null === $item || ! is_array( $item ) ) {
			return null;
		}

		$type  = (string) ( $item['type'] ?? ( $field_def['type'] ?? 'text' ) );
		$value = $item['value'] ?? null;

		if ( 'file' === $type ) {
			$out = array(
				'original_name' => (string) ( $item['original_name'] ?? '' ),
			);
			if ( ! empty( $item['relative_path'] ) ) {
				$out['download_url'] = self::build_file_download_url( $row, (string) ( $field_def['id'] ?? '' ) );
			}
			return $out;
		}

		if ( 'checkbox' === $type && ! is_array( $value ) ) {
			return (bool) $value;
		}

		if ( is_array( $value ) ) {
			$parts = array();
			foreach ( array_values( $value ) as $part ) {
				$plain = Sobiforms_Form_Repository::strip_linked_text_plain( (string) $part );
				if ( '' !== $plain ) {
					$parts[] = $plain;
				}
			}
			return $parts;
		}

		if ( is_string( $value ) ) {
			return Sobiforms_Form_Repository::strip_linked_text_plain( $value );
		}

		return $value;
	}

	/**
	 * @param array<string, mixed> $row      Submission row.
	 * @param string               $field_id Field id.
	 * @return string
	 */
	private static function build_file_download_url( $row, $field_id ) {
		return Sobiforms_File_Upload::admin_download_url( (int) ( $row['id'] ?? 0 ), $field_id );
	}
}
