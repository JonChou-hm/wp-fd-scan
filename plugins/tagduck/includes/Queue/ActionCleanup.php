<?php
/**
 * Removes the plugin's Action Scheduler actions without loading Action Scheduler.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

use TagDuck\Scheduler;

defined( 'ABSPATH' ) || exit;

/**
 * Uninstall runs after `plugins_loaded`, when Action Scheduler (loaded
 * late from vendor/) cannot bootstrap reliably. Its tables are stable and
 * documented, so the group's rows are deleted directly. This covers every
 * action of the plugin, including `tagduck_watchdog` and `tagduck_cancel_remote` (arguments `[ remote job id, retry counter ]`; the whole group is
 * deleted by group id, so the pending retries of a cancel go with it).
 * The Action Scheduler tables themselves are never dropped (they are shared). Safe when the tables
 * do not exist.
 */
final class ActionCleanup {

	/**
	 * Deletes every action of the group `tagduck` (and its logs) of the current site.
	 *
	 * @return void
	 */
	public static function delete_group(): void {
		global $wpdb;

		$actions = $wpdb->prefix . 'actionscheduler_actions';
		$groups  = $wpdb->prefix . 'actionscheduler_groups';
		$logs    = $wpdb->prefix . 'actionscheduler_logs';

		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $actions ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Existence check of a table owned by Action Scheduler.
		if ( $found !== $actions ) {
			return;
		}

		$group_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT group_id FROM {$groups} WHERE slug = %s", Scheduler::GROUP ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names built from $wpdb->prefix.
		if ( $group_id < 1 ) {
			return;
		}

		$wpdb->query( $wpdb->prepare( "DELETE l FROM {$logs} l INNER JOIN {$actions} a ON a.action_id = l.action_id WHERE a.group_id = %d", $group_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names built from $wpdb->prefix.
		$wpdb->delete( $actions, array( 'group_id' => $group_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Action Scheduler table.
		$wpdb->delete( $groups, array( 'group_id' => $group_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Action Scheduler table.
	}
}
