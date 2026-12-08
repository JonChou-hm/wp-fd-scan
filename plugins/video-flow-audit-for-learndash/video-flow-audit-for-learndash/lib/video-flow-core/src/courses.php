<?php
/**
 * Video Flow Core — course-level roll-ups for the audit list view.
 *
 * @package VideoFlowCore
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'vfldaudit_core_get_courses_with_video_counts' ) ) {

	/**
	 * Every course that has at least one detected video, with its count.
	 * Result is cached for 5 minutes (this runs a full scan per course).
	 *
	 * @param int $author_id Optional author filter (0 = all).
	 * @return array<int,object{course_id:int,video_count:int}>
	 */
	function vfldaudit_core_get_courses_with_video_counts( int $author_id = 0 ): array {
		if ( ! vfldaudit_core_has_adapter() ) {
			return array();
		}

		// Only 0 (all) or a real user id — stops a CSRF'd ?author_id=<n> loop
		// from writing a transient per bogus value.
		if ( $author_id > 0 && ! get_userdata( $author_id ) ) {
			return array();
		}

		$cache_key = 'vfldaudit_course_counts_' . (int) get_option( 'vfldaudit_course_counts_cache_ver', 1 ) . '_' . ( $author_id > 0 ? $author_id : 'all' );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		$rows = array();
		foreach ( vfldaudit_core_adapter_list_course_ids( $author_id ) as $course_id ) {
			$count = count( vfldaudit_core_get_course_videos( $course_id ) );
			if ( $count < 1 ) {
				continue;
			}
			$row              = new stdClass();
			$row->course_id   = $course_id;
			$row->video_count = $count;
			$rows[]           = $row;
		}

		set_transient( $cache_key, $rows, 5 * MINUTE_IN_SECONDS );
		return $rows;
	}

	/**
	 * Invalidate the cached course-count roll-ups (all author variants) by
	 * changing the version in their cache key. Unlike deleting the rows from
	 * wp_options, this also works with a persistent object cache, where
	 * transients never reach the database; the old entries simply expire.
	 *
	 * The new version is a microsecond timestamp rather than old + 1, so two
	 * concurrent invalidations can never both write the same value (a lost
	 * increment would let a scan cached in between survive the second one).
	 */
	function vfldaudit_core_invalidate_course_counts_cache(): void {
		update_option( 'vfldaudit_course_counts_cache_ver', (int) ( microtime( true ) * 1000000 ), false );
	}
}
