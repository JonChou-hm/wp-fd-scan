<?php
/**
 * Current user sessions and server-observed outcomes.
 *
 * @package GuidedTasks
 */

namespace VexMedia\GuidedTasks;

defined( 'ABSPATH' ) || exit;

/**
 * Namespace personal progress to the current site.
 *
 * @param string $key Site-local setting suffix.
 * @return string
 */
function user_key( $key ) {
	if ( is_multisite() && ms_is_switched() ) {
		migrate_storage();
	}
	global $wpdb;
	return $wpdb->get_blog_prefix() . 'guided_tasks_' . $key;
}

/**
 * Read unexpired progress for the authenticated account.
 *
 * @return array|null
 */
function run_state() {
	$run = get_user_meta( get_current_user_id(), user_key( 'run' ), true );
	return is_array( $run ) && $run['expires'] > time() ? $run : null;
}

/**
 * Write progress with an optional previous-state check.
 *
 * @param array      $run Current run state.
 * @param array|null $previous Previously read state for concurrent update detection.
 * @return array|\WP_Error
 */
function store_run( $run, $previous = null ) {
	$run['expires'] = time() + DAY_IN_SECONDS * retention();
	if ( null !== $previous ) {
		if ( $run !== $previous && ! update_user_meta( get_current_user_id(), user_key( 'run' ), $run, $previous ) ) {
			return problem( 'Progress changed in another tab. Refresh to continue.', 409 );
		}
	} else {
		update_user_meta( get_current_user_id(), user_key( 'run' ), $run );
	}
	return $run;
}

/**
 * Return the configured retention period in days.
 *
 * @return int
 */
function retention() {
	return min( 365, max( 1, (int) get_option( 'guided_tasks_retention', 30 ) ) );
}

/**
 * Erase expired per-user progress and notify extensions.
 *
 * @return void
 */
function cleanup() {
	$key = user_key( 'run' );
	// Iterate only accounts with plugin state. Offset-free pagination avoids skipped rows on deletion.
	global $wpdb;
	$last = 0;
	do {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Cursor-based, uncached maintenance scan reads live expiry state in bounded batches.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key=%s AND user_id>%d ORDER BY user_id LIMIT 200", $key, $last ) );
		foreach ( $ids as $id ) {
			$state = get_user_meta( $id, $key, true );
			if ( ! is_array( $state ) || ( $state['expires'] ?? 0 ) <= time() ) {
				delete_user_meta( $id, $key, $state );
			}
			$last = (int) $id;
		}
		$batch_size = count( $ids );
	} while ( 200 === $batch_size );
	do_action( 'guided_tasks_retention_cleanup', retention() );
}

/**
 * Record an observed outcome for the armed user and object.
 *
 * @param string $kind Registered outcome identifier.
 * @param int    $object_id Bound object ID, or zero for site settings.
 * @param string $detail Public outcome status.
 * @return void
 */
function observe( $kind, $object_id, $detail = '' ) {
	$run = run_state();
	if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! $run || 'active' !== $run['status'] || ! $run['armed'] || ( $run['session'] ?? '' ) !== wp_hash( wp_get_session_token() ) || $run['outcome'] !== $kind || ( $run['object'] && $run['object'] !== (int) $object_id ) ) {
		return;
	}
	// Evidence is written independently of progress so a simultaneous progress request cannot erase it.
	set_transient(
		'guided_tasks_proof_' . $run['token'],
		array(
			'object'  => (int) $object_id,
			'outcome' => $kind,
			'detail'  => sanitize_key( $detail ),
			'time'    => time(),
		),
		DAY_IN_SECONDS
	);
}

/**
 * Observe a successful native post or page write.
 *
 * @param int      $id WordPress object ID.
 * @param \WP_Post $post Persisted post.
 * @param bool     $update Whether the post already existed.
 * @return void
 */
function observe_post( $id, $post, $update ) {
	if ( ! $update || wp_is_post_autosave( $id ) || wp_is_post_revision( $id ) || ! in_array( $post->post_status, array( 'draft', 'pending', 'private', 'future', 'publish' ), true ) || ! current_user_can( 'edit_post', $id ) ) {
		return;
	}
	$run = run_state();
	if ( ! $run || $run['object'] !== $id || ! in_array( $run['screen'], array( $post->post_type . '-edit', $post->post_type . '-new' ), true ) ) {
		return;
	}
	observe( 'saved', $id, $post->post_status );
	if ( 'publish' === $post->post_status ) {
		observe( 'published', $id, 'publish' );
	}
}

/**
 * Observe a term save for the taxonomy being guided.
 *
 * @param int    $id WordPress object ID.
 * @param int    $tt_id Term taxonomy ID.
 * @param string $taxonomy Taxonomy slug.
 * @return void
 */
