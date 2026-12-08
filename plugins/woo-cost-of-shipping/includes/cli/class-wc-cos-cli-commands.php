<?php
/**
 * WP-CLI command for COS-1: the stray `_wc_cos_method` meta rows left by
 * the 1.5.0-1.5.4 bug.
 *
 * store_cost_of_shipping() called
 * `update_meta_data( $order_id, '_wc_cos_method', $method )` - the
 * `update_post_meta()` argument order left over from the HPOS conversion.
 * Every save from 1.5.0 until the fix in 1.5.5 (PR #4) added a meta row
 * whose KEY is the order id (as a string, e.g. "1234") and whose VALUE is
 * the literal string "_wc_cos_method", instead of storing the method under
 * the real `_wc_cos_method` key. This only cleans up what that bug already
 * wrote - it cannot recover the method, which was never actually stored in
 * that window (see the "Do not back-fill" note in the todo doc).
 *
 * A CLI command rather than an admin-page button: this is a one-time,
 * production-run maintenance task, not something a store owner clicks
 * through - see todos/pitch-midnight/woo-cost-of-shipping.md, COS-1, "is
 * this worth doing at all, given zero reporting impact and Parker being the
 * one to run it on production." Loaded only inside WP-CLI, so it has zero
 * footprint on an ordinary web request.
 *
 * @package WC_COS
 * @since 1.5.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WC_COS_CLI_Commands {

	/**
	 * Finds, and on request deletes, the stray `_wc_cos_method` meta rows
	 * left by the 1.5.0-1.5.4 bug.
	 *
	 * Scans BOTH storage tables unconditionally - `wp_postmeta`, and
	 * `wp_wc_orders_meta` if that table exists - rather than only whichever
	 * HPOS mode is active today. The bug spanned three releases during
	 * which a store's storage mode could have changed, so stray rows can
	 * exist in either table regardless of the mode in force now.
	 *
	 * ## OPTIONS
	 *
	 * [--delete]
	 * : Actually delete the rows found. Without this flag the command only
	 * counts and reports them - nothing is changed. This matches the fix
	 * the todo doc asked for: dry-run first, count reported, then delete.
	 *
	 * [--yes]
	 * : Skip the interactive confirmation prompt when --delete is also
	 * given. Without it, --delete still asks before touching anything.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wc-cos cleanup-stray-method-meta
	 *     wp wc-cos cleanup-stray-method-meta --delete
	 *     wp wc-cos cleanup-stray-method-meta --delete --yes
	 *
	 * @when after_wp_load
	 *
	 * @param array $args       Positional arguments (unused).
	 * @param array $assoc_args Named flags: delete, yes.
	 */
	public function cleanup_stray_method_meta( $args, $assoc_args ) {
		global $wpdb;

		$delete = isset( $assoc_args['delete'] );

		$total_found   = 0;
		$total_deleted = 0;

		foreach ( self::candidate_tables( $wpdb ) as $table ) {
			$id_column = $table['id_column'];

			// Broad on purpose: filters only on meta_value here, then
			// re-checks the full predicate in PHP via is_stray_row() before
			// counting or deleting anything, as a second, independently
			// testable safety check rather than trusting one SQL WHERE
			// clause to be the only thing standing between this and a
			// production DELETE.
			$rows = $wpdb->get_results(
				"SELECT meta_id, {$id_column} AS entity_id, meta_key FROM {$table['name']} WHERE meta_value = '_wc_cos_method'"
			);

			$matching_ids = array();
			foreach ( $rows as $row ) {
				if ( self::is_stray_row( $row->meta_key, '_wc_cos_method', $row->entity_id ) ) {
					$matching_ids[] = (int) $row->meta_id;
				}
			}

			$count = count( $matching_ids );
			$total_found += $count;

			WP_CLI::log( sprintf( '%s: %d stray row(s) found.', $table['name'], $count ) );

			if ( $delete && $count > 0 ) {
				if ( ! isset( $assoc_args['yes'] ) ) {
					WP_CLI::confirm( sprintf( 'Delete %d row(s) from %s?', $count, $table['name'] ) );
				}

				$placeholders = implode( ',', array_fill( 0, $count, '%d' ) );
				$deleted      = $wpdb->query(
					$wpdb->prepare(
						"DELETE FROM {$table['name']} WHERE meta_id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name is from $wpdb, not user input; placeholders are prepared below.
						$matching_ids
					)
				);
				$total_deleted += (int) $deleted;
			}
		}

		if ( $delete ) {
			WP_CLI::success( sprintf( 'Found %d, deleted %d stray row(s).', $total_found, $total_deleted ) );
		} else {
			WP_CLI::success( sprintf( 'Found %d stray row(s). Re-run with --delete to remove them.', $total_found ) );
		}
	}

	/**
	 * The tables this cleanup targets. `wp_postmeta` always exists;
	 * `wp_wc_orders_meta` only if HPOS has ever been enabled on this site -
	 * checked, not assumed, so a store that never turned HPOS on doesn't
	 * get a query against a table that was never created.
	 *
	 * @param wpdb $wpdb
	 * @return array[] Each entry: array( 'name' => string, 'id_column' => string ).
	 */
	public static function candidate_tables( $wpdb ) {
		$tables = array(
			array(
				'name'      => $wpdb->postmeta,
				'id_column' => 'post_id',
			),
		);

		$hpos_table = $wpdb->prefix . 'wc_orders_meta';
		$exists     = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $hpos_table ) );
		if ( $exists === $hpos_table ) {
			$tables[] = array(
				'name'      => $hpos_table,
				'id_column' => 'order_id',
			);
		}

		return $tables;
	}

	/**
	 * The exact predicate a stray row matches - pulled out to its own
	 * method so it can be unit tested without a database connection: the
	 * meta_key equals the entity id (as a string) and the meta_value is the
	 * literal string this bug always wrote.
	 *
	 * @param string     $meta_key
	 * @param string     $meta_value
	 * @param int|string $entity_id  The order/post id this meta row belongs to.
	 * @return bool
	 */
	public static function is_stray_row( $meta_key, $meta_value, $entity_id ) {
		return '_wc_cos_method' === $meta_value && (string) $entity_id === (string) $meta_key;
	}
}
