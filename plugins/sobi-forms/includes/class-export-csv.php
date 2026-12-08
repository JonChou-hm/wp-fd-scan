<?php
/**
 * CSV export generator — column discovery and chunked row flattening.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds UTF-8 CSV files from filtered submission rows.
 */
class Sobiforms_Export_Csv {

	const CHUNK_SIZE = 100;

	/**
	 * Generate a CSV file for an export job.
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

		$filter_args   = Sobiforms_Export_Jobs::get_filter_args( $job );
		$filter_state  = Sobiforms_Admin::get_inbox_filter_state( $filter_args );
		$discovery     = self::discover_columns( $form, $filter_state );
		$columns       = self::filter_columns( $discovery['columns'], $column_keys );
		$orphan_labels = $discovery['orphan_labels'];

		if ( empty( $columns ) ) {
			return new WP_Error( 'sobiforms_export_columns', __( 'Could not determine export columns.', 'sobi-forms' ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$handle = fopen( $file_path, 'wb' );
		if ( ! $handle ) {
			return new WP_Error( 'sobiforms_export_file', __( 'Could not create the export file.', 'sobi-forms' ) );
		}

		// UTF-8 BOM for Excel.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		fwrite( $handle, "\xEF\xBB\xBF" );

		$header = array();
		foreach ( $columns as $column ) {
			$header[] = $column['label'];
		}
		fputcsv( $handle, $header );

		$row_count = 0;
		$after_id  = 0;

		do {
			$chunk = Sobiforms_Submission_Store::get_export_chunk(
				$form_id,
				$filter_state,
				$after_id,
				self::CHUNK_SIZE
			);

			foreach ( $chunk as $row ) {
				$after_id = (int) $row['id'];
				fputcsv( $handle, self::flatten_row( $row, $form, $columns, $orphan_labels ) );
				++$row_count;
			}
		} while ( count( $chunk ) === self::CHUNK_SIZE );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $handle );

		return array( 'row_count' => $row_count );
	}

	/**
	 * System meta columns shared by discovery and the Settings picker.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_meta_columns() {
		return array(
			array(
				'kind'  => 'meta',
				'key'   => 'created_at',
				'label' => __( 'Date submitted', 'sobi-forms' ),
			),
			array(
				'kind'  => 'meta',
				'key'   => 'form_title',
				'label' => __( 'Form title', 'sobi-forms' ),
			),
			array(
				'kind'  => 'meta',
				'key'   => 'form_slug',
				'label' => __( 'Form slug', 'sobi-forms' ),
			),
			array(
				'kind'  => 'meta',
				'key'   => 'is_read',
				'label' => __( 'Read status', 'sobi-forms' ),
			),
			array(
				'kind'  => 'meta',
				'key'   => 'is_starred',
				'label' => __( 'Starred status', 'sobi-forms' ),
			),
			array(
				'kind'  => 'meta',
				'key'   => 'source_path',
				'label' => __( 'Source page', 'sobi-forms' ),
			),
		);
	}

	/**
	 * Pickable columns for Settings → Exports (meta + current schema; no orphans).
	 *
	 * @param array<string, mixed> $form Hydrated form.
	 * @return array<int, array{key:string,label:string,kind:string}>
	 */
	public static function get_pickable_columns( $form ) {
		$columns = self::get_meta_columns();
		$seen    = array();
		foreach ( $columns as $col ) {
			$seen[ $col['key'] ] = true;
		}

		$fields = isset( $form['fields'] ) && is_array( $form['fields'] ) ? $form['fields'] : array();
		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$type = $field['type'] ?? '';
			if ( Sobiforms_Form_Repository::is_layout_field( $type ) ) {
				continue;
			}

			$field_id = sanitize_key( (string) ( $field['id'] ?? '' ) );
			if ( '' === $field_id || isset( $seen[ $field_id ] ) ) {
				continue;
			}

			$seen[ $field_id ] = true;
			$columns[]         = array(
				'kind'  => 'field',
				'key'   => $field_id,
				'label' => Sobiforms_Form_Repository::strip_linked_text_plain( (string) ( $field['label'] ?? $field_id ) ),
			);
		}

