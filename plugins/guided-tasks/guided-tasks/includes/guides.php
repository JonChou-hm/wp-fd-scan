<?php
/**
 * Private guide repository.
 *
 * @package GuidedTasks
 */

namespace VexMedia\GuidedTasks;

defined( 'ABSPATH' ) || exit;

/**
 * Register private guide storage.
 *
 * @return void
 */
function register_content() {
	$args = array(
		'label'            => 'Clientleaf Guided Tasks',
		'public'           => false,
		'show_ui'          => false,
		'show_in_rest'     => false,
		'can_export'       => false,
		'delete_with_user' => false,
		'supports'         => array( 'title', 'editor' ),
		'map_meta_cap'     => false,
		'capabilities'     => array(
			'edit_post'          => 'manage_options',
			'delete_post'        => 'manage_options',
			'read_post'          => 'manage_options',
			'edit_posts'         => 'manage_options',
			'read_private_posts' => 'manage_options',
			'delete_posts'       => 'manage_options',
		),
	);
	register_post_type( 'guided_tasks_guide', $args );
}

/**
 * Read a guide and its optimistic concurrency token.
 *
 * @param int $id WordPress object ID.
 * @return array|null
 */
function record( $id ) {
	$post = get_post( (int) $id );
	if ( ! $post || ! in_array( $post->post_type, guide_post_types(), true ) || ! in_array( $post->post_status, array( 'private', 'draft' ), true ) ) {
		return null;
	}
	$guide = json_decode( $post->post_content, true );
	if ( ! is_array( $guide ) ) {
		return null;
	}
	return array_merge(
		$guide,
		array(
			'id'        => $post->ID,
			'published' => 'private' === $post->post_status,
			'pinned'    => (bool) get_post_meta( $id, '_guided_tasks_dashboard_pin', true ),
			'version'   => hash( 'sha256', $post->post_content . $post->post_status ),
		)
	);
}

/**
 * Evaluate publication, capabilities and extension assignments.
 *
 * @param array|null $guide Stored guide document.
 * @param bool       $test Allow an administrator to test a draft.
 * @return bool
 */
function available( $guide, $test = false ) {
	if ( ! $guide || ( ! $guide['published'] && ! ( $test && current_user_can( 'manage_options' ) ) && ( $guide['tester'] ?? '' ) !== wp_get_current_user()->user_login ) || ! current_user_can( $guide['cap'] ) ) {
		return false;
	}
	$screens = screens();
	foreach ( array_unique( array_merge( array( $guide['start'] ), array_column( $guide['steps'], 'screen' ) ) ) as $screen ) {
		if ( ! isset( $screens[ $screen ] ) || ! current_user_can( $screens[ $screen ][2] ) ) {
			return false;
		}
	}
	foreach ( $guide['extensions'] as $key => $value ) {
		if ( ! has_filter( 'guided_tasks_validate_' . $key ) ) {
			return false;
		}
	}
	return isset( outcomes()[ $guide['outcome'] ] ) && apply_filters( 'guided_tasks_can_play', true, $guide, wp_get_current_user(), $test );
}

/**
 * Create or compare-and-swap a validated guide.
 *
 * @param mixed  $raw Incoming document or property map.
 * @param int    $id WordPress object ID.
 * @param string $import_slug Optional creation marker for a retryable agency import.
 * @return array|\WP_Error
 */
