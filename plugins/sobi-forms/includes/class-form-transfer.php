<?php
/**
 * Form definition JSON export / import (structure only).
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Cross-site form schema transfer (title + fields). Not submission export.
 */
class Sobiforms_Form_Transfer {

	/**
	 * Payload schema version. Bump when the export shape changes incompatibly.
	 */
	const SCHEMA_VERSION = 1;

	/**
	 * Max upload size for an import file (512 KiB).
	 */
	const MAX_IMPORT_BYTES = 524288;

	/**
	 * Build an export payload from a form ID.
	 *
	 * @param int $form_id Form ID.
	 * @return array{schema_version:int,plugin_version:string,title:string,fields:array}|WP_Error
	 */
	public static function export_payload( $form_id ) {
		$form = Sobiforms_Form_Repository::get_by_id( absint( $form_id ) );
		if ( ! $form ) {
			return new WP_Error(
				'sobiforms_export_not_found',
				__( 'Form not found.', 'sobi-forms' )
			);
		}

		return self::build_payload( $form );
	}

	/**
	 * Build export array from a decoded form row.
	 *
	 * @param array $form Form row (must include title + fields).
	 * @return array{schema_version:int,plugin_version:string,title:string,fields:array}
	 */
	public static function build_payload( array $form ) {
		$fields = isset( $form['fields'] ) && is_array( $form['fields'] ) ? $form['fields'] : array();

		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'plugin_version' => defined( 'SOBIFORMS_VERSION' ) ? (string) SOBIFORMS_VERSION : '',
			'title'          => isset( $form['title'] ) ? (string) $form['title'] : '',
			'fields'         => $fields,
		);
	}

	/**
	 * Download filename from form slug (white-label safe — no product prefix).
	 *
	 * @param string $slug Form slug.
	 * @return string
	 */
	public static function download_filename( $slug ) {
		$slug = sanitize_title( (string) $slug );
		if ( '' === $slug ) {
			$slug = 'form';
		}

		return $slug . '.json';
	}

	/**
	 * Validate and sanitize an import payload array.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return array{title:string,fields:array}|WP_Error
	 */
	public static function parse_payload( $data ) {
		if ( ! is_array( $data ) ) {
			return new WP_Error(
				'sobiforms_import_invalid',
				__( 'Invalid form file.', 'sobi-forms' )
			);
		}

		$version = isset( $data['schema_version'] ) ? absint( $data['schema_version'] ) : 0;
		if ( $version < 1 || $version > self::SCHEMA_VERSION ) {
			return new WP_Error(
				'sobiforms_import_version',
				__( 'This form file uses an unsupported schema version.', 'sobi-forms' )
			);
		}

		if ( ! array_key_exists( 'fields', $data ) || ! is_array( $data['fields'] ) ) {
			return new WP_Error(
				'sobiforms_import_fields',
				__( 'This form file is missing a fields list.', 'sobi-forms' )
			);
		}

		$fields = Sobiforms_Form_Repository::sanitize_fields_schema( $data['fields'] );
		if ( false === $fields ) {
			return new WP_Error(
				'sobiforms_import_fields',
				__( 'This form file contains invalid fields.', 'sobi-forms' )
			);
		}

		$title = Sobiforms_Form_Repository::normalize_form_title( $data['title'] ?? '' );

		return array(
			'title'  => $title,
			'fields' => $fields,
		);
	}

	/**
	 * Ensure the import title is unique on this site.
	 *
	 * @param string        $title  Desired title.
	 * @param callable|null $exists Optional `fn( string $title ): bool` (defaults to DB lookup).
	 * @return string
	 */
	public static function unique_import_title( $title, $exists = null ) {
		$title = Sobiforms_Form_Repository::normalize_form_title( $title );
		if ( ! is_callable( $exists ) ) {
			$exists = array( 'Sobiforms_Form_Repository', 'title_exists' );
		}

		if ( ! call_user_func( $exists, $title ) ) {
			return $title;
		}

		$suffix = ' ' . __( '(Imported)', 'sobi-forms' );
		$base   = $title . $suffix;
		if ( ! call_user_func( $exists, $base ) ) {
			return $base;
		}

		$n = 2;
		while ( call_user_func( $exists, $base . ' ' . $n ) ) {
			++$n;
		}

		return $base . ' ' . $n;
	}

	/**
	 * Create a new form from an import payload.
	 *
	 * @param mixed $data Decoded JSON array.
	 * @return int|WP_Error New form ID or error.
	 */
	public static function import_payload( $data ) {
		$parsed = self::parse_payload( $data );
		if ( is_wp_error( $parsed ) ) {
			return $parsed;
		}

		$title = self::unique_import_title( $parsed['title'] );

		$id = Sobiforms_Form_Repository::create(
			array(
				'title'           => $title,
				'fields'          => $parsed['fields'],
				'recipient_email' => Sobiforms_Form_Repository::default_creator_recipient_email(),
			)
		);

		if ( ! $id ) {
			return new WP_Error(
				'sobiforms_import_create',
				__( 'Could not import this form.', 'sobi-forms' )
			);
		}

		return (int) $id;
	}

	/**
	 * Create a form from a JSON string.
	 *
	 * @param string $json Raw JSON.
	 * @return int|WP_Error
	 */
	public static function import_from_json( $json ) {
		if ( ! is_string( $json ) || '' === trim( $json ) ) {
			return new WP_Error(
				'sobiforms_import_invalid',
				__( 'Invalid form file.', 'sobi-forms' )
			);
		}

		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			return new WP_Error(
				'sobiforms_import_invalid',
				__( 'Invalid form file.', 'sobi-forms' )
			);
		}

		return self::import_payload( $data );
	}
}
