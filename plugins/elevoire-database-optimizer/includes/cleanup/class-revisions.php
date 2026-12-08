<?php
/**
 * Post revisions cleanup module.
 *
 * Removes excess revisions while always keeping the N most recent per
 * post (configurable, default 5) and never touching the current
 * published/draft content itself, since revisions are stored as separate
 * `revision` post_type rows distinct from the parent post.
 *
 * @package Elevoire_Database_Optimizer
 */

defined( 'ABSPATH' ) || exit;

class EDBO_Cleanup_Revisions extends EDBO_Cleanup_Module {

	public function get_slug() {
		return 'revisions';
	}

	public function get_label() {
		return __( 'Post Revisions', 'elevoire-database-optimizer' );
	}

	public function get_description() {
		return __( 'Removes older post revisions beyond the number you choose to keep for each post. The current published or draft content is never affected.', 'elevoire-database-optimizer' );
	}

	public function is_destructive() {
		return true;
	}

	/**
	 * Number of most-recent revisions to keep per post.
	 *
	 * @return int
	 */
	public function get_keep_count() {
		$keep = (int) get_option( 'edbo_revisions_keep', 5 );

		return EDBO_Security::sanitize_int( $keep, 5, 0, 50 );
	}

	/**
	 * IDs of revisions that exceed the keep-count for their parent post,
	 * belonging only to posts that currently exist.
	 *
	 * @param int $limit
	 * @return array
	 */
	private function get_excess_revision_ids( $limit = 0 ) {
		global $wpdb;

		$keep = $this->get_keep_count();

		// For each parent post, rank its revisions newest-first and take
		// everything ranked beyond $keep. Uses a window function (MySQL
		// 8+/MariaDB 10.2+); falls back to a per-post loop on older
		// servers, which is slower but safe.
		if ( self::supports_window_functions() ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			if ( $limit > 0 ) {
				$ids = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT id FROM (
							SELECT r.ID as id,
							       ROW_NUMBER() OVER (
							           PARTITION BY r.post_parent
							           ORDER BY r.post_date DESC, r.ID DESC
							       ) AS rn
							FROM {$wpdb->posts} r
							INNER JOIN {$wpdb->posts} p ON p.ID = r.post_parent
							WHERE r.post_type = 'revision'
						) ranked
						WHERE rn > %d
						ORDER BY id ASC
						LIMIT %d",
						$keep,
						$limit
					)
				);
			} else {
				$ids = $wpdb->get_col(
					$wpdb->prepare(
						"SELECT id FROM (
							SELECT r.ID as id,
							       ROW_NUMBER() OVER (
							           PARTITION BY r.post_parent
							           ORDER BY r.post_date DESC, r.ID DESC
							       ) AS rn
							FROM {$wpdb->posts} r
							INNER JOIN {$wpdb->posts} p ON p.ID = r.post_parent
							WHERE r.post_type = 'revision'
						) ranked
						WHERE rn > %d
						ORDER BY id ASC",
						$keep
					)
				);
			}
			// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

			return array_map( 'intval', $ids );
		}

		return $this->get_excess_revision_ids_legacy( $limit );
	}

	/**
	 * Fallback for database servers without window function support.
	 *
	 * @param int $limit
	 * @return array
	 */
	private function get_excess_revision_ids_legacy( $limit = 0 ) {
		global $wpdb;

		$keep = $this->get_keep_count();

		// Only consider parents that actually still exist and have more
		// than $keep revisions.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$parent_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT r.post_parent
				 FROM {$wpdb->posts} r
				 INNER JOIN {$wpdb->posts} p ON p.ID = r.post_parent
				 WHERE r.post_type = 'revision'
				 GROUP BY r.post_parent
				 HAVING COUNT(*) > %d
				 LIMIT 200",
				$keep
			)
		);

		$excess = array();

		foreach ( $parent_ids as $parent_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$revision_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts}
					 WHERE post_type = 'revision' AND post_parent = %d
					 ORDER BY post_date DESC, ID DESC",
					(int) $parent_id
				)
			);

			$excess = array_merge( $excess, array_slice( $revision_ids, $keep ) );

			if ( $limit > 0 && count( $excess ) >= $limit ) {
				break;
			}
		}

		$excess = array_map( 'intval', $excess );

		return $limit > 0 ? array_slice( $excess, 0, $limit ) : $excess;
	}

	/**
	 * Whether the DB server likely supports window functions.
	 *
	 * @return bool
	 */
	private static function supports_window_functions() {
		global $wpdb;

		static $supported = null;

		if ( null !== $supported ) {
			return $supported;
		}

		$version = $wpdb->db_version();
		$is_maria = stripos( (string) $wpdb->db_server_info(), 'mariadb' ) !== false;

		if ( $is_maria ) {
			$supported = version_compare( $version, '10.2', '>=' );
		} else {
			$supported = version_compare( $version, '8.0', '>=' );
		}

		return $supported;
	}

	public function scan() {
		global $wpdb;

		$keep = $this->get_keep_count();

		if ( self::supports_window_functions() ) {
			$sql = "
				SELECT COUNT(*) FROM (
					SELECT r.ID as id,
					       ROW_NUMBER() OVER (
					           PARTITION BY r.post_parent
					           ORDER BY r.post_date DESC, r.ID DESC
					       ) AS rn
					FROM {$wpdb->posts} r
					INNER JOIN {$wpdb->posts} p ON p.ID = r.post_parent
					WHERE r.post_type = 'revision'
				) ranked
				WHERE rn > %d
			";

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			$count = (int) $wpdb->get_var( $wpdb->prepare( $sql, $keep ) );
		} else {
			$ids   = $this->get_excess_revision_ids();
			$count = count( $ids );
		}

		if ( 0 === $count ) {
			return array(
				'count'           => 0,
				'estimated_bytes' => 0,
			);
		}

		// Sample up to 50 revisions for average size calculation,
		// avoiding loading large datasets into PHP memory.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$sample_avg = $wpdb->get_var(
			"SELECT AVG(LENGTH(post_content)) FROM (
				SELECT post_content FROM {$wpdb->posts}
				WHERE post_type = 'revision'
				LIMIT 50
			) sample_revs"
		);

		$estimated_bytes = (int) round( (float) $sample_avg * $count );

		return array(
			'count'           => $count,
			'estimated_bytes' => $estimated_bytes,
		);
	}

	public function get_batch_ids( $limit, $offset = 0 ) {
		return $this->get_excess_revision_ids( $limit );
	}

	public function clean_batch( array $ids ) {
		$processed = 0;

		foreach ( $ids as $id ) {
			$id = (int) $id;

			$post = get_post( $id );
			if ( $post && 'revision' === $post->post_type ) {
				$result = wp_delete_post_revision( $id );
				if ( $result ) {
					++$processed;
				}
			}
		}

		return $processed;
	}
}
