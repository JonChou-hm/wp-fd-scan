<?php
/**
 * Column format maps for wpdb write helpers.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Authoritative type map for every writable column.
 *
 * `$wpdb->insert()`, `->update()`, `->delete()` and `->replace()` accept an optional
 * `$format` argument. Omitting it makes wpdb infer `%s` for everything, which is the
 * footgun in the write helpers: an integer column silently receives a quoted string,
 * and a caller typo produces a column that is written but never matched. Passing the
 * format explicitly removes the inference.
 *
 * This class is also the column allowlist. Anything not named here cannot be written,
 * which is what stops a caller from smuggling an arbitrary key into `$data`.
 */
final class ColumnFormats {

	/**
	 * Column to printf-style format, keyed by unprefixed table name.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const MAP = array(
		Schema::TABLE_CONNECTIONS => array(
			'id'                => '%d',
			'external_id'       => '%s',
			'label'             => '%s',
			'environment'       => '%s',
			'key_source'        => '%s',
			'key_fingerprint'   => '%s',
			'instance_url'      => '%s',
			'api_version'       => '%s',
			'auth_flow'         => '%s',
			'client_id'         => '%s',
			'client_secret_enc' => '%s',
			'access_token_enc'  => '%s',
			'refresh_token_enc' => '%s',
			'token_expires_at'  => '%s',
			'org_id'            => '%s',
			'notify_email'      => '%s',
			'app_type'          => '%s',
			'status'            => '%s',
			'last_verified_at'  => '%s',
			'created_at'        => '%s',
			'updated_at'        => '%s',
		),
		Schema::TABLE_FEEDS       => array(
			'id'                     => '%d',
			'external_id'            => '%s',
			'name'                   => '%s',
			'source'                 => '%s',
			'source_form_id'         => '%s',
			'connection_external_id' => '%s',
			'transport'              => '%s',
			'sobject'                => '%s',
			'org_id'                 => '%s',
			'mapping'                => '%s',
			'conditions'             => '%s',
			'options'                => '%s',
			'is_active'              => '%d',
			'created_at'             => '%s',
			'updated_at'             => '%s',
		),
		Schema::TABLE_SUBMISSIONS => array(
			'id'                   => '%d',
			'uuid'                 => '%s',
			'feed_id'              => '%d',
			'status'               => '%s',
			'attempts'             => '%d',
			'next_attempt_at'      => '%s',
			'payload_enc'          => '%s',
			'response'             => '%s',
			'sf_record_id'         => '%s',
			'error_code'           => '%s',
			'error_message'        => '%s',
			'idempotency_key'      => '%s',
			'subject_hash'         => '%s',
			'subject_label_enc'    => '%s',
			'identity_key_version' => '%d',
			'created_at'           => '%s',
			'updated_at'           => '%s',
			'completed_at'         => '%s',
		),
		Schema::TABLE_LOGS        => array(
			'id'            => '%d',
			'submission_id' => '%d',
			'level'         => '%s',
			'message'       => '%s',
			'context'       => '%s',
			'created_at'    => '%s',
		),
	);

	/**
	 * Formats for a data or where array, in the array's own key order.
	 *
	 * Unknown columns fall back to `%s` rather than throwing, because a repository is
	 * not the place to fatal. They are still a bug: the posture check and the column
	 * allowlist exist to catch them before they ship.
	 *
	 * @param string               $table Unprefixed table name, a Schema::TABLE_* constant.
	 * @param array<string, mixed> $data  Column values about to be written.
	 * @return array<int, string> Formats, positionally matching the data array.
	 */
	public static function for_columns( string $table, array $data ): array {
		$map     = self::MAP[ $table ] ?? array();
		$formats = array();

		foreach ( array_keys( $data ) as $column ) {
			$formats[] = $map[ $column ] ?? '%s';
		}

		return $formats;
	}

	/**
	 * Placeholder for one column, for use in a prepared statement.
	 *
	 * Bound values get the placeholder their column's type calls for, so an integer
	 * column is compared as an integer rather than as a quoted string.
	 *
	 * @param string $table  Unprefixed table name.
	 * @param string $column Column name.
	 * @return string `%d` or `%s`.
	 */
	public static function placeholder( string $table, string $column ): string {
		return self::MAP[ $table ][ $column ] ?? '%s';
	}

	/**
	 * Whether a column may be written on a table.
	 *
	 * @param string $table  Unprefixed table name.
	 * @param string $column Column name.
	 * @return bool
	 */
	public static function is_known( string $table, string $column ): bool {
		return isset( self::MAP[ $table ][ $column ] );
	}

	/**
	 * Every writable column of a table, for use as an identifier allowlist.
	 *
	 * @param string $table Unprefixed table name.
	 * @return array<int, string>
	 */
	public static function columns( string $table ): array {
		return array_keys( self::MAP[ $table ] ?? array() );
	}
}
