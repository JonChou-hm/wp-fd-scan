<?php
/**
 * LazyLink – converts ThirstyAffiliates' <ta href="..." linkid="X">text</ta>
 * pseudo-tags in post_content into LazyLink's <tx linkid="Y">text</tx>.
 *
 * Scans wp_posts directly (not WP_Query) so it covers every post type —
 * pages, custom post types, anything with content in post_content —
 * matching the doc's requirement to not assume only standard posts carry
 * these tags. Revisions are excluded (they're historical snapshots, not
 * live content, and would otherwise inflate the report with duplicate
 * matches of the same tag). Classic (options-based) widgets are NOT
 * covered; flagged in the admin UI.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// This file queries wp_posts directly via $wpdb for the ThirstyAffiliates
// <ta> tag scan/rewrite — core provides no cached lookup for a LIKE scan
// across post_content, and WP_Query can't express this search.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

/*
 * Captures the tag's raw attribute string separately from its inner text,
 * instead of requiring href/linkid in a fixed order. Real content has both
 * <ta href="..." linkid="X"> and <ta linkid="X" href="..."> forms.
 */
define( 'LAZYLINK_TA_TAG_REGEX', '/<ta\s+([^>]*)>(.*?)<\/ta>/is' );

/**
 * Pulls the linkid out of a <ta ...> tag's attribute string, regardless of
 * where it falls among the other attributes.
 */
function lazylink_extract_ta_linkid( $attrs ) {
	if ( preg_match( '/linkid="(\d+)"/i', $attrs, $m ) ) {
		return (int) $m[1];
	}
	return null;
}

/**
 * Finds all posts (any status other than trash/auto-draft, any post type)
 * whose post_content contains a <ta ...> tag. Pass $post_id to restrict to a
 * single post (used by the "test on one post" real-run option).
 */
function lazylink_convert_find_posts( $post_id = null ) {
	global $wpdb;
	if ( $post_id ) {
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title, post_type, post_content FROM {$wpdb->posts}
				 WHERE ID = %d
				 AND post_content LIKE %s
				 AND post_status NOT IN ('trash','auto-draft')
				 AND post_type != 'revision'",
				$post_id,
				'%<ta %'
			)
		);
	}
	return $wpdb->get_results(
		"SELECT ID, post_title, post_type, post_content FROM {$wpdb->posts}
		 WHERE post_content LIKE '%<ta %'
		 AND post_status NOT IN ('trash','auto-draft')
		 AND post_type != 'revision'
		 ORDER BY ID ASC"
	);
}

/**
 * Same shape of row as lazylink_convert_find_posts(), but for a fixed, known
 * list of IDs — used by the batch runner below, which tracks its own
 * work queue instead of re-running the LIKE scan on every batch (a post
 * with only unresolvable tags never stops matching that scan, so re-scanning
 * per batch would keep re-selecting it forever and starve posts behind it).
 */
function lazylink_convert_get_posts_by_ids( $ids ) {
	global $wpdb;
	if ( empty( $ids ) ) {
		return array();
	}
	$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	return $wpdb->get_results(
		$wpdb->prepare(
			// $placeholders is a fixed-length run of %d built from count($ids), one per
			// element; $ids is passed as prepare()'s single args array and substituted
			// positionally — this is fully parameterized despite the sniff not being able
			// to see literal %d placeholders in a query string built via interpolation.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			"SELECT ID, post_title, post_type, post_content FROM {$wpdb->posts} WHERE ID IN ({$placeholders})",
			$ids
		)
	);
}

/**
 * Dry-run report: per post, how many <ta> tags were found, how many resolve
 * to a migrated LazyLink link (-> <tx>), how many belong to a link that was
 * deliberately excluded from import (-> tag removed, plain text kept — no
 * link, no href, nothing left pointing at ThirstyAffiliates), and how many
 * are truly unresolvable (unknown to TA's own data — left untouched,
 * flagged).
 */
function lazylink_convert_dry_run( $map, $excluded_map = array() ) {
	$posts  = lazylink_convert_find_posts();
	$report = array();

	foreach ( $posts as $post ) {
		$matches = array();
		preg_match_all( LAZYLINK_TA_TAG_REGEX, $post->post_content, $matches, PREG_SET_ORDER );
		if ( empty( $matches ) ) {
			continue;
		}

		$resolved = 0;
		$stripped = 0;
		$unresolved = array();
		foreach ( $matches as $m ) {
			$old_id = lazylink_extract_ta_linkid( $m[1] );
			if ( null === $old_id ) {
				continue;
			}
			if ( isset( $map[ $old_id ] ) ) {
				$resolved++;
			} elseif ( isset( $excluded_map[ $old_id ] ) ) {
				$stripped++;
			} else {
				$unresolved[] = $old_id;
			}
		}

		$report[] = array(
			'ID'         => $post->ID,
			'post_title' => $post->post_title,
			'post_type'  => $post->post_type,
			'found'      => count( $matches ),
			'resolved'   => $resolved,
			'stripped'   => $stripped,
			'unresolved' => array_values( array_unique( $unresolved ) ),
		);
	}

	return $report;
}

