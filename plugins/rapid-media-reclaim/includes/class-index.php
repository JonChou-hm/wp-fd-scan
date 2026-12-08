<?php
/**
 * Read queries over the usage index, for the admin screen and REST API.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Index service. */
final class Index {

	const STATUSES    = array( 'unused', 'used', 'quarantined', 'kept', 'all' );
	const TYPES       = array( 'image', 'video', 'audio', 'document', 'other' );
	const CONFIDENCES = array( 'high', 'medium', 'low' );

	/** Attachments younger than this many seconds get at most medium confidence. */
	const NEW_UPLOAD_SECONDS = DAY_IN_SECONDS;

	/**
	 * Return aggregate library status and storage totals.
	 */
	public static function summary(): array {
		global $wpdb;

		$last = get_option( 'safe_media_cleaner_last_scan', null );
		$base = self::base_sql( array(), false );

		// One pass over the library: status, confidence and size per attachment.
		// Attachments sharing one file (translations) count once, as the lowest ID.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fragments are built internally.
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Current index totals require uncached reads; SQL fragments use internal identifiers, allowlisted filters and integer IDs.
		$rows = $wpdb->get_results(
			"SELECT s.status, s.confidence, COUNT(*) AS items, COALESCE(SUM(s.bytes), 0) AS bytes
			FROM ( SELECT {$base['status']} AS status, {$base['confidence']} AS confidence,
				{$base['bytes']} AS bytes, {$base['shared']} AS is_copy
				{$base['from']} ) s
			WHERE s.is_copy = 0
			GROUP BY s.status, s.confidence",
			ARRAY_A
		);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$counts     = array_fill_keys( array( 'all', 'used', 'unused', 'quarantined', 'kept' ), 0 );
		$bytes      = array(
			'all'         => 0,
			'unused'      => 0,
			'quarantined' => 0,
		);
		$confidence = array_fill_keys( self::CONFIDENCES, 0 );

		foreach ( (array) $rows as $row ) {
			$n                         = (int) $row['items'];
			$b                         = (int) $row['bytes'];
			$counts['all']            += $n;
			$counts[ $row['status'] ] += $n;
			$bytes['all']             += $b;
			if ( 'unused' === $row['status'] ) {
				$bytes['unused']                  += $b;
				$confidence[ $row['confidence'] ] += $n;
			}
		}

		// Quarantined files are no longer in the file map; use the quarantine log.
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current index totals require uncached reads; SQL fragments use internal identifiers, allowlisted filters and integer IDs.
		$bytes['quarantined'] = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COALESCE(SUM(bytes), 0) FROM ' . Installer::table( 'quarantine' ) . " WHERE status = %s AND files <> '[]'", 'quarantined' ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		return array(
			'scanned'                 => self::generation() > 0,
			'storage'                 => Storage::status(),
			'index_pending'           => Deferred_Index::pending(),
			'index_fault'             => (bool) Deferred_Index::fault_token(),
			'recovery_ids'            => Quarantine::orphan_ids( true ),
			'unresolved_recovery_ids' => Quarantine::orphan_ids(),
			'last_scan'               => is_array( $last ) ? self::present_last_scan( $last ) : null,
			'counts'                  => $counts,
			'bytes'                   => $bytes,
			'confidence'              => $confidence,
		);
	}

	/**
	 * Return a filtered page of indexed media.
	 *
	 * @param array $args Args.
	 */
	public static function query( array $args ): array {
		global $wpdb;

		$args = self::normalize_args( $args );
		$base = self::base_sql( $args['ids'], '' !== $args['search'] || 'name' === $args['orderby'] );

		$where = array();
		if ( ! self::generation() && in_array( $args['status'], array( 'unused', 'used' ), true ) ) {
			// Nothing is known about usage before the first scan.
			$where[] = '1 = 0';
		}
		if ( 'all' !== $args['status'] ) {
			$where[] = $wpdb->prepare( 's.status = %s', $args['status'] );
		}
		if ( $args['confidence'] && 'unused' === $args['status'] ) {
			$where[] = $wpdb->prepare( 's.confidence = %s', $args['confidence'] );
		}
		if ( $args['type'] ) {
			$where[] = self::type_sql( $args['type'], 's.mime' );
		}
		if ( '' !== $args['search'] ) {
			$like    = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[] = $wpdb->prepare( '( s.title LIKE %s OR s.file LIKE %s )', $like, $like );
		}
		if ( $args['ids'] ) {
			$where[] = 's.id IN (' . implode( ',', array_map( 'intval', $args['ids'] ) ) . ')';
		} else {
			// Translations that share one file are listed once, as the lowest ID.
			$where[] = 's.is_copy = 0';
		}
		$where_sql = $where ? 'WHERE ' . implode( ' AND ', $where ) : '';

		$order_col = array(
			'size' => 's.bytes',
			'date' => 's.date',
			'name' => 's.file',
		)[ $args['orderby'] ];
		$order     = 'asc' === $args['order'] ? 'ASC' : 'DESC';
		$offset    = (int) min( PHP_INT_MAX, ( $args['page'] - 1 ) * $args['per_page'] );

		$inner = "SELECT p.ID AS id, p.post_title AS title, p.post_mime_type AS mime, p.post_date_gmt AS date,
				{$base['file']} AS file,
				{$base['status']} AS status, {$base['confidence']} AS confidence, {$base['bytes']} AS bytes,
				{$base['shared']} AS is_copy
				{$base['from']}";

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fragments are prepared above.
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM ( {$inner} ) s {$where_sql}" ); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current index totals require uncached reads; SQL fragments use internal identifiers, allowlisted filters and integer IDs.
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current index totals require uncached reads; SQL fragments use internal identifiers, allowlisted filters and integer IDs.
		$rows = $wpdb->get_results(
			"SELECT s.* FROM ( {$inner} ) s {$where_sql}
			ORDER BY {$order_col} {$order}, s.id DESC
			LIMIT {$offset}, {$args['per_page']}",
			ARRAY_A
		);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		// phpcs:enable

		if ( $args['ids_only'] ) {
			return array(
				'ids'   => array_map( 'intval', wp_list_pluck( (array) $rows, 'id' ) ),
				'total' => $total,
				'pages' => (int) ceil( $total / $args['per_page'] ),
			);
		}

		return array(
			'items' => self::present_rows( (array) $rows ),
			'total' => $total,
			'pages' => (int) ceil( $total / $args['per_page'] ),
		);
	}

	/**
	 * Return one indexed media item.
	 *
	 * @param int $id Id.
	 */
	public static function item( int $id ): ?array {
		$post = get_post( $id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return null;
		}

		$result = self::query(
			array(
				'status'   => 'all',
				'ids'      => array( $id ),
				'per_page' => 1,
			)
		);
		if ( empty( $result['items'] ) ) {
			return null;
		}

		$item                  = $result['items'][0];
		$refs                  = self::refs( $id );
		$item['refs']          = $refs['strong'];
		$item['weak']          = $refs['weak'];
		$last                  = get_option( 'safe_media_cleaner_last_scan', null );
		$item['checked']       = \SafeMediaCleaner\Scan\Adapter_Coverage::append( is_array( $last ) ? (array) ( $last['coverage'] ?? array() ) : array(), self::generation() );
		$item['files']         = self::files( $id );
		$item['index_pending'] = Deferred_Index::pending();
		$item['index_fault']   = (bool) Deferred_Index::fault_token();

		return $item;
	}

	/**
	 * Return the number of known references to an attachment.
	 *
	 * @param int $id Id.
	 */
	public static function usage_count( int $id ): int {
		global $wpdb;
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current index totals require uncached reads; SQL fragments use internal identifiers, allowlisted filters and integer IDs.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . Installer::table( 'refs' ) . ' WHERE attachment_id = %d AND generation = %d AND strength = %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$id,
				self::generation(),
				'strong'
			)
		);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Strong usage counts for many attachments at once (Media Library column).
	 *
	 * @param array $ids Ids.
	 */
	public static function usage_counts( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current index totals require uncached reads; SQL fragments use internal identifiers, allowlisted filters and integer IDs.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT attachment_id, COUNT(*) AS n FROM ' . Installer::table( 'refs' ) . ' WHERE generation = %d AND strength = %s AND attachment_id IN (' . implode( ',', $ids ) . ') GROUP BY attachment_id', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				self::generation(),
				'strong'
			),
			ARRAY_A
		);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$counts = array_fill_keys( $ids, 0 );
		foreach ( (array) $rows as $row ) {
			$counts[ (int) $row['attachment_id'] ] = (int) $row['n'];
		}
		return $counts;
	}

	/**
	 * The given IDs plus every attachment that shares a file with one of them
	 * (WPML and Polylang keep one attachment per language for a single file).
	 * Actions apply to a file, so they always include its copies.
	 *
	 * @param array $ids Ids.
	 */
	public static function with_copies( array $ids ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		foreach ( self::copies_of( $ids ) as $siblings ) {
			$ids = array_merge( $ids, $siblings );
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Map of ID => other attachment IDs with the same attached file.
	 *
	 * @param array $ids Ids.
	 */
	private static function copies_of( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$list = implode( ',', $ids );
		if ( self::generation() ) {
			// Indexed lookup through the file map.
			$files = Installer::table( 'files' );
			// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Current index totals require uncached reads; SQL fragments use internal identifiers, allowlisted filters and integer IDs.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT a.attachment_id AS id, b.attachment_id AS copy FROM {$files} a
					JOIN {$files} b ON b.path = a.path AND b.generation = a.generation AND b.kind = 'original' AND b.attachment_id <> a.attachment_id
					WHERE a.generation = %d AND a.kind = 'original' AND a.attachment_id IN ({$list})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers only.
					self::generation()
				),
				ARRAY_A
			);
			// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$map = array();
			foreach ( (array) $rows as $row ) {
				$map[ (int) $row['id'] ][] = (int) $row['copy'];
			}
			return $map;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Current index totals require uncached reads; SQL fragments use internal identifiers, allowlisted filters and integer IDs.
		$rows = $wpdb->get_results(
			"SELECT a.post_id AS id, b.post_id AS copy FROM {$wpdb->postmeta} a
			JOIN {$wpdb->postmeta} b ON b.meta_key = '_wp_attached_file' AND b.meta_value = a.meta_value AND b.post_id <> a.post_id
			JOIN {$wpdb->posts} p ON p.ID = b.post_id AND p.post_type = 'attachment'
			WHERE a.meta_key = '_wp_attached_file' AND a.post_id IN (" . implode( ',', $ids ) . ')', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers only.
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$map = array();
		foreach ( (array) $rows as $row ) {
			$map[ (int) $row['id'] ][] = (int) $row['copy'];
		}
		return $map;
	}

	/**
	 * Only http(s) URLs reach the admin UI, whatever filters returned.
	 *
	 * @param mixed $url URL.
	 */
	private static function safe_url( $url ): ?string {
		if ( ! is_string( $url ) || '' === $url ) {
			return null;
		}
		$clean = esc_url_raw( $url, array( 'http', 'https' ) );
		return '' === $clean ? null : $clean;
	}

	/**
	 * Return the published scan generation.
	 */
	public static function generation(): int {
		return Scan_Runner::current_generation();
	}

	/**
	 * Classify an attachment MIME type.
	 *
	 * @param string $mime Mime.
	 */
	public static function type_of( string $mime ): string {
		$major = strtok( $mime, '/' );
		if ( in_array( $major, array( 'image', 'video', 'audio' ), true ) ) {
			return $major;
		}
		if ( self::is_document( $mime ) ) {
			return 'document';
		}
		return 'other';
	}

	// ------------------------------------------------------------------
	// SQL building blocks.
	// ------------------------------------------------------------------

	/**
	 * FROM clause plus status and confidence expressions for attachments.
	 * Aliases: p (posts), f (attached file), k (keep), q (quarantine),
	 * r (evidence flags), fb (bytes), cp (translation copies).
	 *
	 * Evidence and sizes are aggregated once per query in derived tables rather
	 * than per row, so listing stays fast on large libraries.
	 *
	 * @param array $ids Optional attachment scope, applied before aggregation.
	 * @param bool  $include_file Include filename metadata for search/name ordering.
	 */
	private static function base_sql( array $ids = array(), bool $include_file = true ): array {
		$quarantine_table = Installer::table( 'quarantine' );
		global $wpdb;

		$refs       = Installer::table( 'refs' );
		$files      = Installer::table( 'files' );
		$generation = self::generation();
		$id_list    = implode( ',', array_map( 'absint', $ids ) );
		$scope      = $ids ? ' AND attachment_id IN (' . $id_list . ')' : '';
		$new_after  = gmdate( 'Y-m-d H:i:s', time() - self::NEW_UPLOAD_SECONDS );

		$file_join = $include_file ? "LEFT JOIN {$wpdb->postmeta} f ON f.post_id=p.ID AND f.meta_key='_wp_attached_file'" : '';
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names and internal join fragments only.
		$from = $wpdb->prepare(
			"FROM {$wpdb->posts} p
			{$file_join}
			LEFT JOIN (SELECT DISTINCT post_id,1 AS meta_value FROM {$wpdb->postmeta} WHERE meta_key='_safe_media_cleaner_keep' LIMIT 18446744073709551615) k ON k.post_id=p.ID
			LEFT JOIN ( SELECT attachment_id AS post_id, MAX(id) AS meta_value FROM {$quarantine_table} WHERE status = 'quarantined' {$scope} GROUP BY attachment_id LIMIT 18446744073709551615 ) q ON q.post_id = p.ID
			LEFT JOIN (
				SELECT attachment_id,
					MAX( strength = 'strong' ) AS used,
					MAX( strength = 'weak' AND match_type IN ('id','url') ) AS weak_ref,
					MAX( strength = 'weak' AND match_type = 'filename' ) AS weak_name
				FROM {$refs} WHERE generation = %d {$scope} GROUP BY attachment_id LIMIT 18446744073709551615
			) r ON r.attachment_id = p.ID
			LEFT JOIN ( SELECT attachment_id, SUM(bytes) AS b FROM {$files} WHERE generation = %d {$scope} GROUP BY attachment_id LIMIT 18446744073709551615 ) fb ON fb.attachment_id = p.ID",
			$generation,
			$generation
		);
		// A non-restrictive LIMIT keeps full-library aggregates materialized instead
		// of a lateral aggregate lookup for each attachment on MariaDB. Values remain
		// live per query; no persistent status cache can outlive an evidence mutation.
		$copy_scope = $ids ? ' AND o2.attachment_id IN (' . $id_list . ')' : '';
		// Copies: attachments whose original file also belongs to a lower ID.
		$from .= $wpdb->prepare(
			" LEFT JOIN (
				SELECT DISTINCT o2.attachment_id FROM {$files} o1
				JOIN {$files} o2 ON o2.path = o1.path AND o2.attachment_id > o1.attachment_id AND o2.generation = %d AND o2.kind = 'original'
				WHERE o1.generation = %d AND o1.kind = 'original' {$copy_scope}
				LIMIT 18446744073709551615
			) cp ON cp.attachment_id = p.ID",
			$generation,
			$generation
		);
		// phpcs:enable
		$from .= " WHERE p.post_type = 'attachment' AND p.post_status IN ('inherit','private','publish')";
		if ( $ids ) {
			$from .= ' AND p.ID IN (' . $id_list . ')';
		}

		$status = "CASE
			WHEN q.meta_value IS NOT NULL THEN 'quarantined'
			WHEN k.meta_value IS NOT NULL THEN 'kept'
			WHEN r.used = 1 THEN 'used'
			ELSE 'unused' END";

		// Adapters only add evidence on top of the generic scan, so an adapter that
		// cannot model a value (dynamic tag, unsupported ACF type) is not a coverage gap.
		$confidence = $wpdb->prepare(
			"CASE
			WHEN r.weak_ref = 1 THEN 'low'
			WHEN r.weak_name = 1 OR p.post_date_gmt > %s THEN 'medium'
			ELSE 'high' END",
			$new_after
		);

		if ( Deferred_Index::pending() || Deferred_Index::fault_token() || get_option( 'safe_media_cleaner_adapter_gap_' . $generation . '_database', false ) ) {
			$confidence = "'low'"; }

		// True when a lower-ID attachment has the same original file (a translation copy).
		$shared = '( cp.attachment_id IS NOT NULL )';

		$bytes = 'COALESCE(fb.b, 0)';
		if ( ! $ids && Status_Index::usable( $generation ) ) {
			// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only internal table identifiers; values are prepared.
			$table  = Installer::table( 'status' );
			$from   = $wpdb->prepare(
				"FROM {$wpdb->posts} p
			{$file_join}
			LEFT JOIN (SELECT DISTINCT post_id,1 AS meta_value FROM {$wpdb->postmeta} WHERE meta_key='_safe_media_cleaner_keep' LIMIT 18446744073709551615) k ON k.post_id=p.ID
			LEFT JOIN (SELECT attachment_id AS post_id,MAX(id) AS meta_value FROM {$quarantine_table} WHERE status='quarantined' GROUP BY attachment_id) q ON q.post_id=p.ID
			LEFT JOIN {$table} r ON r.attachment_id=p.ID AND r.generation=%d
			WHERE p.post_type='attachment' AND p.post_status IN ('inherit','private','publish')",
				$generation
			); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Internal identifiers only, generation prepared.
			$bytes  = 'COALESCE(r.bytes,0)';
			$shared = 'COALESCE(r.is_copy,0)';
		}
		return array(
			'file'       => $include_file ? "COALESCE(f.meta_value,'')" : 'NULL',
			'bytes'      => $bytes,
			'from'       => $from,
			'status'     => $status,
			'confidence' => $confidence,
			'shared'     => $shared,
		);
	}

	/**
	 * Build the internal MIME type filter expression.
	 *
	 * @param string $type Type.
	 * @param string $column Column.
	 */
	private static function type_sql( string $type, string $column ): string {
		global $wpdb;
		if ( in_array( $type, array( 'image', 'video', 'audio' ), true ) ) {
			return $wpdb->prepare( "{$column} LIKE %s", $type . '/%' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$docs = self::document_sql( $column );
		if ( 'document' === $type ) {
			return $docs;
		}
		return "( {$column} NOT LIKE 'image/%' AND {$column} NOT LIKE 'video/%' AND {$column} NOT LIKE 'audio/%' AND NOT {$docs} )";
	}

	/**
	 * Build the internal document MIME type expression.
	 *
	 * @param string $column Column.
	 */
	private static function document_sql( string $column ): string {
		return "( {$column} LIKE 'text/%' OR {$column} IN ('application/pdf','application/rtf','application/msword','application/vnd.ms-excel','application/vnd.ms-powerpoint')
			OR {$column} LIKE 'application/vnd.openxmlformats-officedocument.%' OR {$column} LIKE 'application/vnd.oasis.opendocument.%' )";
	}

	/**
	 * Return whether a MIME type belongs to the document group.
	 *
	 * @param string $mime Mime.
	 */
	private static function is_document( string $mime ): bool {
		return 0 === strpos( $mime, 'text/' )
			|| in_array( $mime, array( 'application/pdf', 'application/rtf', 'application/msword', 'application/vnd.ms-excel', 'application/vnd.ms-powerpoint' ), true )
			|| 0 === strpos( $mime, 'application/vnd.openxmlformats-officedocument.' )
			|| 0 === strpos( $mime, 'application/vnd.oasis.opendocument.' );
	}

	// ------------------------------------------------------------------
	// Presentation.
	// ------------------------------------------------------------------

	/**
	 * Normalize args.
	 *
	 * @param array $args Args.
	 */
	private static function normalize_args( array $args ): array {
		$args = wp_parse_args(
			$args,
			array(
				'status'     => 'unused',
				'type'       => '',
				'confidence' => '',
				'search'     => '',
				'orderby'    => 'size',
				'order'      => 'desc',
				'page'       => 1,
				'per_page'   => 60,
				'ids'        => array(),
				'ids_only'   => false,
			)
		);

		return array(
			'status'     => in_array( $args['status'], self::STATUSES, true ) ? $args['status'] : 'unused',
			'type'       => in_array( $args['type'], self::TYPES, true ) ? $args['type'] : '',
			'confidence' => in_array( $args['confidence'], self::CONFIDENCES, true ) ? $args['confidence'] : '',
			'search'     => trim( (string) $args['search'] ),
			'orderby'    => in_array( $args['orderby'], array( 'size', 'date', 'name' ), true ) ? $args['orderby'] : 'size',
			'order'      => 'asc' === strtolower( (string) $args['order'] ) ? 'asc' : 'desc',
			'page'       => max( 1, min( 100000, (int) $args['page'] ) ),
			'per_page'   => max( 1, min( $args['ids_only'] ? 5000 : 100, (int) $args['per_page'] ) ),
			'ids'        => array_values( array_filter( array_map( 'absint', (array) $args['ids'] ) ) ),
			'ids_only'   => (bool) $args['ids_only'],
		);
	}

	/**
	 * Format indexed media rows for the admin API.
	 *
	 * @param array $rows Rows.
	 */
	private static function present_rows( array $rows ): array {
		if ( ! $rows ) {
			return array();
		}

		$ids = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
		_prime_post_caches( $ids, false, true );
		update_meta_cache( 'post', $ids );
		$quarantine = Quarantine::records_for( $ids );
		$counts     = self::ref_counts( $ids );
		$copies     = self::copies_of( $ids );
		$days       = (int) Settings::get()['quarantine_days'];

		$items = array();
		foreach ( $rows as $row ) {
			$id   = (int) $row['id'];
			$mime = (string) $row['mime'];
			$file = (string) ( $row['file'] ?? get_post_meta( $id, '_wp_attached_file', true ) );
			$q    = $quarantine[ $id ] ?? null;

			$thumb = null;
			if ( 'quarantined' === $row['status'] ) {
				$thumb = $q ? Quarantine::preview_url( $id ) : null;
			} elseif ( 0 === strpos( $mime, 'image/' ) ) {
				$src   = wp_get_attachment_image_src( $id, 'medium' );
				$thumb = $src ? $src[0] : null;
			}

			$quarantine_info = null;
			if ( 'quarantined' === $row['status'] && $q ) {
				$age             = max( 0, time() - (int) strtotime( $q['created_at'] . ' UTC' ) );
				$quarantine_info = array(
					'id'                => (int) $q['id'],
					'batch'             => (string) $q['batch'],
					'since'             => gmdate( 'c', (int) strtotime( $q['created_at'] . ' UTC' ) ),
					'days'              => (int) floor( $age / DAY_IN_SECONDS ),
					'purge_ready'       => $age >= $days * DAY_IN_SECONDS,
					'age_wait_complete' => $age >= $days * DAY_IN_SECONDS,
					'observation'       => Quarantine::observation( $id ),
					'hits'              => (int) $q['hits'],
				);
			}

			$items[] = array(
				'id'         => $id,
				'title'      => (string) $row['title'],
				'filename'   => wp_basename( $file ),
				'mime'       => $mime,
				'type'       => self::type_of( $mime ),
				'thumb'      => self::safe_url( $thumb ),
				'url'        => 'quarantined' === $row['status'] ? null : self::safe_url( wp_get_attachment_url( $id ) ),
				'edit_url'   => self::safe_url( get_edit_post_link( $id, 'raw' ) ),
				'date'       => mysql2date( 'c', $row['date'], false ),
				'bytes'      => 'quarantined' === $row['status'] && $q ? (int) $q['bytes'] : (int) $row['bytes'],
				'status'     => (string) $row['status'],
				'confidence' => 'unused' === $row['status'] ? (string) $row['confidence'] : null,
				'refs'       => $counts[ $id ]['strong'] ?? 0,
				'weak'       => $counts[ $id ]['weak'] ?? 0,
				'quarantine' => $quarantine_info,
				'copies'     => $copies[ $id ] ?? array(),
			);
		}
		return $items;
	}

	/**
	 * Load reference counts for indexed attachments.
	 *
	 * @param array $ids Ids.
	 */
	private static function ref_counts( array $ids ): array {
		global $wpdb;
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current index totals require uncached reads; SQL fragments use internal identifiers, allowlisted filters and integer IDs.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT attachment_id, strength, COUNT(*) AS n FROM ' . Installer::table( 'refs' ) . ' WHERE generation = %d AND attachment_id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ') GROUP BY attachment_id, strength', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				self::generation()
			),
			ARRAY_A
		);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ (int) $row['attachment_id'] ][ $row['strength'] ] = (int) $row['n'];
		}
		return $counts;
	}

	/**
	 * Evidence rows for one attachment, split into strong and weak, with labels and links.
	 *
	 * @param int $id Id.
	 */
	private static function refs( int $id ): array {
		global $wpdb;
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current index totals require uncached reads; SQL fragments use internal identifiers, allowlisted filters and integer IDs.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT strength, source_type, source_id, source_key, context, match_type FROM ' . Installer::table( 'refs' ) . ' WHERE attachment_id = %d AND generation = %d ORDER BY source_type, source_id LIMIT 500', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$id,
				self::generation()
			),
			ARRAY_A
		);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		$post_ids = array();
		foreach ( (array) $rows as $row ) {
			if ( in_array( $row['source_type'], array( 'frontend', 'post_content', 'post_excerpt', 'featured_image', 'post_meta', 'builder', 'acf', 'woocommerce' ), true ) && $row['source_id'] ) {
				$post_ids[] = (int) $row['source_id'];
			}
		}
		if ( $post_ids ) {
			_prime_post_caches( array_unique( $post_ids ), false, false );
		}
		$out = array(
			'strong' => array(),
			'weak'   => array(),
		);
		foreach ( (array) $rows as $row ) {
			$out[ 'strong' === $row['strength'] ? 'strong' : 'weak' ][] = self::present_ref( $row );
		}
		return $out;
	}

	/**
	 * Format one reference for the admin API.
	 *
	 * @param array $row Row.
	 */
	private static function present_ref( array $row ): array {
		$type   = (string) $row['source_type'];
		$sid    = (int) $row['source_id'];
		$key    = (string) $row['source_key'];
		$source = array(
			'kind'     => 'other',
			'title'    => $key,
			'subtitle' => '',
			'edit_url' => null,
			'view_url' => null,
			'status'   => null,
		);

		$post_types = array( 'frontend', 'post_content', 'post_excerpt', 'featured_image', 'post_meta', 'builder', 'acf', 'woocommerce' );
		if ( in_array( $type, $post_types, true ) && $sid ) {
			$post = get_post( $sid );
			if ( $post ) {
				$type_object = get_post_type_object( $post->post_type );
				$source      = array(
					'kind'     => 'post',
					'title'    => '' !== $post->post_title ? $post->post_title : sprintf( /* translators: %d: post ID */ __( '(no title) #%d', 'rapid-media-reclaim' ), $post->ID ),
					'subtitle' => $type_object ? $type_object->labels->singular_name : $post->post_type,
					'edit_url' => self::safe_url( get_edit_post_link( $post->ID, 'raw' ) ),
					'view_url' => is_post_type_viewable( $post->post_type ) && 'publish' === $post->post_status ? self::safe_url( get_permalink( $post ) ) : null,
					'status'   => $post->post_status,
				);
			}
		} elseif ( 'term_meta' === $type && $sid ) {
			$term = get_term( $sid );
			if ( $term && ! is_wp_error( $term ) ) {
				$taxonomy = get_taxonomy( $term->taxonomy );
				$source   = array(
					'kind'     => 'term',
					'title'    => $term->name,
					'subtitle' => $taxonomy ? $taxonomy->labels->singular_name : $term->taxonomy,
					'edit_url' => self::safe_url( get_edit_term_link( $term, $term->taxonomy ) ),
					'view_url' => null,
					'status'   => null,
				);
			}
		} elseif ( 'user_meta' === $type && $sid ) {
			$user = get_userdata( $sid );
			if ( $user ) {
				$source = array(
					'kind'     => 'user',
					'title'    => $user->display_name,
					'subtitle' => __( 'User profile', 'rapid-media-reclaim' ),
					'edit_url' => self::safe_url( get_edit_user_link( $user->ID ) ),
					'view_url' => null,
					'status'   => null,
				);
			}
		} elseif ( in_array( $type, array( 'option', 'theme_mod', 'widget', 'site_identity' ), true ) ) {
			$links  = array(
				'theme_mod'     => admin_url( 'customize.php' ),
				'site_identity' => admin_url( 'customize.php' ),
				'widget'        => admin_url( 'widgets.php' ),
			);
			$source = array(
				'kind'     => $type,
				'title'    => $key,
				'subtitle' => array(
					'option'        => __( 'Site setting', 'rapid-media-reclaim' ),
					'theme_mod'     => __( 'Theme setting', 'rapid-media-reclaim' ),
					'widget'        => __( 'Widget', 'rapid-media-reclaim' ),
					'site_identity' => __( 'Site identity', 'rapid-media-reclaim' ),
				)[ $type ],
				'edit_url' => $links[ $type ] ?? null,
				'view_url' => null,
				'status'   => null,
			);
		} elseif ( 'shared_file' === $type && $sid ) {
			$source = array(
				'kind'     => 'media',
				'title'    => get_the_title( $sid ) ? get_the_title( $sid ) : sprintf( /* translators: %d: attachment ID */ __( 'Media #%d', 'rapid-media-reclaim' ), $sid ),
				'subtitle' => __( 'Same file, used elsewhere (for example a translation)', 'rapid-media-reclaim' ),
				'edit_url' => get_edit_post_link( $sid, 'raw' ),
				'view_url' => null,
				'status'   => null,
			);
		} elseif ( 'request_watch' === $type ) {
			$source = array(
				'kind'     => 'request_watch',
				'title'    => __( 'Anonymous browser media error', 'rapid-media-reclaim' ),
				'subtitle' => __( 'Conservative observation; page and visitor details are not stored.', 'rapid-media-reclaim' ),
				'edit_url' => null,
				'view_url' => null,
				'status'   => null,
			);
		} elseif ( 'theme_file' === $type ) {
			$source = array(
				'kind'     => 'theme_file',
				'title'    => $key,
				'subtitle' => __( 'Theme file', 'rapid-media-reclaim' ),
				'edit_url' => null,
				'view_url' => null,
				'status'   => null,
			);
		}

		return array(
			'source_type' => $type,
			'source_id'   => $sid,
			'source_key'  => $key,
			'context'     => (string) $row['context'],
			'match_type'  => (string) $row['match_type'],
			'source'      => $source,
		);
	}

	/**
	 * Return the indexed files for an attachment.
	 *
	 * @param int $id Id.
	 */
	private static function files( int $id ): array {
		global $wpdb;
		// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current index totals require uncached reads; SQL fragments use internal identifiers, allowlisted filters and integer IDs.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT path, kind, size_name, bytes FROM ' . Installer::table( 'files' ) . ' WHERE attachment_id = %d AND generation = %d ORDER BY bytes DESC', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$id,
				self::generation()
			),
			ARRAY_A
		);
		// phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( ! $rows ) {
			// Quarantined (or not yet mapped): fall back to the quarantine log.
			$record = Quarantine::records_for( array( $id ) )[ $id ] ?? null;
			if ( $record ) {
				return array_map(
					static function ( $file ) {
						return array(
							'path'      => (string) $file['from'],
							'kind'      => '',
							'size_name' => '',
							'bytes'     => (int) $file['bytes'],
						);
					},
					(array) json_decode( $record['files'], true )
				);
			}
		}
		return array_map(
			static function ( $row ) {
				return array(
					'path'      => (string) $row['path'],
					'kind'      => (string) $row['kind'],
					'size_name' => (string) $row['size_name'],
					'bytes'     => (int) $row['bytes'],
				);
			},
			(array) $rows
		);
	}

	/**
	 * Format the last scan summary for the admin API.
	 *
	 * @param array $last Last.
	 */
	private static function present_last_scan( array $last ): array {
		return array(
			'finished_at' => ! empty( $last['finished_at'] ) ? gmdate( 'c', (int) $last['finished_at'] ) : null,
			'duration'    => (int) ( $last['duration'] ?? 0 ),
			'coverage'    => \SafeMediaCleaner\Scan\Adapter_Coverage::append( (array) ( $last['coverage'] ?? array() ), self::generation() ),
		);
	}
}
