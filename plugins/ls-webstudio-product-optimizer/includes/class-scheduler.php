<?php
/**
 * Runs a scan: builds the store snapshot, asks the local analyzer for
 * suggestions, clears pending suggestions whose issue is already fixed,
 * refreshes the ones still waiting for review, and stores new ones. A scan
 * runs from the weekly WP-Cron event and from the dashboard's Scan now
 * button. Everything happens on this server, with no network calls.
 *
 * @package AddPlug_CRO
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'AddPlug_CRO_Analyzer' ) ) {
	require_once ADDPLUG_CRO_PLUGIN_DIR . 'includes/class-analyzer.php';
}

/**
 * Class AddPlug_CRO_Scheduler
 */
class AddPlug_CRO_Scheduler {

	/**
	 * Maximum number of new pending suggestions one scan may insert. The
	 * analyzer returns every candidate, most important first; this cap and
	 * the dedupe check in store_suggestions() turn scans into a pacing
	 * mechanism. Each scan adds the next slice of the list, so a large
	 * catalog is worked through over time instead of all at once.
	 */
	const MAX_NEW_SUGGESTIONS_PER_RUN = 10;

	/** Option holding the Unix time of the last completed scan. */
	const LAST_SCAN_OPTION = 'addplug_cro_last_scan';

	/** Option that exists only while a scan is running. */
	const LOCK_OPTION = 'addplug_cro_scan_lock';

	/** A lock older than this many seconds belongs to a scan that never finished. */
	const LOCK_TIMEOUT = 600;

	/**
	 * A suggestion is not inserted again while a row for the same product
	 * and type has one of these statuses. The merchant is still reviewing
	 * it, chose to dismiss it, or chose to undo it. Resolved rows never block.
	 */
	const BLOCKING_STATUSES = array( 'pending', 'dismissed', 'undone' );

	/**
	 * Singleton instance.
	 *
	 * @var AddPlug_CRO_Scheduler|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return AddPlug_CRO_Scheduler
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor: hook the cron callback. The weekly interval itself is
	 * built into WordPress.
	 */
	private function __construct() {
		add_action( ADDPLUG_CRO_CRON_HOOK, array( __CLASS__, 'run_analysis' ) );
	}

	/**
	 * Schedule the recurring weekly analysis event if it isn't already
	 * scheduled, and, only on that same first scheduling, also queue an
	 * immediate one off run.
	 *
	 * The immediate run goes through wp_schedule_single_event() instead of a
	 * direct call to run_analysis(), because activation hooks can run before
	 * the plugin's classes are loaded in that request. The queued event fires
	 * on the next request, once the plugin is fully loaded, and it keeps
	 * activation itself fast.
	 */
	public static function schedule_event() {
		if ( ! wp_next_scheduled( ADDPLUG_CRO_CRON_HOOK ) ) {
			wp_schedule_event( time() + WEEK_IN_SECONDS, 'weekly', ADDPLUG_CRO_CRON_HOOK );
			wp_schedule_single_event( time(), ADDPLUG_CRO_CRON_HOOK );
		}
	}