function write_guide( $raw, $id = 0, $import_slug = '' ) {
	$guide = validate_guide( $raw );
	if ( is_wp_error( $guide ) ) {
		return $guide;
	}
	$published = true === ( $raw['published'] ?? false );
	if ( $published && ! $guide['steps'] ) {
		return problem( 'Add a step before publishing.' );
	}
	$old = $id ? record( $id ) : null;
	if ( $id && ( ! $old || ( $raw['version'] ?? '' ) !== $old['version'] ) ) {
		return problem( 'Another editor changed this guide. Reopen it before saving.', 409 );
	}
	// Optional presentation survives changes by installations without its provider.
	$presentation = apply_filters( 'guided_tasks_guide_presentation', $old['presentation'] ?? array(), $raw['presentation'] ?? null );
	if ( is_wp_error( $presentation ) ) {
		return $presentation;
	}
	if ( $presentation ) {
		$guide['presentation'] = $presentation;
	}
	$guide['generation'] = wp_generate_uuid4();
	$json                = wp_json_encode( $guide, JSON_UNESCAPED_UNICODE );
	if ( ! $json || strlen( $json ) > 2000000 ) {
		return problem( 'This guide is too large.' );
	}
	$fields = array(
		'post_type'    => 'guided_tasks_guide',
		'post_status'  => $published ? 'private' : 'draft',
		'post_title'   => $guide['title'],
		'post_content' => $json,
	);
	if ( $id ) {
		global $wpdb;
		// Compare and swap the entire document so simultaneous editors cannot overwrite it.
		$post = get_post( $id );
		if ( hash( 'sha256', $post->post_content . $post->post_status ) !== $old['version'] ) {
			return problem( 'Guide has changed.', 409 );
		}
		$fields['post_modified']     = current_time( 'mysql' );
		$fields['post_modified_gmt'] = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- One conditional write prevents lost updates; the post cache is cleared below.
		$changed = $wpdb->update(
			$wpdb->posts,
			$fields,
			array(
				'ID'           => $id,
				'post_content' => $post->post_content,
				'post_status'  => $post->post_status,
			)
		);
		if ( 1 !== $changed ) {
			return problem( 'Save conflict. Reopen the guide and try again.', 409 );
		}
		clean_post_cache( $id );
		do_action( 'guided_tasks_guide_replaced', $id, $old );
	} else {
		if ( '' !== $import_slug ) {
			$fields['post_name'] = sanitize_title( $import_slug );
		}
		$id = wp_insert_post( wp_slash( $fields ), true );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
	}
	return record( $id );
}

/**
 * Build library cards for the current account.
 *
 * @param bool   $manage Include drafts for an authorised guide manager.
 * @param string $screen Optional current screen for contextual suggestions.
 * @param bool   $pinned Dashboard pins only.
 * @return array
 */
function library( $manage, $screen = '', $pinned = false ) {
	$args = array(
		'post_type'      => guide_post_types(),
		'post_status'    => $pinned ? 'private' : array( 'draft', 'private' ),
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'orderby'        => 'title',
		'order'          => 'ASC',
		'no_found_rows'  => true,
	);
	if ( $pinned ) {
		// Only load guide documents explicitly selected for the dashboard.
		$args['meta_key'] = '_guided_tasks_dashboard_pin'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Restrict this lookup to the site-curated pins.
	}
	$query  = new \WP_Query( $args );
	$result = array();
	foreach ( $query->posts as $id ) {
		$g = record( $id );
		if ( ! $g || ( $pinned && ( ! $g['pinned'] || ! $g['published'] ) ) || ( ! $manage && ! available( $g ) ) ) {
			continue;
		}
		// Dashboard pins are launch points even when their first step is on another screen.
		if ( $screen && ! ( 'dashboard' === $screen && $g['published'] && $g['pinned'] ) ) {
			$contexts = array_merge( array( $g['start'] ), array_column( $g['steps'], 'screen' ) );
			// Existing-item workflows open the list before the client chooses an item.
			if ( ! in_array( $screen, $contexts, true ) && ! ( str_ends_with( $screen, '-list' ) && substr( $screen, 0, -5 ) . '-edit' === $g['start'] ) ) {
				continue;
			}
		}
		$card     = array_intersect_key( $g, array_flip( array( 'id', 'title', 'description', 'category', 'published', 'start', 'version', 'pinned' ) ) ) + array( 'count' => count( $g['steps'] ) );
		$result[] = ! $screen && ! $pinned ? apply_filters( 'guided_tasks_library_card', $card, $g ) : $card;
	}
	return $result;
}