/**
 * Rewrites <ta href="..." linkid="OLD">text</ta> to <tx linkid="NEW">text</tx>
 * wherever OLD resolves via $map, in the given set of post rows (as returned
 * by lazylink_convert_find_posts() / lazylink_convert_get_posts_by_ids()). Where
 * OLD belongs to a link that was deliberately excluded from import (present
 * in $excluded_map), the tag is removed entirely and only its inner text is
 * kept — no link, no href, nothing left referencing ThirstyAffiliates. Only a
 * linkid unknown to both maps (truly unresolvable) is left untouched, for
 * manual review.
 */
function lazylink_convert_apply( $posts, $map, $excluded_map = array() ) {
	global $wpdb;
	$updated     = 0;
	$updated_ids = array();
	$flagged     = array();

	foreach ( $posts as $post ) {
		$new_content = preg_replace_callback(
			LAZYLINK_TA_TAG_REGEX,
			function ( $m ) use ( $map, $excluded_map, $post, &$flagged ) {
				$old_id = lazylink_extract_ta_linkid( $m[1] );
				$text   = $m[2];

				if ( null === $old_id ) {
					return $m[0];
				}

				if ( isset( $map[ $old_id ] ) ) {
					return '<tx linkid="' . (int) $map[ $old_id ] . '">' . $text . '</tx>';
				}

				if ( isset( $excluded_map[ $old_id ] ) ) {
					return $text;
				}

				$flagged[] = array( 'post_id' => $post->ID, 'linkid' => $old_id );
				return $m[0];
			},
			$post->post_content
		);

		if ( $new_content !== $post->post_content ) {
			$wpdb->update(
				$wpdb->posts,
				array( 'post_content' => $new_content ),
				array( 'ID' => $post->ID ),
				array( '%s' ),
				array( '%d' )
			);
			clean_post_cache( $post->ID );
			$updated++;
			$updated_ids[] = $post->ID;
		}
	}

	return array(
		'updated'     => $updated,
		'updated_ids' => $updated_ids,
		'flagged'     => $flagged,
	);
}

/**
 * Convenience wrapper over lazylink_convert_apply() for the "everything at
 * once" and "test on one post" cases — not used by the batched real run
 * below, which needs its own persisted queue instead of a fresh LIKE scan
 * per call.
 *
 * @param int|null $post_id Restrict the run to a single post ID (used by the
 *                          "test on one post" option so an admin can verify
 *                          the conversion looks right before running it
 *                          site-wide). Null runs against every matching post.
 */
function lazylink_convert_run( $map, $excluded_map = array(), $post_id = null ) {
	return lazylink_convert_apply( lazylink_convert_find_posts( $post_id ), $map, $excluded_map );
}

/**
 * Batch size for the real run — keeps each request well under typical PHP
 * max_execution_time even on slow hosts, since a site can have hundreds of
 * posts with <ta> tags and rewriting + saving each one isn't free.
 */
define( 'LAZYLINK_CONVERT_BATCH_SIZE', 20 );

/**
 * Batched, resumable real run. The full list of matching post IDs is
 * computed once and persisted in wp_options ('lazylink_ta_convert_queue') the
 * first time this is called; each call pops up to LAZYLINK_CONVERT_BATCH_SIZE
 * IDs off the front of that queue, converts just those posts, and saves the
 * shortened queue back. Using a persisted queue (rather than re-running the
 * LIKE '%<ta %' scan every batch) matters because a post with only
 * unresolvable tags is never actually changed and so would keep matching
 * that scan forever — re-scanning per batch would let such a post occupy a
 * batch slot on every single call and starve posts behind it.
 *
 * Because the queue lives in wp_options, this is naturally resumable: if a
 * request times out or the admin navigates away mid-run, clicking "Run Real
 * Conversion" again just continues from the remaining queue instead of
 * starting over or double-converting anything already done.
 *
 * Returns the batch's own result (lazylink_convert_apply()'s shape) plus
 * 'remaining' — the number of posts still queued after this batch, so the
 * caller knows whether to keep going.
 */
function lazylink_convert_run_batch( $map, $excluded_map = array() ) {
	$queue = get_option( 'lazylink_ta_convert_queue', null );

	if ( null === $queue ) {
		$queue = wp_list_pluck( lazylink_convert_find_posts(), 'ID' );
		update_option( 'lazylink_ta_convert_queue', $queue, false );
	}

	$batch_ids      = array_splice( $queue, 0, LAZYLINK_CONVERT_BATCH_SIZE );
	$batch_ids      = array_map( 'intval', $batch_ids );
	$posts          = lazylink_convert_get_posts_by_ids( $batch_ids );
	$result         = lazylink_convert_apply( $posts, $map, $excluded_map );

	if ( empty( $queue ) ) {
		delete_option( 'lazylink_ta_convert_queue' );
	} else {
		update_option( 'lazylink_ta_convert_queue', $queue, false );
	}

	$result['remaining'] = count( $queue );
	return $result;
}

/**
 * True while a batched real run has been started but not finished — i.e.
 * there's a persisted queue with posts still left in it. Used by the admin
 * UI to auto-resume on page load rather than requiring the admin to notice
 * and click again after a timeout.
 */
function lazylink_convert_run_in_progress() {
	$queue = get_option( 'lazylink_ta_convert_queue', null );
	return is_array( $queue ) && ! empty( $queue );
}
