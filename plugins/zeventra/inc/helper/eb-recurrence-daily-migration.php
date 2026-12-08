<?php
/**
 * Policy A — migrate legacy Daily recurrence events to Repeat None.
 *
 * Dry-run safe. Apply only when explicitly invoked (local/admin tooling).
 * Does not auto-run on init or plugin load.
 *
 * @package Zeventra
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Post meta: JSON backup of prior Daily recurrence + derived fields. */
define( 'ZOZO_EB_DAILY_BACKUP_META', '_zozo_eb_legacy_daily_backup' );

/** Post meta: migration completed flag (idempotency). */
define( 'ZOZO_EB_DAILY_MIGRATED_META', '_zozo_eb_daily_migrated' );

/** Option: site-wide migration log for inventory / rollback. */
define( 'ZOZO_EB_DAILY_MIGRATION_LOG', 'zozo_eb_daily_migration_log' );

/**
 * Find event IDs currently stored as Daily recurrence.
 *
 * Uses ID-ordered pagination so inventories larger than one page are complete
 * without loading full post objects. An explicit empty whitelist returns no IDs
 * (never expands to a full-site scan).
 *
 * @param int[]|null $only_ids Optional ID whitelist. null = full inventory;
 *                             empty array = no matches (safe no-op).
 * @return int[]
 */
function zozo_eb_find_daily_recurrence_event_ids( $only_ids = null ) {
	if ( is_array( $only_ids ) ) {
		$only_ids = array_values(
			array_unique(
				array_filter(
					array_map( 'absint', $only_ids )
				)
			)
		);
		// Empty whitelist must not become an unrestricted scan.
		if ( empty( $only_ids ) ) {
			return array();
		}
	}

	/**
	 * Page size for Daily migration inventory queries.
	 *
	 * @param int $page_size Positive page size (default 200).
	 */
	$page_size = (int) apply_filters( 'zozo_eb_daily_migration_find_page_size', 200 );
	if ( $page_size < 1 ) {
		$page_size = 200;
	}

	$found = array();
	$page  = 1;

	do {
		$query = array(
			'post_type'              => 'zozo_event',
			'post_status'            => 'any',
			'posts_per_page'         => $page_size,
			'paged'                  => $page,
			'fields'                 => 'ids',
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query'             => array(
				array(
					'key'   => '_zozo_event_repeating',
					'value' => 'daily',
				),
			),
		);

		if ( is_array( $only_ids ) ) {
			$query['post__in'] = $only_ids;
		}

		$q     = new WP_Query( $query );
		$batch = array_map( 'absint', (array) $q->posts );
		$got   = count( $batch );

		if ( $got > 0 ) {
			$found = array_merge( $found, $batch );
		}

		++$page;
	} while ( $got === $page_size );

	return array_values( array_unique( $found ) );
}

/**
 * Parse CLI argv for the Daily migration dry-run script.
 *
 * Default scope is full inventory (only_ids = null). Targeted runs require
 * --ids=1,2,3 with at least one valid positive integer ID.
 *
 * @param array $argv Raw $argv (index 0 may be script name).
 * @return array{
 *   ok:bool,
 *   message:string,
 *   apply:bool,
 *   rollback:int|null,
 *   only_ids:int[]|null,
 *   scope:string
 * }
 */
