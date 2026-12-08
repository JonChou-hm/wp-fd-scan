<?php
/**
 * Site-local compact tables and resumable maintenance for generated list data.
 *
 * @package AI_For_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Create or inspect only the requested tables from the closed schema.
 *
 * @param array $tables Physical tables from the closed plugin registry.
 * @param bool  $create Create missing tables when enabled.
 */
function ai4seo_compact_index_schema( array $tables, bool $create = true ): array {
	$definitions = array(
		'type_names'      => 'type_id smallint unsigned NOT NULL AUTO_INCREMENT, post_type varchar(20) NOT NULL, PRIMARY KEY (type_id), UNIQUE KEY type_name (post_type)',
		'operations'      => 'membership_id bigint unsigned NOT NULL AUTO_INCREMENT, bucket tinyint unsigned NOT NULL, post_id bigint unsigned NOT NULL, type_id smallint unsigned NOT NULL, PRIMARY KEY (membership_id), UNIQUE KEY membership (bucket,post_id), KEY queue_page (bucket,membership_id), KEY type_page (bucket,type_id,membership_id), KEY post_lookup (post_id,bucket)',
		'analysis'        => 'generation bigint unsigned NOT NULL, post_id bigint unsigned NOT NULL, source_type smallint unsigned NOT NULL, summary_type smallint unsigned NOT NULL, source_mask tinyint unsigned NOT NULL, summary_mask mediumint unsigned NOT NULL, missing_meta tinyint unsigned NOT NULL, missing_media tinyint unsigned NOT NULL, PRIMARY KEY (generation,post_id), KEY metadata_candidates (generation,missing_meta,source_type,post_id), KEY media_candidates (generation,missing_media,source_type,post_id)',
		'title_runs'      => 'generation bigint unsigned NOT NULL, direction tinyint unsigned NOT NULL, level tinyint unsigned NOT NULL, run_id bigint unsigned NOT NULL, position bigint unsigned NOT NULL, post_id bigint unsigned NOT NULL, PRIMARY KEY (generation,direction,level,post_id), KEY page (generation,direction,level,run_id,position), KEY cleanup (generation,level,direction,post_id)',
		'title_source'    => 'generation bigint unsigned NOT NULL, post_id bigint unsigned NOT NULL, post_title text NOT NULL, PRIMARY KEY (generation,post_id)',
		'title_positions' => 'generation bigint unsigned NOT NULL, post_id bigint unsigned NOT NULL, asc_block bigint unsigned NOT NULL, asc_pos smallint unsigned NOT NULL, desc_block bigint unsigned NOT NULL, desc_pos smallint unsigned NOT NULL, type_id smallint unsigned NOT NULL, status_id tinyint unsigned NOT NULL, metadata_mask smallint unsigned NOT NULL, media_mask smallint unsigned NOT NULL, PRIMARY KEY (generation,post_id), KEY asc_page (generation,asc_block,asc_pos), KEY desc_page (generation,desc_block,desc_pos)',
	);
	if ( ! $tables || array_diff( $tables, array_keys( $definitions ) ) ) {
		return array(
			'success' => false,
			'reason'  => 'unknown_index_table',
		);
	}
	$definitions = array_intersect_key( $definitions, array_flip( $tables ) );
	$keys        = array();
	foreach ( $definitions as $table => $definition ) {
		preg_match_all( '/(PRIMARY KEY|(?:UNIQUE )?KEY ([a-z_]+)) \(([a-z_,]+)\)/', $definition, $matches, PREG_SET_ORDER );
		foreach ( $matches as $match ) {
			$keys[ $table ][ '' !== $match[2] ? $match[2] : 'PRIMARY' ] = $match[3];
		}
	}
	return ai4seo_ensure_post_state_schema_tables( $definitions, $keys, $create );
}

/**
 * Resolve type IDs in one packet without advancing the sequence for existing names.
 *
 * @param array $names Post type names used by this packet.
 */
function ai4seo_compact_type_ids( array $names ): ?array {
	$names = array_values( array_unique( $names ) );
	if ( ! $names ) {
		return array();
	}
	$query = 'SELECT type_id,post_type FROM {{type_names}} WHERE post_type IN ({{names}})';
	$rows  = ai4seo_post_state_query( $query, array( 'names' => $names ), true );
	if ( null === $rows ) {
		return null;
	}
	$missing = array_diff( $names, array_column( $rows, 'post_type' ) );
	if ( $missing ) {
		$payload = ai4seo_build_post_state_insert_payload( array_chunk( array_values( $missing ), 1 ) );
		if ( null === ai4seo_post_state_query( 'INSERT INTO {{type_names}} (post_type) VALUES ' . $payload['tuples'] . ' ON DUPLICATE KEY UPDATE post_type=VALUES(post_type)', $payload['values'] ) ) {
			return null;
		}
		$rows = ai4seo_post_state_query( $query, array( 'names' => $names ), true );
	}
	return null !== $rows && count( $rows ) === count( $names ) ? array_map( 'intval', array_column( $rows, 'type_id', 'post_type' ) ) : null;
}

/**
 * Stable masks for the six source buckets and the eighteen summary buckets.
 *
 * @param int $area Source or summary area.
 * @param int $bucket Stable membership bucket.
 */
function ai4seo_compact_membership_bit( int $area, int $bucket ): int {
	if ( 2 === $area && $bucket >= 1 && $bucket <= 18 ) {
		return 1 << ( $bucket - 1 );
	}
	$source = array(
		1  => 1,
		2  => 2,
		3  => 4,
		10 => 8,
		11 => 16,
		12 => 32,
	);
	return 1 === $area ? ( $source[ $bucket ] ?? 0 ) : 0;
}

/**
 * Table expression for the existing bucket readers; all identifiers come from the registry.
 *
 * @param array $state Validated current routing state.
 * @param array $key Area, generation and bucket.
 */
