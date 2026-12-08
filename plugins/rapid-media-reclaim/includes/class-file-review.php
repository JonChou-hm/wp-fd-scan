<?php
/**
 * Current, read-only assessment of one server-selected uploads-audit file.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** Reports evidence blockers and limits; never issues a cleanup approval token. */
final class File_Review {
	/**
	 * Assess one persisted row using fresh raw metadata/content and file identities.
	 *
	 * @param string $token Owned completed uploads audit.
	 * @param int    $row_id Exact saved row ID.
	 * @return array Explicitly non-atomic review snapshot.
	 * @throws \RuntimeException Invalid/stale selection or changing payload.
	 */
	public static function check( string $token, int $row_id ): array {
		$selected = Discovery_Jobs::selected_upload( $token, $row_id );
		$row      = $selected['row'];
		$root     = wp_get_upload_dir()['basedir'];
		$path     = Upload_Audit::resolve( $root, $row['path'] );
		if ( ! $path || ! is_file( $path ) || $row['bytes'] > 16777216 || filesize( $path ) !== $row['bytes'] || filemtime( $path ) !== $row['modified'] ) {
			throw new \RuntimeException( 'file_review_file_changed' ); }
		$identity = File_Recovery_IO::identity( $root, $row['path'] );
		$coverage = File_Reference_Sources::inspect( $row['path'] );
		// Selection/root/generation and bytes must still match after the live reads.
		$current = Discovery_Jobs::selected_upload( $token, $row_id );
		if ( $current !== $selected || ! File_Recovery_IO::matches( $root, $row['path'], $identity ) ) {
			throw new \RuntimeException( 'file_review_file_changed' ); }
		$owned   = $coverage['ownership_match'];
		$status  = $owned ? 'ownership_match' : ( $coverage['hits'] ? 'reference_match' : ( $coverage['complete'] ? 'no_match_in_checked_sources' : 'incomplete' ) );
		$storage = Storage::status();
		return array(
			'path'             => $row['path'],
			'identity'         => $identity,
			'status'           => $status,
			'coverage'         => $coverage,
			'storage'          => $storage,
			'checked_at'       => time(),
			'review_only'      => true,
			'mutation_allowed' => false,
			'snapshot_atomic'  => false,
			'scope'            => 'stored_wordpress_sources_only',
			'limitations'      => array( 'non_atomic_reads', 'themes_and_dynamic_code', 'custom_tables', 'network_options', 'excluded_caches_and_plugin_state', 'external_usage' ),
		);
	}
}
