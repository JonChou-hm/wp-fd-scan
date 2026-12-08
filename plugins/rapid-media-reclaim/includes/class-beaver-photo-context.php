<?php
/**
 * Bounded canonical attachment context for Beaver's cached photo records.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** Fresh API output is approved together with guarded database dependencies. */
final class Beaver_Photo_Context {
	const FIELDS = array( 'post_author', 'post_date', 'post_date_gmt', 'post_content', 'post_title', 'post_excerpt', 'post_status', 'post_name', 'post_modified', 'post_modified_gmt', 'post_parent', 'guid', 'menu_order', 'post_type', 'post_mime_type' );

	/**
	 * Capture one canonical photo and its exact official API cache representation.
	 *
	 * @param int $id Canonical attachment.
	 * @return array Context and validated cache.
	 * @throws \RuntimeException Missing API, unsupported value or changing inputs.
	 */
	public static function capture( int $id ): array {
		if ( ! defined( 'FL_BUILDER_VERSION' ) || '2.11.1.2' !== FL_BUILDER_VERSION || ! is_callable( array( 'FLBuilderPhoto', 'get_attachment_data' ) ) ) {
			throw new \RuntimeException( 'beaver_photo_api_unqualified' );
		}
		$before = self::database( $id );
		// Core's photo API reads these metadata values through maybe_unserialize().
		// Reject objects or ambiguous storage before letting core hydrate any value.
		foreach ( array( '_wp_attachment_metadata', '_wp_attached_file', '_wp_attachment_image_alt' ) as $key ) {
			$source = Merge::source( $id, $key );
			if ( 'merge_source_missing' === $source['issue'] && '_wp_attachment_image_alt' === $key ) {
				continue;
			}
			if ( $source['issue'] || ( '_wp_attachment_metadata' === $key ? ! is_array( $source['value'] ) : ! is_string( $source['value'] ) ) ) {
				throw new \RuntimeException( 'beaver_photo_metadata_unsupported' );
			}
		}
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		$data = \FLBuilderPhoto::get_attachment_data( $id );
		Beaver_Codec::arrays( array( 'cache' => $data ) );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Official API output is immediately decoded with all classes disabled and strict budgets.
		$data = Beaver_Codec::decode( serialize( array( 'cache' => $data ) ) )['cache'];
		if ( ! is_object( $data ) || 'stdClass' !== get_class( $data ) || (int) ( $data->id ?? 0 ) !== $id || 'image' !== ( $data->type ?? '' ) ) {
			throw new \RuntimeException( 'beaver_photo_cache_unsupported' );
		}
		if ( self::database( $id ) !== $before ) {
			throw new \RuntimeException( 'beaver_photo_context_changed' );
		}
		$snapshot = Beaver_Codec::snapshot( array( 'cache' => $data ) );
		return array(
			'context' => array(
				'version'  => 1,
				'id'       => $id,
				'database' => $before,
				'cache'    => $snapshot['sha256'],
			),
			'data'    => $data,
		);
	}

	/**
	 * Hash bounded raw dependencies without hydrating attachment metadata.
	 *
	 * @param int $id Attachment ID.
	 * @throws \RuntimeException Unreadable or excessive attachment metadata.
	 */
	private static function database( int $id ): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Core identifiers and fixed allowlisted columns; IDs prepared. No metadata is unserialized.
		$columns = implode( ',', self::FIELDS );
		$size    = implode(
			'+',
			array_map(
				static function ( $field ) {
					return 'OCTET_LENGTH(' . $field . ')';
				},
				self::FIELDS
			)
		);
		$post    = $wpdb->get_row( $wpdb->prepare( "SELECT {$columns} FROM {$wpdb->posts} WHERE ID=%d AND post_type='attachment' AND ({$size})<=262144", $id ), ARRAY_A ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Size expression and selected columns are composed exclusively from the fixed FIELDS allowlist; attachment ID is prepared.
		if ( $wpdb->last_error || ! is_array( $post ) ) {
			throw new \RuntimeException( 'beaver_photo_context_unreadable' );
		}
		foreach ( $post as &$value ) {
			$value = hash( 'sha256', (string) $value );
		}
		unset( $value );
		$budget = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS rows_count,COALESCE(SUM(OCTET_LENGTH(meta_value)+OCTET_LENGTH(meta_key)),0) AS bytes FROM {$wpdb->postmeta} WHERE post_id=%d AND BINARY meta_key<>%s", $id, Merge::GUARD ), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $budget ) || (int) $budget['rows_count'] > 128 || (int) $budget['bytes'] > 2097152 ) {
			throw new \RuntimeException( 'beaver_photo_context_budget' );
		}
		$meta = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id,meta_key,SHA2(meta_value,256) AS fingerprint FROM {$wpdb->postmeta} WHERE post_id=%d AND BINARY meta_key<>%s ORDER BY meta_id LIMIT 129", $id, Merge::GUARD ), ARRAY_A );
		if ( $wpdb->last_error || ! is_array( $meta ) || count( $meta ) !== (int) $budget['rows_count'] ) {
			throw new \RuntimeException( 'beaver_photo_context_unreadable' );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array(
			'post' => $post,
			'meta' => $meta,
		);
	}