function ai4seo_membership_relation( array $state, array $key ): string {
	if ( empty( $state['compact'] ) ) {
		return '{{memberships}}';
	}
	if ( empty( $key['generation'] ) ) {
		return '(SELECT o.membership_id,o.post_id,o.bucket,t.post_type,1 AS area,0 AS generation FROM {{operations}} o JOIN {{type_names}} t ON t.type_id=o.type_id)';
	}
	$area   = (int) $key['area'];
	$bucket = (int) $key['bucket'];
	$bit    = ai4seo_compact_membership_bit( $area, $bucket );
	$family = 2 === $area ? 'summary' : 'source';
	if ( 1 === $area && 1 === $bucket ) {
		$filter = 'a.missing_meta=1';
	} elseif ( 1 === $area && 10 === $bucket ) {
		$filter = 'a.missing_media=1';
	} else {
		$filter = '(a.' . $family . '_mask & ' . $bit . ')<>0';
	}
	return '(SELECT a.post_id AS membership_id,a.post_id,a.generation,' . $area . ' AS area,' . $bucket . ' AS bucket,t.post_type FROM {{analysis}} a JOIN {{type_names}} t ON t.type_id=a.' . $family . '_type WHERE ' . $filter . ')';
}

/**
 * Adjust checked counters in the same transaction as the rows they summarize.
 *
 * @param array $key Area, generation and bucket.
 * @param array $deltas Signed counter changes by post type.
 */