function observe_term( $id, $tt_id, $taxonomy ) {
	$run = run_state();
	$tax = get_taxonomy( $taxonomy );
	if ( $run && $tax && ( $tax->_builtin ? $taxonomy : 'tax-' . $taxonomy ) === $run['screen'] && current_user_can( $tax->cap->edit_terms ) ) {
		observe( 'term', $id, $taxonomy );
	}
}
/**
 * Observe a native upload for a user with media access.
 *
 * @param int $id WordPress object ID.
 * @return void
 */
function observe_attachment( $id ) {
	if ( current_user_can( 'upload_files' ) ) {
		observe( 'uploaded', $id, 'attachment' );
	}
}

/**
 * Start a new authorised guide session.
 *
 * @param \WP_REST_Request $request Authenticated request.
 * @return array|\WP_Error
 */
function start_run( $request ) {
	$g = record( $request['guide'] );
	if ( ! available( $g, true ) || ! $g['steps'] ) {
		return problem( 'This guide is unavailable for your account.', 403 );
	}
	$run = store_run(
		array(
			'guide'   => $g['id'],
			'version' => $g['version'],
			'token'   => wp_generate_uuid4(),
			'index'   => 0,
			'status'  => 'active',
			'outcome' => $g['outcome'],
			'object'  => 0,
			'armed'   => false,
			'screen'  => $g['start'],
			'trail'   => array(),
		)
	);
	do_action( 'guided_tasks_activity', 'start', $run, '' );
	return $run;
}

/**
 * Validate and apply an explicit run transition.
 *
 * @param \WP_REST_Request $r Authenticated request.
 * @return array|\WP_Error
 */
function update_run( $r ) {
	$run = run_state();
	if ( ! $run || $r['token'] !== $run['token'] ) {
		return problem( 'This session ended or another guide started.', 409 );
	}
	$guide = record( $run['guide'] );
	if ( ! available( $guide, true ) || $guide['version'] !== $run['version'] ) {
		return problem( 'This guide has changed or is unavailable. Return to My Guides.', 409 );
	}
	$previous = $run;
	$action   = $r['action'];
	if ( 'exit' === $action ) {
		delete_user_meta( get_current_user_id(), user_key( 'run' ) );
		clear_proof( $run['token'] );
		do_action( 'guided_tasks_activity', 'exit', $run, '' );
		return array( 'status' => 'cancelled' );
	}
	if ( 'completed' === $run['status'] ) {
		return problem( 'This run has finished.', 409 );
	}
	switch ( $action ) {
		case 'pause':
		case 'resume':
			$run['status'] = 'pause' === $action ? 'paused' : 'active';
			break;
		case 'position':
			if ( 'active' !== $run['status'] || ! is_int( $r['index'] ) || $r['index'] < 0 || $r['index'] > count( $guide['steps'] ) ) {
				return problem( 'Invalid step.' );
			}
			$run['index'] = $r['index'];
			break;
		case 'arm':
			if ( 'active' !== $run['status'] || ! is_string( $r['screen'] ) || ! isset( screens()[ $r['screen'] ] ) || ! current_user_can( screens()[ $r['screen'] ][2] ) ) {
				return problem( 'Unavailable screen.', 403 );
			}
			$object = absint( $r['object'] );
			if ( $object && ! current_user_can( 'edit_post', $object ) ) {
				return problem( 'Unavailable item.', 403 );
			}
			if ( $run['object'] !== $object || $run['screen'] !== $r['screen'] ) {
				clear_proof( $run['token'] );
			}
			$run['armed']   = true;
			$run['session'] = wp_hash( wp_get_session_token() );
			$run['object']  = $object;
			$run['screen']  = $r['screen'];
			break;
		case 'finish':
			if ( 'active' !== $run['status'] || count( $guide['steps'] ) !== $run['index'] ) {
				return problem( 'Finish the guide steps first.', 409 );
			}
			$receipt = read_upgrade_transient( 'proof_' . $run['token'] );
			$proof   = $receipt;
			if ( $proof && in_array( $guide['outcome'], array( 'saved', 'published' ), true ) ) {
				$status = get_post_status( $proof['object'] );
				$proof  = current_user_can( 'edit_post', $proof['object'] ) && ( 'published' === $guide['outcome'] ? 'publish' === $status : in_array( $status, array( 'draft', 'pending', 'private', 'future', 'publish' ), true ) );
			}
			if ( 'manual' !== $guide['outcome'] && ! $proof ) {
				return problem( 'WordPress has not confirmed this change. Check the result and try again.', 409 );
			}
			if ( $proof && true !== apply_filters( 'guided_tasks_confirm_outcome', true, $guide, $run, $receipt ) ) {
				return problem( 'The saved result has changed. Review the item and verify it again.', 409 );
			}
			$run['status'] = 'completed';

			break;
		default:
			return problem( 'Unknown session action.' );
	}
	$saved = store_run( $run, $previous );
	if ( ! is_wp_error( $saved ) && 'finish' === $action ) {
		do_action( 'guided_tasks_activity', 'complete', $run, $guide['outcome'] );
	}
	return $saved;
}
