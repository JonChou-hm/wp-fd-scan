<?php
/**
 * Spam comment cleanup module. Only ever touches comments whose status
 * is already 'spam' — approved, pending, and unapproved comments are
 * never affected.
 *
 * @package Elevoire_Database_Optimizer
 */

defined( 'ABSPATH' ) || exit;

class EDBO_Cleanup_Spam_Comments extends EDBO_Cleanup_Module {

	public function get_slug() {
		return 'spam-comments';
	}

	public function get_label() {
		return __( 'Spam Comments', 'elevoire-database-optimizer' );
	}

	public function get_description() {
		return __( 'Permanently deletes comments currently marked as spam. Approved, pending, and unapproved comments are never touched.', 'elevoire-database-optimizer' );
	}

	public function is_destructive() {
		return true;
	}

	public function scan() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'spam'"
		);

		if ( 0 === $count ) {
			return array(
				'count'           => 0,
				'estimated_bytes' => 0,
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$avg_length = $wpdb->get_var(
			"SELECT AVG(LENGTH(comment_content)) FROM (
				SELECT comment_content FROM {$wpdb->comments}
				WHERE comment_approved = 'spam'
				LIMIT 50
			) sample_spam"
		);

		return array(
			'count'           => $count,
			'estimated_bytes' => (int) round( (float) $avg_length * $count ),
		);
	}

	public function get_batch_ids( $limit, $offset = 0 ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT comment_ID FROM {$wpdb->comments}
				 WHERE comment_approved = 'spam'
				 ORDER BY comment_ID ASC LIMIT %d",
				$limit
			)
		);

		return array_map( 'intval', $ids );
	}

	public function clean_batch( array $ids ) {
		$processed = 0;

		foreach ( $ids as $id ) {
			$id      = (int) $id;
			$comment = get_comment( $id );

			if ( $comment && 'spam' === wp_get_comment_status( $comment ) ) {
				$result = wp_delete_comment( $id, true );
				if ( $result ) {
					++$processed;
				}
			}
		}

		return $processed;
	}
}