	/**
	 * Validate the journal contract; require live canonical data only for apply.
	 *
	 * @param array $write Journaled source.
	 * @param bool  $live Whether a new forward write needs current API/database data.
	 * @throws \RuntimeException Changed context or invalid representation.
	 */
	public static function verify( array $write, bool $live = true ): void {
		if ( 'beaver:3' !== ( $write['writer'] ?? '' ) ) {
			return;
		}
		$contexts = $write['beaver_photo_context'] ?? null;
		if ( ! is_array( $contexts ) || ! $contexts || count( $contexts ) > 10 ) {
			throw new \RuntimeException( 'beaver_photo_context_missing' );
		}
		foreach ( $contexts as $context ) {
			if ( ! is_array( $context ) || 1 !== ( $context['version'] ?? null ) || ! is_int( $context['id'] ?? null ) || $context['id'] < 1 || ! is_array( $context['database'] ?? null ) || ! is_array( $context['database']['post'] ?? null ) || ! is_array( $context['database']['meta'] ?? null ) || count( $context['database']['meta'] ) > 128 || ! is_string( $context['cache'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $context['cache'] ) ) {
				throw new \RuntimeException( 'beaver_photo_context_missing' );
			}
			if ( $live && self::capture( $context['id'] )['context'] !== $context ) {
				throw new \RuntimeException( 'beaver_photo_context_changed' );
			}
		}
	}

	/**
	 * Fence attachment row and metadata changes in the source CAS statement.
	 *
	 * @param array $write Already verified source write.
	 * @return string Prepared SQL predicates only.
	 */
	public static function sql_guard( array $write ): string {
		if ( 'beaver:3' !== ( $write['writer'] ?? '' ) ) {
			return '';
		}
		global $wpdb;
		$sql = '';
		foreach ( $write['beaver_photo_context'] as $context ) {
			$id    = $context['id'];
			$where = $wpdb->prepare( 'ID=%d', $id );
			foreach ( self::FIELDS as $field ) {
				$where .= $wpdb->prepare( " AND SHA2({$field},256)=%s", $context['database']['post'][ $field ] ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed allowlisted core post column.
			}
			$sql .= " AND EXISTS(SELECT 1 FROM {$wpdb->posts} WHERE {$where})";
			$sql .= $wpdb->prepare( " AND %d=(SELECT COUNT(*) FROM (SELECT post_id,meta_key FROM {$wpdb->postmeta}) AS smc_photo_count WHERE post_id=%d AND BINARY meta_key<>%s)", count( $context['database']['meta'] ), $id, Merge::GUARD );
			foreach ( $context['database']['meta'] as $row ) {
				$sql .= $wpdb->prepare( " AND EXISTS(SELECT 1 FROM (SELECT meta_id,post_id,meta_key,meta_value FROM {$wpdb->postmeta}) AS smc_photo_meta WHERE meta_id=%d AND post_id=%d AND BINARY meta_key=%s AND SHA2(meta_value,256)=%s)", $row['meta_id'], $id, $row['meta_key'], $row['fingerprint'] );
			}
		}
		return $sql;
	}
}
