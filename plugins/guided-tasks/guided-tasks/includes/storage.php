<?php
/**
 * Upgrade site-local storage while preserving guide IDs and active sessions.
 *
 * @package GuidedTasks
 */

namespace VexMedia\GuidedTasks;

defined( 'ABSPATH' ) || exit;

/** Post types used by the guide repository and importers. */
function guide_post_types() {
	if ( is_multisite() && ms_is_switched() ) {
		migrate_storage();
	}
	return array( 'guided_tasks_guide' );
}

/**
 * Rename stored metadata without rewriting its value or another site's progress.
 * An existing destination wins if a site already has records from both versions.
 *
 * @param string $kind Metadata type (post or user).
 * @param string $old_name Previous key.
 * @param string $new_name Current key.
 * @return bool Whether every batch completed.
 */
function migrate_meta_key( $kind, $old_name, $new_name ) {
	global $wpdb;
	$table  = 'user' === $kind ? $wpdb->usermeta : $wpdb->postmeta;
	$column = 'user' === $kind ? 'user_id' : 'post_id';
	do {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Key-only migration, bounded by the indexed legacy key; metadata caches are invalidated below.
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT %i FROM %i WHERE meta_key = %s LIMIT 100', $column, $table, $old_name ) );
		if ( $wpdb->last_error ) {
			return false;
		}
		foreach ( $ids as $id ) {
			if ( metadata_exists( $kind, $id, $new_name ) ) {
				delete_metadata( $kind, $id, $old_name );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Only change the key. Preserve the exact stored bytes and clear the affected object's metadata cache.
				$wpdb->query( $wpdb->prepare( 'UPDATE %i SET meta_key = %s WHERE %i = %d AND meta_key = %s', $table, $new_name, $column, $id, $old_name ) );
				wp_cache_delete( $id, $kind . '_meta' );
			}
			if ( metadata_exists( $kind, $id, $old_name ) ) {
				return false;
			}
		}
		$batch_size = count( $ids );
	} while ( 100 === $batch_size );
	return true;
}

/** One-time, retryable migration for each site. The completion marker is written last. */
function migrate_storage() {
	if ( get_option( 'guided_tasks_storage_migrated_at' ) ) {
		return;
	}
	global $wpdb;
	foreach ( array( 'retention', 'delete' ) as $suffix ) {
		$previous = get_option( 'vgt_' . $suffix, null );
		if ( null !== $previous ) {
			$key = 'guided_tasks_' . $suffix;
			if ( ! add_option( $key, $previous ) && null === get_option( $key, null ) ) {
				return;
			}
			delete_option( 'vgt_' . $suffix );
		}
	}
	do {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Include all post statuses and avoid warming caches for entire guide documents at once.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s LIMIT 100", 'vgt_guide' ) );
		if ( $wpdb->last_error ) {
			return;
		}
		foreach ( $ids as $id ) {
			if ( false === set_post_type( $id, 'guided_tasks_guide' ) ) {
				return;
			}
		}
		$batch_size = count( $ids );
	} while ( 100 === $batch_size );
	$site = $wpdb->get_blog_prefix();
	if ( ! migrate_meta_key( 'post', '_vgt_dashboard_pin', '_guided_tasks_dashboard_pin' ) || ! migrate_meta_key( 'user', $site . 'vgt_run', $site . 'guided_tasks_run' ) ) {
		return;
	}
	delete_option( 'guided_tasks_storage_prefix' );
	delete_option( 'guided_tasks_legacy_imports' );
	add_option( 'guided_tasks_storage_migrated_at', time() );
}

/**
 * Honour unexpired pre-upgrade checkout and completion transients in their
 * original backend (including external object caches) for their one-day lifetime.
 *
 * @param string $suffix Checkout user or proof token.
 * @return mixed
 */
function read_upgrade_transient( $suffix ) {
	$value = get_transient( 'guided_tasks_' . $suffix );
	if ( false === $value && time() <= (int) get_option( 'guided_tasks_storage_migrated_at', time() ) + DAY_IN_SECONDS ) {
		return get_transient( 'vgt_' . $suffix );
	}
	return $value;
}

/**
 * Invalidate both generations when a user exits or changes the observed object.
 *
 * @param string $token Session token.
 */
function clear_proof( $token ) {
	delete_transient( 'guided_tasks_proof_' . $token );
	delete_transient( 'vgt_proof_' . $token );
}
