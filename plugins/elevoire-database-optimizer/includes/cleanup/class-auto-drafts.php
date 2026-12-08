<?php
/**
 * Stale auto-draft cleanup module.
 *
 * @package Elevoire_Database_Optimizer
 */

defined( 'ABSPATH' ) || exit;

class EDBO_Cleanup_Auto_Drafts extends EDBO_Cleanup_Module {

	public function get_slug() {
		return 'auto-drafts';
	}

	public function get_label() {
		return __( 'Auto-Drafts', 'elevoire-database-optimizer' );
	}

	public function get_description() {
		return __( 'Removes stale auto-drafts that WordPress created automatically but were never used, older than your chosen age threshold.', 'elevoire-database-optimizer' );
	}

	public function is_destructive() {
		return true;
	}

	/**
	 * Age threshold in days before an auto-draft is eligible.
	 *
	 * @return int
	 */
	public function get_age_threshold_days() {
		$days = (int) get_option( 'edbo_auto_drafts_age_days', 7 );

		return EDBO_Security::sanitize_int( $days, 7, 0, 365 );
	}

	private function get_cutoff_date() {
		$days = $this->get_age_threshold_days();

		return wp_date( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( $days * DAY_IN_SECONDS ) );
	}

	public function scan() {
		global $wpdb;

		$cutoff = $this->get_cutoff_date();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts}
				 WHERE post_status = 'auto-draft' AND post_date < %s",
				$cutoff
			)
		);

		// Auto-drafts are typically empty/near-empty rows plus any
		// postmeta; size is small and not worth an expensive estimate.
		$estimated_bytes = $count * 512;

		return array(
			'count'           => $count,
			'estimated_bytes' => $estimated_bytes,
		);
	}

	public function get_batch_ids( $limit, $offset = 0 ) {
		global $wpdb;

		$cutoff = $this->get_cutoff_date();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts}
				 WHERE post_status = 'auto-draft' AND post_date < %s
				 ORDER BY ID ASC
				 LIMIT %d",
				$cutoff,
				$limit
			)
		);

		return array_map( 'intval', $ids );
	}

	public function clean_batch( array $ids ) {
		$processed = 0;

		foreach ( $ids as $id ) {
			$id   = (int) $id;
			$post = get_post( $id );

			if ( $post && 'auto-draft' === $post->post_status ) {
				$result = wp_delete_post( $id, true );
				if ( $result ) {
					++$processed;
				}
			}
		}

		return $processed;
	}
}