	/**
	 * Run one scan. Used by the weekly cron hook (which ignores the return
	 * value) and by the dashboard's Scan now button.
	 *
	 * Steps:
	 * 1. Build the snapshot and get the full, sorted candidate list.
	 * 2. Mark every pending suggestion that is no longer a candidate as
	 *    resolved: the merchant fixed it elsewhere, or the product is gone.
	 * 3. Refresh pending suggestions that are still candidates, so their
	 *    text and values match the product as it is now.
	 * 4. Insert new candidates, skipping duplicates, up to
	 *    MAX_NEW_SUGGESTIONS_PER_RUN.
	 *
	 * Only one scan runs at a time. Every failure is caught and logged with
	 * error_log() only, so a scan can never break a page load or a cron run.
	 *
	 * @return array array( 'status' => 'done'|'busy'|'failed', 'new' => int, 'resolved' => int ).
	 */
	public static function run_analysis() {
		$result = array(
			'status'   => 'failed',
			'new'      => 0,
			'resolved' => 0,
		);

		// Without WooCommerce the snapshot would be empty, and step 2 would
		// wrongly clear every pending suggestion.
		if ( ! class_exists( 'AddPlug_CRO_Data_Collector' ) || ! function_exists( 'wc_get_products' ) ) {
			error_log( 'LS-WebStudio Optimizer: WooCommerce or the data collector is not loaded, skipping analysis.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			return $result;
		}

		if ( ! self::acquire_lock() ) {
			$result['status'] = 'busy';
			return $result;
		}

		try {
			$snapshot = AddPlug_CRO_Data_Collector::build_snapshot();
			$store    = ( isset( $snapshot['store'] ) && is_array( $snapshot['store'] ) ) ? $snapshot['store'] : array();

			$candidates = array();
			foreach ( AddPlug_CRO_Analyzer::generate_suggestions( $store ) as $suggestion ) {
				$row = is_array( $suggestion ) ? self::sanitize_suggestion( $suggestion ) : null;
				if ( null !== $row ) {
					$candidates[] = $row;
				}
			}

			$resolved = self::resolve_fixed_suggestions( $candidates );
			$new      = self::store_suggestions( $candidates );

			update_option( self::LAST_SCAN_OPTION, time(), false );

			$result = array(
				'status'   => 'done',
				'new'      => $new,
				'resolved' => $resolved,
			);
		} catch ( Throwable $e ) {
			error_log( 'LS-WebStudio Optimizer: unexpected error during analysis: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		} finally {
			self::release_lock();
		}

		return $result;
	}

	/**
	 * Take the scan lock. INSERT IGNORE is atomic, so when two scans start
	 * at the same moment (a double click on Scan now, or a click while the
	 * cron scan runs) only one of them gets the lock. WordPress core uses
	 * the same approach for its own upgrade lock.
	 *
	 * @return bool True when this request now holds the lock.
	 */
	private static function acquire_lock() {
		if ( self::insert_lock() ) {
			return true;
		}

		global $wpdb;

		// Read the database directly, so a stale object cache cannot make a
		// running scan's lock look expired.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$locked_at = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION )
		);

		if ( $locked_at > time() - self::LOCK_TIMEOUT ) {
			return false;
		}

		// The lock was left behind by a scan that never finished.
		delete_option( self::LOCK_OPTION );
		return self::insert_lock();
	}

	/**
	 * Create the lock row if it does not exist yet.
	 *
	 * @return bool True when the row was created by this call.
	 */
	private static function insert_lock() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )",
				self::LOCK_OPTION,
				(string) time()
			)
		);

		return is_int( $inserted ) && $inserted > 0;
	}

	/**
	 * Release the scan lock.
	 */
	private static function release_lock() {
		delete_option( self::LOCK_OPTION );
	}

	/**
	 * Sanitize one analyzer suggestion into the table's column shape.
	 *
	 * @param array $suggestion Suggestion as returned by AddPlug_CRO_Analyzer::generate_suggestions().
	 * @return array|null Row data in column order, or null when the suggestion has no type.
	 */
	private static function sanitize_suggestion( array $suggestion ) {
		$type = isset( $suggestion['type'] ) ? sanitize_text_field( $suggestion['type'] ) : '';
		if ( '' === $type ) {
			return null;
		}

		$current_value  = array_key_exists( 'currentValue', $suggestion ) ? $suggestion['currentValue'] : null;
		$proposed_value = array_key_exists( 'proposedValue', $suggestion ) ? $suggestion['proposedValue'] : null;

		return array(
			'product_id'     => isset( $suggestion['productId'] ) ? absint( $suggestion['productId'] ) : 0,
			'type'           => $type,
			'title'          => isset( $suggestion['title'] ) ? sanitize_text_field( $suggestion['title'] ) : '',
			'reasoning'      => isset( $suggestion['reasoning'] ) ? sanitize_textarea_field( $suggestion['reasoning'] ) : '',
			'current_value'  => is_scalar( $current_value ) ? (string) $current_value : null,
			'proposed_value' => is_scalar( $proposed_value ) ? (string) $proposed_value : null,
		);
	}

	/**
	 * Mark pending suggestions as resolved when their product and type are no
	 * longer among the candidates, meaning the issue was fixed in the product
	 * editor or the product is no longer published.
	 *
	 * @param array[] $candidates Sanitized candidate rows.
	 * @return int Number of suggestions marked resolved.
	 */
	private static function resolve_fixed_suggestions( array $candidates ) {
		global $wpdb;

		$table = $wpdb->prefix . ADDPLUG_CRO_TABLE;

		$still_open = array();
		foreach ( $candidates as $candidate ) {
			$still_open[ $candidate['product_id'] . '|' . $candidate['type'] ] = true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$pending = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, product_id, type FROM {$table} WHERE status = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'pending'
			)
		);

		if ( empty( $pending ) ) {
			return 0;
		}

		$resolved = 0;

		foreach ( $pending as $row ) {
			if ( isset( $still_open[ absint( $row->product_id ) . '|' . $row->type ] ) ) {
				continue;
			}

			// The status condition keeps this safe if the merchant applied or
			// dismissed the row while the scan was running.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$updated = $wpdb->update(
				$table,
				array( 'status' => 'resolved' ),
				array(
					'id'     => absint( $row->id ),
					'status' => 'pending',
				),
				array( '%s' ),
				array( '%d', '%s' )
			);

			if ( $updated ) {
				$resolved += (int) $updated;
			}
		}

		return $resolved;
	}

	/**
	 * Walk the candidates in the analyzer's priority order. A candidate that
	 * already has a pending row refreshes that row; any other candidate is
	 * inserted as a new pending row, unless an existing row blocks it (see
	 * is_blocked()) or MAX_NEW_SUGGESTIONS_PER_RUN rows were already inserted.
	 *
	 * @param array[] $candidates Sanitized candidate rows, in priority order.
	 * @return int Number of rows inserted.
	 */
	private static function store_suggestions( array $candidates ) {
		global $wpdb;

		$table    = $wpdb->prefix . ADDPLUG_CRO_TABLE;
		$existing = self::get_existing_rows();
		$inserted = 0;

		foreach ( $candidates as $candidate ) {
			$key = $candidate['product_id'] . '|' . $candidate['type'];

			if ( isset( $existing[ $key ]['pending'] ) ) {
				self::refresh_pending_row( $table, $existing[ $key ]['pending'], $candidate );
				continue;
			}

			if ( $inserted >= self::MAX_NEW_SUGGESTIONS_PER_RUN ) {
				continue;
			}

			if ( isset( $existing[ $key ] ) && self::is_blocked( $candidate['type'], $existing[ $key ]['statuses'] ) ) {
				continue;
			}

			$row               = $candidate;
			$row['status']     = 'pending';
			$row['created_at'] = current_time( 'mysql' );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $wpdb->insert(
				$table,
				$row,
				array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
			);

			if ( false !== $result ) {
				++$inserted;
				$existing[ $key ] = array(
					'statuses' => array( 'pending' => true ),
					'pending'  => null,
				);
			}
		}

		return $inserted;
	}

	/**
	 * Every row that is not resolved, grouped by product and type. For each
	 * group: the set of statuses it has, and its pending row (with the
	 * fields a refresh compares), if there is one.
	 *
	 * @return array "product_id|type" => array( 'statuses' => array( status => true ), 'pending' => object|null ).
	 */
	private static function get_existing_rows() {
		global $wpdb;

		$table = $wpdb->prefix . ADDPLUG_CRO_TABLE;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT product_id, type, status FROM {$table} WHERE status <> %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'resolved'
			)
		);

		$groups = array();
		foreach ( (array) $rows as $row ) {
			$key = absint( $row->product_id ) . '|' . $row->type;
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'statuses' => array(),
					'pending'  => null,
				);
			}
			$groups[ $key ]['statuses'][ $row->status ] = true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$pending = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, product_id, type, title, reasoning, current_value, proposed_value FROM {$table} WHERE status = %s ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'pending'
			)
		);

		foreach ( (array) $pending as $row ) {
			$key = absint( $row->product_id ) . '|' . $row->type;
			if ( isset( $groups[ $key ] ) && null === $groups[ $key ]['pending'] ) {
				$groups[ $key ]['pending'] = $row;
			}
		}

		return $groups;
	}

	/**
	 * Bring a pending row up to date with the latest candidate for the same
	 * product and type: new images without alt text, a renamed product, or
	 * text in the store's current language. Nothing is written when the row
	 * already matches.
	 *
	 * @param string $table     Suggestions table name, with prefix.
	 * @param object $row       The pending row.
	 * @param array  $candidate Sanitized candidate row.
	 */
	private static function refresh_pending_row( $table, $row, array $candidate ) {
		global $wpdb;

		$fields  = array( 'title', 'reasoning', 'current_value', 'proposed_value' );
		$changed = false;

		foreach ( $fields as $field ) {
			$stored = isset( $row->$field ) ? (string) $row->$field : null;
			$fresh  = isset( $candidate[ $field ] ) ? (string) $candidate[ $field ] : null;
			if ( $stored !== $fresh ) {
				$changed = true;
				break;
			}
		}

		if ( ! $changed ) {
			return;
		}

		// The status condition keeps this safe if the merchant applied or
		// dismissed the row while the scan was running.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'title'          => $candidate['title'],
				'reasoning'      => $candidate['reasoning'],
				'current_value'  => $candidate['current_value'],
				'proposed_value' => $candidate['proposed_value'],
			),
			array(
				'id'     => absint( $row->id ),
				'status' => 'pending',
			),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d', '%s' )
		);
	}

	/**
	 * Whether existing rows for the same product and type block a new
	 * suggestion: a pending, dismissed or undone row always does, and an
	 * applied row does too, except for image_alt_text, where a new image
	 * without alt text after an earlier fix is a genuinely new issue.
	 * Resolved rows never block, so an issue that comes back is suggested again.
	 *
	 * @param string $type     Suggestion type.
	 * @param array  $statuses Statuses of the existing rows, as status => true.
	 * @return bool
	 */
	private static function is_blocked( $type, array $statuses ) {
		foreach ( self::BLOCKING_STATUSES as $status ) {
			if ( isset( $statuses[ $status ] ) ) {
				return true;
			}
		}

		return isset( $statuses['applied'] ) && 'image_alt_text' !== $type;
	}
}