		return $columns;
	}

	/**
	 * Keep discovered columns that are in the selection, preserving discovery order.
	 *
	 * @param array<int, array<string, mixed>> $discovered Discovered columns.
	 * @param string[]|null                    $selected   null = passthrough; else selected keys.
	 * @return array<int, array<string, mixed>>
	 */
	public static function filter_columns( $discovered, $selected ) {
		if ( null === $selected ) {
			return $discovered;
		}

		if ( ! is_array( $selected ) || empty( $selected ) ) {
			return array();
		}

		$wanted = array();
		foreach ( $selected as $key ) {
			$key = sanitize_key( (string) $key );
			if ( '' !== $key ) {
				$wanted[ $key ] = true;
			}
		}

		if ( empty( $wanted ) ) {
			return array();
		}

		$out = array();
		foreach ( $discovered as $col ) {
			if ( ! is_array( $col ) || ! isset( $col['key'] ) ) {
				continue;
			}
			$key = sanitize_key( (string) $col['key'] );
			if ( isset( $wanted[ $key ] ) ) {
				$out[] = $col;
			}
		}

		return $out;
	}

	/**
	 * Union schema columns with keys found in submission data.
	 *
	 * @param array<string, mixed> $form         Hydrated form.
	 * @param array<string, mixed> $filter_state Normalized inbox filters.
	 * @return array{columns: array<int, array<string, mixed>>, orphan_labels: array<string, string>}
	 */
	public static function discover_columns( $form, $filter_state ) {
		$form_id       = (int) $form['id'];
		$schema_ids    = array();
		$columns       = self::get_meta_columns();
		$orphan_keys   = array();
		$orphan_labels = array();

		$fields = isset( $form['fields'] ) && is_array( $form['fields'] ) ? $form['fields'] : array();
		foreach ( $fields as $field ) {
			$type = $field['type'] ?? '';
			if ( Sobiforms_Form_Repository::is_layout_field( $type ) ) {
				continue;
			}

			$field_id = sanitize_key( (string) ( $field['id'] ?? '' ) );
			if ( '' === $field_id ) {
				continue;
			}

			$schema_ids[ $field_id ] = true;
			$columns[]               = array(
				'kind'  => 'field',
				'key'   => $field_id,
				'label' => Sobiforms_Form_Repository::strip_linked_text_plain( (string) ( $field['label'] ?? $field_id ) ),
				'field' => $field,
			);
		}

		$after_id = 0;
		do {
			$chunk = Sobiforms_Submission_Store::get_export_chunk(
				$form_id,
				$filter_state,
				$after_id,
				self::CHUNK_SIZE
			);

			foreach ( $chunk as $row ) {
				$after_id = (int) $row['id'];
				$values   = $row['values'] ?? array();
				if ( ! is_array( $values ) ) {
					continue;
				}

				foreach ( $values as $field_id => $item ) {
					$field_id = sanitize_key( (string) $field_id );
					if ( '' === $field_id || isset( $schema_ids[ $field_id ] ) ) {
						continue;
					}

					if ( ! isset( $orphan_keys[ $field_id ] ) ) {
						$orphan_keys[ $field_id ]   = true;
						$orphan_labels[ $field_id ] = Sobiforms_Form_Repository::strip_linked_text_plain(
							(string) ( $item['label'] ?? $field_id )
						);
					}
				}
			}
		} while ( count( $chunk ) === self::CHUNK_SIZE );

		$orphan_ids = array_keys( $orphan_keys );
		sort( $orphan_ids, SORT_STRING );

		foreach ( $orphan_ids as $field_id ) {
			$columns[] = array(
				'kind'  => 'field',
				'key'   => $field_id,
				'label' => $orphan_labels[ $field_id ] ?? $field_id,
				'field' => array(
					'id'   => $field_id,
					'type' => 'text',
				),
			);
		}

		return array(
			'columns'       => $columns,
			'orphan_labels' => $orphan_labels,
		);
	}

	/**
	 * @param array<string, mixed>             $row           Hydrated submission.
	 * @param array<string, mixed>             $form          Hydrated form.
	 * @param array<int, array<string, mixed>> $columns       Column definitions.
	 * @param array<string, string>            $orphan_labels Labels for removed fields.
	 * @return string[]
	 */
	private static function flatten_row( $row, $form, $columns, $orphan_labels ) {
		$line   = array();
		$values = is_array( $row['values'] ?? null ) ? $row['values'] : array();

		foreach ( $columns as $column ) {
			if ( 'meta' === ( $column['kind'] ?? '' ) ) {
				$line[] = self::format_meta_cell( $column['key'], $row, $form );
				continue;
			}

			$field_id = (string) ( $column['key'] ?? '' );
			$item     = $values[ $field_id ] ?? null;
			$field    = $column['field'] ?? array( 'id' => $field_id, 'type' => 'text' );

			if ( null === $item ) {
				$line[] = '';
				continue;
			}

			$line[] = self::format_field_cell( $item, $field, $row );
		}

		return $line;
	}

	/**
	 * @param string               $key  Meta column key.
	 * @param array<string, mixed> $row  Submission row.
	 * @param array<string, mixed> $form Form row.
	 * @return string
	 */
	private static function format_meta_cell( $key, $row, $form ) {
		switch ( $key ) {
			case 'created_at':
				$created = (string) ( $row['created_at'] ?? '' );
				if ( '' === $created ) {
					return '';
				}
				return mysql2date( 'Y-m-d H:i:s', $created, false );

			case 'form_title':
				return (string) ( $form['title'] ?? '' );

			case 'form_slug':
				return (string) ( $form['slug'] ?? '' );

			case 'is_read':
				return ! empty( $row['is_read'] )
					? __( 'Read', 'sobi-forms' )
					: __( 'Unread', 'sobi-forms' );

			case 'is_starred':
				return ! empty( $row['is_starred'] )
					? __( 'Starred', 'sobi-forms' )
					: __( 'Not starred', 'sobi-forms' );

			case 'source_path':
				return (string) ( $row['source_path'] ?? '' );

			default:
				return '';
		}
	}

	/**
	 * @param array<string, mixed> $item Field value entry from submission JSON.
	 * @param array<string, mixed> $field Field definition (schema or orphan stub).
	 * @param array<string, mixed> $row   Full submission row (for file URLs).
	 * @return string
	 */
	private static function format_field_cell( $item, $field, $row ) {
		$type  = (string) ( $item['type'] ?? ( $field['type'] ?? 'text' ) );
		$value = $item['value'] ?? '';

		if ( 'file' === $type ) {
			if ( ! empty( $item['relative_path'] ) ) {
				return self::build_file_download_url( $row, (string) ( $field['id'] ?? '' ) );
			}
			return (string) ( $item['original_name'] ?? '' );
		}

		if ( is_array( $value ) ) {
			$parts = array();
			foreach ( array_values( $value ) as $part ) {
				$plain = Sobiforms_Form_Repository::strip_linked_text_plain( (string) $part );
				if ( '' !== $plain ) {
					$parts[] = $plain;
				}
			}
			$encoded = wp_json_encode( $parts );
			return is_string( $encoded ) ? $encoded : '';
		}

		if ( 'checkbox' === $type && ! is_array( $value ) ) {
			return $value ? __( 'Checked', 'sobi-forms' ) : __( 'Unchecked', 'sobi-forms' );
		}

		return Sobiforms_Form_Repository::strip_linked_text_plain( (string) $value );
	}

	/**
	 * @param array<string, mixed> $row      Submission row.
	 * @param string             $field_id Field id.
	 * @return string
	 */
	private static function build_file_download_url( $row, $field_id ) {
		return Sobiforms_File_Upload::admin_download_url( (int) ( $row['id'] ?? 0 ), $field_id );
	}
}
