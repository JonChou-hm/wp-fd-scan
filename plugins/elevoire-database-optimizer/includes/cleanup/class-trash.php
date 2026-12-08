<?php
/**
 * Trashed content cleanup module. Permanently deletes items already in
 * the WordPress trash, past an age threshold. Only ever touches items
 * whose post_status is already 'trash' — never moves anything to trash
 * on its own.
 *
 * @package Elevoire_Database_Optimizer
 */

defined( 'ABSPATH' ) || exit;

class EDBO_Cleanup_Trash extends EDBO_Cleanup_Module {

	public function get_slug() {
		return 'trash';
	}

	public function get_label() {
		return __( 'Trashed Content', 'elevoire-database-optimizer' );
	}

	public function get_description() {
		return __( 'Permanently deletes posts, pages, and other supported content already sitting in the trash, older than your chosen age threshold. This is irreversible.', 'elevoire-database-optimizer' );
	}

	public function is_destructive() {
		return true;
	}

	/**
	 * Age threshold in days.
	 *
	 * @return int
	 */
	public function get_age_threshold_days() {
		$days = (int) get_option( 'edbo_trash_age_days', 30 );

		return EDBO_Security::sanitize_int( $days, 30, 0, 365 );
	}

	/**
	 * Cutoff timestamp for trash age.
	 *
	 * @return int
	 */
	private function get_cutoff_timestamp() {
		$days = $this->get_age_threshold_days();

		return time() - ( $days * DAY_IN_SECONDS );
	}

	/**
	 * Cutoff date formatted for MySQL DATETIME (GMT).
	 *
	 * @return string
	 */
	private function get_cutoff_date() {
		return gmdate( 'Y-m-d H:i:s', $this->get_cutoff_timestamp() );
	}

	/**
	 * Post types eligible for trash cleanup: any public, non-attachment
	 * post type registered on the site (attachments are handled
	 * separately by WordPress core and are excluded out of caution).
	 *
	 * @return array
	 */
	private function get_eligible_post_types() {
		$post_types = get_post_types( array( 'show_ui' => true ), 'names' );
		unset( $post_types['attachment'] );

		return apply_filters( 'edbo_trash_post_types', array_values( $post_types ) );
	}

	public function scan() {
		global $wpdb;

		$post_types = $this->get_eligible_post_types();
		if ( empty( $post_types ) ) {
			return array(
				'count'           => 0,
				'estimated_bytes' => 0,
			);
		}

		$placeholders      = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
		$cutoff_timestamp  = $this->get_cutoff_timestamp();
		$cutoff_date       = $this->get_cutoff_date();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} p
				 LEFT JOIN {$wpdb->postmeta} pm ON (p.ID = pm.post_id AND pm.meta_key = '_wp_trash_meta_time')
				 WHERE p.post_status = 'trash'
				 AND p.post_type IN ($placeholders)
				 AND (
				     (pm.meta_value IS NOT NULL AND CAST(pm.meta_value AS UNSIGNED) < %d)
				     OR (pm.meta_value IS NULL AND p.post_modified_gmt < %s)
				 )",
				...array_merge( $post_types, array( $cutoff_timestamp, $cutoff_date ) )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

		if ( 0 === $count ) {
			return array(
				'count'           => 0,
				'estimated_bytes' => 0,
			);
		}

		// Sample up to 50 trashed items for size estimation.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$avg_length = $wpdb->get_var(
			"SELECT AVG(LENGTH(post_content)) FROM (
				SELECT post_content FROM {$wpdb->posts}
				WHERE post_status = 'trash'
				LIMIT 50
			) sample_trash"
		);

		return array(
			'count'           => $count,
			'estimated_bytes' => (int) round( (float) $avg_length * $count ),
		);
	}

	public function get_batch_ids( $limit, $offset = 0 ) {
		global $wpdb;

		$post_types = $this->get_eligible_post_types();
		if ( empty( $post_types ) ) {
			return array();
		}

		$placeholders     = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
		$cutoff_timestamp = $this->get_cutoff_timestamp();
		$cutoff_date      = $this->get_cutoff_date();

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				 LEFT JOIN {$wpdb->postmeta} pm ON (p.ID = pm.post_id AND pm.meta_key = '_wp_trash_meta_time')
				 WHERE p.post_status = 'trash'
				 AND p.post_type IN ($placeholders)
				 AND (
				     (pm.meta_value IS NOT NULL AND CAST(pm.meta_value AS UNSIGNED) < %d)
				     OR (pm.meta_value IS NULL AND p.post_modified_gmt < %s)
				 )
				 ORDER BY p.ID ASC LIMIT %d",
				...array_merge( $post_types, array( $cutoff_timestamp, $cutoff_date, $limit ) )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return array_map( 'intval', $ids );
	}

	public function clean_batch( array $ids ) {
		$processed = 0;

		foreach ( $ids as $id ) {
			$id   = (int) $id;
			$post = get_post( $id );

			if ( $post && 'trash' === $post->post_status ) {
				$result = wp_delete_post( $id, true );
				if ( $result ) {
					++$processed;
				}
			}
		}

		return $processed;
	}
}