function zozo_eb_parse_daily_migration_cli_argv( $argv ) {
	$argv = is_array( $argv ) ? $argv : array();

	$apply    = false;
	$rollback = null;
	$only_ids = null;
	$scope    = 'full';

	foreach ( $argv as $index => $arg ) {
		if ( ! is_string( $arg ) ) {
			return array(
				'ok'       => false,
				'message'  => 'Invalid argument type.',
				'apply'    => false,
				'rollback' => null,
				'only_ids' => null,
				'scope'    => 'full',
			);
		}

		// Skip script path.
		if ( 0 === (int) $index && false === strpos( $arg, '--' ) ) {
			continue;
		}

		if ( '--apply' === $arg ) {
			$apply = true;
			continue;
		}

		if ( '--help' === $arg || '-h' === $arg ) {
			return array(
				'ok'       => false,
				'message'  => 'Usage: run-daily-migration-dry-run.php [--ids=1,2,3] [--apply] [--rollback=<id>]',
				'apply'    => false,
				'rollback' => null,
				'only_ids' => null,
				'scope'    => 'full',
			);
		}

		if ( 0 === strpos( $arg, '--rollback=' ) ) {
			$raw = substr( $arg, strlen( '--rollback=' ) );
			if ( '' === $raw || ! ctype_digit( $raw ) || (int) $raw < 1 ) {
				return array(
					'ok'       => false,
					'message'  => 'Malformed --rollback value; expected a positive integer.',
					'apply'    => false,
					'rollback' => null,
					'only_ids' => null,
					'scope'    => 'full',
				);
			}
			$rollback = (int) $raw;
			continue;
		}

		if ( 0 === strpos( $arg, '--ids=' ) ) {
			$raw = substr( $arg, strlen( '--ids=' ) );
			if ( '' === $raw ) {
				return array(
					'ok'       => false,
					'message'  => 'Empty --ids= list is not allowed; omit --ids for full inventory.',
					'apply'    => false,
					'rollback' => null,
					'only_ids' => null,
					'scope'    => 'full',
				);
			}

			$parts = preg_split( '/\s*,\s*/', $raw );
			$ids   = array();
			foreach ( (array) $parts as $part ) {
				$part = trim( (string) $part );
				if ( '' === $part ) {
					continue;
				}
				if ( ! ctype_digit( $part ) || (int) $part < 1 ) {
					return array(
						'ok'       => false,
						'message'  => 'Malformed --ids value; expected comma-separated positive integers.',
						'apply'    => false,
						'rollback' => null,
						'only_ids' => null,
						'scope'    => 'full',
					);
				}
				$ids[] = (int) $part;
			}

			if ( empty( $ids ) ) {
				return array(
					'ok'       => false,
					'message'  => 'Empty --ids= list is not allowed; omit --ids for full inventory.',
					'apply'    => false,
					'rollback' => null,
					'only_ids' => null,
					'scope'    => 'full',
				);
			}

			$only_ids = array_values( array_unique( $ids ) );
			$scope    = 'targeted';
			continue;
		}

		if ( 0 === strpos( $arg, '--' ) ) {
			return array(
				'ok'       => false,
				'message'  => 'Unsupported option: ' . $arg,
				'apply'    => false,
				'rollback' => null,
				'only_ids' => null,
				'scope'    => 'full',
			);
		}

		return array(
			'ok'       => false,
			'message'  => 'Unexpected argument: ' . $arg,
			'apply'    => false,
			'rollback' => null,
			'only_ids' => null,
			'scope'    => 'full',
		);
	}

	return array(
		'ok'       => true,
		'message'  => '',
		'apply'    => $apply,
		'rollback' => $rollback,
		'only_ids' => $only_ids,
		'scope'    => $scope,
	);
}

/**
 * Snapshot recurrence + derived meta for backup.
 *
 * Distinguishes missing keys from empty string values via meta_exists.
 *
 * @param int $post_id Event ID.
 * @return array<string,mixed>
 */
function zozo_eb_build_daily_migration_backup( $post_id ) {
	$post_id = absint( $post_id );
	$keys    = array(
		'_zozo_event_repeating',
		'_zozo_event_repeat_every',
		'_zozo_event_repeat_count',
		'_zozo_event_repeat_until',
		'_zozo_start_date',
		'_zozo_end_date',
		'_zozo_start_time',
		'_zozo_end_time',
		'_zozo_next_occurrence',
		'_zozo_next_occurrence_end',
		'_zozo_next_occurrence_date',
		'_zozo_final_occurrence_end',
		'_zozo_is_event_ended',
		'_zozo_runtime_status',
		'_zozo_occurrence_synced_at',
	);

	$snap = array(
		'post_id'      => $post_id,
		'title'        => get_the_title( $post_id ),
		'post_status'  => get_post_status( $post_id ),
		'backed_up_at' => time(),
		'policy'       => 'A',
		'meta'         => array(),
		'meta_exists'  => array(),
	);

	foreach ( $keys as $key ) {
		$exists                     = metadata_exists( 'post', $post_id, $key );
		$snap['meta_exists'][ $key ] = (bool) $exists;
		$snap['meta'][ $key ]        = $exists
			? get_post_meta( $post_id, $key, true )
			: null;
	}

	return $snap;
}

