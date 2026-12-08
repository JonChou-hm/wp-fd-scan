<?php
/**
 * Database cleanup operations.
 *
 * Counts and removes common sources of database bloat, and optimizes tables.
 * Pure data layer — used by both the scheduled cron job and the REST endpoint.
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Database;

defined( 'ABSPATH' ) || exit;

// This class exists to run bulk cleanup/optimize queries directly; caching them
// is meaningless and table names come from a trusted SHOW TABLES lookup.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter

class Cleaner {

	/**
	 * The cleanable item keys, in display order.
	 *
	 * @return string[]
	 */
	public static function keys() {
		return array(
			'revisions',
			'auto_drafts',
			'trashed_posts',
			'spam_comments',
			'trashed_comments',
			'expired_transients',
		);
	}

	/**
	 * Count rows for each cleanable item.
	 *
	 * @return array<string,int>
	 */
	public static function counts() {
		global $wpdb;

		$now = time();

		// These are live "bloat" counts shown right before a cleanup runs —
		// caching them would display stale numbers, so a direct, uncached query
		// is intended. The count queries take no user input; the transient
		// query is prepared.
		return array(
			'revisions'          => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'" ),
			'auto_drafts'        => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft'" ),
			'trashed_posts'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'" ),
			'spam_comments'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'spam'" ),
			'trashed_comments'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'trash'" ),
			'expired_transients' => (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d",
					$wpdb->esc_like( '_transient_timeout_' ) . '%',
					$now
				)
			),
		);
	}

	/**
	 * Run cleanup for the given items.
	 *
	 * @param array<string,bool> $opts Map of item key => whether to clean it.
	 * @return array<string,int> Rows removed per item.
	 */
	public static function clean( array $opts ) {
		global $wpdb;

		$removed = array();

		if ( ! empty( $opts['revisions'] ) ) {
			$removed['revisions'] = (int) $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type = 'revision'" );
		}
		if ( ! empty( $opts['auto_drafts'] ) ) {
			$removed['auto_drafts'] = (int) $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_status = 'auto-draft'" );
		}
		if ( ! empty( $opts['trashed_posts'] ) ) {
			$removed['trashed_posts'] = (int) $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_status = 'trash'" );
		}
		if ( ! empty( $opts['spam_comments'] ) ) {
			$removed['spam_comments'] = (int) $wpdb->query( "DELETE FROM {$wpdb->comments} WHERE comment_approved = 'spam'" );
		}
		if ( ! empty( $opts['trashed_comments'] ) ) {
			$removed['trashed_comments'] = (int) $wpdb->query( "DELETE FROM {$wpdb->comments} WHERE comment_approved = 'trash'" );
		}
		if ( ! empty( $opts['expired_transients'] ) ) {
			$removed['expired_transients'] = self::clean_expired_transients();
		}

		// Orphaned post/comment meta left behind by the deletions above.
		if ( ! empty( $opts['revisions'] ) || ! empty( $opts['auto_drafts'] ) || ! empty( $opts['trashed_posts'] ) ) {
			$wpdb->query( "DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" );
		}
		if ( ! empty( $opts['spam_comments'] ) || ! empty( $opts['trashed_comments'] ) ) {
			$wpdb->query( "DELETE cm FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL" );
		}

		return $removed;
	}

	/**
	 * Remove expired transients (timeout rows + their value rows), site-wide.
	 *
	 * @return int Approximate number of expired transients removed.
	 */
	private static function clean_expired_transients() {
		global $wpdb;
		$now = time();

		$timeouts = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				$now
			)
		);

		$count = 0;
		foreach ( $timeouts as $timeout_name ) {
			$transient = str_replace( '_transient_timeout_', '', $timeout_name );
			delete_transient( $transient );
			++$count;
		}
		return $count;
	}

	/**
	 * Optimize all of this site's database tables.
	 *
	 * @return int Number of tables optimized.
	 */
	public static function optimize_tables() {
		global $wpdb;

		$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
		$count  = 0;
		foreach ( $tables as $table ) {
			if ( false !== $wpdb->query( "OPTIMIZE TABLE `{$table}`" ) ) {
				++$count;
			}
		}
		return $count;
	}
}
