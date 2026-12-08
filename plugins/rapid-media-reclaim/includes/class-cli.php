<?php
/**
 * Bounded WP-CLI wrappers for the same services used by the dashboard.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** CLI jobs persist cursors; stopping a command never implies completion. */
final class Cli {
	/** Register explicit commands, avoiding an unrestricted service dispatcher. */
	public static function init(): void {
		foreach ( array( 'scan', 'status', 'quarantine', 'restore', 'purge', 'export', 'duplicates', 'uploads', 'similarity', 'report', 'merge', 'rollback', 'merge-cache', 'merge-retire', 'visual' ) as $operation ) {
			\WP_CLI::add_command(
				'rapid-media-reclaim ' . $operation,
				static function ( $args, $assoc ) use ( $operation ) {
					try {
						$result = self::run( $operation, $args, $assoc );
						if ( null !== $result ) {
							\WP_CLI::line( wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
							if ( ! empty( $result['failed'] ) || in_array( $result['status'] ?? '', array( 'error', 'failed' ), true ) ) {
								\WP_CLI::halt( 1 );
							}
						}
					} catch ( \RuntimeException $error ) {
						\WP_CLI::error( $error->getMessage() );
					}
				},
				array( 'shortdesc' => 'Run a bounded Rapid Media Reclaim operation with --user=<administrator>. Use --dry-run to avoid mutations.' )
			);
		}
	}

	/**
	 * Validate a bounded list of attachment IDs without silently changing input.
	 *
	 * @param string $value Comma-separated IDs.
	 * @return int[] IDs.
	 * @throws \RuntimeException Invalid list.
	 */
	public static function ids( string $value ): array {
		if ( strlen( $value ) > 2200 || ! preg_match( '/^[1-9][0-9]*(?:,[1-9][0-9]*)*$/D', $value ) ) {
			throw new \RuntimeException( __( 'Supply positive attachment IDs separated by commas.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is printed by WP-CLI, not rendered as HTML.
		}
		$values = explode( ',', $value );
		if ( count( $values ) > 100 ) {
			throw new \RuntimeException( __( 'At most 100 attachments may be selected per command.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is printed by WP-CLI, not rendered as HTML.
		}
		foreach ( $values as $id ) {
			if ( (string) (int) $id !== $id ) {
				throw new \RuntimeException( __( 'An attachment ID is outside the supported range.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is printed by WP-CLI, not rendered as HTML.
			}
		}
		return array_values( array_unique( array_map( 'intval', $values ) ) );
	}

	/**
	 * Execute one supported action after explicit CLI user authorization.
	 *
	 * @param string $operation Command.
	 * @param array  $args Positional arguments.
	 * @param array  $assoc Named arguments.
	 * @return array|null JSON output, or null after streamed CSV.
	 * @throws \RuntimeException Invalid command, authorization or service failure.
	 */
	public static function run( string $operation, array $args, array $assoc ): ?array {
		$config = \WP_CLI::get_runner()->config;
		if ( empty( $config['user'] ) || ! get_current_user_id() || ! current_user_can( Plugin::capability() ) ) {
			throw new \RuntimeException( __( 'Use --user=<administrator> with the plugin management capability.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is printed by WP-CLI, not rendered as HTML.
		}
		if ( isset( $assoc['force'] ) ) {
			throw new \RuntimeException( __( 'Force operations are not supported.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is printed by WP-CLI, not rendered as HTML.
		}
		$steps = max( 1, min( 20, (int) ( $assoc['max-steps'] ?? 1 ) ) );
		$dry   = isset( $assoc['dry-run'] );
		if ( in_array( $operation, array( 'quarantine', 'restore', 'purge', 'export' ), true ) && ! isset( $assoc['job'] ) && 'csv' !== ( $assoc['format'] ?? '' ) ) {
			$ids = self::ids( (string) ( $assoc['ids'] ?? $args[0] ?? '' ) );
			foreach ( $ids as $id ) {
				if ( get_post( $id ) && ! current_user_can( 'delete_post', $id ) ) {
					throw new \RuntimeException( __( 'You cannot manage one of the selected attachments.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is printed by WP-CLI, not rendered as HTML.
				}
			}
		} else {
			$ids = array();
		}
		if ( 'merge' === $operation && ( $dry || isset( $assoc['preview'] ) ) ) {
			return Merge::preview( absint( $assoc['canonical'] ?? 0 ), self::ids( (string) ( $assoc['ids'] ?? '' ) ) );
		}
		if ( $dry ) {
			return array(
				'dry_run'             => true,
				'operation'           => $operation,
				'ids'                 => $ids,
				'max_steps'           => $steps,
				'note'                => 'No jobs created, media changed, backup confirmed or scan advanced.',
				'observation_warning' => 'purge' === $operation ? Quarantine::observation_warning() : '',
			);
		}
		switch ( $operation ) {
			case 'merge':
				if ( isset( $assoc['job'] ) ) {
					$state = array(
						'token'  => (string) $assoc['job'],
						'status' => 'applying',
					); } else {
					\WP_CLI::confirm( 'Apply the approved reference plan? Original files are retained.', $assoc );
					$state = Merge::start( absint( $assoc['canonical'] ?? 0 ), self::ids( (string) ( $assoc['ids'] ?? '' ) ), (string) ( $assoc['digest'] ?? '' ) );
					}
					for ( $n = 0; $n < $steps && 'applying' === $state['status']; ++$n ) {
						$state = Merge::step( $state['token'] ); }
				return $state;
			case 'merge-retire':
				$action = isset( $assoc['prepare'] ) ? 'prepare' : ( isset( $assoc['backup'] ) ? 'backup' : 'move' );
				if ( 'move' === $action ) {
					\WP_CLI::confirm( __( 'Quarantine the approved duplicates after reviewing public pages/caches and saving the current backup? No permanent deletion.', 'rapid-media-reclaim' ), $assoc ); }
				return Merge_Retirement::run( (string) ( $assoc['job'] ?? '' ), $action, 'move' === $action );
			case 'merge-cache':
				return isset( $assoc['start'] ) ? Merge::cache_start( (string) ( $assoc['job'] ?? '' ) ) : Merge::cache_step( (string) ( $assoc['job'] ?? '' ) );
			case 'rollback':
				\WP_CLI::confirm( 'Roll back reference changes while preserving later editor conflicts?', $assoc );
				$state = array(
					'token'  => (string) ( $assoc['job'] ?? '' ),
					'status' => 'rolling_back',
				);
				for ( $n = 0; $n < $steps && 'rolling_back' === $state['status']; ++$n ) {
					$state = Merge::step( $state['token'], true ); }
				return $state;
			case 'visual':
				$out = array();
				foreach ( array_slice( self::ids( (string) ( $assoc['ids'] ?? '' ) ), 0, 10 ) as $id ) {
					$out[] = array(
						'id'        => $id,
						'signature' => Duplicate_Scanner::visual_signature( wp_get_upload_dir()['basedir'], (string) get_post_meta( $id, '_wp_attached_file', true ) ),
					); }
				return array(
					'rows'        => $out,
					'review_only' => true,
				);
			case 'scan':
				$state = Scan_Runner::state();
				if ( 'running' !== $state['status'] ) {
					$state = Scan_Runner::start();
				}
				for ( $n = 0; $n < $steps && 'running' === $state['status']; ++$n ) {
					$state = Scan_Runner::step();
				}
				return $state;
			case 'status':
				return array(
					'ledger'      => Savings_Report::status(),
					'scan'        => Scan_Runner::state(),
					'storage'     => Storage::status(),
					'observation' => Server_Watch::status(),
				);
			case 'report':
				if ( 'csv' === ( $assoc['format'] ?? '' ) ) {
					$csv = Csv_Export::operations( STDOUT, (int) ( $assoc['after'] ?? 0 ), (int) ( $assoc['max-rows'] ?? 10000 ) );
					if ( 'tracked' !== $csv['status'] ) {
						throw new \RuntimeException( __( 'Operation history is unavailable. Check database access and retry with the last CSV cursor.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Printed by WP-CLI.
					}
					return null;
				}
				$ledger  = Savings_Report::status();
				$context = Savings_Report::context();
				return array(
					'status'      => 'tracked' === $ledger['status'] ? 'complete' : 'error',
					'ledger'      => $ledger,
					'history'     => Savings_Report::history( (int) ( $assoc['after'] ?? 0 ), (int) ( $assoc['limit'] ?? 50 ) ),
					'scan'        => $context['scan'],
					'observation' => $context['observation'],
					'merge_jobs'  => $context['merge_jobs'],
				);
			case 'quarantine':
				return Quarantine::move( $ids );
			case 'restore':
				return Quarantine::restore( $ids );
			case 'purge':
				foreach ( $ids as $id ) {
					if ( ! current_user_can( 'delete_post', $id ) ) {
						throw new \RuntimeException( __( 'You cannot permanently delete one of the selected attachments.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is encoded by the CLI boundary.
					}
				}
				\WP_CLI::confirm( Quarantine::observation_warning() . ' Permanently delete these quarantined attachments?', $assoc );
				return Quarantine::purge( $ids, false );
			case 'export':
				if ( 'csv' === ( $assoc['format'] ?? '' ) ) {
					Csv_Export::write( STDOUT, (string) ( $assoc['status'] ?? 'all' ), (int) ( $assoc['max-rows'] ?? 10000 ) );
					return null;
				}
				$state = isset( $assoc['job'] ) ? array(
					'token'  => (string) $assoc['job'],
					'status' => 'building',
				) : Recovery_Export::start( $ids );
				for ( $n = 0; $n < $steps; ++$n ) {
					if ( ! in_array( $state['status'], array( 'building', 'verifying' ), true ) ) {
						break;
					}
					$state = Recovery_Export::step( $state['token'] );
				}
				$state['note'] = 'Download through the authenticated dashboard URL, save your backup and confirm there. CLI never attests that a backup was retained.';
				return $state;
			case 'similarity':
			case 'duplicates':
			case 'uploads':
				if ( isset( $assoc['min-bytes'] ) ) {
					$assoc['min_bytes'] = $assoc['min-bytes']; }
				if ( isset( $assoc['list'] ) ) {
					return Discovery_Jobs::recent(); }
				if ( isset( $assoc['cancel'] ) ) {
					return Discovery_Jobs::cancel( (string) ( $assoc['job'] ?? '' ) ); }
				if ( 'uploads' === $operation && 'csv' === ( $assoc['format'] ?? '' ) ) {
					Discovery_Csv::write( STDOUT, (string) ( $assoc['job'] ?? '' ), $assoc, max( 0, (int) ( $assoc['after'] ?? 0 ) ) );
					return null; }
				if ( isset( $assoc['results'] ) ) {
					return Discovery_Jobs::results( (string) ( $assoc['job'] ?? '' ), max( 0, (int) ( $assoc['after'] ?? 0 ) ), $assoc );
				}
				$state = isset( $assoc['job'] ) ? array(
					'token'  => (string) $assoc['job'],
					'status' => 'running',
				) : Discovery_Jobs::start( $operation );
				for ( $n = 0; $n < $steps && 'running' === $state['status']; ++$n ) {
					$state = Discovery_Jobs::step( $state['token'] );
				}
				return $state;
		}
		throw new \RuntimeException( __( 'Unsupported command.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is printed by WP-CLI, not rendered as HTML.
	}
}