/**
 * Build a dry-run / apply report row for one event.
 *
 * @param int  $post_id Event ID.
 * @param bool $dry_run Whether this is a dry run.
 * @return array<string,mixed>
 */
function zozo_eb_daily_migration_plan_row( $post_id, $dry_run = true ) {
	$post_id = absint( $post_id );
	$backup  = zozo_eb_build_daily_migration_backup( $post_id );
	$already = (string) get_post_meta( $post_id, ZOZO_EB_DAILY_MIGRATED_META, true );
	$current = (string) get_post_meta( $post_id, '_zozo_event_repeating', true );

	$action = 'migrate';
	$reason = 'daily_to_none';

	if ( '1' === $already && '' === $current ) {
		$action = 'skip';
		$reason = 'already_migrated';
	} elseif ( 'daily' !== $current ) {
		$action = 'skip';
		$reason = 'not_daily';
	}

	$occ_before = function_exists( 'zozo_eb_get_event_occurrences' )
		? count( zozo_eb_get_event_occurrences( $post_id ) )
		: 0;

	return array(
		'post_id'          => $post_id,
		'title'            => $backup['title'],
		'post_status'      => $backup['post_status'],
		'dry_run'          => (bool) $dry_run,
		'action'           => $action,
		'reason'           => $reason,
		'repeating_before' => $current,
		'repeating_after'  => ( 'migrate' === $action ) ? '' : $current,
		'start_date'       => $backup['meta']['_zozo_start_date'],
		'end_date'         => $backup['meta']['_zozo_end_date'],
		'repeat_every'     => $backup['meta']['_zozo_event_repeat_every'],
		'repeat_count'     => $backup['meta']['_zozo_event_repeat_count'],
		'repeat_until'     => $backup['meta']['_zozo_event_repeat_until'],
		'occ_count_before' => $occ_before,
		'backup'           => $backup,
	);
}

/**
 * Append an entry to the site migration log.
 *
 * @param array $entry Log entry.
 * @return void
 */
function zozo_eb_daily_migration_log_append( $entry ) {
	$log = get_option( ZOZO_EB_DAILY_MIGRATION_LOG, array() );
	if ( ! is_array( $log ) ) {
		$log = array();
	}
	$log[] = $entry;
	// Keep last 200 entries.
	if ( count( $log ) > 200 ) {
		$log = array_slice( $log, -200 );
	}
	update_option( ZOZO_EB_DAILY_MIGRATION_LOG, $log, false );
}

/**
 * Dry-run or apply Daily → None migration.
 *
 * @param array $args {
 *     @type bool     $dry_run  Default true (read-only).
 *     @type int[]|null $only_ids Optional whitelist. null = full inventory;
 *                              empty array = no events (safe no-op).
 * }
 * @return array{
 *   dry_run:bool,
 *   scope:string,
 *   matched:int,
 *   rows:array,
 *   migrated:int,
 *   skipped:int
 * }
 */
