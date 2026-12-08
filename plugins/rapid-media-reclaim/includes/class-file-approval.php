<?php
/**
 * Resumable source inspection with fresh mutation-marker and payload fencing.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;
/** Ready means eligible for explicitly confirmed quarantine, never safe to purge. */
final class File_Approval {
	/**
	 * Start a fresh source review on a staged single-file backup.
	 *
	 * @param string $token Owner journal.
	 * @return array Public state.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function start( string $token ): array {
		return File_Recovery::locked(
			static function () use ( $token ) {
				$job = File_Recovery::owned( $token );
				self::base( $job );
				$job['approval'] = array(
					'phase'    => 0,
					'after'    => 0,
					'rows'     => 0,
					'bytes'    => 0,
					'revision' => File_Epoch::start(),
					'status'   => 'checking',
					'reason'   => '',
				);
				File_Recovery_Store::save( $job );
				return File_Jobs::present( $job );
			}
		);
	}
	/**
	 * Inspect at most five bounded rows per step and retain current progress.
	 *
	 * @param string $token Owner journal.
	 * @return array Public state.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function step( string $token ): array {
		return File_Recovery::locked(
			static function () use ( $token ) {
				global $wpdb;
				$job = File_Recovery::owned( $token );
				self::base( $job, false );
				$a = $job['approval'] ?? null;
				if ( ! is_array( $a ) || 'checking' !== ( $a['status'] ?? '' ) ) {
					throw new \RuntimeException( 'file_approval_state_invalid' ); }
				if ( ! File_Epoch::matches( $a['revision'] ) ) {
					$a['status'] = 'blocked';
					$a['reason'] = 'sources_changed';
				} else {
					$specs = File_Reference_Sources::specs();
					$types = array_keys( $specs );
					if ( $a['phase'] >= count( $types ) ) {
						$a['status']   = 'ready';
						$a['ready_at'] = time();
					} else {
						$type = $types[ $a['phase'] ];
						list( $table, $key, $source, $field, $value, $extra, $where ) = $specs[ $type ];
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed allowlisted source spec, bounded values/cursor; at most five rows, no client SQL fragments.
						$rows = $wpdb->get_results( $wpdb->prepare( "SELECT {$key} AS cursor_id,{$source} AS source_id,LEFT({$field},191) AS field,IF(OCTET_LENGTH({$value})<=2097152,{$value},NULL) AS value,IF(OCTET_LENGTH({$extra})<=2097152,{$extra},NULL) AS extra FROM {$table} WHERE {$where} AND {$key}>%d ORDER BY {$key} LIMIT 5", $a['after'] ), ARRAY_A );
						if ( $wpdb->last_error || ! is_array( $rows ) ) {
							throw new \RuntimeException( 'file_approval_source_unavailable' ); }
						$until = microtime( true ) + 2.0;
						foreach ( $rows as $row ) {
							foreach ( array( 'value', 'extra' ) as $slot ) {
								if ( ! is_string( $row[ $slot ] ) ) {
									$a['status'] = 'blocked';
									$a['reason'] = 'source_limit';
									break 2; }
								$text = $row[ $slot ];
								if ( 'postmeta' === $type && 0 === strpos( $row['field'], '_fl_builder' ) ) {
									$decoded = Scan\Builder_Adapter::beaver_decode( $text );
									if ( empty( $decoded['issues'] ) && is_array( $decoded['value'] ) ) {
										$encoded = wp_json_encode( $decoded['value'] );
										if ( is_string( $encoded ) ) {
											$text = $encoded; }
									}
								}
								$match       = File_Reference_Match::inspect( $text, $job['files'][0]['path'], true );
								$a['bytes'] += strlen( $text );
								if ( $match['match'] || ! $match['complete'] ) {
									$a['status'] = 'blocked';
									$a['reason'] = $match['match'] ? 'stored_match' : 'source_limit';
									$a['source'] = array(
										'type'  => $type,
										'id'    => (int) $row['source_id'],
										'field' => $row['field'],
									);
									break 2;
								}
							}
							$a['after'] = (int) $row['cursor_id'];
							++$a['rows'];
							if ( microtime( true ) > $until ) {
								break; }
						}
						if ( ! $rows ) {
							++$a['phase'];
							$a['after'] = 0; }
					}
					if ( ! File_Epoch::matches( $a['revision'] ) ) {
						$a['status'] = 'blocked';
						$a['reason'] = 'sources_changed'; }
				}
				$job['approval'] = $a;
				File_Recovery_Store::save( $job );
				return File_Jobs::present( $job );
			}
		);
	}
	/**
	 * Revalidate all review preconditions immediately before public-file removal.
	 *
	 * @param array $job Locked journal.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	public static function ready( array $job ): void {
		self::base( $job );
		$a = $job['approval'] ?? array();
		if ( 'ready' !== ( $a['status'] ?? '' ) || ( $a['ready_at'] ?? 0 ) < time() - 300 || ! File_Epoch::matches( $a['revision'] ) || empty( $job['backup_digest'] ) || ! hash_equals( $job['backup_digest'], hash( 'sha256', wp_json_encode( File_Archive::manifest( $job ) ) ) ) ) {
			throw new \RuntimeException( 'file_approval_stale_or_backup_missing' ); }
	}
	/**
	 * Current local-storage, selection, identity and attribute gates.
	 *
	 * @param array $job Journal.
	 * @param bool  $verify Verify bytes at approval start/publication; steps check attributes.
	 * @throws \RuntimeException Invalid state or failed safety validation.
	 */
	private static function base( array $job, bool $verify = true ): void {
		if ( is_multisite() || Storage::mutation_error() || ! empty( $job['imported'] ) || ! in_array( $job['state'], array( 'staged', 'quarantined', 'purging' ), true ) || count( $job['files'] ) !== 1 || empty( $job['selection'] ) || ! empty( $job['hits'] ) ) {
			throw new \RuntimeException( 'file_approval_unavailable' ); }
		if ( 'staged' === $job['state'] ) {
			Discovery_Jobs::selected_upload( $job['selection']['token'], $job['selection']['row'] );
		}
		$root = File_Recovery::root( $job );
		$file = $job['files'][0];
		if ( 'staged' !== $job['state'] ) {
			// Never touch a replacement at the original public path. Fresh source
			// review includes current attachment metadata and all managed stores.
			foreach ( array( 'payload', 'capture' ) as $slot ) {
				$relative = $job['directory'] . '/' . $file[ $slot ];
				$path     = $root . '/' . $relative;
				if ( 'purging' === $job['state'] && ! file_exists( $path ) && ! is_link( $path ) && ! empty( $job['purge_intent'][ $slot ] ) ) {
					continue;
				}
				if ( ! File_Recovery_IO::matches( $root, $relative, $file ) ) {
					throw new \RuntimeException( 'file_approval_payload_changed' );
				}
			}
			return;
		}
		if ( ( $verify && ! File_Recovery_IO::matches( $root, $file['path'], $file ) ) || File_Attributes::read( $root, $file['path'] ) !== array(
			'mode'  => $file['mode'],
			'mtime' => $file['mtime'],
		) || ( $verify && ! File_Recovery_IO::matches( $root, $job['directory'] . '/' . $file['payload'], $file ) ) ) {
			throw new \RuntimeException( 'file_approval_payload_changed' ); }
	}
}
