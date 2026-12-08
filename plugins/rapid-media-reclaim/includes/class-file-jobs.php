<?php
/**
 * Owner-bound public standalone recovery inventory without private paths.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;
/** Durability is independent of browser state and scan generations. */
final class File_Jobs {
	/**
	 * Present a manifest without private payload paths or storage roots.
	 *
	 * @param array $job Journal.
	 * @return array Public state.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function present( array $job ): array {
		$files = array();
		foreach ( $job['files'] as $file ) {
			$files[] = array_intersect_key( $file, array_flip( array( 'path', 'bytes', 'state', 'mode', 'mtime' ) ) ); }
		return array(
			'token'                  => $job['token'],
			'state'                  => $job['state'],
			'files'                  => $files,
			'imported'               => ! empty( $job['imported'] ),
			'trusted'                => ! empty( $job['trusted'] ),
			'backup_saved'           => ! empty( $job['backup_digest'] ),
			'hits'                   => (int) ( $job['hits'] ?? 0 ),
			'window'                 => in_array( $job['state'], array( 'quarantined', 'purging' ), true ) ? File_Purge::window( $job ) : null,
			'verified_removed_bytes' => $job['verified_removed_bytes'] ?? null,
			'quarantined_at'         => (int) ( $job['quarantined_at'] ?? 0 ),
			'approval'               => isset( $job['approval'] ) ? array_intersect_key( $job['approval'], array_flip( array( 'phase', 'rows', 'bytes', 'status', 'reason', 'source' ) ) ) : null,
			'cross_site'             => ! empty( $job['source_site'] ) && Recovery_Format::site() !== $job['source_site'],
			'download_url'           => html_entity_decode(
				wp_nonce_url(
					add_query_arg(
						array(
							'action' => 'safe_media_cleaner_file_backup',
							'token'  => $job['token'],
						),
						admin_url( 'admin-post.php' )
					),
					'safe_media_cleaner_file_backup_' . $job['token']
				),
				ENT_QUOTES,
				'UTF-8'
			),
		);
	}
	/**
	 * Read owned history in bounded windows; private tokens never cross owners.
	 *
	 * @param int $before Exclusive database cursor, never an authorization token.
	 *
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function recent( int $before = PHP_INT_MAX ): array {
		Recovery_Import_Store::authorize();
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Administrative bounded journal inventory; no object hydration.
		$names = $wpdb->get_results( $wpdb->prepare( "SELECT option_id,option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_id<%d ORDER BY option_id DESC LIMIT 100", $wpdb->esc_like( File_Recovery_Store::PREFIX ) . '%', $before ), ARRAY_A );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( 'file_recovery_journal_unavailable' ); }
		$out        = array();
		$unreadable = 0;
		foreach ( $names as $name ) {
			try {
				$job   = File_Recovery::owned( substr( $name['option_name'], strlen( File_Recovery_Store::PREFIX ) ) );
				$out[] = self::present( $job );
			} catch ( \RuntimeException $error ) {
				if ( 'file_recovery_forbidden' !== $error->getMessage() ) {
					++$unreadable; }
				continue; }
		}
		return array(
			'jobs'       => $out,
			'unreadable' => $unreadable,
			'next'       => $names ? (int) end( $names )['option_id'] : 0,
			'limited'    => 100 === count( $names ),
		);
	}
}