function zozo_eb_migrate_daily_recurrence_to_none( $args = array() ) {
	$args = wp_parse_args(
		$args,
		array(
			'dry_run'  => true,
			'only_ids' => null,
		)
	);

	$dry_run = (bool) $args['dry_run'];
	$scope   = is_array( $args['only_ids'] ) ? 'targeted' : 'full';
	$ids     = zozo_eb_find_daily_recurrence_event_ids( $args['only_ids'] );

	// Also include already-migrated IDs from a non-empty whitelist for report completeness.
	if ( is_array( $args['only_ids'] ) && ! empty( $args['only_ids'] ) ) {
		$ids = array_values(
			array_unique(
				array_merge(
					$ids,
					array_map( 'absint', $args['only_ids'] )
				)
			)
		);
		sort( $ids );
	}

	$rows     = array();
	$migrated = 0;
	$skipped  = 0;

	foreach ( $ids as $post_id ) {
		$row = zozo_eb_daily_migration_plan_row( $post_id, $dry_run );

		if ( 'skip' === $row['action'] ) {
			++$skipped;
			$rows[] = $row;
			continue;
		}

		if ( $dry_run ) {
			$rows[] = $row;
			++$migrated; // Would migrate.
			continue;
		}

		// Apply: backup (once) then clear repeating to None ('').
		// Every / Count / Until are left intact (None UI hides them; values retained for rollback).
		$existing_backup = get_post_meta( $post_id, ZOZO_EB_DAILY_BACKUP_META, true );
		if ( empty( $existing_backup ) || ! is_array( $existing_backup ) || empty( $existing_backup['meta'] ) ) {
			update_post_meta( $post_id, ZOZO_EB_DAILY_BACKUP_META, $row['backup'] );
		}
		update_post_meta( $post_id, '_zozo_event_repeating', '' );
		update_post_meta( $post_id, ZOZO_EB_DAILY_MIGRATED_META, '1' );

		if ( function_exists( 'zozo_eb_clear_occurrence_cache' ) ) {
			zozo_eb_clear_occurrence_cache( $post_id );
		}
		if ( function_exists( 'zozo_eb_sync_event_occurrence_meta' ) ) {
			zozo_eb_sync_event_occurrence_meta( $post_id );
		}

		$row['repeating_after'] = (string) get_post_meta( $post_id, '_zozo_event_repeating', true );
		$row['occ_count_after'] = function_exists( 'zozo_eb_get_event_occurrences' )
			? count( zozo_eb_get_event_occurrences( $post_id ) )
			: 0;
		$row['applied']         = true;

		zozo_eb_daily_migration_log_append(
			array(
				'time'    => time(),
				'action'  => 'migrate',
				'post_id' => $post_id,
				'title'   => $row['title'],
				'backup'  => true,
			)
		);

		++$migrated;
		$rows[] = $row;
	}

	return array(
		'dry_run'  => $dry_run,
		'scope'    => $scope,
		'matched'  => count( $ids ),
		'rows'     => $rows,
		'migrated' => $migrated,
		'skipped'  => $skipped,
	);
}

/**
 * Restore one event from its Daily migration backup.
 *
 * @param int $post_id Event ID.
 * @return array{ok:bool,message:string}
 */
function zozo_eb_rollback_daily_migration_event( $post_id ) {
	$post_id = absint( $post_id );
	$backup  = get_post_meta( $post_id, ZOZO_EB_DAILY_BACKUP_META, true );

	if ( empty( $backup ) || ! is_array( $backup ) || empty( $backup['meta'] ) || ! is_array( $backup['meta'] ) ) {
		return array(
			'ok'      => false,
			'message' => 'No backup found.',
		);
	}

	$restore_keys = array(
		'_zozo_event_repeating',
		'_zozo_event_repeat_every',
		'_zozo_event_repeat_count',
		'_zozo_event_repeat_until',
		'_zozo_next_occurrence',
		'_zozo_next_occurrence_end',
		'_zozo_next_occurrence_date',
		'_zozo_final_occurrence_end',
		'_zozo_is_event_ended',
		'_zozo_runtime_status',
		'_zozo_occurrence_synced_at',
	);

	$meta_exists = ( isset( $backup['meta_exists'] ) && is_array( $backup['meta_exists'] ) )
		? $backup['meta_exists']
		: array();

	foreach ( $restore_keys as $key ) {
		if ( ! array_key_exists( $key, $backup['meta'] ) ) {
			continue;
		}

		// Prefer explicit existence map when present (missing ≠ empty).
		if ( isset( $meta_exists[ $key ] ) && ! $meta_exists[ $key ] ) {
			delete_post_meta( $post_id, $key );
			continue;
		}

		if ( null === $backup['meta'][ $key ] && isset( $meta_exists[ $key ] ) && ! $meta_exists[ $key ] ) {
			delete_post_meta( $post_id, $key );
			continue;
		}

		update_post_meta( $post_id, $key, $backup['meta'][ $key ] );
	}

	// Do not overwrite start/end dates/times from backup (they were never changed).
	delete_post_meta( $post_id, ZOZO_EB_DAILY_MIGRATED_META );

	if ( function_exists( 'zozo_eb_clear_occurrence_cache' ) ) {
		zozo_eb_clear_occurrence_cache( $post_id );
	}
	if ( function_exists( 'zozo_eb_sync_event_occurrence_meta' ) ) {
		zozo_eb_sync_event_occurrence_meta( $post_id );
	}

	zozo_eb_daily_migration_log_append(
		array(
			'time'    => time(),
			'action'  => 'rollback',
			'post_id' => $post_id,
		)
	);

	return array(
		'ok'      => true,
		'message' => 'Restored from backup.',
	);
}