function ai4seo_apply_membership_counters( array $key, array $deltas ): bool {
	foreach ( $deltas as $type => $amount ) {
		if ( 0 === $amount ) {
			continue;
		}
		$values = $key + array(
			'type'   => (string) $type,
			'amount' => abs( $amount ),
		);
		if ( $amount < 0 ) {
			if ( 1 !== ai4seo_post_state_query( 'UPDATE {{totals}} SET total=total-{{amount}} WHERE area={{area}} AND generation={{generation}} AND bucket={{bucket}} AND post_type={{type}} AND total>={{amount}}', $values ) ) {
				return false;
			}
		} elseif ( null === ai4seo_post_state_query( 'INSERT INTO {{totals}} (area,generation,bucket,post_type,total) VALUES ({{area}},{{generation}},{{bucket}},{{type}},{{amount}}) ON DUPLICATE KEY UPDATE total=total+VALUES(total)', $values ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Apply all derived flags for one packet together, including counter transfers on type changes.
 *
 * @param array $additions New memberships by option and post ID.
 * @param array $removals Removed identities by option.
 * @param int   $area Source or summary area.
 * @param array $state Validated current routing state.
 * @param array $changed_ids Receives identities with changed flags or types.
 */
function ai4seo_apply_compact_analysis_delta( array $additions, array $removals, int $area, array $state, array &$changed_ids ): bool {
	$changes = array();
	$names   = array();
	foreach ( array_unique( array_merge( array_keys( $additions ), array_keys( $removals ) ) ) as $option ) {
		$key = ai4seo_post_state_key( $option, $area, $state );
		if ( null === $key ) {
			return false;
		}
		if ( ! $key['generation'] ) {
			continue;
		}
		$bit = ai4seo_compact_membership_bit( $area, $key['bucket'] );
		if ( ! $bit ) {
			return false;
		}
		foreach ( $removals[ $option ] ?? array() as $id ) {
			if ( false === ai4seo_normalize_option_post_id( $id ) ) {
				return false;
			}
			$changes[ $id ]['remove'] = ( $changes[ $id ]['remove'] ?? 0 ) | $bit;
		}
		foreach ( $additions[ $option ] ?? array() as $id => $type ) {
			if ( false === ai4seo_normalize_option_post_id( $id ) || ! is_string( $type ) || strlen( $type ) > 20 || sanitize_key( $type ) !== $type
				|| ( isset( $changes[ $id ]['type'] ) && $type !== $changes[ $id ]['type'] ) ) {
				return false;
			}
			$changes[ $id ]['add']  = ( $changes[ $id ]['add'] ?? 0 ) | $bit;
			$changes[ $id ]['type'] = $type;
			$names[]                = $type;
		}
	}
	if ( ! $changes ) {
		return true;
	}
	if ( isset( $state['resetting_analysis'] ) || count( $changes ) > ai4seo_post_state_batch_size() ) {
		return false;
	}
	$family = 1 === $area ? 'source' : 'summary';
	$values = array(
		'generation' => $state['generation'],
		'ids'        => array_keys( $changes ),
	);
	$rows   = ai4seo_post_state_query( 'SELECT a.*,t.post_type FROM {{analysis}} a LEFT JOIN {{type_names}} t ON t.type_id=a.' . $family . '_type WHERE generation={{generation}} AND a.post_id IN ({{ids}}) FOR UPDATE', $values, true );
	$types  = ai4seo_compact_type_ids( $names );
	if ( null === $rows || null === $types ) {
		return false;
	}
	$previous = array_column( $rows, null, 'post_id' );
	$writes   = array();
	$deletes  = array();
	$counters = array();
	foreach ( $changes as $id => $change ) {
		$row  = $previous[ $id ] ?? array();
		$old  = (int) ( $row[ $family . '_mask' ] ?? 0 );
		$new  = ( $old & ~( $change['remove'] ?? 0 ) ) | ( $change['add'] ?? 0 );
		$type = $change['type'] ?? ( $row['post_type'] ?? '' );
		if ( $old && ! isset( $row['post_type'] ) ) {
			return false;
		}
		if ( $old === $new && ( ! $new || $type === $row['post_type'] ) ) {
			continue;
		}
		$changed_ids[ $id ] = (int) $id;
		foreach ( AI4SEO_POST_STATE_BUCKETS as $bucket ) {
			$bit = ai4seo_compact_membership_bit( $area, $bucket );
			if ( $old & $bit ) {
				$counters[ $bucket ][ $row['post_type'] ] = ( $counters[ $bucket ][ $row['post_type'] ] ?? 0 ) - 1;
			}
			if ( $new & $bit ) {
				$counters[ $bucket ][ $type ] = ( $counters[ $bucket ][ $type ] ?? 0 ) + 1;
			}
		}
		$row[ $family . '_mask' ] = $new;
		$row[ $family . '_type' ] = $new ? ( $types[ $type ] ?? (int) $row[ $family . '_type' ] ) : 0;
		$source                   = (int) ( $row['source_mask'] ?? 0 );
		$summary                  = (int) ( $row['summary_mask'] ?? 0 );
		if ( ! $source && ! $summary ) {
			$deletes[] = (int) $id;
		} else {
			$writes[] = array( $state['generation'], (int) $id, (int) ( $row['source_type'] ?? 0 ), (int) ( $row['summary_type'] ?? 0 ), $source, $summary, $source & 1, ( $source >> 3 ) & 1 );
		}
	}
	if ( $deletes && null === ai4seo_post_state_query(
		'DELETE FROM {{analysis}} WHERE generation={{generation}} AND post_id IN ({{ids}})',
		array(
			'generation' => $state['generation'],
			'ids'        => $deletes,
		)
	) ) {
		return false;
	}
	if ( $writes ) {
		$payload = ai4seo_build_post_state_insert_payload( $writes );
		if ( null === ai4seo_post_state_query( 'INSERT INTO {{analysis}} (generation,post_id,source_type,summary_type,source_mask,summary_mask,missing_meta,missing_media) VALUES ' . $payload['tuples'] . ' ON DUPLICATE KEY UPDATE source_type=VALUES(source_type),summary_type=VALUES(summary_type),source_mask=VALUES(source_mask),summary_mask=VALUES(summary_mask),missing_meta=VALUES(missing_meta),missing_media=VALUES(missing_media)', $payload['values'] ) ) {
			return false;
		}
	}
	foreach ( $counters as $bucket => $deltas ) {
		if ( ! ai4seo_apply_membership_counters(
			array(
				'generation' => $state['generation'],
				'area'       => $area,
				'bucket'     => $bucket,
			),
			$deltas
		) ) {
			return false;
		}
	}
	return true;
}

/**
 * Persist live queue/status entries with their numeric post type and stable sequence.
 *
 * @param int   $bucket Stable membership bucket.
 * @param array $delete_ids Identities removed from the bucket.
 * @param array $rows Bounded membership rows.
 */
function ai4seo_write_compact_operations( int $bucket, array $delete_ids, array $rows ): bool {
	if ( $delete_ids && null === ai4seo_post_state_query(
		'DELETE FROM {{operations}} WHERE bucket={{bucket}} AND post_id IN ({{ids}})',
		array(
			'bucket' => $bucket,
			'ids'    => $delete_ids,
		)
	) ) {
		return false;
	}
	if ( ! $rows ) {
		return true;
	}
	$types = ai4seo_compact_type_ids( array_column( $rows, 4 ) );
	if ( null === $types ) {
		return false;
	}
	$inserts = array();
	foreach ( $rows as $row ) {
		$inserts[] = array( $bucket, (int) $row[3], $types[ $row[4] ] );
	}
	$payload = ai4seo_build_post_state_insert_payload( $inserts );
	return null !== ai4seo_post_state_query( 'INSERT INTO {{operations}} (bucket,post_id,type_id) VALUES ' . $payload['tuples'] . ' ON DUPLICATE KEY UPDATE type_id=VALUES(type_id)', $payload['values'] );
}

/**
 * Mirror current FIFO rows under the shared transaction fence, including requeues and removals.
 *
 * @param int   $bucket Stable membership bucket.
 * @param array $ids Requested identities.
 */
function ai4seo_mirror_operative_packet( int $bucket, array $ids ): bool {
	$values = array(
		'bucket' => $bucket,
		'ids'    => $ids,
	);
	$rows   = ai4seo_post_state_query( 'SELECT membership_id,post_id,post_type FROM {{memberships}} WHERE area=1 AND generation=0 AND bucket={{bucket}} AND post_id IN ({{ids}})', $values, true );
	if ( null === $rows || null === ai4seo_post_state_query( 'DELETE FROM {{operations}} WHERE bucket={{bucket}} AND post_id IN ({{ids}})', $values ) ) {
		return false;
	}
	$types = ai4seo_compact_type_ids( array_column( $rows, 'post_type' ) );
	if ( null === $types ) {
		return false;
	}
	$target = array();
	foreach ( $rows as $row ) {
		$target[] = array( (int) $row['membership_id'], $bucket, (int) $row['post_id'], $types[ $row['post_type'] ] );
	}
	if ( ! $target ) {
		return true;
	}
	$payload = ai4seo_build_post_state_insert_payload( $target );
	return null !== ai4seo_post_state_query( 'INSERT INTO {{operations}} (membership_id,bucket,post_id,type_id) VALUES ' . $payload['tuples'], $payload['values'] );
}

/**
 * Start a fresh analysis in the same transaction as routing, invalidating old completion markers.
 *
 * @param array $previous Previously observed routing state or reset receipt.
 * @param array $next Replacement routing state.
 */
function ai4seo_publish_empty_analysis( array $previous, array $next ): bool {
	$last = max( $next['generation'], $next['building_generation'] ?? 0 );
	if ( $last >= PHP_INT_MAX ) {
		return false;
	}
	unset( $next['published_progress'], $next['building_generation'], $next['retired_generation'], $next['live_invalidated'] );
	$next['generation'] = $last + 1;
	$updates            = array(
		AI4SEO_ENVIRONMENTAL_VARIABLE_POSTS_TABLE_ANALYSIS_LAST_POST_ID => 0,
		AI4SEO_ENVIRONMENTAL_VARIABLE_POSTS_TABLE_ANALYSIS_PROGRESS   => array(),
		AI4SEO_ENVIRONMENTAL_VARIABLE_POSTS_TABLE_ANALYSIS_STATE      => 'idle',
	);
	return ai4seo_save_post_state_storage_status( $previous, $next ) && ! empty( ai4seo_bulk_update_environmental_variables( $updates, false )['success'] );
}

/**
 * Copy only generation-zero buckets, then compare both ordered streams before publishing.
 *
 * @param array $state Validated current routing state.
 */
function ai4seo_compact_copy_packet( array $state ): bool {
	global $wpdb;
	$next   = $state;
	$cursor = $next['compact_copy'];
	$bucket = $cursor['bucket'];
	$values = array(
		'bucket' => $bucket,
		'after'  => (int) $cursor['after'],
		'limit'  => ai4seo_post_state_batch_size(),
	);
	if ( $bucket <= 18 ) {
		if ( ! ai4seo_compact_membership_bit( 1, $bucket ) ) {
			$source = ai4seo_post_state_query( 'SELECT membership_id,post_id,post_type FROM {{memberships}} FORCE INDEX (queue_page) WHERE area=1 AND generation=0 AND bucket={{bucket}} AND membership_id>{{after}} ORDER BY membership_id LIMIT {{limit}}', $values, true );
			if ( null === $source ) {
				return false;
			}
			if ( $cursor['verify'] ) {
				$actual = ai4seo_post_state_query( 'SELECT o.membership_id,o.post_id,t.post_type FROM {{operations}} o LEFT JOIN {{type_names}} t ON t.type_id=o.type_id WHERE bucket={{bucket}} AND membership_id>{{after}} ORDER BY membership_id LIMIT {{limit}}', $values, true );
				if ( $actual !== $source ) {
					return false;
				}
			} elseif ( $source && ! ai4seo_mirror_operative_packet( $bucket, array_map( 'intval', array_column( $source, 'post_id' ) ) ) ) {
				return false;
			}
			if ( $source ) {
				$next['compact_copy']['after'] = (int) end( $source )['membership_id'];
				return ai4seo_save_post_state_storage_status( $state, $next );
			}
		}
		++$next['compact_copy']['bucket'];
		$next['compact_copy']['after'] = 0;
		return ai4seo_save_post_state_storage_status( $state, $next );
	}
	if ( ! $cursor['verify'] ) {
		$next['compact_copy'] = array(
			'bucket' => 1,
			'after'  => 0,
			'verify' => true,
		);
		return ai4seo_save_post_state_storage_status( $state, $next );
	}
	$sequence = ai4seo_post_state_query( 'SHOW TABLE STATUS WHERE Name={{name}}', array( 'name' => $wpdb->prefix . 'ai4seo_post_memberships' ), true );
	$next_id  = (int) ( $sequence[0]['Auto_increment'] ?? 0 );
	if ( $next_id < 1 ) {
		return false;
	}
	// Reserve the former high-water mark even if the last job was removed or the queue is empty.
	if ( $next_id > 1 && ( null === ai4seo_post_state_query( 'INSERT INTO {{operations}} (membership_id,bucket,post_id,type_id) VALUES ({{id}},0,0,0) ON DUPLICATE KEY UPDATE membership_id=membership_id', array( 'id' => $next_id - 1 ) )
		|| null === ai4seo_post_state_query( 'DELETE FROM {{operations}} WHERE bucket=0 AND post_id=0' ) ) ) {
		return false;
	}
	unset( $next['compact_copy'] );
	$next['compact'] = true;
	return ai4seo_publish_empty_analysis( $state, $next );
}

/**
 * Inspect physical tables by exact site prefix. Absence is distinct from failure.
 *
 * @param array $tables Physical tables from the closed plugin registry.
 */
function ai4seo_index_table_inventory( array $tables ): ?array {
	global $wpdb;
	$names = array();
	foreach ( $tables as $table ) {
		$names[ $wpdb->prefix . 'ai4seo_post_' . $table ] = $table;
	}
	$rows = ai4seo_post_state_query( 'SELECT TABLE_NAME,DATA_LENGTH,INDEX_LENGTH FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ({{names}})', array( 'names' => array_keys( $names ) ), true );
	if ( null === $rows ) {
		return null;
	}
	$inventory = array();
	foreach ( $rows as $row ) {
		if ( ! isset( $names[ $row['TABLE_NAME'] ] ) ) {
			return null;
		}
		$inventory[ $names[ $row['TABLE_NAME'] ] ] = (int) $row['DATA_LENGTH'] + (int) $row['INDEX_LENGTH'];
	}
	return $inventory;
}

/**
 * Release one verified table with a short metadata lock wait and checked postcondition.
 *
 * @param string $table Verified site-local table.
 * @param string $lock Owned site-local worker lock.
 * @param bool   $truncate Retain an empty table for new writes.
 */
function ai4seo_release_index_table( string $table, string $lock, bool $truncate = false ): bool {

	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Session-local timeout must be restored after schema inspection and DDL.
	$timeout = $wpdb->get_var( 'SELECT @@SESSION.lock_wait_timeout' );
	if ( ! is_numeric( $timeout ) || ! ai4seo_is_database_advisory_lock_owned_by_current_connection( $lock )
		|| null === ai4seo_post_state_query( 'SET SESSION lock_wait_timeout={{seconds}}', array( 'seconds' => 2 ) ) ) {
		return false;
	}
	try {
		$inventory = ai4seo_index_table_inventory( array( $table ) );
		if ( array() === $inventory ) {
			$released = ! $truncate;
		} elseif ( null === $inventory ) {
			$released = false;
		} else {
			if ( 'memberships' === $table ) {
				$schema = ai4seo_ensure_post_state_schema( $table );
			} elseif ( in_array( $table, array( 'analysis', 'operations' ), true ) ) {
				$schema = ai4seo_compact_index_schema( array( $table ), false );
			} else {
				$schema = ai4seo_ensure_title_order_schema( $table );
			}
			$released = $schema['success'] && ai4seo_is_database_advisory_lock_owned_by_current_connection( $lock )
				&& null !== ai4seo_post_state_query( ( $truncate ? 'TRUNCATE TABLE ' : 'DROP TABLE ' ) . '{{' . $table . '}}' )
				&& ( $truncate ? array() === ai4seo_post_state_query( 'SELECT 1 FROM {{' . $table . '}} LIMIT 1', array(), true ) : array() === ai4seo_index_table_inventory( array( $table ) ) );
		}
	} finally {
		$restored = ai4seo_post_state_query( 'SET SESSION lock_wait_timeout={{seconds}}', array( 'seconds' => (int) $timeout ) );
	}
	return $released && null !== $restored && ai4seo_is_database_advisory_lock_owned_by_current_connection( $lock );
}

/**
 * Read the durable receipt independently of the resettable environment map.
 *
 * @param array|null $snapshot Exact option snapshot, when already read under the worker lock.
 */
function ai4seo_read_index_maintenance( ?array $snapshot = null ): ?array {
	$snapshot = $snapshot ?? ai4seo_get_raw_option_snapshot( AI4SEO_INDEX_MAINTENANCE_OPTION );
	if ( null === $snapshot ) {
		return null;
	}
	$value = $snapshot['exists'] ? $snapshot['value'] : AI4SEO_INITIAL_INDEX_MAINTENANCE;
	return is_array( $value ) && in_array( $value['phase'] ?? '', array( 'titles', 'copy', 'retire', 'analysis', 'idle' ), true )
		&& is_bool( $value['reset'] ?? null ) && is_bool( $value['enabled'] ?? null ) && is_int( $value['bytes'] ?? null )
		&& $value['bytes'] >= 0 && ( ! isset( $value['repair'] ) || is_bool( $value['repair'] ) )
		&& is_string( $value['request'] ?? null ) && ( '' === $value['request'] || wp_is_uuid( $value['request'], 4 ) ) && is_string( $value['reason'] ?? null ) ? $value : null;
}

/**
 * Bind a confirmed reset to the last request or to the exact bytes of a damaged receipt.
 *
 * @param array|null $snapshot Exact option row. A database read failure cannot authorize a reset.
 */
function ai4seo_index_reset_receipt( ?array $snapshot ): ?string {
	if ( null === $snapshot ) {
		return null;
	}
	$journal = ai4seo_read_index_maintenance( $snapshot );
	return $journal['request'] ?? hash( 'sha256', $snapshot['raw_value'] );
}

/**
 * Write a checkpoint under the site worker lock with an additional optimistic check.
 *
 * @param array $before Expected maintenance receipt.
 * @param array $after Replacement maintenance receipt.
 */
function ai4seo_save_index_maintenance( array $before, array $after ): bool {
	$snapshot = ai4seo_get_raw_option_snapshot( AI4SEO_INDEX_MAINTENANCE_OPTION );
	return null !== $snapshot && ( ! $snapshot['exists'] || $snapshot['value'] === $before )
		&& true === ai4seo_compare_and_swap_option_snapshot( AI4SEO_INDEX_MAINTENANCE_OPTION, $snapshot, $after, false );
}

/**
 * Execute one recoverable maintenance phase under the existing site-local title lock.
 *
 * @param string $lock Owned site-local worker lock.
 * @param float  $deadline Soft packet deadline in seconds.
 */
function ai4seo_run_index_maintenance( string $lock, float $deadline ): array {
	$journal = ai4seo_read_index_maintenance();
	$raw     = ai4seo_decode_settings_snapshot( ai4seo_get_raw_option_snapshot( AI4SEO_SETTINGS_OPTION_NAME ) );
	$enabled = is_array( $raw ) ? ai4seo_normalize_setting_input( AI4SEO_SETTING_NATURAL_TITLE_INDEX, $raw[ AI4SEO_SETTING_NATURAL_TITLE_INDEX ] ?? false ) : null;
	if ( null === $journal || ! is_bool( $enabled ) ) {
		return ai4seo_plugin_update_step_result( 'blocked', 'maintenance_settings_unreadable' );
	}
	$snapshot = ai4seo_get_raw_option_snapshot( AI4SEO_INDEX_MAINTENANCE_OPTION );
	if ( null === $snapshot || ( ! $snapshot['exists'] && ! ai4seo_save_index_maintenance( $journal, $journal ) ) ) {
		return ai4seo_plugin_update_step_result( 'deferred', 'maintenance_checkpoint_unwritable' );
	}
	$next  = $journal;
	$title = $enabled && 'idle' === $next['phase'] ? ai4seo_read_title_order_state() : array();
	if ( 'idle' === $next['phase'] && ( ( $next['enabled'] && ! $enabled ) || ( $title && ai4seo_title_order_signature() !== $title['signature'] ) ) ) {
		$next['phase'] = 'titles';
	}
	if ( 'idle' === $next['phase'] ) {
		if ( $enabled !== $next['enabled'] ) {
			$next['enabled'] = $enabled;
			if ( ! ai4seo_save_index_maintenance( $journal, $next ) ) {
				return ai4seo_plugin_update_step_result( 'pending', 'maintenance_checkpoint_changed' );
			}
		}
		return ai4seo_plugin_update_step_result( 'completed' );
	}
	$storage = ai4seo_read_post_state_storage_status();
	$reason  = '';
	if ( null === $storage ) {
		$reason = 'storage_checkpoint_unreadable';
	} elseif ( 'titles' === $next['phase'] ) {
		$tables    = array( 'title_rows', 'title_runs', 'title_source', 'title_positions', 'title_blocks', 'title_counts' );
		$inventory = ai4seo_index_table_inventory( $tables );
		$title     = ai4seo_read_title_order_state();
		if ( null === $inventory ) {
			$reason = 'title_inventory_unreadable';
		} else {
			$detach_title = static function () use ( $title ): bool {
				if ( null !== $title ) {
					return ai4seo_save_title_order_state( $title, array() );
				}
				$snapshot = ai4seo_get_raw_option_snapshot( AI4SEO_ENVIRONMENTAL_VARIABLES_OPTION_NAME );
				if ( ! is_array( $snapshot['value'] ?? null ) ) {
					return false;
				}
				$overrides = $snapshot['value'];
				unset( $overrides[ AI4SEO_ENVIRONMENTAL_VARIABLE_TITLE_ORDER ] );
				$autoload = in_array( $snapshot['autoload'], array( 'yes', 'on', 'auto-on', 'auto' ), true );
				return true === ai4seo_compare_and_swap_option_snapshot( AI4SEO_ENVIRONMENTAL_VARIABLES_OPTION_NAME, $snapshot, $overrides, $autoload );
			};
			if ( array() !== $title && ! ai4seo_post_state_transaction( $detach_title ) ) {
				return ai4seo_plugin_update_step_result( 'deferred', 'title_worker_busy' );
			}
			foreach ( $tables as $table ) {
				if ( ! isset( $inventory[ $table ] ) ) {
					continue;
				}
				if ( ! ai4seo_release_index_table( $table, $lock ) ) {
					$reason = 'could_not_remove_' . $table;
					break;
				}
				$next['bytes'] += $inventory[ $table ];
			}
			if ( '' === $reason ) {
				if ( in_array( $storage['phase'] ?? '', array( 'active', 'export_wait', 'export' ), true )
					&& null === ai4seo_post_state_query(
						'DELETE FROM {{work}} WHERE kind={{kind}} LIMIT {{limit}}',
						array(
							'kind'  => AI4SEO_TITLE_ORDER_WORK_KIND,
							'limit' => ai4seo_post_state_batch_size(),
						)
					) ) {
					$reason = 'title_work_cleanup_failed';
				} elseif ( 'active' !== ( $storage['phase'] ?? '' ) || array() === ai4seo_read_post_state_work( AI4SEO_TITLE_ORDER_WORK_KIND, null, 1 ) ) {
					$next['phase'] = 'legacy' === ( $storage['phase'] ?? '' ) && empty( $storage['manifest'] ) && ! $next['reset'] ? 'idle' : 'copy';
				}
			}
		}
	} elseif ( 'legacy' === ( $storage['phase'] ?? '' ) ) {
		// Only a completed export with a digest for every source makes the former tables disposable.
		$sources  = ai4seo_post_state_migration_sources();
		$exported = count( $sources ) === $storage['source'] && count( $sources ) === count( $storage['manifest'] )
			&& ! array_diff_key( $sources, $storage['manifest'] ) && ! in_array( '', $storage['manifest'], true );
		if ( $exported && ! ai4seo_release_index_table( 'memberships', $lock ) ) {
			$reason = 'could_not_retire_memberships';
		} elseif ( $exported && ! ai4seo_release_index_table( 'analysis', $lock ) ) {
			$reason = 'could_not_clear_analysis';
		} elseif ( $exported && ! ai4seo_release_index_table( 'operations', $lock ) ) {
			$reason = 'could_not_retire_operations';
		} elseif ( $next['reset'] && ! ai4seo_reset_posts_table_analysis() ) {
			$reason = 'legacy_analysis_busy';
		} else {
			$next['phase'] = 'idle';
			if ( $next['reset'] ) {
				$next['repair'] = true;
			}
		}
	} elseif ( 'active' !== ( $storage['phase'] ?? '' ) ) {
		$reason = 'waiting_for_storage_transition';
	} elseif ( 'copy' === $next['phase'] ) {
		if ( ! empty( $storage['compact'] ) ) {
			$next['phase'] = 'retire';
		} elseif ( ! isset( $storage['compact_copy'] ) ) {
			$schema = ai4seo_compact_index_schema( array( 'type_names', 'operations', 'analysis' ) );
			if ( ! $schema['success'] ) {
				$reason = $schema['reason'];
			} else {
				$begin_copy = static function ( array $current ): bool {
					if ( 'active' !== $current['phase'] || isset( $current['compact'] ) || isset( $current['compact_copy'] )
						|| array() !== ai4seo_post_state_query( 'SELECT post_id FROM {{work}} WHERE kind IN (5,14) LIMIT 1', array(), true )
						|| array() !== ai4seo_post_state_query( 'SELECT membership_id FROM {{memberships}} WHERE generation=0 AND (area<>1 OR bucket NOT IN (4,5,6,7,8,9,13,14,15,16,17,18)) LIMIT 1', array(), true )
						|| array() !== ai4seo_post_state_query( 'SELECT membership_id FROM {{operations}} LIMIT 1', array(), true )
						|| array() !== ai4seo_post_state_query( 'SELECT post_id FROM {{analysis}} LIMIT 1', array(), true ) ) {
						return false;
					}
					$copy                 = $current;
					$copy['compact_copy'] = array(
						'bucket' => 1,
						'after'  => 0,
						'verify' => false,
					);
					return ai4seo_save_post_state_storage_status( $current, $copy );
				};
				if ( ! ai4seo_post_state_transaction( $begin_copy ) ) {
					$leases = ai4seo_post_state_query( 'SELECT post_id FROM {{work}} WHERE kind IN (5,14) LIMIT 1', array(), true );
					$reason = $leases ? 'waiting_for_active_claims' : 'operative_target_not_ready';
				}
			}
		} else {
			$analysis_lock = ai4seo_get_posts_table_analysis_database_lock_name();
			if ( ! ai4seo_acquire_database_advisory_lock( $analysis_lock ) ) {
				$reason = 'analysis_busy';
			} else {
				try {
					do {
						$ok = ai4seo_post_state_transaction(
							static function ( array $current ): bool {
								return 'active' === $current['phase'] && isset( $current['compact_copy'] ) && ai4seo_compact_copy_packet( $current );
							},
							$analysis_lock
						);
						if ( ! $ok ) {
							$reason = 'operative_copy_or_verification_failed';
							break;
						}
						$storage = ai4seo_read_post_state_storage_status();
						if ( ! empty( $storage['compact'] ) ) {
							$next['phase'] = 'retire';
							break;
						}
					} while ( microtime( true ) < $deadline );
				} finally {
					ai4seo_release_database_advisory_lock( $analysis_lock );
				}
			}
		}
	} elseif ( 'retire' === $next['phase'] ) {
		$legacy_titles = ai4seo_index_table_inventory( array( 'title_rows' ) );
		if ( null === $legacy_titles ) {
			$reason = 'title_inventory_unreadable';
		} elseif ( $legacy_titles ) {
			$next['phase'] = 'titles';
		} elseif ( empty( $storage['compact'] ) || ! ai4seo_compact_index_schema( array( 'operations', 'type_names' ), false )['success'] || ! ai4seo_release_index_table( 'memberships', $lock ) ) {
			$reason = 'could_not_retire_memberships';
		} else {
			$next['phase']  = $next['reset'] ? 'analysis' : 'idle';
			$next['repair'] = true;
		}
	} elseif ( 'analysis' === $next['phase'] ) {
		$analysis_lock = ai4seo_get_posts_table_analysis_database_lock_name();
		if ( empty( $storage['compact'] ) || ! ai4seo_acquire_database_advisory_lock( $analysis_lock ) ) {
			$reason = 'analysis_busy';
		} else {
			try {
				$ok = ai4seo_post_state_transaction(
					static function ( array $current ) use ( $next ): bool {
						if ( 'active' !== $current['phase'] || empty( $current['compact'] ) ) {
							return false;
						}
						if ( ( $current['resetting_analysis'] ?? '' ) === $next['request'] ) {
							return true;
						}
						$current_reset                       = $current;
						$current_reset['resetting_analysis'] = $next['request'];
						return ai4seo_publish_empty_analysis( $current, $current_reset );
					},
					$analysis_lock
				);
				if ( $ok && array() === ai4seo_index_table_inventory( array( 'analysis' ) ) ) {
					$ok = ai4seo_compact_index_schema( array( 'analysis' ) )['success'];
				}
				if ( ! $ok || ! ai4seo_release_index_table( 'analysis', $lock, true ) ) {
					$reason = 'could_not_clear_analysis';
				} else {
					// Publish the receipt and remove the write fence atomically. Replaying a lost response never truncates new rows.
					$next['phase']   = 'idle';
					$next['repair']  = true;
					$next['reset']   = false;
					$next['reason']  = '';
					$next['enabled'] = $enabled;
					$ok              = ai4seo_post_state_transaction(
						static function ( array $current ) use ( $journal, $next ): bool {
							$ready = $current;
							unset( $ready['resetting_analysis'] );
							return ( $current['resetting_analysis'] ?? '' ) === $next['request'] && ai4seo_save_post_state_storage_status( $current, $ready ) && ai4seo_save_index_maintenance( $journal, $next );
						},
						$analysis_lock
					);
					return ai4seo_plugin_update_step_result( $ok ? 'completed' : 'pending', $ok ? '' : 'analysis_checkpoint_changed' );
				}
			} finally {
				ai4seo_release_database_advisory_lock( $analysis_lock );
			}
		}
	}
	$next['reason'] = $reason;
	if ( 'idle' === $next['phase'] ) {
		$next['reset']   = false;
		$next['enabled'] = $enabled;
	}
	if ( $next !== $journal && ! ai4seo_save_index_maintenance( $journal, $next ) ) {
		return ai4seo_plugin_update_step_result( 'pending', 'maintenance_checkpoint_changed' );
	}
	if ( 'idle' === $next['phase'] ) {
		ai4seo_schedule_background_job_checked( AI4SEO_ANALYSE_PLUGIN_PERFORMANCE_CRON_JOB_NAME, 20 );
		return ai4seo_plugin_update_step_result( 'completed' );
	}
	return ai4seo_plugin_update_step_result( '' === $reason ? 'pending' : 'deferred', '' !== $reason ? $reason : 'index_maintenance_in_progress' );
}

/**
 * Register a confirmed reset once. Stale forms cannot start another generation.
 *
 * @param string $request UUID of the confirmed reset.
 * @param string $previous Previously observed routing state or reset receipt.
 */
function ai4seo_request_index_reset( string $request, string $previous ): bool {
	$lock = ai4seo_get_title_order_lock_name();
	if ( ! wp_is_uuid( $request, 4 ) || ! ai4seo_acquire_database_advisory_lock( $lock ) ) {
		return false;
	}
	try {
		$snapshot = ai4seo_get_raw_option_snapshot( AI4SEO_INDEX_MAINTENANCE_OPTION );
		if ( null === $snapshot ) {
			return false;
		}
		$journal = ai4seo_read_index_maintenance( $snapshot );
		if ( null === $journal ) {
			if ( ai4seo_index_reset_receipt( $snapshot ) !== $previous || null === ai4seo_read_post_state_storage_status() ) {
				return false;
			}
			$next            = AI4SEO_INITIAL_INDEX_MAINTENANCE;
			$next['request'] = $request;
			$next['reset']   = true;
			return true === ai4seo_compare_and_swap_option_snapshot( AI4SEO_INDEX_MAINTENANCE_OPTION, $snapshot, $next );
		}
		if ( $journal['request'] === $request ) {
			return true;
		}
		if ( $journal['request'] !== $previous || $journal['reset'] ) {
			return false;
		}
		$next            = $journal;
		$next['phase']   = 'titles';
		$next['reset']   = true;
		$next['request'] = $request;
		$next['bytes']   = 0;
		$next['reason']  = '';
		return ai4seo_save_index_maintenance( $journal, $next );
	} finally {
		ai4seo_release_database_advisory_lock( $lock );
	}
}

/** Describe physical cleanup and the two independent rebuilds for site administrators. */
function ai4seo_get_index_maintenance_status(): array {
	$journal = ai4seo_read_index_maintenance();
	if ( null === $journal ) {
		return array(
			'readable'                  => false,
			'pending'                   => false,
			'waiting'                   => false,
			'natural_sorting_available' => false,
			'summary'                   => __( 'Maintenance status unavailable.', 'ai-for-seo' ),
			'details'                   => __( 'The maintenance checkpoint could not be read.', 'ai-for-seo' ),
		);
	}
	$phases  = array(
		'titles'   => __( 'Removing the previous title tables.', 'ai-for-seo' ),
		'copy'     => __( 'Transferring and verifying queue entries and manual preferences.', 'ai-for-seo' ),
		'retire'   => __( 'Releasing the old membership table.', 'ai-for-seo' ),
		'analysis' => __( 'Resetting the derived analysis data.', 'ai-for-seo' ),
		'idle'     => __( 'Table cleanup completed.', 'ai-for-seo' ),
	);
	$message = 'operative_target_not_ready' === $journal['reason']
		? __( 'SOOZ is waiting for its new storage to be ready before it can transfer queued jobs and saved preferences.', 'ai-for-seo' )
		: $phases[ $journal['phase'] ];
	$waiting = '' !== $journal['reason'];
	if ( $waiting ) {
		/* translators: %s: Diagnostic reason identifying the pending operation. */
		$message .= ' ' . sprintf( __( 'Diagnostic code: %s.', 'ai-for-seo' ), $journal['reason'] );
	}
	$title                     = ai4seo_read_title_order_state();
	$natural                   = ai4seo_get_setting( AI4SEO_SETTING_NATURAL_TITLE_INDEX );
	$natural_sorting_available = $natural && 'ready' === ( $title['phase'] ?? '' ) && 'idle' === $journal['phase'];
	if ( $natural && 'ready' !== ( $title['phase'] ?? '' ) ) {
		$message .= ' ' . __( 'The natural title index is pending.', 'ai-for-seo' );
	}
	if ( $journal['bytes'] ) {
		/* translators: %s: Estimated database size of the removed tables. */
		$message .= ' ' . sprintf( __( 'Estimated size of removed tables: %s.', 'ai-for-seo' ), size_format( $journal['bytes'] ) );
	}
	$pending = $waiting || 'idle' !== $journal['phase'] || ! empty( $journal['repair'] ) || ( $natural && ! $natural_sorting_available );
	$summary = $pending ? __( 'Maintenance in progress.', 'ai-for-seo' ) : __( 'Maintenance complete.', 'ai-for-seo' );
	if ( $waiting ) {
		$summary = __( 'Waiting to continue.', 'ai-for-seo' );
	}

	return array(
		'readable'                  => true,
		'pending'                   => $pending,
		'waiting'                   => $waiting,
		'natural_sorting_available' => $natural_sorting_available,
		'summary'                   => $summary,
		'details'                   => $message,
	);
}

/**
 * Read all requested flags in at most two indexed probes per ID packet.
 *
 * @param array $ids Requested identities.
 * @param array $options Requested membership options.
 * @param int   $area Source or summary area.
 * @param array $state Validated current routing state.
 */
function ai4seo_read_compact_memberships( array $ids, array $options, int $area, array $state ): ?array {
	$result = array_fill_keys( $options, array() );
	$live   = array();
	$bits   = array();
	foreach ( $options as $option ) {
		$key = ai4seo_post_state_key( $option, $area, $state );
		if ( null === $key ) {
			return null;
		}
		if ( $key['generation'] ) {
			$bits[ $option ] = ai4seo_compact_membership_bit( $area, $key['bucket'] );
		} else {
			$live[ $key['bucket'] ] = $option;
		}
	}
	$family  = 1 === $area ? 'source' : 'summary';
	$packets = $ids ? array_chunk( $ids, ai4seo_post_state_batch_size() ) : array( array() );
	foreach ( $packets as $packet ) {
		$where = $packet ? 'post_id IN ({{ids}})' : '1=0';
		if ( $bits ) {
			$rows = ai4seo_post_state_query(
				'SELECT a.post_id,a.' . $family . '_mask AS mask,t.post_type FROM {{analysis}} a LEFT JOIN {{type_names}} t ON t.type_id=a.' . $family . '_type WHERE a.generation={{generation}} AND ' . $where,
				array(
					'ids'        => $packet,
					'generation' => $state['generation'],
				),
				true
			);
			if ( null === $rows ) {
				return null;
			}
			foreach ( $rows as $row ) {
				if ( (int) $row['mask'] && null === $row['post_type'] ) {
					return null;
				}
				foreach ( $bits as $option => $bit ) {
					if ( (int) $row['mask'] & $bit ) {
						$result[ $option ][ (int) $row['post_id'] ] = $row['post_type'];
					}
				}
			}
		}
		if ( $live ) {
			$rows = ai4seo_post_state_query(
				'SELECT o.post_id,o.bucket,t.post_type FROM {{operations}} o LEFT JOIN {{type_names}} t ON t.type_id=o.type_id WHERE bucket IN ({{buckets}}) AND ' . $where,
				array(
					'ids'     => $packet,
					'buckets' => array_keys( $live ),
				),
				true
			);
			if ( null === $rows ) {
				return null;
			}
			foreach ( $rows as $row ) {
				if ( null === $row['post_type'] ) {
					return null;
				}
				$result[ $live[ (int) $row['bucket'] ] ][ (int) $row['post_id'] ] = $row['post_type'];
			}
		}
	}
	return $result;
}
